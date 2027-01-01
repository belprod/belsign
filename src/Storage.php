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
