<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\DocumentForm;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\DocumentSigner;
use Belsign\Layout;
use Belsign\ModelRepository;
use Belsign\Nav;
use Belsign\SignatureRepository;
use Belsign\SigningLinks;

/*
 * Signature sans compte, depuis l'appareil de la personne : lien recu par
 * email ou QR code d'un tournage. Etapes : accueil (et code recu par email),
 * informations, lecture et signature, fin.
 *
 * L'etape en cours est gardee en session ; un lien envoye garde aussi son
 * document, pour reprendre sur un autre appareil apres un nouveau code.
 */

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');

$token = $_GET['l'] ?? null;
$link = SigningLinks::findByToken($token);

$page = static function (string $title, string $body, string $container = 'container', bool $keepOpen = true) : never {
    ?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($title) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::signing(false) ?>
    <?= $container !== '' ? '<div class="' . $container . '">' . $body . '</div>' : $body ?>
    <script nonce="<?= e(csp_nonce()) ?>">
        <?php if ($keepOpen): ?>
        // Lecture longue : la session reste ouverte tant que la page l'est.
        setInterval(function () { fetch('/ping.php', { credentials: 'same-origin', cache: 'no-store' }).catch(function () {}); }, 300000);
        <?php endif; ?>
        // Un seul envoi, meme en cas de double clic.
        document.querySelectorAll('form').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                setTimeout(function () {
                    if (!e.defaultPrevented) { form.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; }); }
                }, 0);
            });
        });
        window.addEventListener('pageshow', function () {
            document.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = false; });
        });
    </script>
</body>
</html>
    <?php
    exit;
};
$notice = static fn (string $title, string $text): never => $page($title, '<div class="card"><h1>' . e($title) . '</h1><p>' . e($text) . '</p></div>');

if ($link === null) {
    http_response_code(404);
    $notice(t('Lien introuvable'), t('Ce lien n\'existe pas ou n\'existe plus. Demandez-en un nouveau à la personne qui vous l\'a transmis.'));
}

$linkId = (int) $link['id'];
$remote = $link['type'] === 'remote';
$session = SigningLinks::session($linkId);
$self = '/signer.php?l=' . rawurlencode((string) $token);
$go = static function () use ($self): never {
    header('Location: ' . $self);
    exit;
};
$save = static function (array $data) use ($linkId): void {
    $_SESSION['signing'][$linkId] = $data + ['at' => time()];
};
$unlocked = !empty($session['ok']);

// Document de cette personne : celui du lien, ou celui de cette session (QR code).
$documentId = $unlocked ? (int) ($remote ? $link['document_id'] : ($session['document'] ?? 0)) : 0;
$document = $documentId > 0 ? DocumentRepository::find($documentId) : null;
$signed = $document !== null && !empty($document['pdf_path']);

// ---------- Apres la signature ----------

if ($signed) {
    if (isset($_GET['pdf']) && is_file((string) $document['pdf_path'])) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . DocumentPresenter::downloadName($document, (array) ModelRepository::find((int) $document['model_id'])) . '"');
        header('Content-Length: ' . filesize($document['pdf_path']));
        readfile($document['pdf_path']);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$remote && ($_POST['action'] ?? '') === 'next' && Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        unset($_SESSION['signing'][$linkId]);
        $go();
    }

    $body = '<div class="card"><div class="result-icon">✓</div><h1>' . e(t('Merci, votre document est signé')) . '</h1>';

    if ($document['email_sent']) {
        $body .= '<div class="success-banner">' . e(t('Une copie a été envoyée par email à {email}.', ['email' => $document['email']])) . '</div>';
    }

    $body .= '<p>' . e($remote ? t('Vous pouvez en garder une copie. Ensuite, vous pouvez fermer cette page.') : t('Montrez cet écran à l\'équipe du tournage.')) . '</p>'
        . ($remote ? '' : '<p class="signed-name">' . e($document['prenom'] . ' ' . $document['nom']) . '</p>')
        . '<p><a class="button" href="' . e($self) . '&amp;pdf=1" target="_blank" rel="noopener">' . e(t('Télécharger le PDF')) . '</a></p>';

    if (!$remote) {
        $body .= '<form method="post" action="' . e($self) . '">' . Auth::csrfField()
            . '<button type="submit" class="button button--secondary" name="action" value="next">' . e(t('Faire signer une autre personne sur cet appareil')) . '</button></form>';
    }

    // Document signe : sur un appareil partage, l'acces se referme apres une heure.
    $page(t('Document signé'), $body . '</div>', keepOpen: false);
}

// ---------- Lien utilisable ? ----------

$messages = [
    'used' => [t('Document déjà signé'), t('Ce lien a déjà servi. Le document signé a été transmis.')],
    'revoked' => [t('Lien annulé'), t('Ce lien a été annulé. Demandez-en un nouveau à la personne qui vous l\'a transmis.')],
    'expired' => [t('Lien expiré'), t('Ce lien n\'est plus valable. Demandez-en un nouveau à la personne qui vous l\'a transmis.')],
    'early' => [t('Trop tôt'), t('Ce QR code sera utilisable le {date}.', ['date' => format_date(\Belsign\ActivityLog::day((string) $link['starts_at']))])],
];
$state = SigningLinks::state($link);

if ($state !== 'open') {
    http_response_code(410);
    $notice(...$messages[$state]);
}

if (!$remote && $document === null && SigningLinks::isFull($link)) {
    http_response_code(429);
    $notice(t('QR code complet'), t('Ce QR code a atteint son nombre maximum de signatures. Prévenez l\'équipe du tournage.'));
}

$model = (array) ModelRepository::find((int) $link['model_id']);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = (string) ($_POST['action'] ?? '');
$error = null;

if ($post && !Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
    $post = false;
    $error = t('La page a expiré, veuillez réessayer.');
}

$errorHtml = static fn (?string $text): string => $text !== null ? '<div class="error" role="alert">' . e($text) . '</div>' : '';

// ---------- 1. Accueil, et code recu par email ----------

if (!$unlocked) {
    if ($post && $action === 'start' && !$remote) {
        $save(['ok' => true]);
        $go();
    }

    if ($post && $action === 'code' && $remote) {
        $result = SigningLinks::sendCode($link);

        if ($result === 'sent') {
            $save(['sent' => true]);
            $go();
        }

        $error = $result === 'limit'
            ? t('Trop de codes demandés pour ce lien. Demandez un nouveau lien à la personne qui vous l\'a transmis.')
            : t('L\'email n\'a pas pu être envoyé. Réessayez dans un instant.');
    }

    if ($post && $action === 'check' && $remote) {
        if (SigningLinks::checkCode($link, (string) ($_POST['code'] ?? ''))) {
            session_regenerate_id(true);
            $save(['ok' => true]);
            $go();
        }

        $error = t('Code incorrect ou expiré. Vérifiez-le, ou demandez-en un nouveau.');
    }

    // Adresse en partie masquee : le lien a pu etre transmis a quelqu'un d'autre.
    $masked = preg_replace('/^(.).*(@.*)$/u', '$1•••$2', (string) $link['email']);
    $mention = trim((string) $model['mention']);
    $body = '<h1>' . e($model['name']) . '</h1>' . $errorHtml($error);

    if (!empty($session['sent'])) {
        $body .= '<form method="post" class="card" action="' . e($self) . '">' . Auth::csrfField()
            . '<label for="code">' . e(t('Code reçu par email')) . '</label>'
            . '<p class="muted">' . e(t('Nous l\'avons envoyé à {email}. Regardez aussi dans les indésirables.', ['email' => $masked])) . '</p>'
            . '<input type="text" id="code" name="code" class="otp-input" inputmode="numeric" maxlength="7" autocomplete="one-time-code" placeholder="123456" required autofocus>'
            . '<button type="submit" name="action" value="check">' . e(t('Valider')) . '</button></form>'
            . '<form method="post" action="' . e($self) . '">' . Auth::csrfField()
            . '<button type="submit" class="link-button" name="action" value="code">' . e(t('Recevoir un nouveau code')) . '</button></form>';
    } else {
        $body .= '<div class="card">' . ($mention !== '' ? '<p class="mention-text">' . e($mention) . '</p>' : '')
            . '<p class="muted">' . e($remote
                ? t('Pour vérifier qu\'il s\'agit bien de vous, un code va être envoyé à {email}.', ['email' => $masked])
                : t('Vous allez remplir vos informations, lire le document, puis le signer avec le doigt.')) . '</p></div>'
            . '<form method="post" class="start-form" action="' . e($self) . '">' . Auth::csrfField()
            . '<button type="submit" name="action" value="' . ($remote ? 'code' : 'start') . '">' . e($remote ? t('Recevoir mon code') : t('Commencer')) . '</button></form>';
    }

    $page($model['name'], $body);
}

// ---------- 2. Informations ----------

if ($document === null) {
    $prefill = $link['prefill'];
    $all = DocumentForm::fields($model);
    // La date est celle de la signature ; ce que l'equipe a deja rempli n'est pas redemande.
    $fixed = ['date_autorisation' => date('Y-m-d')] + array_intersect_key($prefill, array_flip(DocumentForm::SHOOT_FIELDS));
    $shown = array_values(array_filter($all, static fn (array $f): bool => !isset($fixed[$f['key']])));
    $values = (array) ($session['values'] ?? []) + $prefill + ($remote ? ['email' => $link['email']] : []);
    $errors = [];

    if ($post && $action === 'form') {
        $values = DocumentForm::read($all, $fixed + $_POST);
        $errors = DocumentForm::validate($all, $values);

        // QR code : formulaire ouvert a tous. Un nom n'est pas une adresse internet.
        foreach ($remote ? [] : ['prenom', 'nom', 'representant1_prenom', 'representant1_nom', 'representant2_prenom', 'representant2_nom'] as $key) {
            if (preg_match('~://|www\.~i', (string) ($values[$key] ?? '')) === 1) {
                $errors[$key] ??= t('Ce champ ne peut pas contenir de lien.');
            }
        }

        if ($errors === [] && !$remote && !SigningLinks::allowDraft($link, Auth::clientIp())) {
            http_response_code(429);
            $error = t('Trop de saisies depuis cette connexion. Réessayez dans quelques minutes, ou prévenez l\'équipe du tournage.');
        } elseif ($errors === []) {
            $id = DocumentForm::create($model, $values, (int) $link['created_by'], [
                'source' => $link['type'], 'link_id' => $linkId, 'proof' => $remote ? $link['email'] : null,
            ]);

            if ($remote) {
                SigningLinks::setDocument($linkId, $id);
            }

            $save(['ok' => true, 'document' => $id]);
            $go();
        }

        // Une erreur sur un champ non affiche ne doit pas bloquer en silence.
        $hidden = array_diff_key($errors, array_flip(array_column($shown, 'key')));
        $error = $hidden !== [] ? t('Ce lien est mal préparé : prévenez la personne qui vous l\'a transmis.') : $error;
    }

    $page($model['name'], '<p class="step-indicator">' . e(t('Étape 1 sur 2 — Vos informations')) . '</p><h1>' . e($model['name']) . '</h1>' . $errorHtml($error)
        . '<form method="post" novalidate autocomplete="off" action="' . e($self) . '">' . Auth::csrfField()
        . DocumentForm::html($shown, $values, $errors)
        . '<button type="submit" name="action" value="form">' . e(t('Continuer')) . '</button></form>');
}

// ---------- 3. Lecture et signature ----------

if ($post && $action === 'back' && !DocumentRepository::isLocked($document)) {
    // Correction : nouvelle saisie, l'ancienne est effacee.
    $values = array_map(static fn ($v) => (string) $v, array_intersect_key($document, array_flip(array_column(DocumentForm::fields($model), 'key'))));

    if ($remote) {
        SigningLinks::setDocument($linkId, null);
    }

    DocumentRepository::delete($document);
    $save(['ok' => true, 'values' => ['mineur' => (bool) $document['mineur']] + $values]);
    $go();
}

$frozen = DocumentPresenter::frozenModel($document, $model);
$labels = DocumentPresenter::signatureLabels($document, $frozen);
$errors = [];

if ($post && $action === 'sign') {
    if (!DocumentRepository::isLocked($document)) {
        [$signatures, $errors] = DocumentSigner::read($labels, $_POST);

        if ($errors === []) {
            SignatureRepository::replaceForDocument($documentId, $signatures);
            DocumentRepository::track($documentId, ['signed_at' => gmdate('Y-m-d H:i:s')]);
        }
    }

    if ($errors === []) {
        $result = DocumentSigner::finalize($documentId);

        if ($result === 'ok') {
            if ($remote) {
                SigningLinks::markUsed($linkId);
                SigningLinks::notifyCreator($link, $document, $frozen);
            }

            $go();
        }

        $error = $result === 'busy'
            ? t('Validation en cours : rechargez la page dans un instant.')
            : t('Le PDF n\'a pas pu être généré. Réessayez dans un instant.');
    } else {
        $error = t('Il manque une signature : voir plus bas.');
    }
}

$page(t('Signature'), '<div class="page-actions"><div><p class="step-indicator">' . e(t('Étape 2 sur 2 — Lisez, puis signez')) . '</p>'
    . '<h1 class="read-title">' . e(t('Lisez le document en entier')) . '</h1></div>'
    . '<a class="page-actions__link" href="#signature-form">' . e(t('Aller à la signature')) . ' ↓</a>'
    . '<form method="post" action="' . e($self) . '">' . Auth::csrfField() . '<button type="submit" class="link-button" name="action" value="back">' . e(t('Corriger mes informations')) . '</button></form></div>'
    . ($error !== null ? '<div class="page-actions">' . $errorHtml($error) . '</div>' : '')
    . '<div class="a4-page">' . DocumentPresenter::render($document, $frozen, false) . '</div>'
    . '<div class="container container--medium"><h2 class="signature-title">' . e(t('Signature')) . '</h2>'
    . '<p class="muted">' . e(t('En signant, vous acceptez le document ci-dessus.')) . ($document['mineur'] ? ' ' . e(t('La personne mineure et ses représentants légaux signent tous ici, sur cet appareil.')) : '') . '</p>'
    . '<form method="post" id="signature-form" action="' . e($self) . '">' . Auth::csrfField() . '<input type="hidden" name="action" value="sign">' . DocumentForm::pads($labels, $errors)
    . '<button type="submit">' . e(t('Signer le document')) . '</button></form>' . Layout::script('signature') . '</div>', '');
