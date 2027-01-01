<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\ActivityLog;
use Belsign\Auth;
use Belsign\Branding;
use Belsign\DocumentForm;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;
use Belsign\Nav;
use Belsign\SigningLinks;

/*
 * QR code d'un tournage : chaque personne remplit et signe sur son propre
 * telephone ; l'equipe voit les signatures arriver et verifie les identites.
 */

$user = Auth::requireLogin();
$id = (int) ($_GET['id'] ?? 0);
$link = $id > 0 ? SigningLinks::find($id) : null;

if ($id > 0 && ($link === null || $link['type'] !== 'shoot' || !SigningLinks::canManage($link, $user))) {
    header('Location: /app/tournage.php');
    exit;
}

$people = static function (int $linkId): string {
    $documents = SigningLinks::documents($linkId);

    if ($documents === []) {
        return '<p class="muted">' . e(t('Personne n\'a encore commencé.')) . '</p>';
    }

    $html = '<ul class="dash-list">';

    foreach ($documents as $d) {
        $html .= '<li><div><strong>' . e($d['prenom'] . ' ' . $d['nom']) . '</strong> '
            . ($d['mineur'] ? '<span class="dash-tag">' . e(t('Mineur')) . '</span> ' : '')
            . (!$d['pdf_path'] ? '<span class="dash-tag dash-tag--warn">' . e(t('En cours')) . '</span>'
                : ($d['checked_at'] ? '<span class="dash-tag dash-tag--ok">✓ ' . e(t('Vérifié')) . '</span>' : '<span class="dash-tag dash-tag--warn">' . e(t('À vérifier')) . '</span>'))
            . '<span class="muted">' . e(substr(ActivityLog::when((string) ($d['signed_at'] ?? $d['created_at'])), 11)) . '</span></div>';

        if ($d['pdf_path']) {
            $html .= '<a href="/app/pdf.php?document=' . (int) $d['id'] . '">PDF</a>';

            if (!$d['checked_at']) {
                $html .= '<button type="submit" form="check-form" class="button button--secondary button--small" name="document" value="' . (int) $d['id'] . '">' . e(t('Vérifier')) . '</button>';
            }
        }

        $html .= '</li>';
    }

    return $html . '</ul>';
};

// Liste rafraichie par la page ouverte sur le plateau.
if ($link !== null && isset($_GET['liste'])) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo $people($id);
    exit;
}

$models = ModelRepository::active();
$model = ModelRepository::findBySlug((string) ($_POST['modele'] ?? $_GET['modele'] ?? '')) ?? ($models[0] ?? null);
$errors = [];
$values = ['title' => '', 'day' => date('Y-m-d')];
$remembered = (array) ($_SESSION['belsign_prefill'] ?? []);
$keys = $model !== null ? array_intersect(['client', 'lieu', 'support_diffusion'], array_column(DocumentForm::fields($model), 'key')) : [];
$shoot = [];

foreach ($keys as $key) {
    $shoot[$key] = (string) ($remembered[$key] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif ($link !== null && isset($_POST['document'])) {
        $document = DocumentRepository::find((int) $_POST['document']);

        if ($document !== null && (int) $document['link_id'] === $id && $document['pdf_path'] && !$document['checked_at']) {
            DocumentRepository::track((int) $document['id'], ['checked_at' => gmdate('Y-m-d H:i:s'), 'checked_by' => (int) $user['id']]);
        }

        header('Location: /app/tournage.php?id=' . $id);
        exit;
    } elseif ($link !== null && $action === 'stop') {
        SigningLinks::revoke($id);
        header('Location: /app/tournage.php?id=' . $id);
        exit;
    } elseif ($link !== null && $action === 'clean') {
        SigningLinks::deleteDrafts($id);
        header('Location: /app/tournage.php?id=' . $id);
        exit;
    } elseif ($link === null && $model !== null) {
        $values['title'] = trim((string) ($_POST['title'] ?? ''));
        $values['day'] = (string) ($_POST['day'] ?? '');

        foreach ($keys as $key) {
            $shoot[$key] = trim((string) ($_POST[$key] ?? ''));
        }

        if ($values['title'] === '' || in_array('', $shoot, true)) {
            $errors[] = t('Renseignez tous les champs du tournage.');
        } elseif (max(array_map('mb_strlen', [$values['title'], ...array_values($shoot)])) > 200) {
            $errors[] = t('Un des textes est trop long.');
        }

        if (!DocumentForm::validDate($values['day']) || $values['day'] < date('Y-m-d') || $values['day'] > date('Y-m-d', strtotime('+1 year'))) {
            $errors[] = t('Choisissez aujourd\'hui ou une date à venir.');
        }

        if ($errors === []) {
            header('Location: /app/tournage.php?id=' . SigningLinks::createShoot($model, $values['title'], $values['day'], $shoot, (int) $user['id']));
            exit;
        }
    }
}

$state = $link !== null ? SigningLinks::state($link) : null;
$title = $link !== null ? (string) $link['title'] : t('QR code de tournage');
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium stack">
        <?php if ($link !== null): ?>
            <a class="back-link" href="/app/tournage.php">← <?= e(t('QR codes de tournage')) ?></a>
            <h1><?= e($title) ?></h1>
            <p class="muted"><?= e($link['model_name']) ?> · <?= e(format_date(ActivityLog::day((string) $link['starts_at']))) ?></p>

            <?php if ($state === 'open' || $state === 'early'): ?>
                <section class="card settings-section shoot-qr">
                    <?php $url = SigningLinks::url((string) $link['token']); ?>
                    <div class="qr" id="qr" data-uri="<?= e($url) ?>" role="img" aria-label="<?= e(t('QR code à scanner')) ?>"></div>
                    <p><strong><?= e(t('Scannez pour remplir et signer votre autorisation')) ?></strong></p>
                    <p class="muted"><?= e($state === 'early' ? t('Utilisable uniquement le {date}.', ['date' => format_date(ActivityLog::day((string) $link['starts_at']))]) : t('Utilisable jusqu\'à ce soir, minuit.')) ?></p>
                    <div class="form-actions no-print">
                        <button type="button" class="button button--secondary" id="print"><?= e(t('Imprimer')) ?></button>
                        <form method="post" data-confirm="<?= e(t('Arrêter ce QR code ? Plus personne ne pourra l\'utiliser.')) ?>"><?= Auth::csrfField() ?><button type="submit" class="button button--secondary" name="action" value="stop"><?= e(t('Arrêter')) ?></button></form>
                    </div>
                </section>
            <?php else: ?>
                <div class="notice"><?= e(t('Ce QR code n\'est plus utilisable.')) ?></div>
            <?php endif; ?>

            <section class="card settings-section no-print">
                <h2><?= e(t('Signatures reçues')) ?></h2>
                <p class="muted"><?= e(t('Comparez le nom avec une pièce d\'identité ou votre feuille de service, puis cliquez sur « Vérifier ».')) ?></p>
                <form method="post" id="check-form"><?= Auth::csrfField() ?></form>
                <div id="people" aria-live="polite"><?= $people($id) ?></div>
                <?php if (array_filter(SigningLinks::documents($id), static fn (array $d): bool => !$d['pdf_path']) !== []): ?>
                    <form method="post" data-confirm="<?= e(t('Supprimer les saisies non signées ? Une personne en train de signer devra recommencer.')) ?>"><?= Auth::csrfField() ?><button type="submit" class="link-button" name="action" value="clean"><?= e(t('Supprimer les saisies non signées')) ?></button></form>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <a class="back-link" href="/app/choix-modele.php">← <?= e(t('Choisir un modèle')) ?></a>
            <h1><?= e($title) ?></h1>
            <p class="muted"><?= e(t('Chaque personne scanne le QR code, remplit ses informations et signe sur son propre téléphone.')) ?></p>
            <?php foreach ($errors as $error): ?><div class="error" role="alert"><?= e($error) ?></div><?php endforeach; ?>
            <?php if ($model === null): ?>
                <p class="muted"><?= e(t('Aucun modèle n\'est disponible pour le moment. Un administrateur doit d\'abord en créer un.')) ?></p>
            <?php else: ?>
                <form method="get" class="card settings-section" data-auto>
                    <label for="modele"><?= e(t('Modèle')) ?></label>
                    <select id="modele" name="modele">
                        <?php foreach ($models as $m): ?><option value="<?= e($m['slug']) ?>" <?= $m['slug'] === $model['slug'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="button button--secondary"><?= e(t('Choisir')) ?></button></noscript>
                </form>
                <form method="post" class="card settings-section" novalidate>
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="modele" value="<?= e($model['slug']) ?>">
                    <label for="title"><?= e(t('Nom du tournage')) ?></label>
                    <input type="text" id="title" name="title" maxlength="200" value="<?= e($values['title']) ?>" placeholder="<?= e(t('Ex. : Film de rentrée, jour 1')) ?>" required>
                    <label for="day"><?= e(t('Jour du tournage')) ?></label>
                    <input type="date" id="day" name="day" value="<?= e($values['day']) ?>" min="<?= date('Y-m-d') ?>" required>
                    <?php foreach ($shoot as $key => $value): ?>
                        <label for="<?= e($key) ?>"><?= e(\Belsign\FieldCatalog::find($key)['label']) ?></label>
                        <input type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="200" value="<?= e($value) ?>" required>
                    <?php endforeach; ?>
                    <button type="submit"><?= e(t('Créer le QR code')) ?></button>
                </form>
            <?php endif; ?>
            <?php $shoots = SigningLinks::visible($user, 'shoot'); ?>
            <?php if ($shoots !== []): ?>
                <section class="card settings-section">
                    <h2><?= e(t('QR codes de tournage')) ?></h2>
                    <ul class="dash-list">
                        <?php foreach ($shoots as $s): ?>
                            <li>
                                <div>
                                    <strong><?= e($s['title']) ?></strong>
                                    <?php if ($s['unchecked'] > 0): ?><span class="dash-tag dash-tag--warn"><?= e(t('{n} à vérifier', ['n' => $s['unchecked']])) ?></span><?php endif; ?>
                                    <span class="muted"><?= e(format_date(ActivityLog::day($s['starts_at']))) ?> · <?= e(t('Signatures : {n}', ['n' => $s['signed']])) ?></span>
                                </div>
                                <a href="/app/tournage.php?id=<?= (int) $s['id'] ?>"><?= e(t('Ouvrir')) ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if ($link !== null): ?><script src="/assets/vendor/qrcode/qrcode.min.js?v=<?= e(BELSIGN_VERSION) ?>"></script><?php endif; ?>
    <script nonce="<?= e(csp_nonce()) ?>">
        (function () {
            var box = document.getElementById('qr');
            if (box) {
                var qr = qrcode(0, 'M');
                qr.addData(box.getAttribute('data-uri'));
                qr.make();
                box.innerHTML = qr.createSvgTag({ cellSize: 8, margin: 3, scalable: true });
                document.getElementById('print').addEventListener('click', function () { window.print(); });
            }
            var people = document.getElementById('people');
            if (people) {
                setInterval(function () {
                    if (document.hidden) { return; }
                    fetch(location.pathname + '?id=<?= $id ?>&liste=1', { credentials: 'same-origin' }).then(function (r) {
                        return r.ok && !r.redirected ? r.text() : null;
                    }).then(function (html) { if (html !== null && html !== people.innerHTML) { people.innerHTML = html; } }).catch(function () {});
                }, 5000);
            }
            document.querySelectorAll('form[data-confirm]').forEach(function (f) {
                f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); } });
            });
            var select = document.querySelector('form[data-auto] select');
            if (select) { select.addEventListener('change', function () { select.form.submit(); }); }
        })();
    </script>
</body>
</html>
