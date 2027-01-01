<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Backup;
use Belsign\Branding;
use Belsign\I18n;
use Belsign\Nav;
use Belsign\Settings;
use Belsign\Updater;

$user = Auth::requireRole('admin');
$errors = [];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif ($action === 'backup') {
        // Sauvegarde creee a la demande puis telechargee (elle reste aussi
        // dans storage/backups/, avec la rotation habituelle).
        try {
            $backup = Backup::create();
            $name = basename($backup['path']);
            header('Content-Type: ' . (str_ends_with($name, '.zip') ? 'application/zip' : 'application/gzip'));
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . filesize($backup['path']));
            header('Cache-Control: no-store');
            readfile($backup['path']);
            exit;
        } catch (Throwable $e) {
            error_log('Sauvegarde : ' . $e->getMessage());
            $errors[] = t('La sauvegarde a échoué. Vérifiez l\'espace disque et les droits d\'écriture sur storage/.');
        }
    } elseif ($action === 'keep' && in_array((int) ($_POST['keep'] ?? 0), Backup::KEEP_CHOICES, true)) {
        Settings::set('backup_keep', (string) (int) $_POST['keep']);
        $notice = t('Réglage enregistré. Il s\'appliquera à la prochaine sauvegarde.');
    } elseif ($action === 'check') {
        Updater::latest(true);
        header('Location: /admin/systeme.php');
        exit;
    } elseif ($action === 'update') {
        try {
            $result = Updater::apply((array) Updater::latest(true));
            $_SESSION['flash_update'] = $result;
            header('Location: /admin/systeme.php');
            exit;
        } catch (Throwable $e) {
            error_log('Mise a jour : ' . $e->getMessage());
            $errors[] = t('La mise à jour a échoué : {raison}', ['raison' => $e->getMessage()]);
        }
    }
}

$updated = $_SESSION['flash_update'] ?? null;
unset($_SESSION['flash_update']);
$latest = Updater::latest();
$newer = Updater::isNewer($latest);
$problems = $newer ? Updater::problems() : [];
$backups = Backup::all();
$backupSize = array_sum(array_map('filesize', $backups));
$size = static fn (float $bytes): string => $bytes >= 1073741824 ? round($bytes / 1073741824, 1) . ' ' . t('Go') : max(1, (int) round($bytes / 1048576)) . ' ' . t('Mo');
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Sauvegarde et mises à jour')) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium">
        <h1><?= e(t('Réglages')) ?></h1>
        <nav class="tabs" aria-label="<?= e(t('Réglages')) ?>">
            <a href="/admin/reglages.php"><?= e(t('Personnalisation')) ?></a>
            <a href="/admin/systeme.php" aria-current="page"><?= e(t('Sauvegarde et mises à jour')) ?></a>
        </nav>

        <?php if ($updated !== null): ?>
            <div class="success-banner">
                <?= e(t('Mise à jour vers la version {version} terminée ({n} fichiers). Une sauvegarde a été faite juste avant : {sauvegarde}.', [
                    'version' => $updated['version'], 'n' => $updated['files'], 'sauvegarde' => $updated['backup'],
                ])) ?>
            </div>
        <?php endif; ?>
        <?php if ($notice !== null): ?>
            <div class="success-banner"><?= e($notice) ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endforeach; ?>

        <div class="settings-form">
            <section class="card settings-section">
                <h2><?= e(t('Mises à jour')) ?></h2>
                <p class="muted"><?= e(t('Version installée : {version}', ['version' => BELSIGN_VERSION])) ?></p>

                <?php if ($latest === null): ?>
                    <p class="muted"><?= e(t('Impossible de vérifier les mises à jour pour le moment (GitHub injoignable depuis le serveur).')) ?></p>
                <?php elseif (!$newer): ?>
                    <p><span class="dash-status--ok">✓ <?= e(t('Belsign est à jour.')) ?></span></p>
                <?php else: ?>
                    <div class="update-box">
                        <p><strong><?= e(t('La version {version} est disponible.', ['version' => $latest['version']])) ?></strong>
                            <a href="<?= e($latest['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('Voir les nouveautés')) ?></a></p>
                        <?php if ($latest['notes'] !== ''): ?>
                            <pre class="release-notes"><?= e($latest['notes']) ?></pre>
                        <?php endif; ?>
                        <?php if ($problems !== []): ?>
                            <?php foreach ($problems as $problem): ?>
                                <div class="error"><?= e($problem) ?></div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="muted"><?= e(t('Une sauvegarde complète est faite automatiquement avant la mise à jour. Vos données et votre configuration ne sont pas modifiées.')) ?></p>
                            <form method="post" data-confirm="<?= e(t('Mettre à jour vers la version {version} maintenant ?', ['version' => $latest['version']])) ?>">
                                <?= Auth::csrfField() ?>
                                <input type="hidden" name="action" value="update">
                                <button type="submit"><?= e(t('Mettre à jour maintenant')) ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="post" class="inline-settings">
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="action" value="check">
                    <button type="submit" class="button--secondary"><?= e(t('Vérifier maintenant')) ?></button>
                    <?php if ($latest !== null): ?>
                        <span class="muted"><?= e(t('Dernière vérification : {date}', ['date' => format_date(date('Y-m-d', $latest['checked_at'])) . ' ' . date('H:i', $latest['checked_at'])])) ?></span>
                    <?php endif; ?>
                </form>
            </section>

            <section class="card settings-section">
                <h2><?= e(t('Sauvegarde')) ?></h2>
                <p class="muted"><?= e(t('Archive complète : base de données, PDF signés, signatures et logos. Conservez-la en lieu sûr, hors du serveur : elle contient des données personnelles.')) ?></p>
                <?php if ($backups !== []): ?>
                    <p class="muted"><?= e(t('{n} sauvegarde(s) sur le serveur ({taille}), la plus récente : {nom}.', ['n' => count($backups), 'taille' => $size($backupSize), 'nom' => basename($backups[0])])) ?></p>
                <?php endif; ?>
                <form method="post">
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="action" value="backup">
                    <button type="submit"><?= e(t('Télécharger une sauvegarde')) ?></button>
                </form>
                <form method="post" class="inline-settings">
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="action" value="keep">
                    <label for="keep"><?= e(t('Sauvegardes à conserver')) ?></label>
                    <select id="keep" name="keep">
                        <?php foreach (Backup::KEEP_CHOICES as $n): ?>
                            <option value="<?= $n ?>" <?= $n === Backup::keep() ? 'selected' : '' ?>><?= $n ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="button--secondary"><?= e(t('Enregistrer')) ?></button>
                </form>
                <p class="muted"><?= e(t('Chaque sauvegarde contient tous les PDF. Au-delà de ce nombre, les plus anciennes sont supprimées du serveur.')) ?></p>
            </section>
        </div>
    </div>
    <script nonce="<?= e(csp_nonce()) ?>">
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (!window.confirm(form.getAttribute('data-confirm'))) { e.preventDefault(); return; }
                var button = form.querySelector('button[type=submit]');
                button.disabled = true;
                button.textContent = <?= json_encode(t('Mise à jour en cours…'), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
            });
        });
    </script>
</body>
</html>
