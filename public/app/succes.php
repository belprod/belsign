<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;
use Belsign\Nav;

$user = Auth::requireLogin();

$documentId = (int) ($_GET['document'] ?? 0);
$document = $documentId > 0 ? DocumentRepository::find($documentId) : null;

if ($document === null || $document['pdf_path'] === null) {
    header('Location: /app/choix-modele.php');
    exit;
}

if ((int) $document['created_by'] !== $user['id'] && $user['role'] !== 'admin') {
    http_response_code(403);
    echo e(t('Accès refusé.'));
    exit;
}

$model = ModelRepository::find((int) $document['model_id']);
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Document signé')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container">
        <div class="card">
            <div class="result-icon">✓</div>
            <h1><?= e(t('Document signé avec succès')) ?></h1>
            <p class="muted"><?= e(t('Le document « {titre} » a bien été complété, signé et enregistré.', ['titre' => $model['name']])) ?></p>
            <?php if (!empty($model['email_copy_signer']) && !empty($document['email'])): ?>
                <?php if ($document['email_sent']): ?>
                    <div class="success-banner"><?= e(t('Une copie a été envoyée par email à {email}.', ['email' => $document['email']])) ?></div>
                <?php else: ?>
                    <div class="error"><?= e(t('L\'envoi de la copie par email à {email} a échoué. Vous pouvez télécharger le PDF ci-dessous.', ['email' => $document['email']])) ?></div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($document['user_email_sent'] !== null): ?>
                <?php if ($document['user_email_sent']): ?>
                    <div class="success-banner"><?= e(t('Une copie vous a aussi été envoyée par email.')) ?></div>
                <?php else: ?>
                    <div class="error"><?= e(t('L\'envoi de votre copie par email a échoué.')) ?></div>
                <?php endif; ?>
            <?php endif; ?>
            <p>
                <a class="button" href="/app/pdf.php?document=<?= $documentId ?>"><?= e(t('Télécharger le PDF')) ?></a>
            </p>
            <p>
                <a class="button button--secondary" href="/app/mention.php?modele=<?= e($model['slug']) ?>">
                    <?= e(t('Signer un nouveau document de ce type')) ?>
                </a>
            </p>
            <p>
                <a class="button button--secondary" href="/app/choix-modele.php"><?= e(t('Choisir un autre modèle')) ?></a>
            </p>
        </div>
    </div>
</body>
</html>
