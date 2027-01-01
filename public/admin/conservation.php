<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\ActivityLog;
use Belsign\Auth;
use Belsign\AutoDelete;
use Belsign\DocumentSelection;
use Belsign\Nav;
use Belsign\Retention;

/* Conservation : ce qui est arrive a echeance, ce qui approche, journal. */

$user = Auth::requireRole('admin');
$flash = $_SESSION['flash_documents'] ?? null;
unset($_SESSION['flash_documents']);

const BELSIGN_LIST_LIMIT = 200;

$lists = [
    'expired' => [t('À supprimer'), t('La durée de conservation est passée : ces documents n\'ont plus de raison d\'être gardés.'), true],
    'pending' => [t('Commencés et jamais signés'), t('Ouverts depuis plus de {n} jours : ils contiennent des données personnelles sans utilité.', ['n' => Retention::PENDING_DAYS]), true],
    'soon' => [t('Échéance dans les 6 mois'), t('Rien à faire pour le moment.'), false],
    'held' => [t('Documents gelés'), t('Ils ne peuvent pas être supprimés tant que le gel n\'est pas retiré.'), false],
    'unknown' => [t('Échéance inconnue'), t('La durée de l\'autorisation n\'est pas indiquée dans leur modèle.'), false],
];
$counts = array_combine(array_keys($lists), array_map([Retention::class, 'count'], array_keys($lists)));
$models = Retention::modelsWithoutDuration();
$log = ActivityLog::latest(30);
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Conservation')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--wide stack">
        <h1><?= e(t('Historique des documents')) ?></h1>
        <nav class="tabs" aria-label="<?= e(t('Historique des documents')) ?>">
            <a href="/admin/documents.php"><?= e(t('Documents')) ?></a>
            <a href="/admin/conservation.php" aria-current="page"><?= e(t('Conservation')) ?></a>
        </nav>

        <?php if ($flash !== null): ?>
            <div class="<?= $flash[0] ? 'success-banner' : 'error' ?>" role="status"><?= e($flash[1]) ?></div>
        <?php endif; ?>

        <p class="muted"><?= e(t('Un document est gardé pendant la durée de l\'autorisation, puis le temps prévu pour en garder la preuve ({n} ans par défaut).', ['n' => Retention::defaultYears()])) ?> <?= e(AutoDelete::enabled() ? t('Les documents arrivés à échéance sont ensuite supprimés automatiquement.') : t('Rien n\'est supprimé sans votre accord.')) ?> <a href="/admin/reglages.php#conservation"><?= e(t('Modifier')) ?></a></p>

        <?php if (($problem = AutoDelete::problem()) !== null): ?>
            <div class="error"><?= e($problem) ?></div>
        <?php endif; ?>

        <?php if ($models !== []): ?>
            <div class="notice">
                <strong><?= e(t('Durée de l\'autorisation à renseigner')) ?></strong>
                <ul>
                    <?php foreach ($models as $model): ?>
                        <li><a href="/admin/modele-form.php?id=<?= (int) $model['id'] ?>#duration_years"><?= e($model['name']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($counts['expired'] + $counts['pending'] === 0): ?>
            <div class="success-banner"><?= e(t('Aucun document à supprimer.')) ?></div>
        <?php endif; ?>

        <?php foreach ($lists as $key => [$title, $hint, $selectable]): ?>
            <?php if ($counts[$key] === 0) { continue; } ?>
            <section class="card settings-section" id="<?= $key ?>">
                <h2><?= e($title) ?> <span class="muted">· <?= $counts[$key] ?></span></h2>
                <p class="muted"><?= e($hint) ?></p>
                <?php if ($selectable): ?><?= DocumentSelection::pageCheckbox('sel-' . $key) ?><?php endif; ?>
                <ul class="dash-list">
                    <?php foreach (Retention::documents($key, BELSIGN_LIST_LIMIT) as $document): ?>
                        <li>
                            <?php if ($selectable): ?><?= DocumentSelection::checkbox('sel-' . $key, $document) ?><?php endif; ?>
                            <div>
                                <strong><?= e($document['prenom'] . ' ' . $document['nom']) ?></strong>
                                <span class="muted"><?= e($document['model_name']) ?> · <?= e(format_date($document['date_autorisation'])) ?><?php if ($document['pdf_path'] && $document['retention_until']): ?> · <?= e(t('à conserver jusqu\'au {date}', ['date' => format_date($document['retention_until'])])) ?><?php endif; ?><?php if ($key === 'held' && $document['hold_reason']): ?> · <?= e($document['hold_reason']) ?><?php endif; ?></span>
                            </div>
                            <a href="/admin/document.php?id=<?= (int) $document['id'] ?>"><?= e(t('Détails')) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($counts[$key] > BELSIGN_LIST_LIMIT): ?>
                    <p class="muted"><?= e(t('Seuls les {n} premiers sont affichés.', ['n' => BELSIGN_LIST_LIMIT])) ?></p>
                <?php endif; ?>
                <?php if ($selectable): ?><?= DocumentSelection::bar('sel-' . $key, '/admin/conservation.php', '', 0, $key === 'expired') ?><?php endif; ?>
            </section>
        <?php endforeach; ?>

        <section class="card settings-section" id="journal">
            <h2><?= e(t('Journal')) ?></h2>
            <p class="muted"><?= e(t('Suppressions, envois, retraits et gels. Les personnes dont le document est supprimé n\'y sont pas nommées.')) ?></p>
            <?php if ($log === []): ?>
                <p class="muted"><?= e(t('Aucune opération pour le moment.')) ?></p>
            <?php else: ?>
                <ul class="dash-list">
                    <?php foreach ($log as $entry): ?>
                        <li>
                            <div>
                                <strong><?= e(ActivityLog::label($entry['action'])) ?></strong>
                                <span class="muted"><?= e(ActivityLog::when($entry['created_at'])) ?> · <?= e($entry['user_email'] ?? t('automatique')) ?></span>
                                <?php if (mb_strlen($entry['detail']) > 160): ?>
                                    <details><summary class="muted"><?= e(mb_substr($entry['detail'], 0, 140)) ?>…</summary><span class="muted"><?= e($entry['detail']) ?></span></details>
                                <?php else: ?>
                                    <span class="muted"><?= e($entry['detail']) ?></span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
    <?= \Belsign\Layout::script('selection') ?>
</body>
</html>
