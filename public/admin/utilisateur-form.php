<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\I18n;
use Belsign\Invitations;
use Belsign\Mailer;
use Belsign\Nav;
use Belsign\Tokens;
use Belsign\UserRepository;

$currentUser = Auth::requireRole('admin');

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$editedUser = $id !== null ? UserRepository::find($id) : null;

if ($id !== null && $editedUser === null) {
    header('Location: /admin/utilisateurs.php');
    exit;
}

$isSelf = $editedUser !== null && (int) $editedUser['id'] === (int) $currentUser['id'];

$values = [
    'email' => '',
    'role' => $editedUser['role'] ?? 'user',
    'active' => $editedUser['active'] ?? 1,
    'lang' => I18n::lang(),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif ($editedUser === null) {
        // ---------- Invitation ----------
        $values['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
        $values['role'] = in_array($_POST['role'] ?? '', ['user', 'admin'], true) ? $_POST['role'] : 'user';
        $values['lang'] = I18n::valid($_POST['lang'] ?? null) ? $_POST['lang'] : I18n::lang();

        if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = t('Adresse email invalide.');
        } elseif (UserRepository::emailExists($values['email'])) {
            $errors[] = t('Un compte existe déjà pour cette adresse.');
        } else {
            $_SESSION['flash_invite'] = Invitations::send($values['email'], $values['role'], $values['lang'], (int) $currentUser['id']);
            header('Location: /admin/utilisateurs.php');
            exit;
        }
    } elseif ($action === 'reset_password') {
        // ---------- Lien de reinitialisation du mot de passe ----------
        $lang = $editedUser['lang'] ?? null;
        $token = Tokens::create('reset', $editedUser['email'], ['user_id' => $editedUser['id']]);
        $link = Tokens::url('/reinitialiser.php', ['token' => $token]);
        $sent = Mailer::send(
            $editedUser['email'],
            t('Réinitialisation de votre mot de passe {app}', ['app' => Branding::name()], $lang),
            t("Bonjour,\n\nUn administrateur vous invite à choisir un nouveau mot de passe. Ouvrez ce lien (valable 1 heure) :\n{lien}", ['lien' => $link], $lang),
            layout: ['button' => t('Choisir un mot de passe', [], $lang), 'url' => $link, 'lang' => $lang]
        );
        $_SESSION['flash_user'] = ['type' => 'reset', 'link' => $link, 'sent' => $sent, 'email' => $editedUser['email']];
        header('Location: /admin/utilisateur-form.php?id=' . $editedUser['id']);
        exit;
    } elseif ($action === 'reset_2fa' && !$isSelf) {
        // ---------- Double authentification a reconfigurer ----------
        UserRepository::resetTotp((int) $editedUser['id']);
        $_SESSION['flash_user'] = ['type' => '2fa'];
        header('Location: /admin/utilisateur-form.php?id=' . $editedUser['id']);
        exit;
    } elseif (!$isSelf) {
        // ---------- Role et statut ----------
        $values['role'] = in_array($_POST['role'] ?? '', ['user', 'admin'], true) ? $_POST['role'] : 'user';
        $values['active'] = isset($_POST['active']) ? 1 : 0;
        UserRepository::update((int) $editedUser['id'], ['role' => $values['role'], 'active' => (bool) $values['active']]);
        header('Location: /admin/utilisateurs.php');
        exit;
    }
}

$flash = $_SESSION['flash_user'] ?? null;
unset($_SESSION['flash_user']);
$title = $editedUser === null ? t('Inviter quelqu\'un') : t('Modifier l\'utilisateur');
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($currentUser) ?>
    <div class="container">
        <h1><?= e($title) ?></h1>

        <?php foreach ($errors as $error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endforeach; ?>

        <?php if ($flash !== null && $flash['type'] === 'reset'): ?>
            <div class="<?= $flash['sent'] ? 'success-banner' : 'error' ?>">
                <?= e($flash['sent']
                    ? t('Un lien pour choisir un nouveau mot de passe a été envoyé à {email}.', ['email' => $flash['email']])
                    : t('L\'email n\'a pas pu être envoyé à {email}.', ['email' => $flash['email']])) ?>
            </div>
            <details class="link-fallback" <?= $flash['sent'] ? '' : 'open' ?>>
                <summary><?= e(t('Lien à transmettre vous-même (valable 1 heure)')) ?></summary>
                <input type="text" value="<?= e($flash['link']) ?>" readonly>
            </details>
        <?php elseif ($flash !== null && $flash['type'] === '2fa'): ?>
            <div class="success-banner"><?= e(t('Double authentification réinitialisée : elle sera reconfigurée à la prochaine connexion.')) ?></div>
        <?php endif; ?>

        <?php if ($editedUser === null): ?>
            <p class="muted"><?= e(t('La personne reçoit un email avec un lien pour créer son compte et choisir son mot de passe. Vous ne connaissez jamais son mot de passe.')) ?></p>
            <form method="post" novalidate>
                <?= Auth::csrfField() ?>
                <label for="email"><?= e(t('Adresse email')) ?></label>
                <input type="email" id="email" name="email" value="<?= e($values['email']) ?>" required autofocus>

                <label for="role"><?= e(t('Rôle')) ?></label>
                <select id="role" name="role">
                    <option value="user" <?= $values['role'] === 'user' ? 'selected' : '' ?>><?= e(t('Utilisateur')) ?> — <?= e(t('fait signer des documents')) ?></option>
                    <option value="admin" <?= $values['role'] === 'admin' ? 'selected' : '' ?>><?= e(t('Administrateur')) ?> — <?= e(t('accès complet')) ?></option>
                </select>

                <label for="lang"><?= e(t('Langue de l\'email et du compte')) ?></label>
                <select id="lang" name="lang">
                    <?php foreach (I18n::LANGS as $code => $label): ?>
                        <option value="<?= $code ?>" <?= $code === $values['lang'] ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>

                <button type="submit"><?= e(t('Envoyer l\'invitation')) ?></button>
            </form>
        <?php else: ?>
            <form method="post">
                <?= Auth::csrfField() ?>
                <label for="email"><?= e(t('Adresse email')) ?></label>
                <input type="email" id="email" value="<?= e($editedUser['email']) ?>" disabled>

                <?php if ($isSelf): ?>
                    <p class="muted"><?= e(t('Vous ne pouvez pas modifier votre propre rôle ou statut.')) ?></p>
                <?php else: ?>
                    <label for="role"><?= e(t('Rôle')) ?></label>
                    <select id="role" name="role">
                        <option value="user" <?= $values['role'] === 'user' ? 'selected' : '' ?>><?= e(t('Utilisateur')) ?></option>
                        <option value="admin" <?= $values['role'] === 'admin' ? 'selected' : '' ?>><?= e(t('Administrateur')) ?></option>
                    </select>
                    <div class="checkbox-field">
                        <input type="checkbox" id="active" name="active" <?= $values['active'] ? 'checked' : '' ?>>
                        <label for="active"><?= e(t('Actif (peut se connecter)')) ?></label>
                    </div>
                    <button type="submit"><?= e(t('Enregistrer')) ?></button>
                <?php endif; ?>
            </form>

            <section class="card user-actions">
                <h2><?= e(t('Sécurité du compte')) ?></h2>
                <p class="muted">
                    <?= e(t('Double authentification')) ?> :
                    <strong><?= empty($editedUser['totp_enabled_at']) ? e(t('non configurée')) : e(t('activée')) ?></strong>
                </p>
                <form method="post">
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="action" value="reset_password">
                    <button type="submit" class="button--secondary"><?= e(t('Envoyer un lien de réinitialisation du mot de passe')) ?></button>
                </form>
                <?php if (!$isSelf && !empty($editedUser['totp_enabled_at'])): ?>
                    <form method="post" data-confirm="<?= e(t('Réinitialiser la double authentification de ce compte ? Il devra la reconfigurer à sa prochaine connexion.')) ?>">
                        <?= Auth::csrfField() ?>
                        <input type="hidden" name="action" value="reset_2fa">
                        <button type="submit" class="button--secondary"><?= e(t('Réinitialiser la double authentification (téléphone perdu)')) ?></button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <p><a class="back-link" href="/admin/utilisateurs.php"><?= e(t('Retour aux utilisateurs')) ?></a></p>
    </div>
    <script nonce="<?= e(csp_nonce()) ?>">
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (!window.confirm(form.getAttribute('data-confirm'))) { e.preventDefault(); }
            });
        });
    </script>
</body>
</html>
