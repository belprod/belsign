<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Layout;

// Second temps de la connexion : code de l'application (ou code de secours).
$user = Auth::pendingUser();

if ($user === null || empty($user['totp_enabled_at'])) {
    header('Location: /login.php?info=expired');
    exit;
}

$error = null;
$recovery = isset($_GET['secours']) || isset($_POST['recovery']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = t('Votre session a expiré, veuillez réessayer.');
    } elseif (Auth::isLocked('2fa:' . $user['id'], Auth::clientIp())) {
        $error = Auth::lockedMessage();
    } elseif (Auth::verifySecondFactor($user, (string) ($_POST['code'] ?? ''))) {
        Auth::completeLogin($user);
        header('Location: /index.php');
        exit;
    } else {
        $error = $recovery ? t('Code de secours incorrect ou déjà utilisé.') : t('Code incorrect. Vérifiez l\'heure de votre téléphone et réessayez.');
    }
}

ob_start();
?>
<h1><?= e(t('Vérification')) ?></h1>
<?php if ($recovery): ?>
    <p class="muted"><?= e(t('Saisissez l\'un de vos codes de secours. Chaque code ne fonctionne qu\'une fois.')) ?></p>
<?php else: ?>
    <p class="muted"><?= e(t('Saisissez le code à 6 chiffres affiché dans votre application d\'authentification.')) ?></p>
<?php endif; ?>
<?php if ($error !== null): ?>
    <div class="error"><?= e($error) ?></div>
<?php endif; ?>
<form method="post" novalidate>
    <?= Auth::csrfField() ?>
    <?php if ($recovery): ?>
        <input type="hidden" name="recovery" value="1">
        <label for="code"><?= e(t('Code de secours')) ?></label>
        <input type="text" id="code" name="code" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="xxxxx-xxxxx" required autofocus>
    <?php else: ?>
        <label for="code"><?= e(t('Code')) ?></label>
        <input type="text" id="code" name="code" class="otp-input" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" placeholder="123456" required autofocus>
    <?php endif; ?>
    <button type="submit"><?= e(t('Valider')) ?></button>
</form>
<p class="auth-link">
    <?php if ($recovery): ?>
        <a href="/verification.php"><?= e(t('Utiliser le code de l\'application')) ?></a>
    <?php else: ?>
        <a href="/verification.php?secours=1"><?= e(t('Téléphone indisponible ? Utiliser un code de secours')) ?></a>
    <?php endif; ?>
    · <a href="/logout.php"><?= e(t('Annuler')) ?></a>
</p>
<?php
Layout::authPage(t('Vérification'), (string) ob_get_clean());
