<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Rappel par email aux administrateurs quand des documents sont a supprimer.
 * Desactive par defaut (Reglages), une fois par mois au plus, sans aucun nom.
 * Envoye par la tache planifiee des sauvegardes (scripts/backup.php).
 */
final class RetentionReminder
{
    private const EVERY_DAYS = 28;

    public static function enabled(): bool
    {
        return Settings::get('retention_reminder') === '1';
    }

    /** La tache planifiee a tourne recemment (sinon le rappel ne partira pas). */
    public static function cronSeen(): bool
    {
        return (int) Settings::get('cron_last_run', '0') > time() - 3 * 86400;
    }

    /** @return int nombre d'emails partis */
    public static function sendIfDue(): int
    {
        if (!self::enabled() || (int) Settings::get('retention_reminder_at', '0') > time() - self::EVERY_DAYS * 86400) {
            return 0;
        }

        $expired = Retention::count('expired');
        $pending = Retention::count('pending');

        if ($expired + $pending === 0) {
            return 0;
        }

        $sent = 0;

        foreach (UserRepository::all() as $user) {
            if ($user['role'] !== 'admin' || !$user['active']) {
                continue;
            }

            $lang = I18n::valid($user['lang'] ?? null) ? $user['lang'] : (string) Settings::get('lang', 'fr');
            $sent += Mailer::send(
                (string) $user['email'],
                t('{app} : des documents sont à supprimer', ['app' => Branding::name()], $lang),
                t("Bonjour,\n\nDocuments dont la durée de conservation est passée : {n}\nDocuments commencés et jamais signés : {m}\n\nRien n'est supprimé sans votre accord. Vérifiez la liste, puis décidez :\n{lien}\n\nCe rappel est envoyé une fois par mois au plus. Il se désactive dans les réglages.", [
                    'n' => $expired, 'm' => $pending, 'lien' => Tokens::url('/admin/conservation.php'),
                ], $lang),
                layout: ['button' => t('Voir la liste', [], $lang), 'url' => Tokens::url('/admin/conservation.php'), 'lang' => $lang]
            ) ? 1 : 0;
        }

        // Echec complet : nouvel essai a la prochaine tache planifiee.
        if ($sent > 0) {
            Settings::set('retention_reminder_at', (string) time());
        }

        return $sent;
    }
}
