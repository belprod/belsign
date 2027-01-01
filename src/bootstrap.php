<?php

declare(strict_types=1);

/**
 * Point d'entree commun a toutes les pages publiques et admin.
 * Charge la configuration, l'autoload Composer, et demarre une session
 * securisee. N'ouvre pas de connexion PDO ici : Db::connection() le fera
 * a la demande (phase 2).
 */

require_once __DIR__ . '/../vendor/autoload.php';

$belsignConfig = require __DIR__ . '/../config/config.php';

define('BELSIGN_VERSION', trim((string) @file_get_contents(__DIR__ . '/../VERSION')) ?: 'dev');

/**
 * L'application est installee des que config/.env existe (ecrit en
 * dernier par l'installeur, une fois la base et l'administrateur crees).
 */
function belsign_installed(): bool
{
    return is_file(__DIR__ . '/../config/.env');
}

/**
 * Acces en notation pointee a la configuration, ex: config('storage.path').
 */
function config(string $key, mixed $default = null): mixed
{
    global $belsignConfig;

    $value = $belsignConfig;

    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}

/**
 * Echappement HTML par defaut pour tout affichage de donnee utilisateur.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Date stockee en ISO (AAAA-MM-JJ, triable) affichee dans la langue
 * courante (15/11/2026 ou Nov 15, 2026). Valeur non reconnue : inchangee.
 */
function format_date(?string $value, ?string $lang = null): string
{
    return \Belsign\I18n::date($value, $lang);
}

/**
 * Traduction de l'interface : le texte francais sert de cle (voir I18n).
 */
function t(string $text, array $vars = [], ?string $lang = null): string
{
    return \Belsign\I18n::translate($text, $vars, $lang);
}

date_default_timezone_set((string) config('app.timezone', 'Europe/Paris'));

error_reporting(E_ALL);
ini_set('display_errors', config('app.env') === 'local' ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', config('storage.path') . '/logs/app.log');

/**
 * Jeton unique par page autorisant les scripts en ligne de l'application
 * (Content-Security-Policy) : tout autre script injecte est bloque.
 */
function csp_nonce(): string
{
    static $nonce = null;

    return $nonce ??= base64_encode(random_bytes(16));
}

// Erreur imprevue : message clair plutot qu'une page blanche. Le detail va
// dans storage/logs/app.log.
if (PHP_SAPI !== 'cli') {
    set_exception_handler(static function (Throwable $e): void {
        error_log('Erreur : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }

        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . e(t('Erreur')) . '</title><link rel="stylesheet" href="/assets/css/app.css"><div class="container"><h1>'
            . e(t('Une erreur est survenue')) . '</h1><p>' . e(t('Réessayez dans un instant. Si le problème continue, prévenez un administrateur.'))
            . '</p><p><a class="button" href="/index.php">' . e(t('Retour à l\'accueil')) . '</a></p></div>';

        if (config('app.env') === 'local') {
            echo '<pre>' . e((string) $e) . '</pre>';
        }
    });
}

if (PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $appUrl = (string) config('app.url', '');

    // Production configuree en https : toute requete http est redirigee
    // (vers l'adresse configuree, jamais vers l'en-tete Host recu).
    if (!$isHttps && config('app.env') === 'production' && str_starts_with($appUrl, 'https://')) {
        header('Location: ' . rtrim($appUrl, '/') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }

    // En-tetes de securite envoyes par PHP : actifs meme si le serveur
    // ignore les .htaccess ou n'a pas mod_headers.
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; "
        . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");

    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000');
    }

    if (session_status() === PHP_SESSION_NONE) {
        $lifetime = (int) config('session.lifetime', 3600);

        // Sessions rangees dans storage/ plutot que dans le /tmp partage
        // avec les autres clients de l'hebergement mutualise.
        $sessionDir = rtrim((string) config('storage.path'), '/') . '/sessions';

        if (!is_dir($sessionDir)) {
            @mkdir($sessionDir, 0700, true);
        }

        if (is_dir($sessionDir) && is_writable($sessionDir)) {
            session_save_path($sessionDir);
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        // Certains hebergeurs coupent ce nettoyage, qu'ils ne font que dans leur propre dossier.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        // Prefixe __Host- (HTTPS) : le cookie ne peut pas etre impose par
        // un autre sous-domaine du meme domaine.
        session_name($isHttps ? '__Host-belsign' : 'belsign_session');
        session_start();
    }
}

if (PHP_SAPI !== 'cli') {
    // Langue : cookie / reglage de l'installation, puis lien FR/EN (?lang=).
    // Celle du compte connecte est appliquee par Auth::user().
    \Belsign\I18n::boot();

    if (\Belsign\I18n::valid($_GET['lang'] ?? null)) {
        \Belsign\I18n::remember((string) $_GET['lang']);
        \Belsign\I18n::set((string) $_GET['lang']);
    }

    if (!belsign_installed()) {
        // Premier lancement : tout renvoie vers l'installeur.
        // Script reellement execute (et non SCRIPT_NAME, qui vaut
        // /public/install.php quand la racine du site est le dossier de
        // l'application et que .htaccess redirige vers public/).
        $script = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));

        if ($script !== realpath(__DIR__ . '/../public/install.php')) {
            header('Location: /install.php');
            exit;
        }
    } else {
        // Nouvelle version envoyee sur le serveur : base mise a jour
        // automatiquement, sans acces SSH.
        \Belsign\Migrator::runIfNeeded();
    }
}
