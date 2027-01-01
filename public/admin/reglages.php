<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\AutoDelete;
use Belsign\Branding;
use Belsign\Nav;
use Belsign\Retention;
use Belsign\Settings;

$user = Auth::requireRole('admin');

$errors = [];
$saved = isset($_GET['saved']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } else {
        $name = trim((string) ($_POST['app_name'] ?? ''));
        $accent = strtolower(trim((string) ($_POST['accent_color'] ?? '')));

        if (mb_strlen($name) > 60) {
            $errors[] = t('Le nom de l\'application ne doit pas dépasser 60 caractères.');
        }

        $years = Retention::validYears(trim((string) ($_POST['retention_years'] ?? '')));
        $contact = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['privacy_contact'] ?? '')) ?? '');

        if ($years === null) {
            $errors[] = t('Durée de conservation : indiquez un nombre d\'années entre 1 et {max}.', ['max' => Retention::MAX_YEARS]);
        }

        $autoDelete = isset($_POST['auto_delete']);
        $copyEmail = $autoDelete && isset($_POST['auto_delete_copy']) ? trim((string) ($_POST['auto_delete_email'] ?? '')) : null;

        if ($copyEmail !== null && !filter_var($copyEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = t('Copie avant suppression : adresse email invalide.');
        }

        if (mb_strlen($contact) > 200) {
            $errors[] = t('Le contact pour les données personnelles ne doit pas dépasser 200 caractères.');
        }

        if (!Branding::isHexColor($accent)) {
            $errors[] = t('Couleur invalide.');
        }

        // Images traitees seulement si le reste du formulaire est valide.
        foreach ($errors === [] ? ['logo', 'icon'] : [] as $type) {
            if (($_POST['remove_' . $type] ?? '') === '1') {
                Branding::removeImage($type);
            }

            $upload = $_FILES[$type] ?? null;

            if ($upload !== null && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
                $error = Branding::storeImage($type, $upload);

                if ($error !== null) {
                    $errors[] = ($type === 'logo' ? t('Logo') : t('Icône d\'onglet')) . ' : ' . $error;
                }
            }
        }

        if ($errors === []) {
            Settings::set('app_name', $name !== '' ? $name : null);
            Settings::set('accent_color', $accent !== Branding::DEFAULT_ACCENT ? $accent : null);

            Settings::set('retention_years', (string) $years);
            Settings::set('retention_reminder', isset($_POST['retention_reminder']) ? '1' : null);
            Settings::set('auto_delete', $autoDelete ? '1' : null);
            Settings::set('auto_delete_email', $copyEmail);
            Settings::set('privacy_contact', $contact !== '' ? $contact : null);

            if (\Belsign\I18n::valid($_POST['default_lang'] ?? null)) {
                Settings::set('lang', (string) $_POST['default_lang']);
            }
            header('Location: /admin/reglages.php?saved=1');
            exit;
        }
    }
}

$presets = ['#0a0a0a', '#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#16a34a', '#0d9488'];
$accent = Branding::accent();
$logo = Branding::imageUrl('logo');
$icon = Branding::imageUrl('icon');
$expired = Retention::count('expired');
// Saisie gardee si le formulaire est refuse.
$posted = $errors !== [];
$autoDeleteOn = $posted ? isset($_POST['auto_delete']) : AutoDelete::enabled();
$copyOn = $posted ? isset($_POST['auto_delete_copy']) : AutoDelete::copyEmail() !== null;
$copyAddress = $posted ? (string) ($_POST['auto_delete_email'] ?? '') : (AutoDelete::copyEmail() ?? (string) $user['email']);
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Personnalisation')) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium">
        <h1><?= e(t('Réglages')) ?></h1>
        <nav class="tabs" aria-label="<?= e(t('Réglages')) ?>">
            <a href="/admin/reglages.php" aria-current="page"><?= e(t('Personnalisation')) ?></a>
            <a href="/admin/systeme.php"><?= e(t('Sauvegarde et mises à jour')) ?></a>
        </nav>

        <?php if ($saved): ?>
            <div class="success-banner"><?= e(t('Réglages enregistrés.')) ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endforeach; ?>

        <form method="post" enctype="multipart/form-data" class="settings-form">
            <?= Auth::csrfField() ?>

            <section class="card settings-section">
                <h2><?= e(t('Nom de l\'application')) ?></h2>
                <p class="muted"><?= e(t('Affiché dans le menu (si aucun logo), l\'onglet du navigateur et les emails.')) ?></p>
                <input type="text" name="app_name" aria-label="<?= e(t('Nom de l\'application')) ?>" maxlength="60"
                       value="<?= e((string) Settings::get('app_name', '')) ?>"
                       placeholder="<?= e((string) config('app.name', 'Belsign')) ?>">
            </section>

            <section class="card settings-section">
                <h2><?= e(t('Langue par défaut')) ?></h2>
                <p class="muted"><?= e(t('Langue de l\'interface pour les personnes qui n\'en ont pas choisi, et des nouveaux modèles. Chacun peut changer la sienne (FR / EN dans le menu).')) ?></p>
                <select name="default_lang" aria-label="<?= e(t('Langue par défaut')) ?>">
                    <?php foreach (\Belsign\I18n::LANGS as $code => $label): ?>
                        <option value="<?= $code ?>" <?= $code === (string) Settings::get('lang', 'fr') ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </section>

            <section class="card settings-section" id="conservation">
                <h2><?= e(t('Conservation et données personnelles')) ?></h2>
                <label for="retention_years"><?= e(t('Durée de conservation après la fin d\'une autorisation (en années)')) ?></label>
                <p class="muted"><?= e(t('Valeur par défaut, modifiable dans chaque modèle. Les documents signés gardent la durée prévue le jour de la signature.')) ?></p>
                <input type="number" id="retention_years" name="retention_years" class="input-years" min="1" max="<?= Retention::MAX_YEARS ?>" value="<?= Retention::defaultYears() ?>" required>
                <div class="checkbox-field">
                    <input type="checkbox" id="retention_reminder" name="retention_reminder" value="1" <?= \Belsign\RetentionReminder::enabled() ? 'checked' : '' ?>>
                    <label for="retention_reminder"><?= e(t('Prévenir les administrateurs par email quand des documents sont à supprimer')) ?></label>
                </div>
                <p class="muted"><?= e(t('Une fois par mois au plus, sans nom de personne.')) ?></p>
                <div class="checkbox-field">
                    <input type="checkbox" id="auto_delete" name="auto_delete" value="1" <?= $autoDeleteOn ? 'checked' : '' ?>>
                    <label for="auto_delete"><?= e(t('Supprimer automatiquement les documents dont la durée de conservation est passée')) ?></label>
                </div>
                <p class="muted"><?= e(t('Chaque jour, juste après la sauvegarde. Suppression définitive. Les documents gelés ne sont jamais supprimés.')) ?>
                    <?php if ($expired > 0): ?><strong><?= e(t('Documents déjà concernés : {n}.', ['n' => $expired])) ?></strong> <a href="/admin/conservation.php"><?= e(t('Voir la liste')) ?></a><?php endif; ?></p>
                <div id="auto-delete-options" class="sub-options" <?= $autoDeleteOn ? '' : 'hidden' ?>>
                    <div class="checkbox-field">
                        <input type="checkbox" id="auto_delete_copy" name="auto_delete_copy" value="1" <?= $copyOn ? 'checked' : '' ?>>
                        <label for="auto_delete_copy"><?= e(t('Recevoir une copie par email juste avant la suppression')) ?></label>
                    </div>
                    <input type="email" id="auto_delete_email" name="auto_delete_email" aria-label="<?= e(t('Adresse qui reçoit la copie')) ?>" value="<?= e($copyAddress) ?>">
                    <p class="muted"><?= e(t('Si l\'email ne part pas, rien n\'est supprimé.')) ?></p>
                </div>
                <?php if (AutoDelete::enabled() && !\Belsign\RetentionReminder::cronSeen()): ?>
                    <div class="notice"><?= e(t('La suppression automatique ne fonctionne pas : la tâche planifiée de sauvegarde n\'a pas tourné ces 3 derniers jours. Voir la documentation d\'installation.')) ?></div>
                <?php endif; ?>
                <?php if (\Belsign\RetentionReminder::enabled() && !\Belsign\RetentionReminder::cronSeen()): ?>
                    <div class="notice"><?= e(t('Le rappel ne peut pas partir : la tâche planifiée de sauvegarde n\'a pas tourné ces 3 derniers jours. Voir la documentation d\'installation.')) ?></div>
                <?php endif; ?>
                <label for="privacy_contact"><?= e(t('Contact pour les données personnelles')) ?></label>
                <p class="muted"><?= e(t('Indiqué dans le texte des nouveaux modèles : la personne y écrit pour consulter, corriger ou faire effacer ses données. Si vide, le nom du client est utilisé.')) ?></p>
                <input type="text" id="privacy_contact" name="privacy_contact" maxlength="200" value="<?= e((string) Settings::get('privacy_contact', '')) ?>" placeholder="<?= e(t('Ex. : donnees@domaine.fr')) ?>">
            </section>

            <section class="card settings-section">
                <h2><?= e(t('Logo')) ?></h2>
                <p class="muted"><?= e(t('Remplace le nom dans le menu et sur la page de connexion. PNG, JPEG ou WebP, fond transparent de préférence.')) ?></p>
                <div class="settings-image">
                    <div class="settings-image__preview settings-image__preview--logo">
                        <?php if ($logo !== null): ?>
                            <img src="<?= e($logo) ?>" alt="<?= e(t('Logo actuel')) ?>">
                        <?php else: ?>
                            <span class="muted"><?= e(t('Aucun logo')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="settings-image__actions">
                        <input type="file" name="logo" aria-label="<?= e(t('Logo')) ?>" accept="image/png,image/jpeg,image/webp">
                        <?php if ($logo !== null): ?>
                            <label class="checkbox-field"><input type="checkbox" name="remove_logo" value="1"> <?= e(t('Retirer le logo')) ?></label>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="card settings-section">
                <h2><?= e(t('Icône d\'onglet')) ?></h2>
                <p class="muted"><?= e(t('Petite image carrée affichée dans l\'onglet du navigateur. Sinon, le logo est utilisé.')) ?></p>
                <div class="settings-image">
                    <div class="settings-image__preview settings-image__preview--icon">
                        <?php if ($icon !== null): ?>
                            <img src="<?= e($icon) ?>" alt="<?= e(t('Icône actuelle')) ?>">
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </div>
                    <div class="settings-image__actions">
                        <input type="file" name="icon" aria-label="<?= e(t('Icône d\'onglet')) ?>" accept="image/png,image/jpeg,image/webp">
                        <?php if ($icon !== null): ?>
                            <label class="checkbox-field"><input type="checkbox" name="remove_icon" value="1"> <?= e(t('Retirer l\'icône')) ?></label>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="card settings-section">
                <h2><?= e(t('Couleur d\'accent')) ?></h2>
                <p class="muted"><?= e(t('Utilisée pour les boutons principaux et les éléments actifs.')) ?></p>
                <div class="swatches">
                    <?php foreach ($presets as $preset): ?>
                        <button type="button" class="swatch<?= $preset === $accent ? ' is-selected' : '' ?>"
                                data-color="<?= $preset ?>" style="background:<?= $preset ?>"
                                aria-label="<?= e(t('Couleur')) ?> <?= $preset ?>"></button>
                    <?php endforeach; ?>
                    <label class="swatch-custom" title="<?= e(t('Autre couleur')) ?>">
                        <input type="color" name="accent_color" id="accent_color" value="<?= e($accent) ?>">
                        <span><?= e(t('Autre…')) ?></span>
                    </label>
                </div>
                <div class="accent-preview">
                    <span class="button" id="accent-preview"><?= e(t('Bouton principal')) ?></span>
                </div>
            </section>

            <button type="submit" class="settings-submit"><?= e(t('Enregistrer')) ?></button>
        </form>
    </div>
    <script nonce="<?= e(csp_nonce()) ?>">
        (function () {
            var autoDelete = document.getElementById('auto_delete');
            autoDelete.addEventListener('change', function () {
                document.getElementById('auto-delete-options').hidden = !autoDelete.checked;
            });

            var input = document.getElementById('accent_color');
            var preview = document.getElementById('accent-preview');
            var swatches = document.querySelectorAll('.swatch');

            function contrast(hex) {
                var c = [1, 3, 5].map(function (i) {
                    var v = parseInt(hex.substr(i, 2), 16) / 255;
                    return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
                });
                return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2] > 0.45 ? '#0a0a0a' : '#ffffff';
            }

            function apply(hex) {
                input.value = hex;
                preview.style.background = hex;
                preview.style.color = contrast(hex);
                swatches.forEach(function (s) { s.classList.toggle('is-selected', s.getAttribute('data-color') === hex); });
            }

            swatches.forEach(function (s) {
                s.addEventListener('click', function () { apply(s.getAttribute('data-color')); });
            });
            input.addEventListener('input', function () { apply(input.value); });
            apply(input.value);
        })();
    </script>
</body>
</html>
