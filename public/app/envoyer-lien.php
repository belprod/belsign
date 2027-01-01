<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\DocumentForm;
use Belsign\I18n;
use Belsign\Mailer;
use Belsign\ModelRepository;
use Belsign\Nav;
use Belsign\SigningLinks;

/* Signature a distance : envoi d'un lien personnel, suivi des liens envoyes. */

$user = Auth::requireLogin();
$models = ModelRepository::active();
$model = ModelRepository::findBySlug((string) ($_POST['modele'] ?? $_GET['modele'] ?? '')) ?? ($models[0] ?? null);
$errors = [];
$values = ['email' => '', 'prenom' => '', 'nom' => '', 'lang' => I18n::lang(), 'message' => ''];
$shoot = ['client' => '', 'support_diffusion' => ''];
$prefill = (array) ($_SESSION['belsign_prefill'] ?? []);

foreach ($shoot as $key => $empty) {
    $shoot[$key] = (string) ($prefill[$key] ?? '');
}

$asked = $model !== null ? array_intersect_key($shoot, array_flip(array_column(DocumentForm::fields($model), 'key'))) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif ($action === 'revoke') {
        $link = SigningLinks::find((int) ($_POST['id'] ?? 0));

        if ($link !== null && $link['type'] === 'remote' && SigningLinks::canManage($link, $user)) {
            SigningLinks::revoke((int) $link['id']);
            $_SESSION['flash_link'] = ['ok' => true, 'text' => t('Lien annulé.')];
        }

        header('Location: /app/envoyer-lien.php');
        exit;
    } elseif ($action === 'send' && $model !== null) {
        foreach ($values as $key => $empty) {
            $values[$key] = trim((string) ($_POST[$key] ?? ''));
        }

        foreach ($asked as $key => $empty) {
            $asked[$key] = trim((string) ($_POST[$key] ?? ''));

            if ($asked[$key] === '') {
                $errors[] = t('Renseignez tous les champs du tournage.');
            }
        }

        $errors = array_values(array_unique($errors));

        if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = t('Adresse email invalide.');
        }

        if (!I18n::valid($values['lang'])) {
            $values['lang'] = I18n::lang();
        }

        if (max(array_map('mb_strlen', [$values['prenom'], $values['nom'], ...array_values($asked)])) > 200 || mb_strlen($values['message']) > 1000) {
            $errors[] = t('Un des textes est trop long.');
        }

        if ($errors === []) {
            $link = SigningLinks::createRemote($model, $values['email'], $asked + ['prenom' => $values['prenom'], 'nom' => $values['nom']], $values['lang'], (int) $user['id']);
            $sent = Mailer::send(
                $values['email'],
                t('Document à signer : {titre}', ['titre' => $model['name']], $values['lang']),
                t('Bonjour,', [], $values['lang']) . "\n\n"
                . ($values['message'] !== '' ? $values['message'] . "\n\n" : '')
                . t("{app} vous invite à lire et signer le document « {titre} ».\n\nOuvrez ce lien sur votre téléphone ou votre ordinateur. Il est personnel, et valable {n} jours :\n{lien}\n\nUne question ? Écrivez à {contact}.", [
                    'app' => Branding::name(), 'titre' => $model['name'], 'n' => SigningLinks::REMOTE_DAYS, 'lien' => $link['url'], 'contact' => $user['email'],
                ], $values['lang']),
                layout: ['button' => t('Lire et signer', [], $values['lang']), 'url' => $link['url'], 'lang' => $values['lang']]
            );

            if ($sent) {
                $_SESSION['flash_link'] = ['ok' => true, 'text' => t('Lien envoyé à {email}.', ['email' => $values['email']])];
                header('Location: /app/envoyer-lien.php');
                exit;
            }

            // Email jamais parti : le lien ne reste pas ouvert pour rien.
            SigningLinks::revoke($link['id']);
            $errors[] = t('L\'envoi a échoué. Vérifiez l\'adresse et les réglages d\'email du serveur.');
        }
    }
}

$flash = $_SESSION['flash_link'] ?? null;
unset($_SESSION['flash_link']);
$links = SigningLinks::visible($user, 'remote');
$states = [
    'open' => t('En attente'), 'used' => t('Signé'), 'revoked' => t('Annulé'), 'expired' => t('Expiré'), 'early' => t('En attente'),
];
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Envoyer un lien de signature')) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium stack">
        <a class="back-link" href="/app/choix-modele.php">← <?= e(t('Choisir un modèle')) ?></a>
        <h1><?= e(t('Envoyer un lien de signature')) ?></h1>
        <?php if ($flash !== null): ?><div class="success-banner" role="status"><?= e($flash['text']) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="error" role="alert"><?= e($error) ?></div><?php endforeach; ?>

        <?php if ($model === null): ?>
            <p class="muted"><?= e(t('Aucun modèle n\'est disponible pour le moment. Un administrateur doit d\'abord en créer un.')) ?></p>
        <?php else: ?>
            <form method="get" class="card settings-section" data-auto>
                <label for="modele"><?= e(t('Modèle')) ?></label>
                <select id="modele" name="modele">
                    <?php foreach ($models as $m): ?>
                        <option value="<?= e($m['slug']) ?>" <?= $m['slug'] === $model['slug'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="button button--secondary"><?= e(t('Choisir')) ?></button></noscript>
            </form>
            <form method="post" class="card settings-section" novalidate>
                <?= Auth::csrfField() ?>
                <input type="hidden" name="modele" value="<?= e($model['slug']) ?>">
                <label for="email"><?= e(t('Email de la personne')) ?></label>
                <p class="muted"><?= e(t('Pour une personne mineure, indiquez l\'adresse de son représentant légal.')) ?></p>
                <input type="email" id="email" name="email" value="<?= e($values['email']) ?>" autocomplete="off" required>
                <div class="field-row">
                    <div><label for="prenom"><?= e(t('Prénom (facultatif)')) ?></label><input type="text" id="prenom" name="prenom" maxlength="200" value="<?= e($values['prenom']) ?>" autocomplete="off"></div>
                    <div><label for="nom"><?= e(t('Nom (facultatif)')) ?></label><input type="text" id="nom" name="nom" maxlength="200" value="<?= e($values['nom']) ?>" autocomplete="off"></div>
                </div>
                <?php foreach ($asked as $key => $value): ?>
                    <label for="<?= e($key) ?>"><?= e(\Belsign\FieldCatalog::find($key)['label']) ?></label>
                    <input type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="200" value="<?= e($value) ?>" required>
                <?php endforeach; ?>
                <label for="lang"><?= e(t('Langue de l\'email')) ?></label>
                <select id="lang" name="lang">
                    <?php foreach (I18n::LANGS as $code => $label): ?><option value="<?= $code ?>" <?= $code === $values['lang'] ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <label for="message"><?= e(t('Message (facultatif)')) ?></label>
                <textarea id="message" name="message" rows="3" maxlength="1000"><?= e($values['message']) ?></textarea>
                <p class="muted"><?= e(t('Le lien est personnel, valable {n} jours et utilisable une seule fois. Un code envoyé à la même adresse est demandé à l\'ouverture.', ['n' => SigningLinks::REMOTE_DAYS])) ?></p>
                <button type="submit" name="action" value="send"><?= e(t('Envoyer le lien')) ?></button>
            </form>
        <?php endif; ?>

        <?php if ($links !== []): ?>
            <section class="card settings-section">
                <h2><?= e(t('Liens envoyés')) ?></h2>
                <ul class="dash-list">
                    <?php foreach ($links as $link): ?>
                        <?php $state = SigningLinks::state($link); ?>
                        <li>
                            <div>
                                <strong><?= e($link['email']) ?></strong>
                                <span class="dash-tag<?= $state === 'open' ? ' dash-tag--warn' : '' ?>"><?= e($states[$state]) ?></span>
                                <span class="muted"><?= e($link['model_name']) ?><?php if ($state === 'open'): ?> · <?= e(t('jusqu\'au {date}', ['date' => format_date(\Belsign\ActivityLog::day($link['expires_at']))])) ?><?php endif; ?></span>
                            </div>
                            <?php if ($state === 'open'): ?>
                                <form method="post"><?= Auth::csrfField() ?><input type="hidden" name="id" value="<?= (int) $link['id'] ?>"><button type="submit" class="link-button" name="action" value="revoke"><?= e(t('Annuler')) ?></button></form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </div>
    <script nonce="<?= e(csp_nonce()) ?>">
        document.querySelector('form[data-auto] select')?.addEventListener('change', function () { this.form.submit(); });
    </script>
</body>
</html>
