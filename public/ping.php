<?php

declare(strict_types=1);

/**
 * Session encore ouverte ? Appele par assets/js/session.js : prolonge la
 * session pendant une saisie longue, et fournit le jeton a jour avant un
 * envoi (apres une reconnexion dans un autre onglet).
 */

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\SigningLinks;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = Auth::user();

// Signature sans compte en cours dans ce navigateur : prolongee aussi.
foreach (array_keys((array) ($_SESSION['signing'] ?? [])) as $linkId) {
    SigningLinks::session((int) $linkId);
}

if ($user === null || ($user['role'] === 'admin' && empty($user['totp_enabled_at']))) {
    http_response_code(401);
    echo '{"ok":false}';
    exit;
}

echo json_encode(['ok' => true, 'csrf' => Auth::csrfToken()]);
