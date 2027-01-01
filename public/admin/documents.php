<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentRepository;

$user = Auth::requireRole('admin');

$filters = [
    'client' => trim((string) ($_GET['client'] ?? '')),
    'nom' => trim((string) ($_GET['nom'] ?? '')),
    'prenom' => trim((string) ($_GET['prenom'] ?? '')),
    'date_autorisation' => trim((string) ($_GET['date_autorisation'] ?? '')),
];

$documents = DocumentRepository::search($filters);
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Historique des documents')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--wide">
        <div class="page-head">
            <h1><?= e(t('Historique des documents')) ?></h1>
            <?php if ($documents !== []): ?>
                <div class="page-head__actions">
                    <a class="button button--secondary" href="/admin/export.php?<?= e(http_build_query(array_filter($filters, static fn ($v) => $v !== ''))) ?>"
                       title="<?= e(t('PDF et tableau récapitulatif des documents affichés')) ?>"><?= e(t('Exporter (ZIP)')) ?></a>
                </div>
            <?php endif; ?>
        </div>

        <form method="get" class="search-form">
            <div class="search-form-fields">
                <div>
                    <label for="client"><?= e(t('Client')) ?></label>
                    <input type="text" id="client" name="client" value="<?= e($filters['client']) ?>">
                </div>
                <div>
                    <label for="nom"><?= e(t('Nom')) ?></label>
                    <input type="text" id="nom" name="nom" value="<?= e($filters['nom']) ?>">
                </div>
                <div>
                    <label for="prenom"><?= e(t('Prénom')) ?></label>
                    <input type="text" id="prenom" name="prenom" value="<?= e($filters['prenom']) ?>">
                </div>
                <div>
                    <label for="date_autorisation"><?= e(t('Date')) ?></label>
                    <input type="date" id="date_autorisation" name="date_autorisation" value="<?= e($filters['date_autorisation']) ?>">
                </div>
            </div>
            <button type="submit"><?= e(t('Rechercher')) ?></button>
            <a href="/admin/documents.php"><?= e(t('Réinitialiser')) ?></a>
        </form>

        <?php if ($documents === []): ?>
            <p class="muted"><?= e(t('Aucun document ne correspond à cette recherche.')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table-cards">
                    <thead>
                        <tr>
                            <th><?= e(t('Personne')) ?></th>
                            <th><?= e(t('Date')) ?></th>
                            <th><?= e(t('Modèle')) ?></th>
                            <th><?= e(t('Client')) ?></th>
                            <th><?= e(t('Copie email')) ?></th>
                            <th><?= e(t('Créé par')) ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documents as $document): ?>
                            <tr>
                                <td class="table-cards__title" data-label="">
                                    <?= e($document['prenom'] . ' ' . $document['nom']) ?>
                                    <?php if ($document['mineur']): ?><span class="dash-tag"><?= e(t('Mineur')) ?></span><?php endif; ?>
                                    <?php if (!$document['pdf_path']): ?><span class="dash-tag dash-tag--warn"><?= e(t('En attente')) ?></span><?php endif; ?>
                                </td>
                                <td data-label="<?= e(t('Date')) ?>"><?= e(format_date($document['date_autorisation'])) ?></td>
                                <td class="table-cards__wrap" data-label="<?= e(t('Modèle')) ?>"><?= e($document['model_name']) ?></td>
                                <td data-label="<?= e(t('Client')) ?>"><?= e($document['client']) ?></td>
                                <td data-label="<?= e(t('Copie email')) ?>">
                                    <?php if (!empty($document['email']) && ($document['email_sent'] || $document['email_copy_signer'])): ?>
                                        <?= e($document['email']) ?>
                                        <?= $document['email_sent'] ? '✓' : ($document['pdf_path'] ? '(' . e(t('échec')) . ')' : '') ?>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?= e(t('Créé par')) ?>"><?= e($document['created_by_email'] ?? '—') ?></td>
                                <td class="table-cards__actions" data-label="">
                                    <?php if ($document['pdf_path']): ?>
                                        <a href="/app/apercu.php?document=<?= (int) $document['id'] ?>"><?= e(t('Aperçu')) ?></a>
                                        <a href="/app/pdf.php?document=<?= (int) $document['id'] ?>">PDF</a>
                                    <?php else: ?>
                                        <a href="/app/apercu.php?document=<?= (int) $document['id'] ?>"><?= e(t('Reprendre')) ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
