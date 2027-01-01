<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentForm;
use Belsign\Layout;
use Belsign\ModelRepository;

$user = Auth::requireLogin();

$slug = (string) ($_GET['modele'] ?? '');
$model = $slug !== '' ? ModelRepository::findBySlug($slug) : null;

if ($model === null) {
    header('Location: /app/choix-modele.php');
    exit;
}

$fields = DocumentForm::fields($model);

$values = [];

foreach ($fields as $field) {
    $values[$field['key']] = $field['type'] === 'checkbox' ? false : '';
}

/*
 * Pre-remplissage par session de tournage : client, lieu, date et support
 * sont repris du document precedent (meme journee, meme lieu). La date du
 * jour est proposee par defaut.
 */
if (isset($_GET['vider'])) {
    unset($_SESSION['belsign_prefill']);
}

$prefill = (array) ($_SESSION['belsign_prefill'] ?? []);
$prefilled = [];

foreach (DocumentForm::SHOOT_FIELDS as $key) {
    if (!array_key_exists($key, $values)) {
        continue;
    }

    if (($prefill[$key] ?? '') !== '') {
        $values[$key] = (string) $prefill[$key];
        $prefilled[] = $key;
    } elseif ($key === 'date_autorisation') {
        $values[$key] = date('Y-m-d');
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors['_csrf'] = t('Votre session a expiré, veuillez réessayer.');
    } else {
        $values = DocumentForm::read($fields, $_POST);
        $errors = DocumentForm::validate($fields, $values);

        if ($errors === []) {
            $documentId = DocumentForm::create($model, $values, (int) $user['id']);

            // Memorise les informations de la session de tournage.
            foreach (DocumentForm::SHOOT_FIELDS as $key) {
                if (($values[$key] ?? '') !== '') {
                    $_SESSION['belsign_prefill'][$key] = (string) $values[$key];
                }
            }

            header('Location: /app/signature.php?document=' . $documentId);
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
    <title><?= e($model['name']) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::signing() ?>
    <div class="container">
        <p class="step-indicator"><?= e(t('Étape 2 sur 4 — Renseignez le document')) ?></p>
        <h1><?= e($model['name']) ?></h1>

        <?php if ($prefilled !== [] && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
            <p class="prefill-note">
                <?= e(t('Informations du tournage reprises du document précédent.')) ?>
                <a href="/app/nouveau-document.php?modele=<?= e(rawurlencode($model['slug'])) ?>&amp;vider=1"><?= e(t('Vider')) ?></a>
            </p>
        <?php endif; ?>
        <?php if (isset($errors['_csrf'])): ?>
            <div class="error"><?= e($errors['_csrf']) ?></div>
        <?php endif; ?>
        <form method="post" novalidate autocomplete="off" <?= Layout::sessionGuard() ?>>
            <?= Auth::csrfField() ?>
            <?= DocumentForm::html($fields, $values, $errors) ?>
            <button type="submit"><?= e(t('Continuer vers la signature')) ?></button>
        </form>
        <?= Layout::script('session') ?>
    </div>
</body>
</html>
