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
    public const SCHEMA_VERSION = 5;

    /** Lance la migration si la base n'est pas a jour. Cout : une lecture des reglages (deja en cache). */
    public static function runIfNeeded(): void
    {
        if ((int) Settings::get('schema_version', '0') >= self::SCHEMA_VERSION) {
            return;
        }

        self::run();
    }

    /**
     * Tout ou rien : interrompue (fichiers envoyes a moitie par FTP, coupure),
     * la migration reprend du debut au chargement suivant.
     *
     * @return list<string> Messages decrivant ce qui a ete modifie.
     */
    public static function run(): array
    {
        $db = Db::connection();

        // L'installeur a deja ouvert sa transaction.
        if ($db->inTransaction()) {
            return self::apply($db);
        }

        // Verrou pris tout de suite : deux pages ouvertes en meme temps
        // migrent l'une apres l'autre.
        $db->exec('BEGIN IMMEDIATE');

        try {
            $log = self::apply($db);
            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');

            throw $e;
        }

        return $log;
    }

    /** @return list<string> */
    private static function apply(PDO $db): array
    {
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
            ['documents', 'duration_years', 'INTEGER'],
            ['models', 'retention_years', 'INTEGER'],
            ['documents', 'retention_years', 'INTEGER'],
            ['documents', 'authorized_until', 'TEXT'],
            ['documents', 'withdrawn_at', 'TEXT'],
            ['documents', 'hold_at', 'TEXT'],
            ['documents', 'hold_reason', 'TEXT'],
            ['documents', 'source', 'TEXT'],
            ['documents', 'link_id', 'INTEGER'],
            ['documents', 'offline_id', 'TEXT'],
            ['documents', 'signed_at', 'TEXT'],
            ['documents', 'proof', 'TEXT'],
            ['documents', 'checked_at', 'TEXT'],
            ['documents', 'checked_by', 'INTEGER'],
            ['models', 'deleted_at', 'TEXT'],
        ];

        foreach ($columns as [$table, $column, $definition]) {
            if (self::ensureColumn($db, $table, $column, $definition)) {
                $log[] = "Colonne {$table}.{$column} ajoutee.";
            }
        }

        // Apres les colonnes : sur une base existante, schema.sql passe avant elles.
        $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_documents_offline ON documents(offline_id)');
        $db->exec('CREATE INDEX IF NOT EXISTS idx_documents_link ON documents(link_id)');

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

        // Duree d'autorisation : reprise du texte de chaque modele quand il
        // l'annonce clairement ; sinon l'administrateur la renseigne.
        if (self::ensureColumn($db, 'models', 'duration_years', 'INTEGER')) {
            foreach ($db->query('SELECT id, content FROM models')->fetchAll() as $model) {
                $years = Retention::detectYears((string) $model['content']);

                if ($years !== null) {
                    $db->prepare('UPDATE models SET duration_years = ? WHERE id = ?')->execute([$years, $model['id']]);
                    $db->prepare('UPDATE documents SET duration_years = ? WHERE model_id = ? AND duration_years IS NULL')->execute([$years, $model['id']]);
                }
            }

            $log[] = 'Colonne models.duration_years ajoutee.';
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
