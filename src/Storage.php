<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Fichiers ranges sous storage/. La base contient leur chemin complet :
 * il est recalcule a la lecture d'apres l'emplacement actuel de storage/,
 * pour que les documents restent accessibles si l'application change de
 * dossier ou d'hebergeur, ou apres la restauration d'une sauvegarde.
 */
final class Storage
{
    public static function root(): string
    {
        return rtrim((string) config('storage.path'), '/');
    }

    /** Texte clair pour une erreur technique d'ecriture (disque plein, droits). */
    public static function explain(\Throwable $e): string
    {
        if (!$e instanceof \PDOException) {
            return $e->getMessage();
        }

        $code = (int) ($e->errorInfo[1] ?? 0);

        if ($code === 0 && preg_match('/General error: (\d+)/', $e->getMessage(), $m) === 1) {
            $code = (int) $m[1];
        }

        // SQLite : 8 lecture seule, 10 erreur disque, 13 disque plein, 14 ouverture impossible.
        return in_array($code, [8, 10, 13, 14], true)
            ? self::fullMessage()
            : t('la base de données n\'a pas répondu. Réessayez dans un instant.');
    }

    public static function fullMessage(): string
    {
        return t('écriture impossible sur le serveur. L\'espace disque de votre hébergement est probablement plein : libérez de la place (anciennes sauvegardes dans storage/backups/, autres sites, emails), puis réessayez.');
    }

    /** Emplacement actuel d'un fichier enregistre (inchange si introuvable). */
    public static function resolve(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return $stored;
        }

        if (preg_match('#/((?:pdfs|uploads/logos|uploads/signatures/\d+)/[^/]+)$#', str_replace('\\', '/', $stored), $m) === 1) {
            $current = self::root() . '/' . $m[1];

            if (is_file($current)) {
                return $current;
            }
        }

        return $stored;
    }
}
