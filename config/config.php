<?php

declare(strict_types=1);

/**
 * Charge config/.env (format simple KEY=VALUE) et retourne la configuration
 * de l'application sous forme de tableau. Aucune dependance externe :
 * le format est volontairement minimal (pas de guillemets imbriques,
 * pas d'interpolation).
 */

function belsign_load_env(string $path): array
{
    $values = [];

    if (!is_file($path)) {
        return $values;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        // Une seule paire de guillemets autour de la valeur est retiree : un
        // mot de passe peut lui-meme commencer ou finir par un guillemet.
        if (preg_match('/^(["\'])(.*)\1$/', $value, $m) === 1) {
            $value = $m[2];
        }

        $values[$key] = $value;
    }

    return $values;
}

$env = belsign_load_env(__DIR__ . '/.env');

$storagePath = $env['STORAGE_PATH'] ?? '';
$storagePath = $storagePath !== ''
    ? $storagePath
    : __DIR__ . '/../storage';

return [
    'app' => [
        'name' => $env['APP_NAME'] ?? 'Belsign',
        'env' => $env['APP_ENV'] ?? 'production',
        'url' => $env['APP_URL'] ?? '',
        'timezone' => ($env['APP_TIMEZONE'] ?? '') !== '' ? $env['APP_TIMEZONE'] : 'Europe/Paris',
    ],
    'session' => [
        'lifetime' => (int) ($env['SESSION_LIFETIME'] ?? 3600),
    ],
    'storage' => [
        'path' => rtrim($storagePath, '/'),
    ],
    'auth' => [
        'login_max_attempts' => (int) ($env['LOGIN_MAX_ATTEMPTS'] ?? 5),
        'login_lockout_minutes' => (int) ($env['LOGIN_LOCKOUT_MINUTES'] ?? 5),
    ],
    'backup' => [
        // Mot de passe des sauvegardes chiffrees (vide : non chiffrees).
        'password' => $env['BACKUP_PASSWORD'] ?? '',
    ],
    'mail' => [
        // smtp (SMTP_HOST renseigne), mail (fonction mail() de PHP) ou
        // log (developpement : emails ecrits dans storage/logs/mail.log).
        'driver' => $env['MAIL_DRIVER'] ?? '',
        // SMTP_HOST vide = utilise mail() natif de PHP (souvent deja
        // fonctionnel sur un hebergement mutualise, sans configuration).
        'host' => $env['SMTP_HOST'] ?? '',
        'port' => (int) ($env['SMTP_PORT'] ?? 587),
        'username' => $env['SMTP_USERNAME'] ?? '',
        'password' => $env['SMTP_PASSWORD'] ?? '',
        'encryption' => $env['SMTP_ENCRYPTION'] ?? 'tls',
        'from_address' => $env['MAIL_FROM_ADDRESS'] ?? 'no-reply@belsign.local',
        'from_name' => $env['MAIL_FROM_NAME'] ?? ($env['APP_NAME'] ?? 'Belsign'),
    ],
];
