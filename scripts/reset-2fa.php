<?php

declare(strict_types=1);

/**
 * Depannage : desactive la double authentification d'un compte (par
 * exemple le seul administrateur a perdu son telephone et ses codes de
 * secours). Il devra la reconfigurer a sa prochaine connexion.
 *
 *   php scripts/reset-2fa.php admin@exemple.fr
 */

// Verifie avant tout chargement (session, migration...).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script ne peut etre execute qu en ligne de commande.');
}

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\UserRepository;

$email = $argv[1] ?? '';
$user = $email !== '' ? UserRepository::findByEmail($email) : null;

if ($user === null) {
    fwrite(STDERR, "Usage : php scripts/reset-2fa.php email@exemple.fr (compte introuvable)\n");
    exit(1);
}

UserRepository::resetTotp((int) $user['id']);
echo "Double authentification desactivee pour {$user['email']} : a reconfigurer a la prochaine connexion.\n";
