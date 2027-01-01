<?php

declare(strict_types=1);

/**
 * Cree ou met a jour la base (idempotent). Facultatif : l'application
 * le fait d'elle-meme au premier chargement apres une mise a jour.
 *
 *   php scripts/migrate.php
 */

// Verifie avant tout chargement (session, migration...).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script ne peut etre execute qu en ligne de commande.');
}

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Migrator;

foreach (Migrator::run() as $line) {
    echo $line . "\n";
}

echo "Schema applique avec succes.\n";
