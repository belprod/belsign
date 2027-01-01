<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Branding;
use Belsign\I18n;
use Belsign\Invitations;
use Belsign\Nav;
use Belsign\Tokens;
use Belsign\UserRepository;

$user = Auth::requireRole('admin');

// Invitation en attente : annuler ou renvoyer.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
    $inviteId = (int) ($_POST['invite_id'] ?? 0);
    $invite = null;

    foreach (Tokens::pendingInvites() as $row) {
        if ((int) $row['id'] === $inviteId) {
            $invite = $row;
        }
    }

    if ($invite !== null && ($_POST['action'] ?? '') === 'cancel') {
        Tokens::revoke($inviteId);
    } elseif ($invite !== null && ($_POST['action'] ?? '') === 'resend') {
        $stmt = \Belsign\Db::connection()->prepare('SELECT role, lang FROM tokens WHERE id = ?');
        $stmt->execute([$inviteId]);
        $data = $stmt->fetch();
        $_SESSION['flash_invite'] = Invitations::send($invite['email'], (string) $data['role'], $data['lang'] ?? null, (int) $user['id']);
    }

    header('Location: /admin/utilisateurs.php');
    exit;
}

$users = UserRepository::all();
$invites = Tokens::pendingInvites();
$flash = $_SESSION['flash_invite'] ?? null;
unset($_SESSION['flash_invite']);
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Utilisateurs')) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium">
        <div class="page-head">
            <h1><?= e(t('Utilisateurs')) ?></h1>
            <div class="page-head__actions">
                <a class="button" href="/admin/utilisateur-form.php"><?= e(t('Inviter quelqu\'un')) ?></a>
            </div>
        </div>

        <?php if ($flash !== null): ?>
            <div class="<?= $flash['sent'] ? 'success-banner' : 'error' ?>">
                <?= e($flash['sent']
                    ? t('Invitation envoyée à {email}.', ['email' => $flash['email']])
                    : t('L\'email n\'a pas pu être envoyé à {email}.', ['email' => $flash['email']])) ?>
            </div>
            <details class="link-fallback" <?= $flash['sent'] ? '' : 'open' ?>>
                <summary><?= e(t('Lien d\'invitation à transmettre vous-même (valable 7 jours)')) ?></summary>
                <input type="text" value="<?= e($flash['link']) ?>" readonly>
            </details>
        <?php endif; ?>

        <div class="table-wrap">
            <table class="table-cards">
                <thead>
                    <tr>
                        <th><?= e(t('Email')) ?></th>
                        <th><?= e(t('Rôle')) ?></th>
                        <th><?= e(t('Statut')) ?></th>
                        <th><?= e(t('Double authentification')) ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                        <tr>
                            <td class="table-cards__title" data-label=""><?= e($row['email']) ?><?= (int) $row['id'] === (int) $user['id'] ? ' ' . e(t('(vous)')) : '' ?></td>
                            <td data-label="<?= e(t('Rôle')) ?>"><?= e($row['role'] === 'admin' ? t('Administrateur') : t('Utilisateur')) ?></td>
                            <td data-label="<?= e(t('Statut')) ?>"><?= e($row['active'] ? t('Actif') : t('Inactif')) ?></td>
                            <td data-label="<?= e(t('Double authentification')) ?>"><?= empty($row['totp_enabled_at']) ? '—' : '✓' ?></td>
                            <td class="table-cards__actions" data-label=""><a href="/admin/utilisateur-form.php?id=<?= (int) $row['id'] ?>"><?= e(t('Modifier')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($invites !== []): ?>
            <h2 class="section-title"><?= e(t('Invitations en attente')) ?></h2>
            <div class="table-wrap">
                <table class="table-cards">
                    <thead>
                        <tr>
                            <th><?= e(t('Email')) ?></th>
                            <th><?= e(t('Rôle')) ?></th>
                            <th><?= e(t('Expire le')) ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invites as $invite): ?>
                            <tr>
                                <td class="table-cards__title" data-label=""><?= e($invite['email']) ?></td>
                                <td data-label="<?= e(t('Rôle')) ?>"><?= e($invite['role'] === 'admin' ? t('Administrateur') : t('Utilisateur')) ?></td>
                                <td data-label="<?= e(t('Expire le')) ?>"><?= e(format_date($invite['expires_at'])) ?></td>
                                <td class="table-cards__actions" data-label="">
                                    <form method="post" class="inline-form">
                                        <?= Auth::csrfField() ?>
                                        <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                                        <button type="submit" name="action" value="resend" class="link-button"><?= e(t('Renvoyer')) ?></button>
                                        <button type="submit" name="action" value="cancel" class="link-button"><?= e(t('Annuler')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
