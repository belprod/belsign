<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Layout;

if (Auth::user() !== null) {
    header('Location: /index.php');
    exit;
}

$error = null;
$email = '';
$notice = match ($_GET['info'] ?? '') {
    'password' => t('Votre mot de passe a été modifié. Vous pouvez vous connecter.'),
    'expired' => t('Le délai est dépassé, veuillez vous reconnecter.'),
    default => null,
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = t('Votre session a expiré, veuillez réessayer.');
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            $error = t('Veuillez renseigner votre identifiant et votre mot de passe.');
        } else {
            $locked = Auth::isLocked(Auth::loginIdentifier($email), Auth::clientIp());
            $result = $locked ? false : Auth::attempt($email, $password);

            if ($result !== false) {
                $target = ['ok' => '/index.php', 'verify' => '/verification.php', 'setup' => '/double-authentification.php'][$result];
                header('Location: ' . $target);
                exit;
            }

            $error = $locked ? Auth::lockedMessage() : t('Identifiant ou mot de passe incorrect.');
        }
    }
}

ob_start();
?>
<?php if ($notice !== null): ?>
    <div class="success-banner"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($error !== null): ?>
    <div class="error"><?= e($error) ?></div>
<?php endif; ?>
<form method="post" novalidate>
    <?= Auth::csrfField() ?>
    <label for="email"><?= e(t('Identifiant')) ?></label>
    <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    <label for="password"><?= e(t('Mot de passe')) ?></label>
    <input type="password" id="password" name="password" autocomplete="current-password" required>
    <button type="submit"><?= e(t('Se connecter')) ?></button>
</form>
<p class="auth-link"><a href="/mot-de-passe-oublie.php"><?= e(t('Mot de passe oublié ?')) ?></a></p>
<?php
Layout::authPage(t('Connexion'), (string) ob_get_clean());
