<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentMailer;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\DocumentSelection;
use Belsign\ModelRepository;
use Belsign\Retention;

$user = Auth::requireRole('admin');

$query = DocumentRepository::filters($_GET);
$filters = $query + ['client' => '', 'nom' => '', 'prenom' => '', 'date_autorisation' => '', 'a_verifier' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $document = DocumentRepository::find((int) ($_POST['id'] ?? 0));

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_documents'] = [false, t('Votre session a expiré, veuillez réessayer.')];
    } elseif ($document !== null && ($_POST['action'] ?? '') === 'resend' && is_file((string) $document['pdf_path'])) {
        $model = ModelRepository::find((int) $document['model_id']);
        $ok = DocumentMailer::send($document, $model, (string) file_get_contents($document['pdf_path']), DocumentPresenter::pdfFilename($document, $model), true);
        $_SESSION['flash_documents'] = [$ok, $ok ? t('Copie envoyée.') : t('L\'envoi a encore échoué. Vérifiez l\'adresse et les réglages d\'email du serveur.')];
    }

    header('Location: /admin/documents.php?' . http_build_query($query + ['page' => max(1, (int) ($_GET['page'] ?? 1))]));
    exit;
}

$flash = $_SESSION['flash_documents'] ?? null;
unset($_SESSION['flash_documents']);
const BELSIGN_PER_PAGE = 50;
$total = DocumentRepository::count($filters);
$pages = max(1, (int) ceil($total / BELSIGN_PER_PAGE));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$documents = DocumentRepository::search($filters, BELSIGN_PER_PAGE, ($page - 1) * BELSIGN_PER_PAGE);
$unchecked = DocumentRepository::count(['a_verifier' => '1']);
$self = '/admin/documents.php?' . http_build_query($query + ['page' => $page]);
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
                    <a class="button button--secondary" href="/admin/export.php?<?= e(http_build_query($query)) ?>"
                       title="<?= e(t('PDF et tableau récapitulatif de tous les documents trouvés')) ?>"><?= e(t('Exporter (ZIP)')) ?></a>
                </div>
            <?php endif; ?>
        </div>

        <nav class="tabs" aria-label="<?= e(t('Historique des documents')) ?>">
            <a href="/admin/documents.php" aria-current="page"><?= e(t('Documents')) ?></a>
            <a href="/admin/conservation.php"><?= e(t('Conservation')) ?></a>
        </nav>

        <?php if ($flash !== null): ?>
            <div class="<?= $flash[0] ? 'success-banner' : 'error' ?>" role="status"><?= e($flash[1]) ?></div>
        <?php endif; ?>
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
            <?php if ($unchecked > 0 || $filters['a_verifier'] !== ''): ?>
                <div class="checkbox-field">
                    <input type="checkbox" id="a_verifier" name="a_verifier" value="1"<?= $filters['a_verifier'] !== '' ? ' checked' : '' ?>>
                    <label for="a_verifier"><?= e(t('Seulement les signatures par QR code à vérifier ({n})', ['n' => $unchecked])) ?></label>
                </div>
            <?php endif; ?>
            <button type="submit"><?= e(t('Rechercher')) ?></button>
            <a href="/admin/documents.php"><?= e(t('Réinitialiser')) ?></a>
        </form>

        <?php if ($documents === []): ?>
            <p class="muted"><?= e(t('Aucun document ne correspond à cette recherche.')) ?></p>
        <?php else: ?>
            <div class="list-head">
                <span class="muted"><?= e($total > 1 ? t('{n} documents', ['n' => $total]) : t('{n} document', ['n' => $total])) ?></span>
                <?= DocumentSelection::pageCheckbox('selection') ?>
            </div>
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
                                    <?= DocumentSelection::checkbox('selection', $document) ?>
                                    <?= e($document['prenom'] . ' ' . $document['nom']) ?>
                                    <?= DocumentSelection::tags($document) ?>
                                </td>
                                <td data-label="<?= e(t('Date')) ?>"><?= e(format_date($document['date_autorisation'])) ?></td>
                                <td class="table-cards__wrap" data-label="<?= e(t('Modèle')) ?>"><?= e($document['client'] === '' ? (explode(' - ', (string) $document['model_name'], 2)[1] ?? $document['model_name']) : $document['model_name']) ?></td>
                                <td data-label="<?= e(t('Client')) ?>"><?= e($document['client'] !== '' ? $document['client'] : Retention::clientName($document)) ?></td>
                                <td class="table-cards__wrap" data-label="<?= e(t('Copie email')) ?>">
                                    <?php if (!empty($document['email']) && ($document['email_sent'] || $document['email_copy_signer'])): ?>
                                        <?= e($document['email']) ?>
                                        <?= $document['email_sent'] ? '✓' : ($document['pdf_path'] ? '(' . e(t('échec')) . ')' : '') ?>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td class="table-cards__wrap" data-label="<?= e(t('Créé par')) ?>"><?= e($document['created_by_email'] ?? '—') ?></td>
                                <td class="table-cards__actions" data-label="">
                                    <?php if ($document['pdf_path']): ?>
                                        <a href="/app/pdf.php?document=<?= (int) $document['id'] ?>">PDF</a>
                                    <?php else: ?>
                                        <a href="/app/apercu.php?document=<?= (int) $document['id'] ?>"><?= e(t('Reprendre')) ?></a>
                                    <?php endif; ?>
                                    <a href="/admin/document.php?id=<?= (int) $document['id'] ?>"><?= e(t('Détails')) ?></a>
                                    <?php if (DocumentMailer::hasFailed($document)): ?>
                                        <form method="post" action="<?= e($self) ?>">
                                            <?= Auth::csrfField() ?>
                                            <input type="hidden" name="id" value="<?= (int) $document['id'] ?>">
                                            <button type="submit" class="link-button" name="action" value="resend"><?= e(t('Renvoyer l\'email')) ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= DocumentSelection::bar('selection', $self, http_build_query($query), $pages > 1 ? $total : 0) ?>
            <?php if ($pages > 1): ?>
                <nav class="pager" aria-label="<?= e(t('Pages')) ?>">
                    <?php if ($page > 1): ?><a href="/admin/documents.php?<?= e(http_build_query($query + ['page' => $page - 1])) ?>">← <?= e(t('Précédents')) ?></a><?php endif; ?>
                    <span class="muted"><?= e(t('Page {n} sur {total}', ['n' => $page, 'total' => $pages])) ?></span>
                    <?php if ($page < $pages): ?><a href="/admin/documents.php?<?= e(http_build_query($query + ['page' => $page + 1])) ?>"><?= e(t('Suivants')) ?> →</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?= \Belsign\Layout::script('selection') ?>
</body>
</html>
