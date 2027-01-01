<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\Nav;

$user = Auth::requireLogin();
$isAdmin = $user['role'] === 'admin';
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Aide')) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium help">
        <h1><?= e(t('Aide')) ?></h1>

        <?php require __DIR__ . '/../templates/aide.' . (\Belsign\I18n::lang() === 'en' ? 'en' : 'fr') . '.php'; ?>

        <p class="muted help-version"><?= e(Branding::name()) ?> · <?= e(t('version {v}', ['v' => BELSIGN_VERSION])) ?></p>
    </div>
</body>
</html>
