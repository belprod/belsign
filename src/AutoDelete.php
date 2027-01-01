<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Suppression automatique des documents dont la duree de conservation est
 * passee. Desactivee par defaut (Reglages). Lancee par la tache planifiee,
 * juste apres la sauvegarde : sans sauvegarde reussie, rien n'est supprime.
 *
 * Les documents geles, sans echeance connue ou jamais signes ne sont jamais
 * concernes. Si une copie par email est demandee, un document n'est supprime
 * qu'une fois sa copie partie.
 */
final class AutoDelete
{
    /** Documents traites par jour : le reste attend le lendemain. */
    private const MAX_PER_RUN = 200;
    private const MAX_FILES = 10;
    private const BATCH_BYTES = 10 * 1048576;
    /** Un PDF plus lourd ne passerait pas par email. */
    private const MAX_BYTES = 15 * 1048576;

    public static function enabled(): bool
    {
        return Settings::get('auto_delete') === '1';
    }

    /** Adresse qui recoit une copie avant la suppression, ou null. */
    public static function copyEmail(): ?string
    {
        $email = (string) Settings::get('auto_delete_email', '');

        return $email !== '' ? $email : null;
    }

    /** Ce qui a empeche la derniere suppression, pour la page Conservation. */
    public static function problem(): ?string
    {
        return self::enabled() ? match (Settings::get('auto_delete_problem')) {
            'mail' => t('Suppression automatique en attente : la copie par email n\'a pas pu être envoyée. Les documents concernés n\'ont pas été supprimés.'),
            'file' => t('Certains documents n\'ont pas été supprimés automatiquement : leur PDF est introuvable, trop lourd pour un email ou impossible à effacer. Vérifiez-les dans la liste ci-dessous.'),
            default => null,
        } : null;
    }

    /** @return int nombre de documents supprimes */
    public static function run(): int
    {
        if (!self::enabled()) {
            return 0;
        }

        // Tache planifiee : langue de l'installation.
        I18n::set((string) Settings::get('lang', 'fr'));
        $ids = array_column(Retention::documents('expired', self::MAX_PER_RUN), 'id');
        $email = self::copyEmail();
        $problem = null;
        $deleted = 0;

        foreach ($email !== null ? self::batches($ids, $problem) : array_chunk($ids, self::MAX_FILES) as $batch) {
            // Relu au dernier moment : gel, prolongation ou suppression entre-temps.
            $documents = array_values(array_filter(
                DocumentRepository::search(['ids' => $batch], self::MAX_FILES),
                static fn (array $d): bool => empty($d['hold_at']) && !empty($d['pdf_path']) && Retention::isOver($d)
            ));

            if ($documents === []) {
                continue;
            }

            if ($email !== null && !self::sendCopy($email, $documents)) {
                $problem = 'mail';
                break;
            }

            $done = [];

            foreach ($documents as $document) {
                try {
                    DocumentRepository::delete($document);
                    $done[] = ActivityLog::reference($document);
                } catch (\Throwable $e) {
                    error_log('Suppression automatique du document ' . $document['id'] . ' : ' . $e->getMessage());
                    $problem = 'file';
                }
            }

            if ($done !== []) {
                ActivityLog::add('auto_delete', implode(' ; ', $done), null);
                $deleted += count($done);
            }
        }

        Settings::set('auto_delete_problem', $problem);

        return $deleted;
    }

    /**
     * Documents repartis en emails de taille raisonnable.
     *
     * @return list<list<int>>
     */
    private static function batches(array $ids, ?string &$problem): array
    {
        $batches = [];
        $current = [];
        $bytes = 0;
        $files = DocumentArchive::files(DocumentRepository::search(['ids' => $ids], self::MAX_PER_RUN));

        foreach ($files as $file) {
            $size = (int) filesize($file['path']);

            if ($size > self::MAX_BYTES) {
                $problem = 'file';
                continue;
            }

            if ($current !== [] && (count($current) >= self::MAX_FILES || $bytes + $size > self::BATCH_BYTES)) {
                $batches[] = $current;
                $current = [];
                $bytes = 0;
            }

            $current[] = $file['id'];
            $bytes += $size;
        }

        if (count($files) < count($ids)) {
            $problem = 'file';
        }

        return $current !== [] ? [...$batches, $current] : $batches;
    }

    private static function sendCopy(string $email, array $documents): bool
    {
        $attachments = [];

        foreach (DocumentArchive::files($documents) as $name => $file) {
            $content = @file_get_contents($file['path']);

            if ($content === false || $content === '') {
                return false;
            }

            $attachments[$name] = $content;
        }

        if (count($attachments) !== count($documents)) {
            return false;
        }

        $references = array_map([ActivityLog::class, 'reference'], $documents);
        $sent = Mailer::send(
            $email,
            t('{app} : copie avant suppression', ['app' => Branding::name()]),
            t("Bonjour,\n\nLa durée de conservation de ces documents est passée. {app} les supprime juste après l'envoi de cet email :\n\n{liste}\n\nVous en trouverez une copie ci-jointe. Elle contient des données personnelles : ne la gardez que si vous en avez vraiment besoin.", [
                'app' => Branding::name(), 'liste' => '- ' . implode("\n- ", $references),
            ]),
            $attachments
        );

        if ($sent) {
            ActivityLog::add('send', $email . ' : ' . implode(' ; ', $references), null);
        }

        return $sent;
    }
}
