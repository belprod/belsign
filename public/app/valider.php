<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentMailer;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;
use Belsign\SignatureRepository;

$user = Auth::requireLogin();

$documentId = (int) ($_GET['document'] ?? 0);
$document = $documentId > 0 ? DocumentRepository::find($documentId) : null;

if ($document === null || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /app/choix-modele.php');
    exit;
}

if ((int) $document['created_by'] !== $user['id'] && $user['role'] !== 'admin') {
    http_response_code(403);
    echo e(t('Accès refusé.'));
    exit;
}

if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
    header('Location: /app/apercu.php?document=' . $documentId);
    exit;
}

// Deja valide ou en cours : rien a refaire (ni PDF, ni emails).
if (DocumentRepository::isLocked($document)) {
    header('Location: /app/' . ($document['pdf_path'] ? 'succes' : 'apercu') . '.php?document=' . $documentId);
    exit;
}

// Exactement le texte lu et signe, meme si le modele a change depuis.
$model = DocumentPresenter::frozenModel($document, ModelRepository::find((int) $document['model_id']));
$requiredLabels = DocumentPresenter::signatureLabels($document, $model);
$signatures = SignatureRepository::asDataUris($documentId);

if (array_diff_key($requiredLabels, $signatures) !== []) {
    header('Location: /app/signature.php?document=' . $documentId);
    exit;
}

// Validation atomique : un double clic ou deux onglets ne peuvent pas
// generer deux PDF ni envoyer deux fois les emails.
if (!DocumentRepository::claimValidation($documentId)) {
    header('Location: /app/apercu.php?document=' . $documentId);
    exit;
}

// Arret brutal (memoire, temps d'execution) : le document redevient validable.
// Sans effet une fois le PDF enregistre.
ignore_user_abort(true);
register_shutdown_function(static function () use ($documentId): void {
    DocumentRepository::releaseValidation($documentId);
});

try {
    $pdfContent = DocumentPresenter::generateAndStorePdf($document, $model);
} catch (Throwable $e) {
    DocumentRepository::releaseValidation($documentId);
    error_log('Validation du document ' . $documentId . ' : ' . $e->getMessage());
    http_response_code(500);
    echo e(t('Le PDF n\'a pas pu être généré. Réessayez dans un instant.'));
    exit;
}
$pdfFilename = DocumentPresenter::pdfFilename($document, $model);

// Copies par email, selon les options du modele.
DocumentMailer::send($document, $model, $pdfContent, $pdfFilename);

header('Location: /app/succes.php?document=' . $documentId);
exit;
