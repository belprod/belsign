<?php

declare(strict_types=1);

/**
 * Sauvegarde complete des donnees : base SQLite, PDF signes, signatures
 * et logos, dans une seule archive datee sous storage/backups/.
 *
 *   php scripts/backup.php
 *
 * La base est copiee par Backup::create (copie coherente meme si
 * l'application est en cours d'utilisation, contrairement a une simple
 * copie du fichier). Les N archives les plus recentes sont conservees
 * (BACKUP_KEEP, sinon le nombre choisi dans Reglages, 30 par defaut), les plus anciennes sont supprimees.
 *
 * Restauration : voir README, section "Restaurer une sauvegarde".
 */

// Verifie avant tout chargement (session, migration...).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script ne peut etre execute qu en ligne de commande.');
}

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\AutoDelete;
use Belsign\Backup;
use Belsign\RetentionReminder;
use Belsign\Settings;
use Belsign\SigningLinks;
use Belsign\Updater;

$backup = Backup::create(getenv('BACKUP_KEEP') ? max(1, (int) getenv('BACKUP_KEEP')) : null);

printf("Sauvegarde creee : %s (%d fichiers, %.1f Mo)\n", $backup['path'], $backup['files'], filesize($backup['path']) / 1048576);

// Autres taches quotidiennes : la sauvegarde, deja faite, n'en depend pas.
Settings::set('cron_last_run', (string) time());
SigningLinks::purge();
Updater::cleanup();
$deleted = AutoDelete::run();

if ($deleted > 0) {
    printf("Suppression automatique : %d document(s)\n", $deleted);
}

$reminders = RetentionReminder::sendIfDue();

if ($reminders > 0) {
    printf("Rappel de conservation envoye a %d administrateur(s)\n", $reminders);
}
