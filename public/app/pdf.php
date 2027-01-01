<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;
use Belsign\Retention;

$user = Auth::requireLogin();

$documentId = (int) ($_GET['document'] ?? 0);
$document = $documentId > 0 ? DocumentRepository::find($documentId) : null;

if ($document === null) {
    header('Location: /app/choix-modele.php');
    exit;
}

if ((int) $document['created_by'] !== $user['id'] && $user['role'] !== 'admin') {
    http_response_code(403);
    echo e(t('Accès refusé.'));
    exit;
}

// Archivage : passe le temps de la production, seuls les administrateurs
// consultent les documents signes.
if ($user['role'] !== 'admin' && !empty($document['validated_at'])
    && strtotime($document['validated_at'] . ' UTC') < time() - Retention::USER_ACCESS_DAYS * 86400) {
    http_response_code(403);
    echo e(t('Ce document est archivé : demandez-le à un administrateur.'));
    exit;
}

// Seul le PDF enregistre a la validation est servi, tel quel : il n'est
// jamais regenere (un document signe ne doit plus changer, meme si son
// modele est modifie ensuite).
$path = (string) ($document['pdf_path'] ?? '');
$pdfDir = realpath(rtrim((string) config('storage.path'), '/') . '/pdfs');

if ($path === '' || !is_file($path) || $pdfDir === false || !str_starts_with((string) realpath($path), $pdfDir . DIRECTORY_SEPARATOR)) {
    if ($path === '') {
        header('Location: /app/apercu.php?document=' . $documentId);
        exit;
    }

    http_response_code(404);
    echo e(t('PDF introuvable.'));
    exit;
}

$model = ModelRepository::find((int) $document['model_id']);

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . DocumentPresenter::downloadName($document, $model) . '"');
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, no-store');
readfile($path);
