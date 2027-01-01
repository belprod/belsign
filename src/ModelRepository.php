<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Acces aux modeles d'autorisation. content est du HTML brut (produit
 * par l'editeur riche, voir ContentRenderer) ; fields_definition est du
 * JSON decode ici pour que le reste de l'application manipule un
 * tableau PHP.
 */
final class ModelRepository
{
    public static function active(): array
    {
        $stmt = Db::connection()->query(
            'SELECT * FROM models WHERE active = 1 AND deleted_at IS NULL ORDER BY name'
        );

        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    public static function all(): array
    {
        $stmt = Db::connection()->query('SELECT * FROM models WHERE deleted_at IS NULL ORDER BY name');

        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    public static function find(int $id): ?array
    {
        $stmt = Db::connection()->prepare('SELECT * FROM models WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ? self::hydrate($row) : null;
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = Db::connection()->prepare(
            'SELECT * FROM models WHERE slug = ? AND active = 1 AND deleted_at IS NULL'
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();

        return $row ? self::hydrate($row) : null;
    }

    public static function slugExists(string $slug): bool
    {
        $stmt = Db::connection()->prepare('SELECT 1 FROM models WHERE slug = ?');
        $stmt->execute([$slug]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * @param array{name:string,slug:string,description:?string,content:string,
     *   fields_definition:array,logo_path:?string,active?:int} $data
     */
    public static function create(array $data): int
    {
        $stmt = Db::connection()->prepare(
            'INSERT INTO models (name, slug, description, mention, content, fields_definition, logo_path, logo_width, logo_align,
                minor_enabled, email_copy_signer, email_copy_user, duration_years, retention_years, active)
             VALUES (:name, :slug, :description, :mention, :content, :fields_definition, :logo_path, :logo_width, :logo_align,
                :minor_enabled, :email_copy_signer, :email_copy_user, :duration_years, :retention_years, :active)'
        );
        $stmt->execute([
            ':name' => $data['name'],
            ':slug' => $data['slug'],
            ':description' => $data['description'] ?? null,
            ':mention' => $data['mention'] ?? null,
            ':content' => $data['content'],
            ':fields_definition' => json_encode($data['fields_definition'], JSON_UNESCAPED_UNICODE),
            ':logo_path' => $data['logo_path'] ?? null,
            ':logo_width' => $data['logo_width'] ?? null,
            ':logo_align' => $data['logo_align'] ?? 'left',
            ':minor_enabled' => (int) ($data['minor_enabled'] ?? 1),
            ':email_copy_signer' => (int) ($data['email_copy_signer'] ?? 0),
            ':email_copy_user' => (int) ($data['email_copy_user'] ?? 0),
            ':duration_years' => $data['duration_years'] ?? null,
            ':retention_years' => $data['retention_years'] ?? null,
            ':active' => $data['active'] ?? 1,
        ]);

        return (int) Db::connection()->lastInsertId();
    }

    /**
     * @param array{name:string,description:?string,content:string,
     *   fields_definition:array,logo_path:?string,active:int} $data
     */
    public static function update(int $id, array $data): void
    {
        $stmt = Db::connection()->prepare(
            "UPDATE models SET
                name = :name,
                description = :description,
                mention = :mention,
                content = :content,
                fields_definition = :fields_definition,
                logo_path = :logo_path,
                logo_width = :logo_width,
                logo_align = :logo_align,
                minor_enabled = :minor_enabled,
                email_copy_signer = :email_copy_signer,
                email_copy_user = :email_copy_user,
                duration_years = :duration_years,
                retention_years = :retention_years,
                active = :active,
                updated_at = datetime('now')
             WHERE id = :id"
        );
        $stmt->execute([
            ':id' => $id,
            ':name' => $data['name'],
            ':description' => $data['description'] ?? null,
            ':mention' => $data['mention'] ?? null,
            ':content' => $data['content'],
            ':fields_definition' => json_encode($data['fields_definition'], JSON_UNESCAPED_UNICODE),
            ':logo_path' => $data['logo_path'] ?? null,
            ':logo_width' => $data['logo_width'] ?? null,
            ':logo_align' => $data['logo_align'] ?? 'left',
            ':minor_enabled' => (int) ($data['minor_enabled'] ?? 1),
            ':email_copy_signer' => (int) ($data['email_copy_signer'] ?? 0),
            ':email_copy_user' => (int) ($data['email_copy_user'] ?? 0),
            ':duration_years' => $data['duration_years'] ?? null,
            ':retention_years' => $data['retention_years'] ?? null,
            ':active' => $data['active'],
        ]);

        // Documents signes avant que la duree soit renseignee : ils la
        // prennent une fois, puis ne suivent plus les changements du modele.
        if (!empty($data['duration_years'])) {
            Db::connection()->prepare('UPDATE documents SET duration_years = ? WHERE model_id = ? AND duration_years IS NULL')
                ->execute([$data['duration_years'], $id]);
        }
    }

    /** Documents (signes ou commences) et liens encore ouverts d'un modele. */
    public static function usage(int $id): array
    {
        $stmt = Db::connection()->prepare(
            "SELECT (SELECT COUNT(*) FROM documents WHERE model_id = :id) AS documents,
                    (SELECT COUNT(*) FROM signing_links WHERE model_id = :id AND used_at IS NULL AND revoked_at IS NULL AND expires_at > datetime('now')) AS links"
        );
        $stmt->execute([':id' => $id]);

        return array_map('intval', $stmt->fetch());
    }

    /**
     * Supprime un modele. Les liens encore ouverts sont annules. Le modele n'est
     * efface de la base que s'il n'a jamais servi : sinon il disparait de
     * l'application, mais reste lisible pour ses documents signes et pour ceux
     * qui attendent encore sur un appareil hors connexion.
     */
    public static function delete(int $id): void
    {
        $model = self::find($id);

        if ($model === null) {
            return;
        }

        $db = Db::connection();
        $db->exec('BEGIN IMMEDIATE');

        try {
            $db->prepare("UPDATE signing_links SET revoked_at = datetime('now') WHERE model_id = ? AND used_at IS NULL AND revoked_at IS NULL")->execute([$id]);
            $stmt = $db->prepare(
                'SELECT EXISTS (SELECT 1 FROM documents WHERE model_id = :id) OR EXISTS (SELECT 1 FROM signing_links WHERE model_id = :id)
                     OR EXISTS (SELECT 1 FROM offline_packs WHERE model_id = :id)'
            );
            $stmt->execute([':id' => $id]);
            $used = (bool) $stmt->fetchColumn();
            $db->prepare($used ? "UPDATE models SET deleted_at = datetime('now') WHERE id = ?" : 'DELETE FROM models WHERE id = ?')->execute([$id]);
            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');

            throw $e;
        }

        if (!$used && !empty($model['logo_path']) && is_file($model['logo_path'])) {
            @unlink($model['logo_path']);
        }
    }

    private static function hydrate(array $row): array
    {
        $row['logo_path'] = Storage::resolve($row['logo_path'] ?? null);
        $row['fields_definition'] = json_decode((string) $row['fields_definition'], true) ?? [];

        return $row;
    }
}
