<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Journal des operations sensibles sur les documents (suppression, envoi a
 * un tiers, retrait de consentement, gel, prolongation). Il prouve ce qui a
 * ete fait sans conserver l'identite des personnes dont le document est
 * supprime : numero, modele et date seulement.
 */
final class ActivityLog
{
    /** @param int|null $userId null : operation automatique */
    public static function add(string $action, string $detail, ?int $userId): void
    {
        Db::connection()->prepare('INSERT INTO activity_log (action, detail, user_id) VALUES (?, ?, ?)')
            ->execute([$action, $detail, $userId]);
    }

    public static function latest(int $limit = 30): array
    {
        return Db::connection()->query(
            'SELECT a.action, a.detail, a.created_at, u.email AS user_email
             FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT ' . $limit
        )->fetchAll();
    }

    /** Date et heure locales d'une operation (enregistree en UTC). */
    public static function when(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('d/m/Y H:i');
    }

    /** Jour local (AAAA-MM-JJ) d'une date enregistree en UTC. */
    public static function day(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
    }

    public static function label(string $action): string
    {
        return match ($action) {
            'delete' => t('Suppression'),
            'auto_delete' => t('Suppression automatique'),
            'send' => t('Envoi par email'),
            'withdraw' => t('Retrait du consentement'),
            'unwithdraw' => t('Retrait annulé'),
            'hold' => t('Gel'),
            'unhold' => t('Fin du gel'),
            'extend' => t('Fin d\'autorisation modifiée'),
            default => $action,
        };
    }

    /** Designation d'un document sans nommer la personne. */
    public static function reference(array $document): string
    {
        return t('n° {id}, {modele}, {date}', [
            'id' => $document['id'],
            'modele' => $document['model_name'] ?? '',
            'date' => format_date($document['date_autorisation']),
        ]);
    }
}
