<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\Layout;
use Belsign\Mailer;
use Belsign\Tokens;
use Belsign\UserRepository;

if (Auth::user() !== null) {
    header('Location: /index.php');
    exit;
}

$sent = false;
$account = null;
$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $ip = Auth::clientIp();

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = t('Votre session a expiré, veuillez réessayer.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = t('Adresse email invalide.');
    } elseif (Auth::isLocked('reset:' . strtolower($email), $ip)) {
        $error = t('Trop de demandes. Réessayez dans quelques minutes.');
    } else {
        // Chaque demande compte, pour limiter les envois.
        Auth::recordFailure('reset:' . strtolower($email), $ip);
        $account = UserRepository::findByEmail($email);
        $sent = true;
    }
}

ob_start();
?>
<h1><?= e(t('Mot de passe oublié')) ?></h1>
<?php if ($sent): ?>
    <div class="success-banner">
        <?= e(t('Si un compte existe pour cette adresse, un email vient de lui être envoyé avec un lien pour choisir un nouveau mot de passe. Le lien est valable 1 heure.')) ?>
    </div>
    <p class="auth-link"><a href="/login.php"><?= e(t('Retour à la connexion')) ?></a></p>
<?php else: ?>
    <p class="muted"><?= e(t('Indiquez l\'adresse email de votre compte : vous recevrez un lien pour choisir un nouveau mot de passe.')) ?></p>
    <?php if ($error !== null): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" novalidate>
        <?= Auth::csrfField() ?>
        <label for="email"><?= e(t('Adresse email')) ?></label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
        <button type="submit"><?= e(t('Envoyer le lien')) ?></button>
    </form>
    <p class="auth-link"><a href="/login.php"><?= e(t('Retour à la connexion')) ?></a></p>
<?php endif; ?>
<?php
Layout::authPage(t('Mot de passe oublié'), (string) ob_get_clean());

// Meme reponse que le compte existe ou non : impossible de deviner quelles
// adresses ont un compte. L'envoi, plus long, se fait une fois la page
// affichee (si l'hebergement le permet), pour que l'attente ne le dise pas.
if ($account !== null && $account['active']) {
    session_write_close();

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    $lang = $account['lang'] ?? null;
    $link = Tokens::url('/reinitialiser.php', ['token' => Tokens::create('reset', $account['email'], ['user_id' => $account['id']])]);

    Mailer::send(
        $account['email'],
        t('Réinitialisation de votre mot de passe {app}', ['app' => Branding::name()], $lang),
        t("Bonjour,\n\nPour choisir un nouveau mot de passe, ouvrez ce lien (valable 1 heure) :\n{lien}\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez simplement cet email : votre mot de passe actuel reste valable.", ['lien' => $link], $lang),
        layout: ['button' => t('Choisir un mot de passe', [], $lang), 'url' => $link, 'lang' => $lang]
    );
}
