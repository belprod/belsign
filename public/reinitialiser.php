<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\I18n;
use Belsign\Layout;
use Belsign\Tokens;
use Belsign\UserRepository;

header('Referrer-Policy: no-referrer');

$tokenValue = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$token = Tokens::find('reset', $tokenValue);
$user = $token !== null ? UserRepository::find((int) $token['user_id']) : null;

if ($user === null || !$user['active']) {
    Layout::authPage(t('Lien expiré'), '<h1>' . e(t('Lien expiré')) . '</h1>'
        . '<p class="muted">' . e(t('Ce lien n\'est plus valable : il a déjà été utilisé ou a expiré (1 heure). Faites une nouvelle demande.')) . '</p>'
        . '<p><a class="button" href="/mot-de-passe-oublie.php">' . e(t('Nouvelle demande')) . '</a></p>');
    exit;
}

if (!I18n::valid($_GET['lang'] ?? null)) {
    I18n::set($user['lang'] ?? null);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif (($passwordError = Auth::passwordError($password)) !== null) {
        $errors[] = $passwordError;
    } elseif ($password !== (string) ($_POST['password_confirm'] ?? '')) {
        $errors[] = t('Les deux mots de passe ne correspondent pas.');
    } elseif (Tokens::consume((int) $token['id'])) {
        // Ferme aussi toutes les sessions ouvertes de ce compte.
        UserRepository::setPassword((int) $user['id'], $password);
        header('Location: /login.php?info=password');
        exit;
    }
}

ob_start();
?>
<h1><?= e(t('Nouveau mot de passe')) ?></h1>
<p class="muted"><?= e(t('Compte : {email}', ['email' => $user['email']])) ?></p>
<?php foreach ($errors as $error): ?>
    <div class="error"><?= e($error) ?></div>
<?php endforeach; ?>
<form method="post" novalidate>
    <?= Auth::csrfField() ?>
    <input type="hidden" name="token" value="<?= e($tokenValue) ?>">
    <input type="email" name="email" value="<?= e($user['email']) ?>" autocomplete="username" hidden>
    <label for="password"><?= e(t('Nouveau mot de passe')) ?> <span class="muted">· <?= e(t('12 caractères minimum')) ?></span></label>
    <input type="password" id="password" name="password" autocomplete="new-password" maxlength="72" required autofocus>
    <label for="password_confirm"><?= e(t('Confirmer le mot de passe')) ?></label>
    <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" maxlength="72" required>
    <button type="submit"><?= e(t('Enregistrer le mot de passe')) ?></button>
</form>
<?php
Layout::authPage(t('Nouveau mot de passe'), (string) ob_get_clean());
