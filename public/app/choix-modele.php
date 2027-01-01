<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\ModelRepository;
use Belsign\Nav;

$user = Auth::requireLogin();
$models = ModelRepository::active();
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--wide">
        <h1><?= e(t('Choisir un modèle')) ?></h1>
        <?php if ($models === []): ?>
            <p class="muted"><?= e(t('Aucun modèle n\'est disponible pour le moment. Un administrateur doit d\'abord en créer un.')) ?></p>
        <?php else: ?>
            <div class="model-list">
                <?php foreach ($models as $model): ?>
                    <a class="card model-card" href="/app/mention.php?modele=<?= e($model['slug']) ?>">
                        <strong><?= e($model['name']) ?></strong>
                        <?php if (!empty($model['description'])): ?>
                            <p class="muted"><?= e($model['description']) ?></p>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
