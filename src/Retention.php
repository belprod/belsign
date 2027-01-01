<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Duree de conservation des documents signes.
 *
 *  - fin de l'autorisation : retrait du consentement, sinon nouvelle date
 *    fixee par l'administrateur, sinon date du document + duree du modele ;
 *  - echeance : fin de l'autorisation + duree de conservation et, pour un
 *    mineur, au moins ses 18 ans + la meme duree. Sans date de naissance, on
 *    retient le cas le plus long (ne le jour de la signature).
 *
 * La duree de conservation (5 ans conseilles : delai habituel de preuve en
 * France) a une valeur par defaut, choisie a l'installation, et peut etre
 * propre a un modele. Elle est figee dans le document a sa creation, comme le
 * texte que la personne a lu. Les documents anterieurs a la version 1.3.0,
 * qui n'annoncaient pas de duree, suivent le reglage en cours.
 *
 * L'echeance est toujours calculee, jamais enregistree. Belsign signale et
 * l'administrateur decide, sauf s'il active la suppression automatique
 * (AutoDelete).
 */
final class Retention
{
    public const DEFAULT_YEARS = 5;
    public const MAX_YEARS = 50;
    /** Duree d'autorisation maximale acceptee (annees). */
    public const MAX_DURATION = 99;
    private const ADULT_AGE = 18;
    /** Un document jamais valide n'a pas de raison d'etre garde au-dela (jours). */
    public const PENDING_DAYS = 30;
    /** Apres ce delai, un document signe n'est plus accessible qu'aux administrateurs (jours). */
    public const USER_ACCESS_DAYS = 30;

    /** Duree de conservation par defaut, en annees apres la fin de l'autorisation. */
    public static function defaultYears(): int
    {
        return self::validYears(Settings::get('retention_years')) ?? self::DEFAULT_YEARS;
    }

    /** Duree appliquee aux documents d'un modele. */
    public static function yearsFor(array $model): int
    {
        return self::validYears($model['retention_years'] ?? null) ?? self::defaultYears();
    }

    /** Nombre d'annees saisi, entre 1 et $max, ou null. */
    public static function validYears(mixed $value, int $max = self::MAX_YEARS): ?int
    {
        return is_scalar($value) && ctype_digit((string) $value) && (int) $value >= 1 && (int) $value <= $max ? (int) $value : null;
    }

    /** Date de fin de l'autorisation (alias d : documents, m : models). */
    public static function endSql(): string
    {
        return "COALESCE(d.withdrawn_at, d.authorized_until, date(d.date_autorisation, '+' || COALESCE(d.duration_years, m.duration_years) || ' years'))";
    }

    /** Date d'echeance de conservation, ou NULL si la duree n'est pas connue. */
    public static function deadlineSql(): string
    {
        $end = self::endSql();
        $years = 'COALESCE(d.retention_years, m.retention_years, ' . self::defaultYears() . ')';

        return "CASE WHEN {$end} IS NULL THEN NULL ELSE max(date({$end}, '+' || {$years} || ' years'),"
            . " CASE WHEN d.mineur = 1 THEN date(COALESCE(NULLIF(d.date_naissance, ''), d.date_autorisation), '+' || (" . self::ADULT_AGE . " + {$years}) || ' years') ELSE '' END) END";
    }

    /** Conditions des listes de la page Conservation. */
    private static function where(string $list): string
    {
        $deadline = self::deadlineSql();

        return match ($list) {
            'expired' => "d.pdf_path IS NOT NULL AND d.hold_at IS NULL AND {$deadline} < date('now')",
            'soon' => "d.pdf_path IS NOT NULL AND d.hold_at IS NULL AND {$deadline} BETWEEN date('now') AND date('now', '+6 months')",
            'held' => 'd.hold_at IS NOT NULL',
            'pending' => "d.pdf_path IS NULL AND d.created_at < datetime('now', '-" . self::PENDING_DAYS . " days')",
            'unknown' => "d.pdf_path IS NOT NULL AND {$deadline} IS NULL",
        };
    }

    public static function count(string $list): int
    {
        return (int) Db::connection()->query(
            'SELECT COUNT(*) FROM documents d JOIN models m ON m.id = d.model_id WHERE ' . self::where($list)
        )->fetchColumn();
    }

    /** Documents d'une liste, groupes par client puis par echeance. */
    public static function documents(string $list, int $limit = 200): array
    {
        return Db::connection()->query(
            'SELECT d.id, d.nom, d.prenom, d.client, d.mineur, d.date_autorisation, d.hold_reason, d.withdrawn_at, d.pdf_path,
                    m.name AS model_name, ' . self::endSql() . ' AS authorization_end, ' . self::deadlineSql() . ' AS retention_until
             FROM documents d JOIN models m ON m.id = d.model_id
             WHERE ' . self::where($list) . '
             ORDER BY m.name, retention_until, d.date_autorisation LIMIT ' . $limit
        )->fetchAll();
    }

    /** Modeles utilises ou proposes dont la duree d'autorisation n'est pas renseignee. */
    public static function modelsWithoutDuration(): array
    {
        return Db::connection()->query(
            'SELECT m.id, m.name, (SELECT COUNT(*) FROM documents d WHERE d.model_id = m.id AND d.duration_years IS NULL) AS documents
             FROM models m WHERE m.duration_years IS NULL
               AND (m.deleted_at IS NULL OR EXISTS (SELECT 1 FROM documents d WHERE d.model_id = m.id AND d.duration_years IS NULL)) ORDER BY m.name'
        )->fetchAll();
    }

    /** L'echeance de conservation est passee. */
    public static function isOver(array $document): bool
    {
        return !empty($document['retention_until']) && $document['retention_until'] < date('Y-m-d');
    }

    /** Document encore utile comme preuve : signe, et echeance non atteinte ou inconnue. */
    public static function isNeeded(array $document): bool
    {
        return !empty($document['pdf_path']) && !self::isOver($document);
    }

    /** Client du document : partie du nom du modele avant " - ", sinon la saisie. */
    public static function clientName(array $document): string
    {
        $parts = explode(' - ', (string) $document['model_name'], 2);

        return trim(count($parts) === 2 ? $parts[0] : (string) $document['client']);
    }

    /**
     * Duree annoncee par le texte d'un modele ("Pour une duree de : 5 ans"),
     * pour la proposer a l'administrateur. Meme regle dans modele-form.php.
     */
    public static function detectYears(string $html): ?int
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_split('/Données personnelles|Personal data/iu', $text)[0] ?? '';

        if (preg_match('/(?:durée|period|term)[^.;]{0,40}?(\d{1,2})\s*\)?\s*(?:ans|années?|years?)\b/iu', $text, $m) !== 1) {
            return null;
        }

        return (int) $m[1] > 0 ? (int) $m[1] : null;
    }
}
