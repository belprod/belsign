<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Offline;

/*
 * Echanges de la page hors connexion, pour un utilisateur connecte :
 * GET, textes et cle a emporter ; POST, un document signe a enregistrer.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$answer = static function (int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
$user = Auth::user();

if ($user === null || ($user['role'] === 'admin' && empty($user['totp_enabled_at']))) {
    $answer(401, ['ok' => false]);
}

if (!extension_loaded('openssl')) {
    $answer(500, ['ok' => false, 'error' => t('Votre hébergement ne permet pas le mode hors connexion (extension openssl absente).')]);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $answer(200, ['ok' => true, 'key' => Offline::publicKey(), 'models' => Offline::packs()]);
    }

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $answer(403, ['ok' => false, 'error' => t('La page a expiré, veuillez réessayer.')]);
    }

    $record = [];

    foreach (['id', 'key', 'iv', 'data'] as $name) {
        $record[$name] = is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    }

    $error = Offline::receive($record, (int) $user['id']);
    $answer($error === null ? 200 : 422, $error === null ? ['ok' => true] : ['ok' => false, 'error' => $error]);
} catch (Throwable $e) {
    error_log('Hors connexion : ' . $e->getMessage());
    $answer(500, ['ok' => false, 'error' => t('Le serveur n\'a pas pu traiter la demande. Réessayez dans un instant.')]);
}
