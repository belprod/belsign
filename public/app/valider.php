<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\Mailer;
use Belsign\ModelRepository;
use Belsign\SignatureRepository;
use Belsign\UserRepository;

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

// Deja valide : rien a refaire (ni PDF, ni emails).
if (DocumentRepository::isLocked($document)) {
    header('Location: /app/succes.php?document=' . $documentId);
    exit;
}

$model = ModelRepository::find((int) $document['model_id']);
$requiredLabels = DocumentPresenter::signatureLabels($document, $model);
$signatures = SignatureRepository::asDataUris($documentId);

if (array_diff_key($requiredLabels, $signatures) !== []) {
    header('Location: /app/signature.php?document=' . $documentId);
    exit;
}

// Validation atomique : un double clic ou deux onglets ne peuvent pas
// generer deux PDF ni envoyer deux fois les emails.
if (!DocumentRepository::claimValidation($documentId)) {
    header('Location: /app/succes.php?document=' . $documentId);
    exit;
}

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
$signerName = trim($document['prenom'] . ' ' . $document['nom']);

// Copies par email, selon les options du modele.
if (!empty($model['email_copy_signer']) && !empty($document['email'])) {
    $emailSent = Mailer::sendDocumentCopy((string) $document['email'], $signerName, $model['name'], $pdfContent, $pdfFilename);
    DocumentRepository::setEmailSent($documentId, $emailSent);
}

$creator = $document['created_by'] ? UserRepository::find((int) $document['created_by']) : null;

if (!empty($model['email_copy_user']) && $creator !== null) {
    $userSent = Mailer::sendUserCopy((string) $creator['email'], $signerName, $model['name'], $pdfContent, $pdfFilename, $creator['lang'] ?? null);
    DocumentRepository::setUserEmailSent($documentId, $userSent);
}

header('Location: /app/succes.php?document=' . $documentId);
exit;
