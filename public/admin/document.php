<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\ActivityLog;
use Belsign\Auth;
use Belsign\DocumentRepository;
use Belsign\DocumentSelection;
use Belsign\Nav;
use Belsign\Retention;

/* Fiche d'un document : dates, suivi de l'autorisation, gel, suppression. */

$user = Auth::requireRole('admin');
$id = (int) ($_GET['id'] ?? 0);
$document = DocumentRepository::details($id);

if ($document === null) {
    header('Location: /admin/documents.php');
    exit;
}

$signed = !empty($document['pdf_path']);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $reference = ActivityLog::reference($document);
    $date = (string) ($_POST['date'] ?? '');
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $validDate = $parsed !== false && $parsed->format('Y-m-d') === $date && $date >= $document['date_autorisation'];

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = t('Votre session a expiré, veuillez réessayer.');
    } elseif (!$signed) {
        $error = t('Ce document n\'est pas encore signé.');
    } elseif ($action === 'withdraw') {
        if (!$validDate || $date > date('Y-m-d')) {
            $error = t('Date invalide : elle doit être comprise entre la signature et aujourd\'hui.');
        } else {
            DocumentRepository::track($id, ['withdrawn_at' => $date]);
            ActivityLog::add('withdraw', $reference . ' : ' . format_date($date), (int) $user['id']);
        }
    } elseif ($action === 'unwithdraw') {
        DocumentRepository::track($id, ['withdrawn_at' => null]);
        ActivityLog::add('unwithdraw', $reference, (int) $user['id']);
    } elseif ($action === 'extend') {
        if (!$validDate || $date > date('Y-m-d', strtotime('+' . Retention::MAX_DURATION . ' years'))) {
            $error = t('Date invalide : elle doit être postérieure à la signature.');
        } else {
            DocumentRepository::track($id, ['authorized_until' => $date]);
            ActivityLog::add('extend', $reference . ' : ' . format_date($date), (int) $user['id']);
        }
    } elseif ($action === 'unextend') {
        DocumentRepository::track($id, ['authorized_until' => null]);
        ActivityLog::add('extend', $reference . ' : ' . t('date d\'origine rétablie'), (int) $user['id']);
    } elseif ($action === 'hold') {
        $reason = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 200);
        DocumentRepository::track($id, ['hold_at' => gmdate('Y-m-d H:i:s'), 'hold_reason' => $reason !== '' ? $reason : null]);
        ActivityLog::add('hold', $reference, (int) $user['id']);
    } elseif ($action === 'check' && $document['source'] === 'shoot' && !$document['checked_at']) {
        DocumentRepository::track($id, ['checked_at' => gmdate('Y-m-d H:i:s'), 'checked_by' => (int) $user['id']]);
    } elseif ($action === 'unhold') {
        DocumentRepository::track($id, ['hold_at' => null, 'hold_reason' => null]);
        ActivityLog::add('unhold', $reference, (int) $user['id']);
    }

    if ($error === null) {
        $_SESSION['flash_document'] = t('Modification enregistrée.');
        header('Location: /admin/document.php?id=' . $id);
        exit;
    }
}

$flash = $_SESSION['flash_document'] ?? null;
unset($_SESSION['flash_document']);
$name = $document['prenom'] . ' ' . $document['nom'];
$self = '/admin/document.php?id=' . $id;
$rows = [
    t('Modèle') => $document['model_name'],
    t('Client') => Retention::clientName($document),
    t('Date') => format_date($document['date_autorisation']),
    t('Lieu') => (string) $document['lieu'],
    t('Email') => (string) $document['email'],
    t('Date de naissance') => format_date($document['date_naissance']),
    t('Représentant légal 1') => trim($document['representant1_prenom'] . ' ' . $document['representant1_nom']),
    t('Représentant légal 2') => trim($document['representant2_prenom'] . ' ' . $document['representant2_nom']),
    t('Créé par') => (string) $document['created_by_email'],
    t('Signature') => \Belsign\DocumentPresenter::proof($document),
    t('Identité vérifiée le') => $document['checked_at'] ? ActivityLog::when((string) $document['checked_at']) : '',
    t('Empreinte SHA-256') => (string) $document['pdf_sha256'],
];
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($name) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium stack">
        <a class="back-link" href="/admin/documents.php">← <?= e(t('Historique des documents')) ?></a>
        <div class="page-head">
            <h1><?= e($name) ?> <?= DocumentSelection::tags($document) ?></h1>
            <div class="page-head__actions">
                <?php if ($signed): ?>
                    <a class="button" href="/app/pdf.php?document=<?= $id ?>"><?= e(t('Ouvrir le PDF')) ?></a>
                <?php else: ?>
                    <a class="button" href="/app/apercu.php?document=<?= $id ?>"><?= e(t('Reprendre')) ?></a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($flash !== null): ?><div class="success-banner" role="status"><?= e($flash) ?></div><?php endif; ?>
        <?php if ($error !== null): ?><div class="error" role="alert"><?= e($error) ?></div><?php endif; ?>

        <section class="card settings-section">
            <dl class="facts">
                <?php foreach ($rows as $label => $value): ?>
                    <?php if ($value !== ''): ?><div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div><?php endif; ?>
                <?php endforeach; ?>
            </dl>
            <?php if ($signed && $document['source'] === 'shoot' && !$document['checked_at']): ?>
                <form method="post" action="<?= e($self) ?>"><?= Auth::csrfField() ?><button type="submit" class="button button--secondary" name="action" value="check"><?= e(t('J\'ai vérifié l\'identité de la personne')) ?></button></form>
            <?php endif; ?>
        </section>

        <?php if ($signed): ?>
            <section class="card settings-section">
                <h2><?= e(t('Autorisation')) ?></h2>
                <dl class="facts">
                    <div><dt><?= e(t('Fin de l\'autorisation')) ?></dt><dd><?= e($document['authorization_end'] ? format_date($document['authorization_end']) : t('Inconnue : indiquez la durée dans le modèle.')) ?></dd></div>
                    <div><dt><?= e(t('À conserver jusqu\'au')) ?></dt><dd><?= e($document['retention_until'] ? format_date($document['retention_until']) : '—') ?></dd></div>
                </dl>

                <?php if ($document['withdrawn_at']): ?>
                    <p><?= e(t('Consentement retiré le {date}. Les images ne doivent plus être utilisées. Le document reste utile pour prouver l\'autorisation passée.', ['date' => format_date($document['withdrawn_at'])])) ?></p>
                    <form method="post" action="<?= e($self) ?>">
                        <?= Auth::csrfField() ?>
                        <button type="submit" class="button button--secondary" name="action" value="unwithdraw"><?= e(t('Annuler ce retrait')) ?></button>
                    </form>
                <?php else: ?>
                    <details class="fold">
                        <summary><?= e(t('La personne retire son consentement')) ?></summary>
                        <form method="post" action="<?= e($self) ?>">
                            <?= Auth::csrfField() ?>
                            <label for="withdraw-date"><?= e(t('Date du retrait')) ?></label>
                            <input type="date" id="withdraw-date" name="date" value="<?= date('Y-m-d') ?>" min="<?= e($document['date_autorisation']) ?>" max="<?= date('Y-m-d') ?>" required>
                            <p class="muted"><?= e(t('L\'autorisation s\'arrête à cette date. Prévenez les personnes qui utilisent les images.')) ?></p>
                            <button type="submit" class="button button--secondary" name="action" value="withdraw"><?= e(t('Enregistrer le retrait')) ?></button>
                        </form>
                    </details>
                    <details class="fold">
                        <summary><?= e(t('Modifier la date de fin')) ?></summary>
                        <form method="post" action="<?= e($self) ?>">
                            <?= Auth::csrfField() ?>
                            <label for="extend-date"><?= e(t('Nouvelle date de fin')) ?></label>
                            <input type="date" id="extend-date" name="date" value="<?= e((string) $document['authorization_end']) ?>" min="<?= e($document['date_autorisation']) ?>" required>
                            <p class="muted"><?= e(t('Seulement si la personne l\'a accepté par écrit : gardez cet accord.')) ?></p>
                            <button type="submit" class="button button--secondary" name="action" value="extend"><?= e(t('Enregistrer la date')) ?></button>
                        </form>
                    </details>
                    <?php if ($document['authorized_until']): ?>
                        <form method="post" action="<?= e($self) ?>">
                            <?= Auth::csrfField() ?>
                            <button type="submit" class="link-button" name="action" value="unextend"><?= e(t('Rétablir la date d\'origine')) ?></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <section class="card settings-section">
                <h2><?= e(t('Gel')) ?></h2>
                <form method="post" action="<?= e($self) ?>">
                    <?= Auth::csrfField() ?>
                    <?php if ($document['hold_at']): ?>
                        <p><?= e(t('Ce document est gelé : il ne peut pas être supprimé.')) ?><?php if ($document['hold_reason']): ?> <?= e(t('Motif : {motif}', ['motif' => $document['hold_reason']])) ?><?php endif; ?></p>
                        <button type="submit" class="button button--secondary" name="action" value="unhold"><?= e(t('Retirer le gel')) ?></button>
                    <?php else: ?>
                        <p class="muted"><?= e(t('En cas de litige : empêche toute suppression, même après l\'échéance.')) ?></p>
                        <label for="reason"><?= e(t('Motif (facultatif)')) ?></label>
                        <input type="text" id="reason" name="reason" maxlength="200">
                        <button type="submit" class="button button--secondary" name="action" value="hold"><?= e(t('Geler le document')) ?></button>
                    <?php endif; ?>
                </form>
            </section>
        <?php endif; ?>

        <?php if ($signed || !$document['hold_at']): ?>
            <form method="post" action="/admin/actions.php" class="form-actions">
                <?= Auth::csrfField() ?>
                <input type="hidden" name="ids[]" value="<?= $id ?>">
                <?php if ($signed): ?><button type="submit" class="link-button" name="action" value="send"><?= e(t('Envoyer par email')) ?></button><?php endif; ?>
                <?php if (!$document['hold_at']): ?><button type="submit" class="link-button link-button--danger" name="action" value="delete"><?= e(t('Supprimer ce document')) ?></button><?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
