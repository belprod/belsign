<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\I18n;
use Belsign\Layout;
use Belsign\Tokens;
use Belsign\UserRepository;

header('Referrer-Policy: no-referrer');

$tokenValue = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$invite = Tokens::find('invite', $tokenValue);

if ($invite !== null && !I18n::valid($_GET['lang'] ?? null) && !isset($_POST['lang'])) {
    I18n::set($invite['lang'] ?? null);
}

if ($invite === null || UserRepository::emailExists($invite['email'])) {
    Layout::authPage(t('Invitation expirée'), '<h1>' . e(t('Invitation expirée')) . '</h1>'
        . '<p class="muted">' . e(t('Cette invitation n\'est plus valable : elle a déjà été utilisée ou a expiré (7 jours). Demandez à un administrateur de vous en envoyer une nouvelle.')) . '</p>'
        . '<p><a class="button" href="/login.php">' . e(t('Aller à la connexion')) . '</a></p>');
    exit;
}

$errors = [];
$lang = I18n::valid($_POST['lang'] ?? null) ? $_POST['lang'] : I18n::lang();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    I18n::set($lang);

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif (($passwordError = Auth::passwordError($password)) !== null) {
        $errors[] = $passwordError;
    } elseif ($password !== (string) ($_POST['password_confirm'] ?? '')) {
        $errors[] = t('Les deux mots de passe ne correspondent pas.');
    } elseif (Tokens::consume((int) $invite['id'])) {
        $id = UserRepository::create([
            'email' => $invite['email'],
            'password' => $password,
            'role' => $invite['role'] === 'admin' ? 'admin' : 'user',
            'active' => true,
            'lang' => $lang,
        ]);
        $user = UserRepository::find($id);

        // Un administrateur configure d'abord sa double authentification.
        if ($user['role'] === 'admin') {
            Auth::startPending($user);
            header('Location: /double-authentification.php');
        } else {
            Auth::completeLogin($user);
            header('Location: /index.php');
        }

        exit;
    }
}

ob_start();
?>
<h1><?= e(t('Créer votre compte')) ?></h1>
<p class="muted">
    <?= e(t('Vous êtes invité(e) à rejoindre {app} en tant que {role}.', [
        'app' => Branding::name(),
        'role' => $invite['role'] === 'admin' ? t('administrateur') : t('utilisateur'),
    ])) ?>
</p>
<?php foreach ($errors as $error): ?>
    <div class="error"><?= e($error) ?></div>
<?php endforeach; ?>
<form method="post" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="token" value="<?= e($tokenValue) ?>">
    <label for="email"><?= e(t('Adresse email')) ?></label>
    <input type="email" id="email" value="<?= e($invite['email']) ?>" autocomplete="username" readonly>
    <label for="password"><?= e(t('Mot de passe')) ?> <span class="muted">· <?= e(t('12 caractères minimum')) ?></span></label>
    <input type="password" id="password" name="password" autocomplete="new-password" maxlength="72" required autofocus>
    <label for="password_confirm"><?= e(t('Confirmer le mot de passe')) ?></label>
    <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" maxlength="72" required>
    <label for="lang"><?= e(t('Langue')) ?></label>
    <select id="lang" name="lang">
        <?php foreach (I18n::LANGS as $code => $label): ?>
            <option value="<?= $code ?>" <?= $code === $lang ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if ($invite['role'] === 'admin'): ?>
        <p class="muted"><?= e(t('Étape suivante : la double authentification, obligatoire pour les administrateurs. Gardez votre téléphone à portée de main.')) ?></p>
    <?php endif; ?>
    <button type="submit"><?= e(t('Créer mon compte')) ?></button>
</form>
<?php
Layout::authPage(t('Créer votre compte'), (string) ob_get_clean());
