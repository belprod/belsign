<?php

declare(strict_types=1);

// Verifie avant tout chargement (session, migration...).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script ne peut etre execute qu en ligne de commande.');
}

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Db;

$email = $argv[1] ?? null;
$password = $argv[2] ?? null;

if (!$email || !$password) {
    fwrite(STDERR, "Usage: php scripts/create-admin.php email@example.com motdepasse\n");
    exit(1);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Email invalide.\n");
    exit(1);
}

if (($passwordError = \Belsign\Auth::passwordError($password)) !== null) {
    fwrite(STDERR, $passwordError . "\n");
    exit(1);
}

$email = strtolower(trim($email));

$db = Db::connection();

$stmt = $db->prepare('SELECT id FROM users WHERE lower(email) = ?');
$stmt->execute([$email]);

if ($stmt->fetch()) {
    fwrite(STDERR, "Un utilisateur avec cet email existe deja.\n");
    exit(1);
}

$stmt = $db->prepare(
    'INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)'
);
$stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT), 'admin']);

echo "Administrateur cree : {$email}\n";
