<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Authentification, session, double authentification et permissions.
 * Toute verification de role se fait ici, jamais seulement cote frontend.
 *
 * Connexion en deux temps pour les administrateurs : apres le mot de
 * passe, la session est "en attente" (aucun acces) jusqu'a la saisie du
 * code a 6 chiffres (ou d'un code de secours), ou jusqu'a la
 * configuration de la double authentification si elle n'est pas encore
 * activee (obligatoire pour tout administrateur).
 */
final class Auth
{
    private const SESSION_USER_ID = 'user_id';
    private const SESSION_CSRF = 'csrf_token';
    private const SESSION_LAST_SEEN = 'last_seen';
    private const SESSION_PASSWORD_STAMP = 'password_stamp';
    private const SESSION_PENDING = 'pending_login';

    /** Delai pour saisir le code apres le mot de passe. */
    private const PENDING_TTL = 600;

    /** Cout fixe : celui par defaut change selon la version de PHP, et le temps
     *  de reponse differerait alors de celui du hash factice. */
    private const HASH_OPTIONS = ['cost' => 12];
    /** Hash factice, de meme cout : meme temps de reponse que le compte existe ou non. */
    private const DUMMY_HASH = '$2y$12$E7a9qJ2Fr4s7pueMZu6/Ve5shUxUz3y8c0U5lKsspILJpVGI0fpqC';

    /**
     * @return 'ok'|'verify'|'setup'|false ok : connecte ; verify : code a
     *   saisir ; setup : double authentification a configurer ; false : refuse.
     */
    public static function attempt(string $email, string $password): string|false
    {
        $email = strtolower(trim($email));
        $ip = self::clientIp();
        $identifier = self::loginIdentifier($email);

        if (self::isLocked($identifier, $ip)) {
            return false;
        }

        $stmt = Db::connection()->prepare('SELECT * FROM users WHERE lower(email) = ? AND active = 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // password_verify est toujours execute (hash factice si compte
        // inconnu) : le temps de reponse ne revele pas les comptes existants.
        $valid = password_verify($password, $user ? $user['password_hash'] : self::DUMMY_HASH);

        if (!$user || !$valid) {
            self::recordFailure($identifier, $ip);

            return false;
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT, self::HASH_OPTIONS)) {
            Db::connection()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([self::hash($password), $user['id']]);
        }

        if (!empty($user['totp_enabled_at'])) {
            self::startPending($user);

            return 'verify';
        }

        if ($user['role'] === 'admin') {
            self::startPending($user);

            return 'setup';
        }

        self::completeLogin($user);

        return 'ok';
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, self::HASH_OPTIONS);
    }

    /** Prefixe : une adresse saisie ne peut pas viser le compteur d'un autre controle (« 2fa:1 »). */
    public static function loginIdentifier(string $email): string
    {
        return 'login:' . strtolower(trim($email));
    }

    /** Ouvre la session d'un compte (mot de passe, et code si besoin, valides). */
    public static function completeLogin(array $user): void
    {
        session_regenerate_id(true);
        unset($_SESSION[self::SESSION_PENDING]);
        $_SESSION[self::SESSION_USER_ID] = (int) $user['id'];
        $_SESSION[self::SESSION_LAST_SEEN] = time();
        $_SESSION[self::SESSION_PASSWORD_STAMP] = (string) ($user['password_changed_at'] ?? '');
        I18n::set($user['lang'] ?? null);
    }

    /** Compte dont le mot de passe vient d'etre valide, en attente du second facteur. */
    public static function pendingUser(): ?array
    {
        $pending = $_SESSION[self::SESSION_PENDING] ?? null;

        if (!is_array($pending) || time() - (int) $pending['at'] > self::PENDING_TTL) {
            unset($_SESSION[self::SESSION_PENDING]);

            return null;
        }

        $user = UserRepository::find((int) $pending['id']);

        if ($user === null || !$user['active'] || (string) ($user['password_changed_at'] ?? '') !== $pending['stamp']) {
            unset($_SESSION[self::SESSION_PENDING]);

            return null;
        }

        I18n::set($user['lang'] ?? null);

        return $user;
    }

    /**
     * Verifie le second facteur du compte en attente : code de
     * l'application ou code de secours (usage unique).
     */
    public static function verifySecondFactor(array $user, string $code): bool
    {
        $ip = self::clientIp();
        $identifier = '2fa:' . $user['id'];

        if (self::isLocked($identifier, $ip)) {
            return false;
        }

        $step = Totp::verify((string) $user['totp_secret'], $code, isset($user['totp_last_step']) ? (int) $user['totp_last_step'] : null);

        if ($step !== null) {
            Db::connection()->prepare('UPDATE users SET totp_last_step = ? WHERE id = ?')->execute([$step, $user['id']]);

            return true;
        }

        if (RecoveryCodes::consume((int) $user['id'], $code)) {
            return true;
        }

        self::recordFailure($identifier, $ip);

        return false;
    }

    public static function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }

        session_destroy();
    }

    /**
     * @return array{id:int,email:string,role:string,active:int,lang:?string,totp_enabled_at:?string}|null
     */
    public static function user(): ?array
    {
        $id = $_SESSION[self::SESSION_USER_ID] ?? null;

        if ($id === null) {
            return null;
        }

        // Inactivite prolongee : session expiree cote serveur.
        if (time() - (int) ($_SESSION[self::SESSION_LAST_SEEN] ?? 0) > (int) config('session.lifetime', 3600)) {
            self::logout();

            return null;
        }

        $stmt = Db::connection()->prepare(
            'SELECT id, email, role, active, lang, totp_enabled_at, password_changed_at FROM users WHERE id = ? AND active = 1'
        );
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        // Compte desactive, ou mot de passe change depuis la connexion
        // (toutes les autres sessions de ce compte sont alors fermees).
        if (!$user || (string) ($user['password_changed_at'] ?? '') !== (string) ($_SESSION[self::SESSION_PASSWORD_STAMP] ?? '')) {
            self::logout();

            return null;
        }

        // Lien FR/EN : memorise sur le compte.
        if (I18n::valid($_GET['lang'] ?? null) && $_GET['lang'] !== $user['lang']) {
            Db::connection()->prepare('UPDATE users SET lang = ? WHERE id = ?')->execute([$_GET['lang'], $user['id']]);
            $user['lang'] = $_GET['lang'];
        }

        I18n::set($user['lang'] ?? null);
        $_SESSION[self::SESSION_LAST_SEEN] = time();
        unset($user['password_changed_at']);

        return $user;
    }

    /** Apres un changement de son propre mot de passe : garde la session courante ouverte. */
    public static function refreshPasswordStamp(int $userId): void
    {
        $stmt = Db::connection()->prepare('SELECT password_changed_at FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $_SESSION[self::SESSION_PASSWORD_STAMP] = (string) ($stmt->fetchColumn() ?: '');
    }

    /** Regle commune a tous les mots de passe (bcrypt ignore au-dela de 72 octets). */
    public static function passwordError(string $password): ?string
    {
        if (mb_strlen($password) < 12) {
            return t('Le mot de passe doit contenir au moins 12 caractères.');
        }

        if (strlen($password) > 72) {
            return t('Le mot de passe ne doit pas dépasser 72 caractères.');
        }

        return null;
    }

    /**
     * Page reservee aux comptes connectes. Un administrateur sans double
     * authentification est d'abord envoye vers sa configuration.
     */
    public static function requireLogin(): array
    {
        $user = self::user();

        if ($user === null) {
            header('Location: /login.php');
            exit;
        }

        if ($user['role'] === 'admin' && empty($user['totp_enabled_at'])) {
            header('Location: /double-authentification.php');
            exit;
        }

        return $user;
    }

    public static function requireRole(string $role): array
    {
        $user = self::requireLogin();

        if ($user['role'] !== $role) {
            http_response_code(403);
            echo e(t('Accès refusé.'));
            exit;
        }

        return $user;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION[self::SESSION_CSRF])) {
            $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_CSRF];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(self::csrfToken()) . '">';
    }

    public static function verifyCsrf(mixed $token): bool
    {
        $known = $_SESSION[self::SESSION_CSRF] ?? '';

        // Session neuve : aucun jeton connu, donc aucun jeton valable (pas meme vide).
        return is_string($known) && $known !== '' && is_string($token) && hash_equals($known, $token);
    }

    /**
     * Limites de tentatives sur la fenetre de blocage, utilisees pour la
     * connexion, le code de double authentification et les demandes de
     * reinitialisation :
     *  - par identifiant (compte, toutes adresses IP confondues) ;
     *  - par adresse IP (tous identifiants confondus).
     */
    public static function isLocked(string $identifier, string $ip): bool
    {
        $maxAttempts = max(1, (int) config('auth.login_max_attempts', 5));
        $window = '-' . max(1, (int) config('auth.login_lockout_minutes', 15)) . ' minutes';
        $db = Db::connection();

        $perIdentifier = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND created_at > datetime('now', ?)");
        $perIdentifier->execute([$identifier, $window]);

        if ((int) $perIdentifier->fetchColumn() >= $maxAttempts) {
            return true;
        }

        $perIp = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > datetime('now', ?)");
        $perIp->execute([$ip, $window]);

        return (int) $perIp->fetchColumn() >= $maxAttempts * 4;
    }

    /** Message affiche quand isLocked() est vrai. */
    public static function lockedMessage(): string
    {
        return t('Trop de tentatives. Réessayez dans {n} minutes.', ['n' => max(1, (int) config('auth.login_lockout_minutes', 15))]);
    }

    public static function recordFailure(string $identifier, string $ip): void
    {
        $db = Db::connection();
        $db->prepare('INSERT INTO login_attempts (identifier, ip) VALUES (?, ?)')->execute([mb_substr($identifier, 0, 190), $ip]);
        // Purge au fil de l'eau : la table ne grossit pas indefiniment.
        $db->exec("DELETE FROM login_attempts WHERE created_at < datetime('now', '-1 day')");
    }

    public static function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }

    /** Session "en attente" : mot de passe valide, second facteur a fournir ou a configurer. */
    public static function startPending(array $user): void
    {
        session_regenerate_id(true);
        unset($_SESSION[self::SESSION_USER_ID]);
        $_SESSION[self::SESSION_PENDING] = [
            'id' => (int) $user['id'],
            'at' => time(),
            'stamp' => (string) ($user['password_changed_at'] ?? ''),
        ];
        I18n::set($user['lang'] ?? null);
    }
}
