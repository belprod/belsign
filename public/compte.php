<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\Db;
use Belsign\I18n;
use Belsign\Nav;
use Belsign\RecoveryCodes;
use Belsign\UserRepository;

$current = Auth::requireLogin();
$account = UserRepository::find((int) $current['id']);
$errors = [];
$notice = null;

/** Mot de passe actuel, exige pour toute modification sensible. */
function belsign_check_current_password(int $userId, string $password): bool
{
    $stmt = Db::connection()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$userId]);

    return password_verify($password, (string) $stmt->fetchColumn());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif ($action === 'lang' && I18n::valid($_POST['lang'] ?? null)) {
        Db::connection()->prepare('UPDATE users SET lang = ? WHERE id = ?')->execute([$_POST['lang'], $account['id']]);
        I18n::set((string) $_POST['lang']);
        I18n::remember((string) $_POST['lang']);
        $notice = t('Langue enregistrée.');
    } elseif (Auth::isLocked('account:' . $account['id'], Auth::clientIp())) {
        $errors[] = t('Trop de tentatives. Réessayez dans quelques minutes.');
    } elseif (!belsign_check_current_password((int) $account['id'], (string) ($_POST['current_password'] ?? ''))) {
        Auth::recordFailure('account:' . $account['id'], Auth::clientIp());
        $errors[] = t('Mot de passe actuel incorrect.');
    } elseif ($action === 'password') {
        $password = (string) ($_POST['password'] ?? '');

        if (($passwordError = Auth::passwordError($password)) !== null) {
            $errors[] = $passwordError;
        } elseif ($password !== (string) ($_POST['password_confirm'] ?? '')) {
            $errors[] = t('Les deux mots de passe ne correspondent pas.');
        } else {
            // Ferme les autres sessions du compte, garde celle-ci.
            UserRepository::setPassword((int) $account['id'], $password);
            Auth::refreshPasswordStamp((int) $account['id']);
            $notice = t('Mot de passe modifié. Vos autres sessions ont été déconnectées.');
        }
    } elseif ($action === 'recovery' && !empty($account['totp_enabled_at'])) {
        $_SESSION['recovery_display'] = RecoveryCodes::regenerate((int) $account['id']);
        header('Location: /double-authentification.php');
        exit;
    }
}
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Mon compte')) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($current) ?>
    <div class="container container--medium">
        <h1><?= e(t('Mon compte')) ?></h1>
        <p class="muted"><?= e($account['email']) ?> · <?= e($account['role'] === 'admin' ? t('Administrateur') : t('Utilisateur')) ?></p>

        <?php if ($notice !== null): ?>
            <div class="success-banner"><?= e($notice) ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endforeach; ?>

        <div class="settings-form">
            <section class="card settings-section">
                <h2><?= e(t('Langue')) ?></h2>
                <form method="post" class="inline-settings">
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="action" value="lang">
                    <select name="lang" aria-label="<?= e(t('Langue')) ?>">
                        <?php foreach (I18n::LANGS as $code => $label): ?>
                            <option value="<?= $code ?>" <?= $code === I18n::lang() ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="button--secondary"><?= e(t('Enregistrer')) ?></button>
                </form>
            </section>

            <section class="card settings-section">
                <h2><?= e(t('Mot de passe')) ?></h2>
                <form method="post" novalidate>
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="action" value="password">
                    <input type="email" value="<?= e($account['email']) ?>" autocomplete="username" hidden>
                    <label for="current_password"><?= e(t('Mot de passe actuel')) ?></label>
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                    <label for="password"><?= e(t('Nouveau mot de passe')) ?> <span class="muted">· <?= e(t('12 caractères minimum')) ?></span></label>
                    <input type="password" id="password" name="password" autocomplete="new-password" maxlength="72" required>
                    <label for="password_confirm"><?= e(t('Confirmer le mot de passe')) ?></label>
                    <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" maxlength="72" required>
                    <button type="submit" class="button--secondary"><?= e(t('Changer le mot de passe')) ?></button>
                </form>
            </section>

            <?php if (!empty($account['totp_enabled_at'])): ?>
                <section class="card settings-section">
                    <h2><?= e(t('Double authentification')) ?></h2>
                    <p class="muted">
                        <?= e(t('Activée le {date}. Codes de secours restants : {n}.', [
                            'date' => format_date($account['totp_enabled_at']),
                            'n' => RecoveryCodes::remaining((int) $account['id']),
                        ])) ?>
                    </p>
                    <form method="post" novalidate>
                        <?= Auth::csrfField() ?>
                        <input type="hidden" name="action" value="recovery">
                        <label for="current_password_recovery"><?= e(t('Mot de passe actuel')) ?></label>
                        <input type="password" id="current_password_recovery" name="current_password" autocomplete="current-password" required>
                        <button type="submit" class="button--secondary"><?= e(t('Générer de nouveaux codes de secours')) ?></button>
                    </form>
                </section>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
