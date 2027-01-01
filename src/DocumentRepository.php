<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Enregistrement des documents issus du formulaire de saisie. pdf_path
 * reste null a la creation : le PDF est genere dans une phase ulterieure,
 * qui viendra completer cette meme ligne plutot que d'en creer une autre.
 */
final class DocumentRepository
{
    /** Au-dela, une validation sans PDF est consideree comme interrompue (secondes). */
    private const VALIDATION_TIMEOUT = 600;

    /**
     * @param array{model_id:int,client:string,nom:string,prenom:string,
     *   date_autorisation:string,lieu:?string,domicile:?string,email:?string,
     *   telephone:?string,date_naissance:?string,lieu_naissance:?string,
     *   support_diffusion:?string,mineur:bool,representant1_nom:?string,
     *   representant1_prenom:?string,representant2_nom:?string,
     *   representant2_prenom:?string,created_by:int} $data
     */
    public static function create(array $data): int
    {
        $stmt = Db::connection()->prepare(
            'INSERT INTO documents (
                model_id, client, nom, prenom, date_autorisation, lieu, domicile,
                email, telephone, date_naissance, lieu_naissance, support_diffusion, mineur,
                representant1_nom, representant1_prenom, representant2_nom, representant2_prenom,
                duration_years, retention_years, source, link_id, offline_id, signed_at, proof, pdf_path, created_by
            ) VALUES (
                :model_id, :client, :nom, :prenom, :date_autorisation, :lieu, :domicile,
                :email, :telephone, :date_naissance, :lieu_naissance, :support_diffusion, :mineur,
                :representant1_nom, :representant1_prenom, :representant2_nom, :representant2_prenom,
                :duration_years, :retention_years, :source, :link_id, :offline_id, :signed_at, :proof, NULL, :created_by
            )'
        );
        $stmt->execute([
            ':model_id' => $data['model_id'],
            ':client' => $data['client'],
            ':nom' => $data['nom'],
            ':prenom' => $data['prenom'],
            ':date_autorisation' => $data['date_autorisation'],
            ':lieu' => $data['lieu'],
            ':domicile' => $data['domicile'] ?? null,
            ':email' => $data['email'] ?? null,
            ':telephone' => $data['telephone'] ?? null,
            ':date_naissance' => $data['date_naissance'] ?? null,
            ':lieu_naissance' => $data['lieu_naissance'] ?? null,
            ':support_diffusion' => $data['support_diffusion'] ?? null,
            ':mineur' => $data['mineur'] ? 1 : 0,
            ':representant1_nom' => $data['representant1_nom'],
            ':representant1_prenom' => $data['representant1_prenom'],
            ':representant2_nom' => $data['representant2_nom'],
            ':representant2_prenom' => $data['representant2_prenom'],
            ':duration_years' => $data['duration_years'] ?? null,
            ':retention_years' => $data['retention_years'] ?? null,
            ':source' => $data['source'] ?? null,
            ':link_id' => $data['link_id'] ?? null,
            ':offline_id' => $data['offline_id'] ?? null,
            ':signed_at' => $data['signed_at'] ?? null,
            ':proof' => $data['proof'] ?? null,
            ':created_by' => $data['created_by'],
        ]);

        return (int) Db::connection()->lastInsertId();
    }

    public static function find(int $id): ?array
    {
        $stmt = Db::connection()->prepare('SELECT * FROM documents WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ? self::hydrate($row) : null;
    }

    /** Document enregistre hors connexion, d'apres son identifiant unique (jamais deux fois le meme). */
    public static function findOffline(string $offlineId): ?array
    {
        $stmt = Db::connection()->prepare('SELECT id FROM documents WHERE offline_id = ?');
        $stmt->execute([$offlineId]);
        $id = $stmt->fetchColumn();

        return $id !== false ? self::find((int) $id) : null;
    }

    private static function hydrate(array $row): array
    {
        $row['pdf_path'] = Storage::resolve($row['pdf_path']);

        return $row;
    }

    /** Modele fige pour ce document, ou null (jamais fige, ou deja valide). */
    public static function snapshot(int $id): ?array
    {
        $stmt = Db::connection()->prepare('SELECT data FROM document_snapshots WHERE document_id = ?');
        $stmt->execute([$id]);
        $data = json_decode((string) $stmt->fetchColumn(), true);

        return is_array($data) ? $data : null;
    }

    public static function saveSnapshot(int $id, array $data): void
    {
        Db::connection()->prepare('INSERT OR REPLACE INTO document_snapshots (document_id, data) VALUES (?, ?)')
            ->execute([$id, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }

    /** Documents commences par un utilisateur et pas encore valides. */
    public static function pendingFor(int $userId, int $limit = 10): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT d.id, d.nom, d.prenom, d.date_autorisation, m.name AS model_name
             FROM documents d JOIN models m ON m.id = d.model_id
             WHERE d.created_by = ? AND d.pdf_path IS NULL AND d.source IS NULL
             ORDER BY d.created_at DESC LIMIT ' . $limit
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * Efface definitivement un document : PDF, signatures et saisie. Les
     * sauvegardes deja faites le contiennent toujours.
     */
    public static function delete(array $document): void
    {
        if (!empty($document['hold_at'])) {
            throw new \RuntimeException('Document gele : suppression refusee.');
        }

        $id = (int) $document['id'];
        $path = (string) ($document['pdf_path'] ?? '');

        // Fichier d'abord : si l'effacement echoue, le document reste
        // visible dans l'historique au lieu de laisser un PDF orphelin.
        if ($path !== '' && is_file($path) && !unlink($path)) {
            throw new \RuntimeException('Impossible d\'effacer le PDF.');
        }

        SignatureRepository::deleteForDocument($id);
        $db = Db::connection();
        $db->prepare('DELETE FROM document_snapshots WHERE document_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM documents WHERE id = ?')->execute([$id]);
    }

    public static function setPdf(int $id, string $path, string $sha256): void
    {
        $stmt = Db::connection()->prepare('UPDATE documents SET pdf_path = ?, pdf_sha256 = ? WHERE id = ?');
        $stmt->execute([$path, $sha256, $id]);
        // Le PDF fait foi : la copie figee du modele ne sert plus.
        Db::connection()->prepare('DELETE FROM document_snapshots WHERE document_id = ?')->execute([$id]);
    }

    /**
     * Reserve la validation d'un document (une seule fois, meme en cas de
     * double envoi simultane). Retourne false si deja valide ou en cours.
     * Une validation interrompue (coupure du serveur) peut etre reprise.
     */
    public static function claimValidation(int $id): bool
    {
        $stmt = Db::connection()->prepare(
            "UPDATE documents SET validated_at = datetime('now')
             WHERE id = ? AND pdf_path IS NULL AND (validated_at IS NULL OR validated_at < datetime('now', ?))"
        );
        $stmt->execute([$id, '-' . self::VALIDATION_TIMEOUT . ' seconds']);

        return $stmt->rowCount() === 1;
    }

    public static function releaseValidation(int $id): void
    {
        $stmt = Db::connection()->prepare('UPDATE documents SET validated_at = NULL WHERE id = ? AND pdf_path IS NULL');
        $stmt->execute([$id]);
    }

    /** Un document est fige des qu'il est valide (ou en cours de validation). */
    public static function isLocked(array $document): bool
    {
        return !empty($document['pdf_path'])
            || (!empty($document['validated_at'])
                && strtotime($document['validated_at'] . ' UTC') >= time() - self::VALIDATION_TIMEOUT);
    }

    public static function setEmailSent(int $id, bool $sent): void
    {
        $stmt = Db::connection()->prepare('UPDATE documents SET email_sent = ? WHERE id = ?');
        $stmt->execute([$sent ? 1 : 0, $id]);
    }

    /** Copie envoyee a l'utilisateur qui a fait remplir la fiche (null = pas demandee). */
    public static function setUserEmailSent(int $id, bool $sent): void
    {
        $stmt = Db::connection()->prepare('UPDATE documents SET user_email_sent = ? WHERE id = ?');
        $stmt->execute([$sent ? 1 : 0, $id]);
    }

    /**
     * @param array{client?:string,nom?:string,prenom?:string,date_autorisation?:string} $filters
     */
    public static function search(array $filters, int $limit = 100, int $offset = 0): array
    {
        [$where, $params] = self::conditions($filters);
        $stmt = Db::connection()->prepare(
            'SELECT d.*, m.name AS model_name, m.email_copy_signer, u.email AS created_by_email, '
            . Retention::endSql() . ' AS authorization_end, ' . Retention::deadlineSql() . ' AS retention_until
             FROM documents d
             JOIN models m ON m.id = d.model_id
             LEFT JOIN users u ON u.id = d.created_by' . $where
            . ' ORDER BY d.created_at DESC, d.id DESC LIMIT ' . $limit . ' OFFSET ' . max(0, $offset)
        );
        $stmt->execute($params);

        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    /** Un document avec ses dates de conservation (voir search). */
    public static function details(int $id): ?array
    {
        return self::search(['ids' => [$id]], 1)[0] ?? null;
    }

    /**
     * Suivi de l'autorisation : colonnes autorisees uniquement.
     *
     * @param array<string,string|int|null> $values
     */
    public static function track(int $id, array $values): void
    {
        $values = array_intersect_key($values, array_flip(['authorized_until', 'withdrawn_at', 'hold_at', 'hold_reason', 'signed_at', 'checked_at', 'checked_by']));

        foreach ($values as $column => $value) {
            Db::connection()->prepare("UPDATE documents SET {$column} = ? WHERE id = ?")->execute([$value, $id]);
        }
    }

    public static function count(array $filters): int
    {
        [$where, $params] = self::conditions($filters);
        $stmt = Db::connection()->prepare('SELECT COUNT(*) FROM documents d JOIN models m ON m.id = d.model_id' . $where);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Filtres de l'historique lus dans l'adresse. Un seul endroit : une action
     * sur « tous les documents trouves » doit porter sur la meme liste.
     *
     * @return array<string,string> filtres renseignes uniquement
     */
    public static function filters(array $query): array
    {
        $filters = [];

        foreach (['client', 'nom', 'prenom', 'date_autorisation', 'a_verifier'] as $key) {
            $value = $query[$key] ?? '';
            $filters[$key] = is_string($value) ? trim($value) : '';
        }

        return array_filter($filters, static fn (string $v): bool => $v !== '');
    }

    /** @return array{0:string,1:array<string,string>} clause WHERE et parametres */
    private static function conditions(array $filters): array
    {
        $conditions = [];
        $params = [];

        // Selection precise (actions groupees) : identifiants entiers.
        if (isset($filters['ids'])) {
            $ids = array_map('intval', (array) $filters['ids']);
            $conditions[] = 'd.id IN (' . ($ids !== [] ? implode(',', $ids) : '0') . ')';
        }

        // Le client est souvent ecrit en dur dans le texte : il est aussi
        // cherche dans le nom du modele (« Client - Titre »).
        if (!empty($filters['client'])) {
            $conditions[] = '(instr(belsign_fold(d.client), :client) > 0 OR instr(belsign_fold(m.name), :client) > 0)';
            $params[':client'] = Db::fold($filters['client']);
        }

        foreach (['nom', 'prenom'] as $field) {
            if (!empty($filters[$field])) {
                // Sans tenir compte des accents ni des majuscules.
                $conditions[] = "instr(belsign_fold(d.{$field}), :{$field}) > 0";
                $params[":{$field}"] = Db::fold($filters[$field]);
            }
        }

        if (!empty($filters['date_autorisation'])) {
            $conditions[] = 'd.date_autorisation = :date_autorisation';
            $params[':date_autorisation'] = $filters['date_autorisation'];
        }

        // QR code de tournage : identite pas encore controlee par l'equipe.
        if (!empty($filters['a_verifier'])) {
            $conditions[] = "d.source = 'shoot' AND d.pdf_path IS NOT NULL AND d.checked_at IS NULL";
        }

        return [$conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
    }
}
