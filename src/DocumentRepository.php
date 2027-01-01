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
                pdf_path, created_by
            ) VALUES (
                :model_id, :client, :nom, :prenom, :date_autorisation, :lieu, :domicile,
                :email, :telephone, :date_naissance, :lieu_naissance, :support_diffusion, :mineur,
                :representant1_nom, :representant1_prenom, :representant2_nom, :representant2_prenom,
                NULL, :created_by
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
            ':created_by' => $data['created_by'],
        ]);

        return (int) Db::connection()->lastInsertId();
    }

    public static function find(int $id): ?array
    {
        $stmt = Db::connection()->prepare('SELECT * FROM documents WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function setPdf(int $id, string $path, string $sha256): void
    {
        $stmt = Db::connection()->prepare('UPDATE documents SET pdf_path = ?, pdf_sha256 = ? WHERE id = ?');
        $stmt->execute([$path, $sha256, $id]);
    }

    /**
     * Reserve la validation d'un document (une seule fois, meme en cas de
     * double envoi simultane). Retourne false si deja valide ou en cours.
     */
    public static function claimValidation(int $id): bool
    {
        $stmt = Db::connection()->prepare(
            "UPDATE documents SET validated_at = datetime('now')
             WHERE id = ? AND validated_at IS NULL AND pdf_path IS NULL"
        );
        $stmt->execute([$id]);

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
        return !empty($document['pdf_path']) || !empty($document['validated_at']);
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
    public static function search(array $filters, int $limit = 100): array
    {
        $conditions = [];
        $params = [];

        foreach (['client', 'nom', 'prenom'] as $field) {
            if (!empty($filters[$field])) {
                $conditions[] = "d.{$field} LIKE :{$field}";
                $params[":{$field}"] = '%' . $filters[$field] . '%';
            }
        }

        if (!empty($filters['date_autorisation'])) {
            $conditions[] = 'd.date_autorisation = :date_autorisation';
            $params[':date_autorisation'] = $filters['date_autorisation'];
        }

        $sql = 'SELECT d.*, m.name AS model_name, m.email_copy_signer, u.email AS created_by_email
                FROM documents d
                JOIN models m ON m.id = d.model_id
                LEFT JOIN users u ON u.id = d.created_by';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY d.created_at DESC LIMIT ' . $limit;

        $stmt = Db::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }
}
