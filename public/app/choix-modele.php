<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;
use Belsign\Nav;

$user = Auth::requireLogin();
$models = ModelRepository::active();
$pending = DocumentRepository::pendingFor((int) $user['id']);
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
        <?php if ($models !== []): ?>
            <nav class="sign-modes" aria-label="<?= e(t('Autres façons de faire signer')) ?>">
                <a class="button button--secondary" href="/app/envoyer-lien.php"><?= e(t('Envoyer un lien')) ?></a>
                <a class="button button--secondary" href="/app/tournage.php"><span class="sign-modes__long"><?= e(t('QR code de tournage')) ?></span><span class="sign-modes__short"><?= e(t('QR code')) ?></span></a>
                <a class="button button--secondary" href="/app/hors-connexion.php"><?= e(t('Hors connexion')) ?></a>
            </nav>
        <?php endif; ?>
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

        <?php if ($pending !== []): ?>
            <section class="card dash-panel pending-own">
                <h2><?= e(t('À reprendre')) ?></h2>
                <ul class="dash-list">
                    <?php foreach ($pending as $d): ?>
                        <li>
                            <div>
                                <strong><?= e($d['prenom'] . ' ' . $d['nom']) ?></strong>
                                <span class="muted"><?= e($d['model_name']) ?> · <?= e(format_date($d['date_autorisation'])) ?></span>
                            </div>
                            <a href="/app/apercu.php?document=<?= (int) $d['id'] ?>"><?= e(t('Reprendre')) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </div>
</body>
</html>
