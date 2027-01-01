<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\ModelRepository;

$user = Auth::requireRole('admin');
$models = ModelRepository::all();
$notice = $_SESSION['flash_models'] ?? null;
unset($_SESSION['flash_models']);
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Modèles')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--wide">
        <div class="page-head">
            <h1><?= e(t('Modèles')) ?></h1>
            <div class="page-head__actions">
                <a class="button" href="/admin/modele-form.php"><?= e(t('Nouveau modèle')) ?></a>
            </div>
        </div>

        <?php if ($notice !== null): ?>
            <div class="success-banner" role="status"><?= e($notice) ?></div>
        <?php endif; ?>

        <?php if ($models === []): ?>
            <p class="muted"><?= e(t('Aucun modèle pour le moment.')) ?></p>
        <?php else: ?>
            <div class="model-list">
                <?php foreach ($models as $model): ?>
                    <a class="card model-card" href="/admin/modele-form.php?id=<?= (int) $model['id'] ?>">
                        <strong><?= e($model['name']) ?></strong>
                        <?php if (!$model['active']): ?>
                            <span class="muted">(<?= e(t('masqué')) ?>)</span>
                        <?php endif; ?>
                        <?php if (!empty($model['description'])): ?><p class="muted"><?= e($model['description']) ?></p><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
