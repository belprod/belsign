<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;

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

$model = ModelRepository::find((int) $document['model_id']);
$content = DocumentPresenter::render($document, $model);
$isValidated = $document['pdf_path'] !== null;
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Aperçu')) ?> — <?= e($model['name']) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="page-actions">
        <?php if ($isValidated): ?>
            <span class="muted"><?= e(t('Document déjà validé')) ?></span>
            <a class="button" href="/app/pdf.php?document=<?= $documentId ?>"><?= e(t('Télécharger le PDF')) ?></a>
        <?php else: ?>
            <span class="muted"><?= e(t('Étape 4 sur 4 — Relisez avant de valider')) ?></span>
            <a class="page-actions__link" href="/app/signature.php?document=<?= $documentId ?>"><?= e(t('Refaire les signatures')) ?></a>
            <form method="post" action="/app/valider.php?document=<?= $documentId ?>">
                <?= Auth::csrfField() ?>
                <button type="submit"><?= e(t('Valider le document')) ?></button>
            </form>
        <?php endif; ?>
    </div>
    <div class="a4-page">
        <?= $content ?>
    </div>
</body>
</html>
