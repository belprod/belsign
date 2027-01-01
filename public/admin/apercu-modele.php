<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentPresenter;
use Belsign\FieldCatalog;
use Belsign\ModelRepository;

Auth::requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
    header('Location: /admin/modeles.php');
    exit;
}

$modelId = isset($_POST['model_id']) ? (int) $_POST['model_id'] : 0;
$existingModel = $modelId > 0 ? ModelRepository::find($modelId) : null;

// Le logo de l'apercu reflete l'etat de l'editeur, meme non enregistre :
// image tout juste choisie (fichier temporaire), logo retire, ou logo
// repris du modele copie lors d'une creation.
$logoSource = $existingModel ?? ModelRepository::find((int) ($_POST['copy_logo_from'] ?? 0));
$logoPath = $logoSource['logo_path'] ?? null;
$upload = $_FILES['logo'] ?? null;

if (($_POST['remove_logo'] ?? '') === '1') {
    $logoPath = null;
}

if ($upload !== null && $upload['error'] === UPLOAD_ERR_OK
    && in_array(mime_content_type($upload['tmp_name']), ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
    $logoPath = $upload['tmp_name'];
}

$model = [
    'name' => trim((string) ($_POST['name'] ?? '')) !== '' ? trim((string) $_POST['name']) : ($existingModel['name'] ?? t('Aperçu')),
    'content' => \Belsign\ContentRenderer::sanitize((string) ($_POST['content'] ?? '')),
    'logo_path' => $logoPath,
    'logo_width' => max(40, min(700, (int) ($_POST['logo_width'] ?? $existingModel['logo_width'] ?? 160))),
    'logo_align' => in_array($_POST['logo_align'] ?? '', ['left', 'center', 'right'], true)
        ? $_POST['logo_align']
        : ($existingModel['logo_align'] ?? 'left'),
];

// Mineurs desactives : l'apercu montre le document d'une personne majeure.
$sample = FieldCatalog::sampleDocument();
$sample['mineur'] = isset($_POST['minor_enabled']) ? 1 : 0;

$content = DocumentPresenter::render($sample, $model);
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
    <div class="page-actions">
        <span class="muted">
            <?= e(t('Aperçu avec des données fictives — rien n\'est enregistré. Les signatures apparaissent en attente.')) ?>
        </span>
    </div>
    <div class="a4-page">
        <?= $content ?>
    </div>
</body>
</html>
