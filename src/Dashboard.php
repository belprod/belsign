<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Chiffres du tableau de bord administrateur (admin/index.php).
 *
 * Un document est "signe" des que son PDF est genere (pdf_path renseigne),
 * "a finaliser" sinon. Les periodes se basent sur date_autorisation, la
 * date affichee sur le document.
 */
final class Dashboard
{
    private const MONTHS = [
        'fr' => ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'],
        'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    ];

    /**
     * @return array{signed_month:int,signed_total:int,pending:int,models_active:int,models_total:int,email_failed:int}
     */
    public static function totals(): array
    {
        $db = Db::connection();
        $month = date('Y-m');

        $docs = $db->query(
            "SELECT
                SUM(pdf_path IS NOT NULL) AS signed_total,
                SUM(pdf_path IS NOT NULL AND substr(date_autorisation, 1, 7) = " . $db->quote($month) . ") AS signed_month,
                SUM(pdf_path IS NULL) AS pending,
                SUM(pdf_path IS NOT NULL AND (
                    (m.email_copy_signer = 1 AND email IS NOT NULL AND email <> '' AND email_sent = 0)
                    OR user_email_sent = 0
                )) AS email_failed
             FROM documents d JOIN models m ON m.id = d.model_id"
        )->fetch();

        $models = $db->query('SELECT COUNT(*) AS total, SUM(active = 1) AS active FROM models WHERE deleted_at IS NULL')->fetch();

        return [
            'signed_month' => (int) $docs['signed_month'],
            'signed_total' => (int) $docs['signed_total'],
            'pending' => (int) $docs['pending'],
            'models_active' => (int) $models['active'],
            'models_total' => (int) $models['total'],
            'email_failed' => (int) $docs['email_failed'],
        ];
    }

    /**
     * Documents signes par mois, sur les $count derniers mois (mois en cours
     * compris), du plus ancien au plus recent. Les mois vides valent 0.
     *
     * @return list<array{key:string,label:string,count:int}>
     */
    public static function signedPerMonth(int $count = 6): array
    {
        $months = [];
        $first = new \DateTimeImmutable('first day of this month');

        for ($i = $count - 1; $i >= 0; $i--) {
            $d = $first->modify("-{$i} months");
            $months[$d->format('Y-m')] = [
                'key' => $d->format('Y-m'),
                'label' => self::MONTHS[I18n::lang()][(int) $d->format('n') - 1] . ($d->format('Y') !== date('Y') ? ' ' . $d->format('y') : ''),
                'count' => 0,
            ];
        }

        $stmt = Db::connection()->prepare(
            'SELECT substr(date_autorisation, 1, 7) AS ym, COUNT(*) AS n
             FROM documents
             WHERE pdf_path IS NOT NULL AND substr(date_autorisation, 1, 7) >= :from
             GROUP BY ym'
        );
        $stmt->execute([':from' => array_key_first($months)]);

        foreach ($stmt->fetchAll() as $row) {
            if (isset($months[$row['ym']])) {
                $months[$row['ym']]['count'] = (int) $row['n'];
            }
        }

        return array_values($months);
    }

    /**
     * Documents signes par client sur les 12 derniers mois. Le client est
     * tire du nom du modele ("Client - Titre"), plus fiable que la saisie
     * libre du champ client, utilisee seulement en repli.
     *
     * @return list<array{client:string,count:int}>
     */
    public static function signedPerClient(int $limit = 6): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT m.name, d.client, COUNT(*) AS n
             FROM documents d JOIN models m ON m.id = d.model_id
             WHERE d.pdf_path IS NOT NULL AND d.date_autorisation >= :from
             GROUP BY m.id, d.client'
        );
        $stmt->execute([':from' => date('Y-m-d', strtotime('-12 months'))]);

        $clients = [];

        foreach ($stmt->fetchAll() as $row) {
            // Modele sans prefixe client (ancien nommage) : on retombe sur
            // le client saisi dans le document.
            $parts = explode(' - ', (string) $row['name'], 2);
            $client = trim(count($parts) === 2 ? $parts[0] : (string) $row['client']);
            $clients[$client] = ($clients[$client] ?? 0) + (int) $row['n'];
        }

        arsort($clients);
        $rows = [];

        foreach (array_slice($clients, 0, $limit, true) as $client => $n) {
            $rows[] = ['client' => (string) $client, 'count' => $n];
        }

        return $rows;
    }

    /** Documents commences mais jamais valides (pas de PDF). */
    public static function pending(int $limit = 5): array
    {
        return Db::connection()->query(
            'SELECT d.id, d.nom, d.prenom, d.date_autorisation, m.name AS model_name
             FROM documents d JOIN models m ON m.id = d.model_id
             WHERE d.pdf_path IS NULL
             ORDER BY d.created_at DESC LIMIT ' . $limit
        )->fetchAll();
    }

    /** Derniers documents signes. */
    public static function recent(int $limit = 6): array
    {
        return Db::connection()->query(
            'SELECT d.id, d.nom, d.prenom, d.date_autorisation, d.mineur, m.name AS model_name
             FROM documents d JOIN models m ON m.id = d.model_id
             WHERE d.pdf_path IS NOT NULL
             ORDER BY d.created_at DESC LIMIT ' . $limit
        )->fetchAll();
    }
}
