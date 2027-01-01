<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\ModelRepository;
use Belsign\Nav;

$user = Auth::requireLogin();

$slug = (string) ($_GET['modele'] ?? '');
$model = $slug !== '' ? ModelRepository::findBySlug($slug) : null;

if ($model === null) {
    header('Location: /app/choix-modele.php');
    exit;
}

if (trim((string) $model['mention']) === '') {
    header('Location: /app/nouveau-document.php?modele=' . rawurlencode($model['slug']));
    exit;
}
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($model['name']) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container">
        <p class="step-indicator"><?= e(t('Étape 1 sur 4 — À lire avant de commencer')) ?></p>
        <h1><?= e($model['name']) ?></h1>
        <div class="card">
            <p class="mention-text"><?= e($model['mention']) ?></p>
        </div>
        <p></p>
        <a class="button" href="/app/nouveau-document.php?modele=<?= e($model['slug']) ?>">
            <?= e(t('J\'ai lu, je continue')) ?>
        </a>
    </div>
</body>
</html>
