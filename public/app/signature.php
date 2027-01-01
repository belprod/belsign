<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\FieldCatalog;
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
        $signatures = [];

        foreach ($labels as $key => $label) {
            $dataUri = (string) ($_POST['signature_' . $key] ?? '');
            $drawn = ($_POST['drawn_' . $key] ?? '') === '1';

            if (!$drawn || !str_starts_with($dataUri, 'data:image/png;base64,')) {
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
            <?php foreach ($labels as $key => $label): ?>
                <?php $name = FieldCatalog::signatureLabel((string) $key, $label); ?>
                <div class="signature-pad">
                    <span class="signature-pad__label" id="label_<?= e($key) ?>"><?= e($name) ?></span>
                    <canvas class="signature-canvas" width="1200" height="600" role="img" aria-labelledby="label_<?= e($key) ?>"></canvas>
                    <div class="error" role="alert"<?= isset($errors[$key]) ? '' : ' hidden' ?>><?= e($errors[$key] ?? t('Signature manquante.')) ?></div>
                    <button type="button" class="signature-clear" aria-label="<?= e(t('Effacer') . ' : ' . $name) ?>"><?= e(t('Effacer')) ?></button>
                    <input type="hidden" name="signature_<?= e($key) ?>" data-image>
                    <input type="hidden" name="drawn_<?= e($key) ?>" data-drawn value="">
                </div>
            <?php endforeach; ?>
            <button type="submit"><?= e($labels === [] ? t('Continuer') : t('Valider les signatures')) ?></button>
        </form>
        <?= Layout::script('signature') ?>
        <?= Layout::script('session') ?>
    </div>
</body>
</html>
