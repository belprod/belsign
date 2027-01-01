<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\Nav;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\Layout;
use Belsign\ModelRepository;

$user = Auth::requireLogin();

$slug = (string) ($_GET['modele'] ?? '');
$model = $slug !== '' ? ModelRepository::findBySlug($slug) : null;

if ($model === null) {
    header('Location: /app/choix-modele.php');
    exit;
}

$fields = $model['fields_definition'];

/** Date reelle au format AAAA-MM-JJ (celui des champs date du navigateur). */
function belsign_valid_date(string $value): bool
{
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value && (int) $date->format('Y') >= 1900 && (int) $date->format('Y') <= 2200;
}
$values = [];

foreach ($fields as $field) {
    $values[$field['key']] = $field['type'] === 'checkbox' ? false : '';
}

/*
 * Pre-remplissage par session de tournage : client, lieu, date et support
 * sont repris du document precedent (meme journee, meme lieu). La date du
 * jour est proposee par defaut.
 */
const BELSIGN_SESSION_FIELDS = ['client', 'lieu', 'date_autorisation', 'support_diffusion'];

if (isset($_GET['vider'])) {
    unset($_SESSION['belsign_prefill']);
}

$prefill = (array) ($_SESSION['belsign_prefill'] ?? []);
$prefilled = [];

foreach (BELSIGN_SESSION_FIELDS as $key) {
    if (!array_key_exists($key, $values)) {
        continue;
    }

    if (($prefill[$key] ?? '') !== '') {
        $values[$key] = (string) $prefill[$key];
        $prefilled[] = $key;
    } elseif ($key === 'date_autorisation') {
        $values[$key] = date('Y-m-d');
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors['_csrf'] = t('Votre session a expiré, veuillez réessayer.');
    } else {
        foreach ($fields as $field) {
            $key = $field['key'];
            $values[$key] = $field['type'] === 'checkbox'
                ? isset($_POST[$key])
                : trim((string) ($_POST[$key] ?? ''));
        }

        foreach ($fields as $field) {
            $key = $field['key'];
            $condition = $field['condition'] ?? null;

            if ($condition !== null && empty($values[$condition])) {
                continue;
            }

            if (!empty($field['required']) && $field['type'] !== 'checkbox' && $values[$key] === '') {
                $errors[$key] = t('Ce champ est obligatoire.');
            } elseif ($field['type'] === 'email' && $values[$key] !== '' && !filter_var($values[$key], FILTER_VALIDATE_EMAIL)) {
                $errors[$key] = t('Adresse email invalide.');
            } elseif ($field['type'] === 'date' && $values[$key] !== '' && !belsign_valid_date((string) $values[$key])) {
                // Verifie cote serveur : la date sert aussi a nommer le PDF.
                $errors[$key] = t('Date invalide.');
            } elseif ($field['type'] !== 'checkbox' && mb_strlen((string) $values[$key]) > 200) {
                $errors[$key] = t('200 caractères maximum.');
            }
        }

        // Age verifie des que la date de naissance est demandee : un mineur ne
        // peut pas signer seul comme un adulte.
        $birth = (string) ($values['date_naissance'] ?? '');

        if ($birth !== '' && !isset($errors['date_naissance'])) {
            $signedOn = belsign_valid_date((string) ($values['date_autorisation'] ?? '')) ? (string) $values['date_autorisation'] : date('Y-m-d');
            $adultOn = (new \DateTimeImmutable($birth))->modify('+18 years')->format('Y-m-d');

            if ($birth > date('Y-m-d')) {
                $errors['date_naissance'] = t('Date invalide.');
            } elseif ($adultOn > min($signedOn, date('Y-m-d')) && empty($values['mineur'])) {
                if (array_key_exists('mineur', $values)) {
                    $errors['mineur'] = t('D\'après sa date de naissance, la personne est mineure : cochez cette case et renseignez son représentant légal.');
                } else {
                    $errors['date_naissance'] = t('La personne est mineure, et ce modèle ne prévoit pas la signature des représentants légaux. Utilisez un autre modèle.');
                }
            }
        }

        if ($errors === []) {
            $mineur = (bool) ($values['mineur'] ?? false);

            $documentId = DocumentRepository::create([
                'model_id' => $model['id'],
                'client' => (string) ($values['client'] ?? ''),
                'nom' => (string) ($values['nom'] ?? ''),
                'prenom' => (string) ($values['prenom'] ?? ''),
                'date_autorisation' => (string) ($values['date_autorisation'] ?? ''),
                'lieu' => ($values['lieu'] ?? '') !== '' ? (string) $values['lieu'] : null,
                'domicile' => ($values['domicile'] ?? '') !== '' ? (string) $values['domicile'] : null,
                'email' => ($values['email'] ?? '') !== '' ? (string) $values['email'] : null,
                'telephone' => ($values['telephone'] ?? '') !== '' ? (string) $values['telephone'] : null,
                'date_naissance' => ($values['date_naissance'] ?? '') !== '' ? (string) $values['date_naissance'] : null,
                'lieu_naissance' => ($values['lieu_naissance'] ?? '') !== '' ? (string) $values['lieu_naissance'] : null,
                'support_diffusion' => ($values['support_diffusion'] ?? '') !== '' ? (string) $values['support_diffusion'] : null,
                'mineur' => $mineur,
                'representant1_nom' => $mineur ? (string) ($values['representant1_nom'] ?? '') : null,
                'representant1_prenom' => $mineur ? (string) ($values['representant1_prenom'] ?? '') : null,
                'representant2_nom' => $mineur && ($values['representant2_nom'] ?? '') !== ''
                    ? (string) $values['representant2_nom'] : null,
                'representant2_prenom' => $mineur && ($values['representant2_prenom'] ?? '') !== ''
                    ? (string) $values['representant2_prenom'] : null,
                'created_by' => $user['id'],
            ]);

            // Le texte que la personne va lire et signer ne changera plus.
            DocumentPresenter::frozenModel((array) DocumentRepository::find($documentId), $model);

            // Memorise les informations de la session de tournage.
            foreach (BELSIGN_SESSION_FIELDS as $key) {
                if (($values[$key] ?? '') !== '') {
                    $_SESSION['belsign_prefill'][$key] = (string) $values[$key];
                }
            }

            header('Location: /app/signature.php?document=' . $documentId);
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($model['name']) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::signing() ?>
    <div class="container">
        <p class="step-indicator"><?= e(t('Étape 2 sur 4 — Renseignez le document')) ?></p>
        <h1><?= e($model['name']) ?></h1>

        <?php if ($prefilled !== [] && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
            <p class="prefill-note">
                <?= e(t('Informations du tournage reprises du document précédent.')) ?>
                <a href="/app/nouveau-document.php?modele=<?= e(rawurlencode($model['slug'])) ?>&amp;vider=1"><?= e(t('Vider')) ?></a>
            </p>
        <?php endif; ?>
        <?php if (isset($errors['_csrf'])): ?>
            <div class="error"><?= e($errors['_csrf']) ?></div>
        <?php endif; ?>
        <form method="post" novalidate autocomplete="off" <?= Layout::sessionGuard() ?>>
            <?= Auth::csrfField() ?>
            <?php foreach ($fields as $field): ?>
                <?php
                $key = $field['key'];
                $aria = (!empty($field['required']) ? ' aria-required="true"' : '')
                    . (isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="erreur-' . e($key) . '"' : '');
                ?>
                <div class="<?= $field['type'] === 'checkbox' ? 'checkbox-field' : 'field' ?>"
                     <?php if (isset($field['condition'])): ?>data-condition="<?= e($field['condition']) ?>"<?php endif; ?>>
                    <?php if ($field['type'] === 'checkbox'): ?>
                        <input type="checkbox" id="<?= e($key) ?>" name="<?= e($key) ?>"
                               <?= !empty($values[$key]) ? 'checked' : '' ?><?= $aria ?>>
                        <label for="<?= e($key) ?>"><?= e(\Belsign\FieldCatalog::formLabel($field)) ?></label>
                    <?php else: ?>
                        <label for="<?= e($key) ?>"><?= e(\Belsign\FieldCatalog::formLabel($field)) ?></label>
                        <input type="<?= e($field['type']) ?>" id="<?= e($key) ?>" name="<?= e($key) ?>"
                               value="<?= e((string) ($values[$key] ?? '')) ?>" maxlength="200" autocomplete="off"<?= $aria ?>>
                    <?php endif; ?>
                    <?php if (isset($errors[$key])): ?>
                        <div class="error" id="erreur-<?= e($key) ?>"><?= e($errors[$key]) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <button type="submit"><?= e(t('Continuer vers la signature')) ?></button>
        </form>
        <script nonce="<?= e(csp_nonce()) ?>">
            document.querySelectorAll('[data-condition]').forEach(function (group) {
                var toggle = document.getElementById(group.getAttribute('data-condition'));
                if (!toggle) {
                    return;
                }
                var sync = function () { group.hidden = !toggle.checked; };
                toggle.addEventListener('change', sync);
                sync();
            });
            var firstError = document.querySelector('[aria-invalid]');
            if (firstError) { firstError.focus(); }
        </script>
        <?= Layout::script('session') ?>
    </div>
</body>
</html>
