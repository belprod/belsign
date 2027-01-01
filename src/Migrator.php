<?php

declare(strict_types=1);

namespace Belsign;

use PDO;

/**
 * Creation et mise a jour du schema de la base.
 *
 * Idempotent : peut etre rejoue sans risque. Appele par l'installeur, par
 * scripts/migrate.php, et automatiquement au premier chargement d'une
 * page apres une mise a jour des fichiers (voir runIfNeeded) : aucun
 * acces SSH n'est necessaire sur un hebergement mutualise.
 *
 * Toute modification du schema doit incrementer SCHEMA_VERSION.
 */
final class Migrator
{
    public const SCHEMA_VERSION = 3;

    /** Lance la migration si la base n'est pas a jour. Cout : une lecture des reglages (deja en cache). */
    public static function runIfNeeded(): void
    {
        if ((int) Settings::get('schema_version', '0') >= self::SCHEMA_VERSION) {
            return;
        }

        self::run();
    }

    /** @return list<string> Messages decrivant ce qui a ete modifie. */
    public static function run(): array
    {
        $db = Db::connection();
        $log = [];

        $db->exec((string) file_get_contents(__DIR__ . '/schema.sql'));

        // CREATE TABLE IF NOT EXISTS ne modifie pas une table existante :
        // les colonnes ajoutees apres coup sont appliquees ici.
        $columns = [
            ['models', 'mention', 'TEXT'],
            ['documents', 'domicile', 'TEXT'],
            ['documents', 'email', 'TEXT'],
            ['documents', 'telephone', 'TEXT'],
            ['documents', 'date_naissance', 'TEXT'],
            ['documents', 'lieu_naissance', 'TEXT'],
            ['documents', 'support_diffusion', 'TEXT'],
            ['documents', 'email_sent', 'INTEGER NOT NULL DEFAULT 0'],
            ['models', 'logo_width', 'INTEGER'],
            ['models', 'logo_align', "TEXT NOT NULL DEFAULT 'left'"],
            ['documents', 'user_email_sent', 'INTEGER'],
            ['models', 'email_copy_user', 'INTEGER NOT NULL DEFAULT 0'],
            ['documents', 'pdf_sha256', 'TEXT'],
            ['documents', 'validated_at', 'TEXT'],
            ['users', 'password_changed_at', 'TEXT'],
            ['users', 'lang', 'TEXT'],
            ['users', 'totp_secret', 'TEXT'],
            ['users', 'totp_enabled_at', 'TEXT'],
            ['users', 'totp_last_step', 'INTEGER'],
        ];

        foreach ($columns as [$table, $column, $definition]) {
            if (self::ensureColumn($db, $table, $column, $definition)) {
                $log[] = "Colonne {$table}.{$column} ajoutee.";
            }
        }

        // Options par modele. A leur creation, on reprend le comportement
        // d'avant : partie mineurs active si le texte en contient une,
        // copie au signataire si son email etait demande.
        if (self::ensureColumn($db, 'models', 'minor_enabled', 'INTEGER NOT NULL DEFAULT 1')) {
            $db->exec("UPDATE models SET minor_enabled = (content LIKE '%ql-condition-mineur%')");
            $log[] = 'Colonne models.minor_enabled ajoutee.';
        }

        if (self::ensureColumn($db, 'models', 'email_copy_signer', 'INTEGER NOT NULL DEFAULT 0')) {
            $db->exec("UPDATE models SET email_copy_signer = (content LIKE '%data-key=\"email\"%')");
            $log[] = 'Colonne models.email_copy_signer ajoutee.';
        }

        // Documents valides avant l'apparition de validated_at.
        $db->exec('UPDATE documents SET validated_at = created_at WHERE pdf_path IS NOT NULL AND validated_at IS NULL');

        // Nettoyage des tentatives de connexion de plus de 30 jours.
        $db->exec("DELETE FROM login_attempts WHERE created_at < datetime('now', '-30 days')");

        Settings::set('schema_version', (string) self::SCHEMA_VERSION);

        return $log;
    }

    private static function ensureColumn(PDO $db, string $table, string $column, string $definition): bool
    {
        $existing = array_column($db->query("PRAGMA table_info({$table})")->fetchAll(), 'name');

        if (in_array($column, $existing, true)) {
            return false;
        }

        $db->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");

        return true;
    }
}
