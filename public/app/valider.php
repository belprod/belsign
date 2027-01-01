<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentRepository;
use Belsign\DocumentSigner;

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

$result = DocumentSigner::finalize($documentId);

if ($result === 'error') {
    http_response_code(500);
    echo e(t('Le PDF n\'a pas pu être généré. Réessayez dans un instant.'));
    exit;
}

$next = ['ok' => 'succes', 'busy' => 'apercu', 'missing' => 'signature'][$result];
header('Location: /app/' . $next . '.php?document=' . $documentId);
exit;
