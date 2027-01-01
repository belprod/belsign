<?php

declare(strict_types=1);

namespace Belsign;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Construit le HTML d'un document rempli (via ContentRenderer), la
 * liste des signatures qu'il attend, et le PDF final. Point d'entree
 * unique utilise a la fois par l'apercu ecran et la generation PDF,
 * pour garantir que les deux rendus restent identiques.
 */
final class DocumentPresenter
{
    /** @param bool $signed faux : zones de signature vides (avant de signer) */
    public static function render(array $document, array $model, bool $signed = true): string
    {
        $context = self::context($document);

        if (!$signed) {
            $context['signatures'] = [];
        }

        return self::logoHtml($model) . ContentRenderer::render($model['content'], $context);
    }

    /**
     * Modele tel que la personne l'a lu : fige au premier appel, il ne change
     * plus jusqu'au PDF, meme si l'administrateur modifie le modele entre
     * la lecture, la signature et la validation.
     */
    public static function frozenModel(array $document, array $model): array
    {
        $snapshot = DocumentRepository::snapshot((int) $document['id']);

        if ($snapshot === null) {
            $snapshot = self::snapshotOf($model);
            DocumentRepository::saveSnapshot((int) $document['id'], $snapshot);
        }

        return array_merge($model, $snapshot);
    }

    /** Tout ce dont depend le document, hors saisie. */
    public static function snapshotOf(array $model): array
    {
        return [
            'name' => $model['name'],
            'content' => $model['content'],
            'logo_data' => self::logoDataUri($model),
            'logo_width' => $model['logo_width'] ?? null,
            'logo_align' => $model['logo_align'] ?? 'left',
            'minor_enabled' => (int) ($model['minor_enabled'] ?? 1),
            'ask_email' => (int) ($model['email_copy_signer'] ?? 0),
        ];
    }

    private static function logoDataUri(array $model): string
    {
        if (array_key_exists('logo_data', $model)) {
            return (string) $model['logo_data'];
        }

        $path = $model['logo_path'] ?? null;

        if (empty($path) || !is_file($path)) {
            return '';
        }

        $mime = mime_content_type($path);

        if (!is_string($mime) || !str_starts_with($mime, 'image/')) {
            return '';
        }

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    public static function logoHtml(array $model): string
    {
        $data = self::logoDataUri($model);

        if ($data === '') {
            return '';
        }

        $width = (int) ($model['logo_width'] ?? 160);
        $align = in_array($model['logo_align'] ?? 'left', ['left', 'center', 'right'], true)
            ? $model['logo_align']
            : 'left';

        return '<div class="doc-logo" style="text-align:' . $align . ';">'
            . '<img src="' . e($data) . '" alt="Logo" style="width:' . $width . 'px;">'
            . '</div>';
    }

    /**
     * Signatures attendues pour ce document : derivees des zones de
     * signature presentes dans le contenu du modele (dans l'ordre du
     * document), en respectant leur condition eventuelle. Aucune cle
     * technique n'est saisie par l'administrateur : elle est generee
     * automatiquement a l'insertion et reste invisible dans l'editeur.
     *
     * @return array<string,string> cle technique => libelle affiche
     */
    public static function signatureLabels(array $document, array $model): array
    {
        $flags = self::context($document)['flags'];
        $labels = [];

        foreach (ContentRenderer::signatureSlots($model['content']) as $slot) {
            if ($slot['conditional'] && empty($flags['mineur'])) {
                continue;
            }

            // Second representant non renseigne : pas de signature a demander.
            if (array_key_exists($slot['key'], $flags) && !$flags[$slot['key']]) {
                continue;
            }

            $labels[$slot['key']] = $slot['display'];
        }

        return $labels;
    }

    public static function generatePdf(array $document, array $model): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isPhpEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(self::wrapForPdf($model['name'], self::render($document, $model) . self::proofHtml($document)));
        $dompdf->setPaper('a4');
        $dompdf->render();

        return $dompdf->output();
    }

    /** Circonstances d'une signature faite a distance ou hors connexion (bas du PDF). */
    public static function proof(array $document): string
    {
        $at = !empty($document['signed_at']) ? ActivityLog::when((string) $document['signed_at']) : '';

        return match ($document['source'] ?? null) {
            'remote' => t('Signé à distance le {date}. Adresse {email} vérifiée par un code envoyé par email.', ['date' => $at, 'email' => (string) $document['proof']]),
            'shoot' => t('Signé sur l\'appareil de la personne, via le QR code du tournage, le {date}.', ['date' => $at]),
            'offline' => t('Signé hors connexion le {date}, puis transmis au serveur.', ['date' => $at]),
            default => '',
        };
    }

    private static function proofHtml(array $document): string
    {
        $proof = self::proof($document);

        return $proof !== '' ? '<p class="proof">' . e($proof) . '</p>' : '';
    }

    /**
     * Nom de fichier du PDF signe : AAAA-MM-JJ_Client_Nom_Prenom.pdf. La
     * date ISO en tete garantit qu'un tri alphabetique (A-Z) classe les
     * documents par date. "Client" = partie du nom du modele avant " - ".
     */
    public static function pdfFilename(array $document, array $model): string
    {
        $client = trim(explode(' - ', (string) $model['name'])[0]);
        $date = (string) $document['date_autorisation'];
        $parts = [
            // Date au format ISO verifiee : jamais de caractere de chemin.
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : '',
            self::filenamePart($client),
            self::filenamePart((string) $document['nom']),
            self::filenamePart((string) $document['prenom']),
        ];

        return implode('_', array_filter($parts, fn ($p) => $p !== '')) . '.pdf';
    }

    private static function filenamePart(string $value): string
    {
        $ascii = \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($value) ?? $value;
        $ascii = preg_replace('/[^A-Za-z0-9]+/', '-', $ascii) ?? '';

        return trim($ascii, '-');
    }

    /**
     * Genere le PDF definitif, l'enregistre sur disque et le rattache au
     * document (chemin + empreinte SHA-256). Appele une seule fois, a la
     * validation : un document valide n'est plus jamais regenere.
     * Retourne le contenu binaire.
     */
    public static function generateAndStorePdf(array $document, array $model): string
    {
        $pdfContent = self::generatePdf($document, $model);

        $dir = rtrim((string) config('storage.path'), '/') . '/pdfs';

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        // Meme nomenclature que le nom de telechargement (tri A-Z = tri par
        // date), suffixee de l'id pour rester unique sur disque. Le nom ne
        // contient que [A-Za-z0-9-_] ; on verifie malgre tout que le
        // fichier reste dans pdfs/.
        $name = substr(self::pdfFilename($document, $model), 0, -4) . '_' . (int) $document['id'] . '.pdf';

        if (preg_match('/^[A-Za-z0-9_-]+\.pdf$/', $name) !== 1) {
            $name = 'document_' . (int) $document['id'] . '.pdf';
        }

        $path = $dir . '/' . $name;

        if (realpath(dirname($path)) !== realpath($dir) || file_put_contents($path, $pdfContent, LOCK_EX) === false) {
            throw new \RuntimeException('Impossible d\'enregistrer le PDF.');
        }

        DocumentRepository::setPdf((int) $document['id'], $path, hash('sha256', $pdfContent));

        return $pdfContent;
    }

    /** Nom propose au telechargement (deja sur, voir pdfFilename). */
    public static function downloadName(array $document, array $model): string
    {
        return self::pdfFilename($document, $model);
    }

    private static function context(array $document): array
    {
        $mineur = (bool) $document['mineur'];

        return [
            'variables' => [
                'client' => (string) $document['client'],
                'nom' => (string) $document['nom'],
                'prenom' => (string) $document['prenom'],
                'date_autorisation' => format_date($document['date_autorisation']),
                'lieu' => (string) ($document['lieu'] ?? ''),
                'domicile' => (string) ($document['domicile'] ?? ''),
                'email' => (string) ($document['email'] ?? ''),
                'telephone' => (string) ($document['telephone'] ?? ''),
                'date_naissance' => format_date($document['date_naissance'] ?? ''),
                'lieu_naissance' => (string) ($document['lieu_naissance'] ?? ''),
                'support_diffusion' => (string) ($document['support_diffusion'] ?? ''),
                'representant1_nom' => (string) ($document['representant1_nom'] ?? ''),
                'representant1_prenom' => (string) ($document['representant1_prenom'] ?? ''),
                'representant2_nom' => (string) ($document['representant2_nom'] ?? ''),
                'representant2_prenom' => (string) ($document['representant2_prenom'] ?? ''),
            ],
            'signatures' => SignatureRepository::asDataUris((int) $document['id']),
            'flags' => [
                'mineur' => $mineur,
                'representant2' => $mineur && trim(($document['representant2_nom'] ?? '') . ($document['representant2_prenom'] ?? '')) !== '',
            ],
        ];
    }

    private static function wrapForPdf(string $title, string $content): string
    {
        $style = '
            body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111111; }
            h1 { font-size: 20px; margin: 0 0 12px; }
            h2 { font-size: 16px; margin: 0 0 10px; }
            h3 { font-size: 14px; margin: 0 0 8px; }
            p { line-height: 1.35; margin: 0 0 8px; }
            ul, ol { margin: 0 0 10px; padding: 0 0 0 20px; list-style: none; counter-reset: li; }
            li[data-list] { position: relative; }
            li[data-list="bullet"]::before { content: "•"; position: absolute; left: -14px; }
            li[data-list="ordered"] { counter-increment: li; }
            li.ql-indent-1 { margin-left: 24px; }
            li.ql-indent-2 { margin-left: 48px; }
            li.ql-indent-1[data-list="bullet"]::before, li.ql-indent-2[data-list="bullet"]::before { content: "\25E6"; }
            li[data-list="ordered"]::before { content: counter(li) "."; position: absolute; left: -18px; }
            blockquote { margin: 0 0 10px; padding-left: 12px; border-left: 3px solid #cccccc; color: #444444; }
            img { max-width: 100%; }
            .ql-align-center { text-align: center; }
            .ql-align-right { text-align: right; }
            .ql-align-justify { text-align: justify; }
            p.ql-texte-petit, li.ql-texte-petit { font-size: 9.4px; line-height: 1.4; font-style: italic; }
            p.ql-texte-petit { margin-bottom: 5px; }
            .doc-logo { margin-bottom: 16px; }
            .doc-logo img { max-width: 100%; height: auto; }
            .signature-box { margin-top: 4px; }
            .signature-box img { max-width: 200px; max-height: 80px; }
            .proof { margin-top: 6px; font-size: 9px; color: #666666; }
            .signature-placeholder { border: 1px solid #999999; padding: 20px; color: #999999; text-align: center; }
        ';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . e($title) . '</title>'
            . '<style>' . $style . '</style></head><body>' . $content . '</body></html>';
    }
}
