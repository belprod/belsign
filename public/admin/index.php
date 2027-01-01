<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Dashboard;
use Belsign\DocumentRepository;
use Belsign\Nav;
use Belsign\Retention;
use Belsign\Updater;

$user = Auth::requireRole('admin');

$totals = Dashboard::totals();
$months = Dashboard::signedPerMonth(6);
$clients = Dashboard::signedPerClient(6);
$pending = Dashboard::pending(5);
$recent = Dashboard::recent(6);
// Verification au plus toutes les 6 heures, sans retarder la page.
$latest = Updater::latest(false, 3);
$expired = Retention::count('expired');
$unchecked = DocumentRepository::count(['a_verifier' => '1']);

$monthMax = max([1, ...array_column($months, 'count')]);
$clientMax = max([1, ...array_column($clients, 'count')]);
// Pluriel : le francais met le singulier pour 0 et 1, l'anglais seulement pour 1.
$plural = static fn (int $n, string $one, string $many): string => e(t($n > 1 || ($n === 0 && \Belsign\I18n::lang() === 'en') ? $many : $one, ['n' => $n]));
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Tableau de bord')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--dashboard">
        <div class="page-head">
            <h1><?= e(t('Tableau de bord')) ?></h1>
            <div class="page-head__actions">
                <a class="button button--secondary" href="/admin/modele-form.php"><?= e(t('Nouveau modèle')) ?></a>
                <a class="button" href="/app/choix-modele.php"><?= e(t('Nouveau document')) ?></a>
            </div>
        </div>

        <?php if (Updater::isNewer($latest)): ?>
            <a class="update-notice" href="/admin/systeme.php">
                <strong><?= e(t('La version {version} est disponible.', ['version' => $latest['version']])) ?></strong>
                <span><?= e(t('Voir et mettre à jour')) ?> →</span>
            </a>
        <?php endif; ?>

        <?php if ($expired > 0): ?>
            <a class="update-notice update-notice--warn" href="/admin/conservation.php">
                <strong><?= $plural($expired, '{n} document a dépassé sa durée de conservation.', '{n} documents ont dépassé leur durée de conservation.') ?></strong>
                <span><?= e(t('Voir et décider')) ?> →</span>
            </a>
        <?php endif; ?>

        <?php if ($unchecked > 0): ?>
            <a class="update-notice update-notice--warn" href="/admin/documents.php?a_verifier=1">
                <strong><?= $plural($unchecked, '{n} signature par QR code à vérifier.', '{n} signatures par QR code à vérifier.') ?></strong>
                <span><?= e(t('Voir la liste')) ?> →</span>
            </a>
        <?php endif; ?>

        <div class="dash-stats">
            <div class="card dash-stat">
                <span class="dash-stat__label"><?= e(t('Signés ce mois-ci')) ?></span>
                <span class="dash-stat__value"><?= $totals['signed_month'] ?></span>
                <span class="muted"><?= $plural($totals['signed_total'], '{n} document au total', '{n} documents au total') ?></span>
            </div>
            <a class="card dash-stat dash-stat--link" href="#a-finaliser">
                <span class="dash-stat__label"><?= e(t('À finaliser')) ?></span>
                <span class="dash-stat__value"><?= $totals['pending'] ?></span>
                <span class="muted"><?= e($totals['pending'] > 0 ? t('Commencés, pas encore validés') : t('Rien en attente')) ?></span>
            </a>
            <a class="card dash-stat dash-stat--link" href="/admin/modeles.php">
                <span class="dash-stat__label"><?= e(t('Modèles proposés')) ?></span>
                <span class="dash-stat__value"><?= $totals['models_active'] ?></span>
                <span class="muted"><?= $plural($totals['models_total'], 'sur {n} modèle', 'sur {n} modèles') ?></span>
            </a>
            <div class="card dash-stat">
                <span class="dash-stat__label"><?= e(t('Copies email non envoyées')) ?></span>
                <span class="dash-stat__value"><?= $totals['email_failed'] ?></span>
                <span class="muted">
                    <?php if ($totals['email_failed'] > 0): ?>
                        <span class="dash-status dash-status--warn">⚠ <?= e(t('À vérifier dans l\'historique')) ?></span>
                    <?php else: ?>
                        <span class="dash-status dash-status--ok">✓ <?= e(t('Tout est parti')) ?></span>
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <div class="dash-grid">
            <section class="card dash-panel">
                <h2><?= e(t('Documents signés par mois')) ?></h2>
                <div class="dash-columns" role="img" aria-label="<?= e(t('Documents signés par mois sur les 6 derniers mois')) ?>">
                    <?php foreach ($months as $m): ?>
                        <div class="dash-columns__col" title="<?= e($m['label']) ?> : <?= $plural($m['count'], '{n} document signé', '{n} documents signés') ?>">
                            <span class="dash-columns__value"><?= $m['count'] ?: '' ?></span>
                            <span class="dash-columns__track">
                                <span class="dash-columns__bar" style="height: <?= round($m['count'] / $monthMax * 100) ?>%"></span>
                            </span>
                            <span class="dash-columns__label"><?= e($m['label']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="card dash-panel">
                <h2><?= e(t('Par client')) ?> <span class="muted">· <?= e(t('12 derniers mois')) ?></span></h2>
                <?php if ($clients === []): ?>
                    <p class="muted"><?= e(t('Aucun document signé sur la période.')) ?></p>
                <?php else: ?>
                    <ul class="dash-bars">
                        <?php foreach ($clients as $c): ?>
                            <li title="<?= e($c['client']) ?> : <?= $plural($c['count'], '{n} document signé', '{n} documents signés') ?>">
                                <span class="dash-bars__name"><?= e($c['client']) ?></span>
                                <span class="dash-bars__track"><span class="dash-bars__bar" style="width: <?= round($c['count'] / $clientMax * 100) ?>%"></span></span>
                                <span class="dash-bars__value"><?= $c['count'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="card dash-panel" id="a-finaliser">
                <h2><?= e(t('À finaliser')) ?></h2>
                <?php if ($pending === []): ?>
                    <p class="muted"><?= e(t('Aucun document en attente.')) ?></p>
                <?php else: ?>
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
                <?php endif; ?>
            </section>

            <section class="card dash-panel">
                <h2><?= e(t('Derniers documents signés')) ?></h2>
                <?php if ($recent === []): ?>
                    <p class="muted"><?= e(t('Aucun document signé pour le moment.')) ?></p>
                <?php else: ?>
                    <ul class="dash-list">
                        <?php foreach ($recent as $d): ?>
                            <li>
                                <div>
                                    <strong><?= e($d['prenom'] . ' ' . $d['nom']) ?></strong>
                                    <?php if ($d['mineur']): ?><span class="dash-tag"><?= e(t('Mineur')) ?></span><?php endif; ?>
                                    <span class="muted"><?= e($d['model_name']) ?> · <?= e(format_date($d['date_autorisation'])) ?></span>
                                </div>
                                <a href="/app/pdf.php?document=<?= (int) $d['id'] ?>">PDF</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="dash-more"><a href="/admin/documents.php"><?= e(t('Tout l\'historique')) ?> →</a></p>
                <?php endif; ?>
            </section>
        </div>
    </div>
</body>
</html>
