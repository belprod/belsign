<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;
use Belsign\SignatureRepository;

$user = Auth::requireLogin();

$documentId = (int) ($_GET['document'] ?? 0);
$document = $documentId > 0 ? DocumentRepository::find($documentId) : null;

if ($document === null) {
    header('Location: /app/choix-modele.php');
    exit;
}

if ((int) $document['created_by'] !== $user['id'] && $user['role'] !== 'admin') {
    http_response_code(403);
    echo e(t('Accès refusé.'));
    exit;
}

// Document valide : les signatures sont definitives.
if (DocumentRepository::isLocked($document)) {
    header('Location: /app/apercu.php?document=' . $documentId);
    exit;
}

$model = ModelRepository::find((int) $document['model_id']);
$labels = DocumentPresenter::signatureLabels($document, $model);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors['_csrf'] = t('Votre session a expiré, veuillez réessayer.');
    } else {
        $signatures = [];

        foreach ($labels as $key => $label) {
            $dataUri = (string) ($_POST['signature_' . $key] ?? '');
            $drawn = ($_POST['drawn_' . $key] ?? '') === '1';

            if (!$drawn || !str_starts_with($dataUri, 'data:image/png;base64,')) {
                $errors[$key] = t('Signature manquante.');
                continue;
            }

            $png = SignatureRepository::cleanPng($dataUri);

            if ($png === null) {
                $errors[$key] = t('Signature illisible, recommencez.');
                continue;
            }

            $signatures[$key] = $png;
        }

        if ($errors === []) {
            SignatureRepository::replaceForDocument($documentId, $signatures);
            header('Location: /app/apercu.php?document=' . $documentId);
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
    <title><?= e(t('Signature')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium">
        <p class="step-indicator"><?= e(t('Étape 3 sur 4 — Signature')) ?></p>
        <h1><?= e(t('Signature')) ?></h1>

        <?php if (isset($errors['_csrf'])): ?>
            <div class="error"><?= e($errors['_csrf']) ?></div>
        <?php endif; ?>
        <form method="post" id="signature-form">
            <?= Auth::csrfField() ?>
            <?php foreach ($labels as $key => $label): ?>
                <div class="signature-pad">
                    <label><?= e(\Belsign\FieldCatalog::signatureLabel((string) $key, $label)) ?></label>
                    <canvas class="signature-canvas" data-label="<?= e($key) ?>" width="600" height="200"></canvas>
                    <button type="button" class="signature-clear"><?= e(t('Effacer')) ?></button>
                    <input type="hidden" name="signature_<?= e($key) ?>" id="signature_<?= e($key) ?>">
                    <input type="hidden" name="drawn_<?= e($key) ?>" id="drawn_<?= e($key) ?>" value="">
                    <?php if (isset($errors[$key])): ?>
                        <div class="error"><?= e($errors[$key]) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <button type="submit"><?= e(t('Valider les signatures')) ?></button>
        </form>
        <script nonce="<?= e(csp_nonce()) ?>">
            (function () {
                function initPad(canvas) {
                    var ctx = canvas.getContext('2d');
                    ctx.lineWidth = 2;
                    ctx.lineCap = 'round';
                    ctx.strokeStyle = '#111111';

                    var label = canvas.dataset.label;
                    var hiddenData = document.getElementById('signature_' + label);
                    var hiddenDrawn = document.getElementById('drawn_' + label);
                    var drawing = false;

                    function pos(evt) {
                        var rect = canvas.getBoundingClientRect();
                        return {
                            x: (evt.clientX - rect.left) * (canvas.width / rect.width),
                            y: (evt.clientY - rect.top) * (canvas.height / rect.height)
                        };
                    }

                    function start(evt) {
                        drawing = true;
                        var p = pos(evt);
                        ctx.beginPath();
                        ctx.moveTo(p.x, p.y);
                        evt.preventDefault();
                    }

                    function move(evt) {
                        if (!drawing) {
                            return;
                        }
                        var p = pos(evt);
                        ctx.lineTo(p.x, p.y);
                        ctx.stroke();
                        hiddenDrawn.value = '1';
                        evt.preventDefault();
                    }

                    function stop() {
                        drawing = false;
                    }

                    canvas.addEventListener('pointerdown', start);
                    canvas.addEventListener('pointermove', move);
                    window.addEventListener('pointerup', stop);

                    canvas.closest('.signature-pad').querySelector('.signature-clear').addEventListener('click', function () {
                        ctx.clearRect(0, 0, canvas.width, canvas.height);
                        hiddenDrawn.value = '';
                        hiddenData.value = '';
                    });
                }

                document.querySelectorAll('canvas.signature-canvas').forEach(initPad);

                document.getElementById('signature-form').addEventListener('submit', function () {
                    document.querySelectorAll('canvas.signature-canvas').forEach(function (canvas) {
                        document.getElementById('signature_' + canvas.dataset.label).value = canvas.toDataURL('image/png');
                    });
                });
            })();
        </script>
    </div>
</body>
</html>
