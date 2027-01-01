<?php

declare(strict_types=1);

/**
 * Installeur dans le navigateur, pour un hebergement mutualise sans SSH.
 *
 * Verifie l'hebergement, puis cree la base, le premier administrateur et
 * le fichier config/.env. Ce fichier est ecrit en dernier : tant qu'il
 * n'existe pas, toutes les pages renvoient ici ; des qu'il existe, cette
 * page est definitivement desactivee (impossible de reinstaller, donc de
 * prendre la main sur une application deja en service).
 */

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Mailer;
use Belsign\Migrator;
use Belsign\Retention;
use Belsign\Settings;
use Belsign\UserRepository;

$root = dirname(__DIR__);
$envPath = $root . '/config/.env';

header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

if (belsign_installed()) {
    http_response_code(403);
    installer_page(t('Déjà installé'), '<p>' . e(t('L\'application est déjà installée. Cette page est désactivée.')) . '</p>'
        . '<p><a class="button" href="/login.php">' . e(t('Aller à la connexion')) . '</a></p>');
    exit;
}

// Base existante avec des comptes, mais config/.env absent (fichier perdu
// lors d'un transfert FTP, d'un changement d'hebergeur...) : on refuse,
// sinon n'importe qui pourrait s'ajouter administrateur des donnees existantes.
$dbFile = rtrim((string) config('storage.path'), '/') . '/database.sqlite';

if (is_file($dbFile) && filesize($dbFile) > 0) {
    try {
        $hasUsers = (int) (new PDO('sqlite:' . $dbFile))->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
    } catch (Throwable) {
        $hasUsers = false;
    }

    if ($hasUsers) {
        http_response_code(403);
        installer_page(t('Installation existante'), '<p>' . e(t('Une base de données contenant des comptes existe déjà, mais le fichier config/.env est introuvable.')) . '</p>'
            . '<p>' . e(t('Pour remettre l\'application en service, renvoyez votre copie de config/.env par FTP. Pour repartir de zéro, supprimez storage/database.sqlite (toutes les données seront perdues).')) . '</p>');
        exit;
    }
}

// Code d'installation : ecrit dans un fichier lisible uniquement par FTP.
// Le saisir prouve que l'on controle l'hebergement : personne d'autre ne
// peut installer l'application a votre place en tombant sur l'adresse.
$codeFile = rtrim((string) config('storage.path'), '/') . '/CODE-INSTALLATION.txt';

if (!is_file($codeFile) && is_writable(dirname($codeFile))) {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';

    for ($i = 0; $i < 10; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    file_put_contents($codeFile, $code . "\n", LOCK_EX);
    @chmod($codeFile, 0640);
}

$expectedCode = is_file($codeFile) ? trim((string) file_get_contents($codeFile)) : '';

// ---------- Verification de l'hebergement ----------

$checks = [];
$add = static function (string $label, string $status, string $help = '') use (&$checks): void {
    $checks[] = ['label' => $label, 'status' => $status, 'help' => $help];
};

$add(t('PHP 8.1 ou plus récent (actuel : {v})', ['v' => PHP_VERSION]), version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'error',
    t('Choisissez PHP 8.1, 8.2 ou 8.3 dans le panneau de votre hébergeur.'));

foreach ([
    'pdo_sqlite' => t('base de données'),
    'mbstring' => t('textes accentués'),
    'intl' => t('noms de fichiers'),
    'gd' => t('images et logos'),
    'fileinfo' => t('contrôle des fichiers envoyés'),
    'dom' => t('génération des PDF'),
] as $ext => $why) {
    $add(t('Extension PHP {ext} ({usage})', ['ext' => $ext, 'usage' => $why]), extension_loaded($ext) ? 'ok' : 'error',
        t('Activez-la dans la configuration PHP de votre hébergeur.'));
}

$add(t('Extension PHP {ext} ({usage})', ['ext' => 'openssl', 'usage' => t('envoi d\'emails sécurisé')]), extension_loaded('openssl') ? 'ok' : 'warning',
    t('Recommandée pour l\'envoi d\'emails via SMTP.'));
$add(t('Extension PHP {ext} ({usage})', ['ext' => 'zip', 'usage' => t('sauvegardes, export et mises à jour')]), extension_loaded('zip') ? 'ok' : 'warning',
    t('Facultative : sans elle, les sauvegardes sont au format .tar.gz et les mises à jour se font par FTP.'));

foreach (['config', 'storage', 'storage/logs', 'storage/pdfs', 'storage/uploads', 'storage/temp'] as $dir) {
    $path = $root . '/' . $dir;

    if (!is_dir($path)) {
        @mkdir($path, 0775, true);
    }

    $add(t('Dossier {dossier}/ accessible en écriture', ['dossier' => $dir]), is_dir($path) && is_writable($path) ? 'ok' : 'error',
        t('Donnez les droits d\'écriture sur ce dossier (755 ou 775) avec votre client FTP.'));
}

// Emplacement : l'application doit etre a la racine du domaine.
$docRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '';
// Adresse demandee par le navigateur (identique que la racine du site soit
// public/ ou le dossier de l'application redirige par .htaccess).
$requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

if (!in_array($requestPath, ['/install.php', '/', '/public/install.php'], true)) {
    $add(t('Installée à la racine du domaine'), 'error',
        t('L\'application doit occuper tout un (sous-)domaine, par exemple sign.domaine.fr, et non un sous-dossier.'));
} elseif ($docRoot === realpath(__DIR__)) {
    $add(t('Racine du site sur le dossier public/ (configuration idéale)'), 'ok');
} elseif ($docRoot === realpath($root)) {
    $add(t('Racine du site sur le dossier de l\'application (redirection vers public/ par .htaccess)'), 'ok',
        t('Fonctionne grâce au fichier .htaccess. Si votre hébergeur le permet, faites plutôt pointer le domaine sur le dossier public/.'));
} else {
    $add(t('Racine du site reconnue'), 'warning', t('Emplacement inhabituel : vérifiez après installation que https://votre-domaine/config/.env renvoie une erreur 403 ou 404.'));
}

// Test reel : les fichiers sensibles ne doivent pas etre lisibles depuis
// le web (ex. .htaccess ignore par le serveur). Best effort : certains
// hebergeurs bloquent les requetes d'un site vers lui-meme.
$probeScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$probeHost = preg_replace('/[^a-z0-9.\-:\[\]]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
$exposed = null;

if ($probeHost !== '' && filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
    $context = stream_context_create([
        'http' => ['method' => 'GET', 'timeout' => 3, 'ignore_errors' => true, 'follow_location' => 0],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);

    foreach (['/config/.env.example', '/src/schema.sql', '/storage/.htaccess'] as $probe) {
        $stream = @fopen($probeScheme . '://' . $probeHost . $probe, 'r', false, $context);
        $body = $stream !== false ? (string) stream_get_contents($stream) : '';
        $statusLine = $stream !== false ? (string) (stream_get_meta_data($stream)['wrapper_data'][0] ?? '') : '';
        $status = preg_match('/\s(\d{3})\s?/', $statusLine, $m) ? (int) $m[1] : 0;

        if ($status === 0) {
            $exposed = null;
            break;
        }

        $exposed = $exposed || ($status === 200 && $body !== '');
    }
}

if ($exposed === true) {
    $add(t('Fichiers internes protégés'), 'error',
        t('Des fichiers internes (configuration, sources) sont lisibles depuis le web. Faites pointer le domaine sur le dossier public/, ou vérifiez que les fichiers .htaccess ont bien été envoyés et que votre hébergeur les prend en compte.'));
} elseif ($exposed === false) {
    $add(t('Fichiers internes protégés (configuration, base de données, sources)'), 'ok');
}

$add(t('Code d\'installation créé dans storage/'), $expectedCode !== '' ? 'ok' : 'error',
    t('Le dossier storage/ doit être accessible en écriture.'));

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$add(t('Connexion sécurisée (HTTPS)'), $isHttps ? 'ok' : 'warning',
    t('Activez le certificat SSL gratuit (Let\'s Encrypt) de votre hébergeur avant de mettre l\'application en service.'));

$blocking = array_filter($checks, static fn (array $c): bool => $c['status'] === 'error') !== [];

// ---------- Formulaire ----------

$host = preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'sign.domaine.fr'));
$bareHost = preg_replace('/:\d+$/', '', $host);
$values = [
    'app_name' => 'Belsign',
    'app_url' => ($isHttps ? 'https://' : 'http://') . $host,
    'admin_email' => '',
    'mail_from' => 'no-reply@' . preg_replace('/^(www|sign)\./', '', $bareHost),
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_username' => '',
    'smtp_encryption' => 'tls',
    'retention_years' => (string) Retention::DEFAULT_YEARS,
];
$errors = [];
$installCode = '';

// Hote sans domaine (localhost...) : pas d'adresse d'expedition devinee.
if (!filter_var($values['mail_from'], FILTER_VALIDATE_EMAIL)) {
    $values['mail_from'] = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$blocking) {
    foreach ($values as $key => $default) {
        $values[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    $password = (string) ($_POST['admin_password'] ?? '');
    $smtpPassword = (string) ($_POST['smtp_password'] ?? '');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('La page a expiré, veuillez réessayer.');
    }

    $givenCode = strtoupper(preg_replace('/\s+/', '', (string) ($_POST['install_code'] ?? '')) ?? '');

    if ($expectedCode === '' || !hash_equals($expectedCode, $givenCode)) {
        $errors[] = t('Code d\'installation incorrect. Il se trouve dans le fichier storage/CODE-INSTALLATION.txt (à ouvrir par FTP).');
        usleep(500_000);
    } else {
        $installCode = $givenCode;
    }

    if ($values['app_name'] === '' || mb_strlen($values['app_name']) > 60) {
        $errors[] = t('Indiquez un nom d\'application (60 caractères maximum).');
    }

    if (!preg_match('#^https?://[a-z0-9.\-]+(:\d+)?$#i', $values['app_url'])) {
        $errors[] = t('Adresse du site invalide (exemple : https://sign.domaine.fr, sans / final).');
    }

    if (!filter_var($values['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = t('Adresse email de l\'administrateur invalide.');
    }

    if (mb_strlen($password) < 12) {
        $errors[] = t('Le mot de passe doit contenir au moins 12 caractères.');
    } elseif (strlen($password) > 72) {
        $errors[] = t('Le mot de passe ne doit pas dépasser 72 caractères.');
    } elseif ($password !== (string) ($_POST['admin_password_confirm'] ?? '')) {
        $errors[] = t('Les deux mots de passe ne correspondent pas.');
    }

    if (!filter_var($values['mail_from'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = t('Adresse d\'expédition des emails invalide.');
    }

    if ($values['smtp_host'] !== '' && !preg_match('/^[a-z0-9.\-]+$/i', $values['smtp_host'])) {
        $errors[] = t('Serveur SMTP invalide.');
    } elseif ($values['smtp_host'] === '' && $values['smtp_username'] !== '') {
        $errors[] = t('Indiquez aussi le serveur SMTP, ou videz l\'identifiant.');
    }

    if (!ctype_digit($values['smtp_port'])) {
        $errors[] = t('Port SMTP invalide.');
    }

    if (Retention::validYears($values['retention_years']) === null) {
        $errors[] = t('Durée de conservation : indiquez un nombre d\'années entre 1 et {max}.', ['max' => Retention::MAX_YEARS]);
    }

    if (!in_array($values['smtp_encryption'], ['tls', 'ssl', ''], true)) {
        $values['smtp_encryption'] = 'tls';
    }

    // Une valeur sur plusieurs lignes casserait le fichier .env.
    foreach ([...array_values($values), $smtpPassword] as $value) {
        if (preg_match('/[\r\n]/', $value)) {
            $errors[] = t('Les valeurs ne doivent pas contenir de retour à la ligne.');
            break;
        }
    }

    // Essai reel, une fois tout le reste valide (dont le code d'installation).
    if ($errors === [] && $values['smtp_host'] !== '') {
        @set_time_limit(90);
        $problem = Mailer::test([
            'host' => $values['smtp_host'], 'port' => (int) $values['smtp_port'], 'username' => $values['smtp_username'],
            'password' => $smtpPassword, 'encryption' => $values['smtp_encryption'],
        ], $values['mail_from'], $values['admin_email']);

        if ($problem !== null) {
            $errors[] = t('Envoi des emails') . ' : ' . $problem;
            $errors[] = t('Rien n\'a été installé. Corrigez, puis ressaisissez les mots de passe. Pour installer sans serveur SMTP, videz le champ « Serveur ».');
        }
    }

    if ($errors === []) {
        $db = \Belsign\Db::connection();
        $envWritten = false;

        try {
            // Tout ou rien : base, compte et .env (ecrit en dernier).
            $db->beginTransaction();
            Migrator::run();

            if (!UserRepository::emailExists($values['admin_email'])) {
                UserRepository::create([
                    'email' => strtolower($values['admin_email']),
                    'password' => $password,
                    'role' => 'admin',
                    'active' => true,
                    'lang' => \Belsign\I18n::lang(),
                ]);
            }

            Settings::set('app_name', $values['app_name']);
            // Langue choisie pendant l'installation = langue par defaut.
            Settings::set('lang', \Belsign\I18n::lang());
            Settings::set('retention_years', (string) Retention::validYears($values['retention_years']));

            $env = [
                '# Genere par l\'installeur le ' . date('d/m/Y H:i') . '. Voir config/.env.example.',
                'APP_NAME=' . $values['app_name'],
                'APP_ENV=production',
                'APP_URL=' . $values['app_url'],
                'APP_TIMEZONE=Europe/Paris',
                'SESSION_LIFETIME=3600',
                'STORAGE_PATH=',
                'LOGIN_MAX_ATTEMPTS=5',
                'LOGIN_LOCKOUT_MINUTES=15',
                'SMTP_HOST=' . $values['smtp_host'],
                'SMTP_PORT=' . $values['smtp_port'],
                'SMTP_USERNAME=' . $values['smtp_username'],
                'SMTP_PASSWORD="' . $smtpPassword . '"',
                'SMTP_ENCRYPTION=' . $values['smtp_encryption'],
                'MAIL_FROM_ADDRESS=' . $values['mail_from'],
                'MAIL_FROM_NAME=' . $values['app_name'],
            ];

            if (file_put_contents($envPath, implode("\n", $env) . "\n", LOCK_EX) === false) {
                throw new RuntimeException('Impossible d\'écrire config/.env.');
            }

            $envWritten = true;
            @chmod($envPath, 0640);
            $db->commit();
            @unlink($codeFile);
            session_regenerate_id(true);

            installer_page(t('Installation terminée'), '
                <div class="success-banner">' . e(t('L\'application est installée et prête.')) . '</div>
                <p>' . e(t('Connectez-vous avec l\'adresse {email} et le mot de passe choisi.', ['email' => $values['admin_email']])) . '</p>
                <h2>' . e(t('Pour finir')) . '</h2>
                <ul class="install-next">
                    <li>' . e(t('À la première connexion, configurez la double authentification avec une application de votre téléphone (obligatoire pour les administrateurs).')) . '</li>
                    <li>' . e(t('Personnalisez le nom, le logo et la couleur dans Réglages.')) . '</li>
                    <li>' . e(t('Créez votre premier modèle dans Modèles.')) . '</li>
                    <li>' . e(t('Programmez une sauvegarde automatique (voir l\'aide).')) . '</li>
                    <li>' . e(t('Cette page d\'installation est désormais désactivée.')) . '</li>
                </ul>
                <p><a class="button" href="/login.php">' . e(t('Se connecter')) . '</a></p>');
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            if ($envWritten) {
                @unlink($envPath);
            }

            // Detail (chemins...) uniquement dans le journal, jamais a l'ecran.
            error_log('Installeur : ' . $e->getMessage());
            $errors[] = t('L\'installation a échoué. Vérifiez les droits d\'écriture sur config/ et storage/, puis réessayez. Le détail de l\'erreur est dans storage/logs/app.log.');
        }
    }
}

// ---------- Affichage ----------

ob_start();
?>
<p class="muted"><?= e(t('Bienvenue ! Cette page vérifie votre hébergement puis installe l\'application en une étape.')) ?></p>

<h2>1. <?= e(t('Vérification de l\'hébergement')) ?></h2>
<ul class="install-checks">
    <?php foreach ($checks as $check): ?>
        <li class="install-check install-check--<?= $check['status'] ?>">
            <span class="install-check__icon"><?= ['ok' => '✓', 'warning' => '!', 'error' => '✕'][$check['status']] ?></span>
            <span>
                <?= e($check['label']) ?>
                <?php if ($check['status'] !== 'ok' && $check['help'] !== ''): ?>
                    <small><?= e($check['help']) ?></small>
                <?php endif; ?>
            </span>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($blocking): ?>
    <div class="error"><?= e(t('Corrigez les points en rouge, puis rechargez cette page.')) ?></div>
<?php else: ?>
    <h2>2. <?= e(t('Paramètres')) ?></h2>
    <?php foreach ($errors as $error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endforeach; ?>

    <form method="post" novalidate>
        <?= Auth::csrfField() ?>

        <label for="install_code"><?= e(t('Code d\'installation')) ?></label>
        <p class="muted install-hint">
            <?= e(t('Pour vérifier que vous êtes bien le propriétaire de l\'hébergement, ouvrez par FTP le fichier')) ?>
            <code>storage/CODE-INSTALLATION.txt</code> <?= e(t('et recopiez son contenu ici.')) ?>
        </p>
        <input type="text" id="install_code" name="install_code" value="<?= e($installCode) ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" required>

        <label for="app_name"><?= e(t('Nom de l\'application')) ?></label>
        <input type="text" id="app_name" name="app_name" maxlength="60" value="<?= e($values['app_name']) ?>" required>

        <label for="app_url"><?= e(t('Adresse du site')) ?></label>
        <input type="text" id="app_url" name="app_url" value="<?= e($values['app_url']) ?>" placeholder="https://sign.domaine.fr" required>

        <h3><?= e(t('Compte administrateur')) ?></h3>
        <label for="admin_email"><?= e(t('Email')) ?></label>
        <input type="email" id="admin_email" name="admin_email" value="<?= e($values['admin_email']) ?>" autocomplete="username" required>

        <label for="admin_password"><?= e(t('Mot de passe')) ?> <span class="muted">(<?= e(t('12 caractères minimum')) ?>)</span></label>
        <input type="password" id="admin_password" name="admin_password" minlength="12" autocomplete="new-password" required>

        <label for="admin_password_confirm"><?= e(t('Confirmer le mot de passe')) ?></label>
        <input type="password" id="admin_password_confirm" name="admin_password_confirm" minlength="12" autocomplete="new-password" required>

        <h3><?= e(t('Conservation des documents')) ?></h3>
        <label for="retention_years"><?= e(t('Durée de conservation après la fin d\'une autorisation (en années)')) ?></label>
        <p class="muted install-hint"><?= e(t('5 ans est la durée habituelle en France pour garder une preuve. Belsign vous signale les documents arrivés à échéance. Modifiable ensuite, pour tous ou pour un seul modèle.')) ?></p>
        <input type="number" id="retention_years" name="retention_years" class="input-years" min="1" max="<?= Retention::MAX_YEARS ?>" value="<?= e($values['retention_years']) ?>" required>

        <h3><?= e(t('Envoi des emails')) ?></h3>
        <label for="mail_from"><?= e(t('Adresse d\'expédition')) ?></label>
        <input type="email" id="mail_from" name="mail_from" value="<?= e($values['mail_from']) ?>" required>

        <details class="install-smtp" <?= $values['smtp_host'] . $values['smtp_username'] !== '' ? 'open' : '' ?>>
            <summary><?= e(t('Serveur SMTP (recommandé, facultatif)')) ?></summary>
            <p class="muted"><?= e(t('Sans SMTP, l\'envoi passe par la fonction mail() de l\'hébergeur : ça marche souvent, mais les emails risquent d\'arriver en spam. Les paramètres SMTP se trouvent dans l\'espace client de votre hébergeur, rubrique emails. La connexion est testée avant l\'installation.')) ?></p>
            <label for="smtp_host"><?= e(t('Serveur')) ?></label>
            <input type="text" id="smtp_host" name="smtp_host" value="<?= e($values['smtp_host']) ?>" placeholder="ssl0.ovh.net">
            <div class="field-row">
                <div>
                    <label for="smtp_port">Port</label>
                    <input type="text" id="smtp_port" name="smtp_port" value="<?= e($values['smtp_port']) ?>" inputmode="numeric">
                </div>
                <div>
                    <label for="smtp_encryption"><?= e(t('Chiffrement')) ?></label>
                    <select id="smtp_encryption" name="smtp_encryption">
                        <option value="tls" <?= $values['smtp_encryption'] === 'tls' ? 'selected' : '' ?>>TLS (port 587)</option>
                        <option value="ssl" <?= $values['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL (port 465)</option>
                        <option value="" <?= $values['smtp_encryption'] === '' ? 'selected' : '' ?>><?= e(t('Aucun')) ?></option>
                    </select>
                </div>
            </div>
            <label for="smtp_username"><?= e(t('Identifiant')) ?></label>
            <input type="text" id="smtp_username" name="smtp_username" value="<?= e($values['smtp_username']) ?>" autocomplete="off">
            <label for="smtp_password"><?= e(t('Mot de passe')) ?></label>
            <input type="password" id="smtp_password" name="smtp_password" autocomplete="new-password">
        </details>

        <button type="submit"><?= e(t('Installer')) ?></button>
    </form>
    <script nonce="<?= e(csp_nonce()) ?>">
        (function () {
            // Port et chiffrement vont ensemble : changer l'un regle l'autre.
            var port = document.getElementById('smtp_port');
            var encryption = document.getElementById('smtp_encryption');
            port.addEventListener('change', function () {
                encryption.value = { '465': 'ssl', '587': 'tls' }[port.value.trim()] || encryption.value;
            });
            encryption.addEventListener('change', function () {
                port.value = { ssl: '465', tls: '587' }[encryption.value] || port.value;
            });
        })();
    </script>
<?php endif; ?>
<?php
installer_page(t('Installation'), (string) ob_get_clean());

function installer_page(string $title, string $body): void
{
    ?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($title) ?> — Belsign</title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
    <div class="container container--install">
        <div class="install-top">
            <p class="install-brand">Belsign</p>
            <?= \Belsign\Layout::langSwitch() ?>
        </div>
        <div class="card">
            <h1><?= e($title) ?></h1>
            <?= $body ?>
        </div>
    </div>
</body>
</html>
    <?php
}
