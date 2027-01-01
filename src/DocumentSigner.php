<?php

declare(strict_types=1);

namespace Belsign;

use Throwable;

/** Signature et validation d'un document, quelle que soit la facon de signer. */
final class DocumentSigner
{
    /**
     * Signatures recues du navigateur.
     *
     * @param array<string,string> $labels signatures attendues
     * @return array{0:array<string,string>,1:array<string,string>} PNG par cle, erreurs par cle
     */
    public static function read(array $labels, array $input): array
    {
        $signatures = [];
        $errors = [];

        foreach (array_keys($labels) as $key) {
            $dataUri = $input['signature_' . $key] ?? '';

            if (($input['drawn_' . $key] ?? '') !== '1' || !is_string($dataUri) || !str_starts_with($dataUri, 'data:image/png;base64,')) {
                $errors[$key] = t('Signature manquante.');
                continue;
            }

            $png = SignatureRepository::cleanPng($dataUri);

            if ($png === null) {
                $errors[$key] = t('Signature illisible, recommencez.');
                continue;
            }

            $signatures[$key] = $png;
        }

        return [$signatures, $errors];
    }

    /**
     * Cree le PDF definitif et envoie les copies, une seule fois.
     *
     * @return 'ok'|'busy'|'missing'|'error'
     */
    public static function finalize(int $documentId): string
    {
        $document = DocumentRepository::find($documentId);

        if ($document === null) {
            return 'error';
        }

        // Deja valide ou en cours : rien a refaire (ni PDF, ni emails).
        if (DocumentRepository::isLocked($document)) {
            return $document['pdf_path'] ? 'ok' : 'busy';
        }

        // Exactement le texte lu et signe, meme si le modele a change depuis.
        $model = DocumentPresenter::frozenModel($document, ModelRepository::find((int) $document['model_id']));

        if (array_diff_key(DocumentPresenter::signatureLabels($document, $model), SignatureRepository::asDataUris($documentId)) !== []) {
            return 'missing';
        }

        // Validation atomique : un double clic ou deux onglets ne peuvent pas
        // generer deux PDF ni envoyer deux fois les emails.
        if (!DocumentRepository::claimValidation($documentId)) {
            return 'busy';
        }

        // Arret brutal (memoire, temps d'execution) : le document redevient
        // validable. Sans effet une fois le PDF enregistre.
        ignore_user_abort(true);
        register_shutdown_function(static function () use ($documentId): void {
            DocumentRepository::releaseValidation($documentId);
        });

        try {
            $pdf = DocumentPresenter::generateAndStorePdf((array) DocumentRepository::find($documentId), $model);
        } catch (Throwable $e) {
            DocumentRepository::releaseValidation($documentId);
            error_log('Validation du document ' . $documentId . ' : ' . $e->getMessage());

            return 'error';
        }

        // Copies par email, selon les options du modele.
        DocumentMailer::send($document, $model, $pdf, DocumentPresenter::pdfFilename($document, $model));

        return 'ok';
    }
}
