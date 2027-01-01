<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentForm;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\DocumentSigner;
use Belsign\Layout;
use Belsign\ModelRepository;
use Belsign\SignatureRepository;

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

// Document valide : les signatures sont definitives.
if (DocumentRepository::isLocked($document)) {
    header('Location: /app/apercu.php?document=' . $documentId);
    exit;
}

$model = DocumentPresenter::frozenModel($document, ModelRepository::find((int) $document['model_id']));
$labels = DocumentPresenter::signatureLabels($document, $model);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors['_csrf'] = t('Votre session a expiré, veuillez réessayer.');
    } else {
        [$signatures, $errors] = DocumentSigner::read($labels, $_POST);

        if ($errors === []) {
            SignatureRepository::replaceForDocument($documentId, $signatures);
            header('Location: /app/apercu.php?document=' . $documentId);
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Signature')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::signing() ?>
    <div class="page-actions">
        <div>
            <p class="step-indicator"><?= e(t('Étape 3 sur 4 — Lisez, puis signez')) ?></p>
            <h1 class="read-title"><?= e(t('Lisez le document en entier')) ?></h1>
        </div>
        <a class="page-actions__link" href="#signature-form"><?= e(t('Aller à la signature')) ?> ↓</a>
    </div>
    <?php if ($errors !== []): ?>
        <div class="page-actions"><div class="error"><?= e(t('Il manque une signature : voir plus bas.')) ?></div></div>
    <?php endif; ?>
    <div class="a4-page">
        <?= DocumentPresenter::render($document, $model, false) ?>
    </div>
    <div class="container container--medium">
        <h2 class="signature-title"><?= e(t('Signature')) ?></h2>
        <p class="muted"><?= e(t('En signant, vous acceptez le document ci-dessus.')) ?></p>

        <?php if (isset($errors['_csrf'])): ?>
            <div class="error"><?= e($errors['_csrf']) ?></div>
        <?php endif; ?>
        <form method="post" id="signature-form" <?= Layout::sessionGuard() ?>>
            <?= Auth::csrfField() ?>
            <?= DocumentForm::pads($labels, $errors) ?>
            <button type="submit"><?= e($labels === [] ? t('Continuer') : t('Valider les signatures')) ?></button>
        </form>
        <?= Layout::script('signature') ?>
        <?= Layout::script('session') ?>
    </div>
</body>
</html>
