<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\Layout;
use Belsign\RecoveryCodes;
use Belsign\Totp;
use Belsign\UserRepository;

/*
 * Configuration de la double authentification, obligatoire pour les
 * administrateurs : a la premiere connexion (session en attente apres le
 * mot de passe), ou pour un administrateur deja connecte qui ne l'a pas
 * encore (installation mise a jour).
 */

// Codes de secours a afficher une seule fois, juste apres l'activation.
if (isset($_SESSION['recovery_display']) && Auth::user() !== null) {
    $codes = (array) $_SESSION['recovery_display'];
    unset($_SESSION['recovery_display']);
    $text = t('Codes de secours {app}', ['app' => Branding::name()]) . "\n\n" . implode("\n", $codes) . "\n";

    ob_start();
    ?>
    <h1><?= e(t('Double authentification activée')) ?></h1>
    <div class="success-banner"><?= e(t('Votre compte est maintenant protégé par la double authentification.')) ?></div>
    <h2 class="auth-subtitle"><?= e(t('Vos codes de secours')) ?></h2>
    <p class="muted">
        <?= e(t('Si vous perdez votre téléphone, chacun de ces codes permet de vous connecter une fois. Conservez-les en lieu sûr (gestionnaire de mots de passe, papier) : ils ne seront plus jamais affichés.')) ?>
    </p>
    <ul class="recovery-codes">
        <?php foreach ($codes as $code): ?>
            <li><code><?= e($code) ?></code></li>
        <?php endforeach; ?>
    </ul>
    <p>
        <a class="button button--secondary" download="belsign-codes-secours.txt"
           href="data:text/plain;charset=utf-8,<?= rawurlencode($text) ?>"><?= e(t('Télécharger les codes (.txt)')) ?></a>
    </p>
    <p><a class="button" href="/index.php"><?= e(t('J\'ai conservé mes codes, continuer')) ?></a></p>
    <?php
    Layout::authPage(t('Double authentification'), (string) ob_get_clean());
    exit;
}

$loggedIn = Auth::user();
$user = $loggedIn !== null ? UserRepository::find((int) $loggedIn['id']) : Auth::pendingUser();

if ($user === null) {
    header('Location: /login.php?info=expired');
    exit;
}

if (!empty($user['totp_enabled_at'])) {
    header('Location: ' . ($loggedIn !== null ? '/index.php' : '/verification.php'));
    exit;
}

// Secret propose, garde en session jusqu'a la confirmation par un code.
$setup = $_SESSION['totp_setup'] ?? null;

if (!is_array($setup) || (int) $setup['user_id'] !== (int) $user['id']) {
    $setup = ['user_id' => (int) $user['id'], 'secret' => Totp::generateSecret()];
    $_SESSION['totp_setup'] = $setup;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = Auth::verifyCsrf($_POST['csrf_token'] ?? null) ? Totp::verify($setup['secret'], (string) ($_POST['code'] ?? '')) : null;

    if ($step === null) {
        Auth::recordFailure('2fa-setup:' . $user['id'], Auth::clientIp());
        $error = t('Code incorrect. Vérifiez que l\'heure de votre téléphone est juste, puis saisissez le code actuellement affiché.');
    } else {
        UserRepository::enableTotp((int) $user['id'], $setup['secret'], $step);
        unset($_SESSION['totp_setup']);
        $codes = RecoveryCodes::regenerate((int) $user['id']);

        if ($loggedIn === null) {
            Auth::completeLogin(UserRepository::find((int) $user['id']));
        }

        $_SESSION['recovery_display'] = $codes;
        header('Location: /double-authentification.php');
        exit;
    }
}

$uri = Totp::uri($setup['secret'], $user['email'], Totp::issuer(Branding::name()));

ob_start();
?>
<h1><?= e(t('Double authentification')) ?></h1>
<p class="muted">
    <?= e(t('Obligatoire pour les administrateurs : en plus du mot de passe, un code à 6 chiffres généré par votre téléphone vous sera demandé à chaque connexion.')) ?>
</p>
<ol class="setup-steps">
    <li>
        <?= e(t('Installez une application d\'authentification si vous n\'en avez pas : Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden…')) ?>
    </li>
    <li>
        <?= e(t('Dans l\'application, ajoutez un compte et scannez ce QR code :')) ?>
        <div class="qr" id="qr" data-uri="<?= e($uri) ?>" role="img" aria-label="<?= e(t('QR code à scanner')) ?>"></div>
        <details class="qr-manual">
            <summary><?= e(t('Impossible de scanner ? Saisir la clé à la main')) ?></summary>
            <p><code class="secret"><?= e(trim(chunk_split($setup['secret'], 4, ' '))) ?></code></p>
            <p class="muted"><?= e(t('Type : basé sur le temps (TOTP), 6 chiffres.')) ?></p>
        </details>
    </li>
    <li><?= e(t('Saisissez le code à 6 chiffres affiché par l\'application :')) ?></li>
</ol>
<?php if ($error !== null): ?>
    <div class="error"><?= e($error) ?></div>
<?php endif; ?>
<form method="post" novalidate>
    <?= Auth::csrfField() ?>
    <label for="code"><?= e(t('Code')) ?></label>
    <input type="text" id="code" name="code" class="otp-input" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" placeholder="123456" required>
    <button type="submit"><?= e(t('Activer la double authentification')) ?></button>
</form>
<p class="auth-link"><a href="/logout.php"><?= e(t('Se déconnecter')) ?></a></p>
<script src="/assets/vendor/qrcode/qrcode.min.js?v=<?= e(BELSIGN_VERSION) ?>"></script>
<script nonce="<?= e(csp_nonce()) ?>">
    (function () {
        var box = document.getElementById('qr');
        var qr = qrcode(0, 'M');
        qr.addData(box.getAttribute('data-uri'));
        qr.make();
        box.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 3, scalable: true });
    })();
</script>
<?php
Layout::authPage(t('Double authentification'), (string) ob_get_clean());
