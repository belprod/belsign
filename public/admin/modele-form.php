<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\FieldCatalog;
use Belsign\ModelRepository;
use Belsign\ModelTemplates;
use Belsign\Nav;
use Belsign\Retention;

$user = Auth::requireRole('admin');

/**
 * Identifiant technique d'un modele (utilise dans les URLs du parcours
 * de signature). Jamais montre ni saisi par l'administrateur : deduit du
 * nom, translittere (Île -> ile) et rendu unique par un suffixe.
 */
function belsign_unique_slug(string $name): string
{
    $ascii = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()')?->transliterate($name) ?? strtolower($name);
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', $ascii) ?? '', '-');
    $base = $base !== '' ? $base : 'modele';
    $slug = $base;

    for ($i = 2; ModelRepository::slugExists($slug); $i++) {
        $slug = $base . '-' . $i;
    }

    return $slug;
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$model = $id !== null ? ModelRepository::find($id) : null;

if ($id !== null && $model === null) {
    header('Location: /admin/modeles.php');
    exit;
}

if ($model !== null && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        ModelRepository::delete((int) $model['id']);
        $_SESSION['flash_models'] = t('Modèle « {nom} » supprimé.', ['nom' => $model['name']]);
    }

    header('Location: /admin/modeles.php');
    exit;
}

// ---------- Etape 1 (nouveau modele) : pour quel client, a partir de quoi ----------

$client = trim((string) ($_GET['client'] ?? ''));
$sourceId = (int) ($_GET['source'] ?? 0);
$source = $sourceId > 0 ? ModelRepository::find($sourceId) : null;
// Import d'un PDF : converti dans le navigateur (assets/js/pdf-import.js), le
// serveur ne recoit que le texte obtenu, a l'enregistrement.
$fromPdf = $model === null && ($_GET['source'] ?? '') === 'pdf' && $_SERVER['REQUEST_METHOD'] !== 'POST';

if ($model === null && $client === '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $existing = ModelRepository::all();
    ?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Nouveau modèle')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container">
        <h1><?= e(t('Nouveau modèle')) ?></h1>
        <form method="get" class="card">
            <label for="client"><?= e(t('Nom du client')) ?></label>
            <input type="text" id="client" name="client" placeholder="<?= e(t('Ex. : Studio Lumen')) ?>" required autofocus>

            <label for="source"><?= e(t('Point de départ')) ?></label>
            <select id="source" name="source">
                <option value="0"><?= e(t('Texte standard (recommandé)')) ?></option>
                <option value="pdf"><?= e(t('Importer le PDF du client')) ?></option>
                <?php foreach ($existing as $m): ?>
                    <option value="<?= (int) $m['id'] ?>"><?= e(t('Copie de « {nom} »', ['nom' => $m['name']])) ?></option>
                <?php endforeach; ?>
            </select>
            <label for="doc_lang"><?= e(t('Langue du document')) ?></label>
            <select id="doc_lang" name="doc_lang">
                <?php foreach (\Belsign\I18n::LANGS as $code => $label): ?>
                    <option value="<?= $code ?>" <?= $code === \Belsign\I18n::lang() ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="muted"><?= e(t('Le texte standard contient déjà tout le nécessaire (champs à remplir, signature, partie pour les mineurs). Vous pourrez tout modifier ensuite.')) ?></p>

            <button type="submit"><?= e(t('Continuer')) ?></button>
        </form>
    </div>
</body>
</html>
    <?php
    exit;
}

// ---------- Valeurs de depart de l'editeur ----------

if ($model !== null) {
    $values = [
        'name' => $model['name'],
        'description' => (string) ($model['description'] ?? ''),
        'mention' => (string) ($model['mention'] ?? ''),
        'content' => $model['content'],
        'logo_width' => (int) ($model['logo_width'] ?? 160),
        'logo_align' => $model['logo_align'] ?? 'left',
        'minor_enabled' => (int) $model['minor_enabled'],
        'email_copy_signer' => (int) $model['email_copy_signer'],
        'email_copy_user' => (int) $model['email_copy_user'],
        'duration_years' => $model['duration_years'],
        'retention_years' => $model['retention_years'],
        'active' => (int) $model['active'],
    ];
    $logoFromId = !empty($model['logo_path']) && is_file($model['logo_path']) ? (int) $model['id'] : 0;
} elseif ($source !== null) {
    $suffix = str_contains($source['name'], ' - ') ? substr($source['name'], strpos($source['name'], ' - ')) : ' - ' . $source['name'];
    $values = [
        'name' => $client . $suffix,
        'description' => (string) ($source['description'] ?? ''),
        'mention' => (string) ($source['mention'] ?? ''),
        'content' => $source['content'],
        'logo_width' => (int) ($source['logo_width'] ?? 160),
        'logo_align' => $source['logo_align'] ?? 'left',
        'minor_enabled' => (int) $source['minor_enabled'],
        'email_copy_signer' => (int) $source['email_copy_signer'],
        'email_copy_user' => (int) $source['email_copy_user'],
        'duration_years' => $source['duration_years'],
        'retention_years' => $source['retention_years'],
        'active' => 1,
    ];
    $logoFromId = 0;
} else {
    $docLang = \Belsign\I18n::valid($_GET['doc_lang'] ?? null) ? (string) $_GET['doc_lang'] : \Belsign\I18n::lang();
    $values = [
        'name' => ModelTemplates::standardName($client, $docLang),
        'description' => ModelTemplates::standardDescription($docLang),
        'mention' => ModelTemplates::standardMention($docLang),
        'content' => $fromPdf ? '' : ModelTemplates::standardContent($client, $docLang),
        'logo_width' => 200,
        'logo_align' => 'left',
        'minor_enabled' => $fromPdf ? 0 : 1,
        'email_copy_signer' => 1,
        'email_copy_user' => 0,
        // Duree annoncee par le texte standard ; celle d'un PDF est lue a l'import.
        'duration_years' => $fromPdf ? null : 5,
        'retention_years' => null,
        'active' => 1,
    ];
    $logoFromId = 0;
}

$errors = [];

// ---------- Enregistrement ----------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    }

    $values['name'] = trim((string) ($_POST['name'] ?? ''));
    $values['description'] = trim((string) ($_POST['description'] ?? ''));
    $values['mention'] = trim((string) ($_POST['mention'] ?? ''));
    // Filtre par liste blanche : seul le HTML produit par l'editeur est garde.
    $values['content'] = \Belsign\ContentRenderer::sanitize((string) ($_POST['content'] ?? ''));
    $values['logo_width'] = max(40, min(700, (int) ($_POST['logo_width'] ?? 160)));
    $values['logo_align'] = in_array($_POST['logo_align'] ?? 'left', ['left', 'center', 'right'], true)
        ? $_POST['logo_align']
        : 'left';
    $values['active'] = isset($_POST['active']) ? 1 : 0;
    $values['minor_enabled'] = isset($_POST['minor_enabled']) ? 1 : 0;
    $values['email_copy_signer'] = isset($_POST['email_copy_signer']) ? 1 : 0;
    $values['email_copy_user'] = isset($_POST['email_copy_user']) ? 1 : 0;

    foreach (['duration_years' => Retention::MAX_DURATION, 'retention_years' => Retention::MAX_YEARS] as $key => $max) {
        $given = trim((string) ($_POST[$key] ?? ''));
        $values[$key] = $given !== '' ? Retention::validYears($given, $max) : null;

        if ($given !== '' && $values[$key] === null) {
            $errors[] = t('Durées : indiquez un nombre d\'années entier, entre 1 et {max}.', ['max' => $max]);
        }
    }

    if ($values['name'] === '') {
        $errors[] = t('Donnez un nom au modèle (en haut de la page).');
    }

    $slug = $model['slug'] ?? belsign_unique_slug($values['name']);
    $logoDir = rtrim((string) config('storage.path'), '/') . '/uploads/logos';
    $logoPath = $model['logo_path'] ?? null;
    $uploadedLogo = $_FILES['logo'] ?? null;
    $hasUpload = $uploadedLogo !== null && $uploadedLogo['error'] !== UPLOAD_ERR_NO_FILE;
    $newLogo = null;

    if ($hasUpload && $errors === []) {
        // Re-encode en PNG (voir ImageUpload) dans un fichier temporaire,
        // deplace a sa place definitive une fois le modele enregistre.
        $tmpLogo = rtrim((string) config('storage.path'), '/') . '/temp/logo-' . bin2hex(random_bytes(8)) . '.png';
        $logoError = \Belsign\ImageUpload::storeAsPng($uploadedLogo, 1400, $tmpLogo);

        if ($logoError !== null) {
            $errors[] = 'Logo : ' . $logoError;
        } else {
            $newLogo = $tmpLogo;
        }
    }

    if ($errors === []) {
        if (!is_dir($logoDir)) {
            mkdir($logoDir, 0775, true);
        }

        $removeLogo = ($_POST['remove_logo'] ?? '') === '1';

        if (($removeLogo || $newLogo !== null) && $logoPath && is_file($logoPath)) {
            unlink($logoPath);
            $logoPath = null;
        } elseif ($removeLogo) {
            $logoPath = null;
        }

        if ($newLogo !== null) {
            $logoPath = $logoDir . '/' . $slug . '.png';
            rename($newLogo, $logoPath);
        } elseif ($model === null && !$removeLogo) {
            // Nouveau modele copie d'un autre : on reprend son logo.
            $copyFrom = ModelRepository::find((int) ($_POST['copy_logo_from'] ?? 0));

            if ($copyFrom !== null && !empty($copyFrom['logo_path']) && is_file($copyFrom['logo_path'])) {
                $logoPath = $logoDir . '/' . $slug . '.' . pathinfo($copyFrom['logo_path'], PATHINFO_EXTENSION);
                copy($copyFrom['logo_path'], $logoPath);
            }
        }

        $payload = [
            'name' => $values['name'],
            'description' => $values['description'] !== '' ? $values['description'] : null,
            'mention' => $values['mention'] !== '' ? $values['mention'] : null,
            'content' => $values['content'],
            // Formulaire de saisie entierement deduit du contenu (voir
            // FieldCatalog::deriveFieldsDefinition).
            'fields_definition' => FieldCatalog::deriveFieldsDefinition(
                $values['content'],
                (bool) $values['minor_enabled'],
                (bool) $values['email_copy_signer']
            ),
            'logo_path' => $logoPath,
            'logo_width' => $values['logo_width'],
            'logo_align' => $values['logo_align'],
            'minor_enabled' => $values['minor_enabled'],
            'email_copy_signer' => $values['email_copy_signer'],
            'email_copy_user' => $values['email_copy_user'],
            'duration_years' => $values['duration_years'],
            'retention_years' => $values['retention_years'],
            'active' => $values['active'],
        ];

        if ($model === null) {
            $payload['slug'] = $slug;
            $newId = ModelRepository::create($payload);
        } else {
            ModelRepository::update($model['id'], $payload);
            $newId = $model['id'];
        }

        header('Location: /admin/modele-form.php?id=' . $newId . '&saved=1');
        exit;
    }

    $logoFromId = $model !== null && !empty($model['logo_path']) && is_file($model['logo_path']) ? (int) $model['id'] : 0;
}

if ($model === null && $source !== null && !empty($source['logo_path']) && is_file($source['logo_path'])) {
    $logoFromId = (int) $source['id'];
}

$saved = isset($_GET['saved']);
$fieldGroups = FieldCatalog::groups();
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($values['name'] !== '' ? $values['name'] : t('Nouveau modèle')) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
    <link rel="stylesheet" href="/assets/vendor/quill/quill.snow.css?v=<?= e(BELSIGN_VERSION) ?>">
</head>
<body class="editor-body">
    <?= Nav::render($user) ?>

    <form id="model-form" method="post" <?= \Belsign\Layout::sessionGuard() ?> enctype="multipart/form-data"
          action="/admin/modele-form.php<?= $model !== null ? '?id=' . (int) $model['id'] : '' ?>">
        <?= Auth::csrfField() ?>
        <input type="hidden" name="model_id" value="<?= $model !== null ? (int) $model['id'] : '' ?>">
        <input type="hidden" name="copy_logo_from" value="<?= $model === null ? $logoFromId : 0 ?>">
        <input type="hidden" name="remove_logo" id="remove_logo" value="">
        <textarea id="content" name="content" hidden><?= e($values['content']) ?></textarea>

        <header class="editor-bar">
            <a class="editor-back" href="/admin/modeles.php" title="<?= e(t('Retour aux modèles')) ?>">←</a>
            <input type="text" class="editor-title" name="name" value="<?= e($values['name']) ?>"
                   placeholder="<?= e(t('Nom du modèle')) ?>" aria-label="<?= e(t('Nom du modèle')) ?>" required>
            <span class="editor-status <?= $saved ? 'is-saved' : '' ?>" id="save-status">
                <?= e($saved ? t('Enregistré') : ($model === null ? t('Nouveau modèle, pas encore enregistré') : '')) ?>
            </span>
            <label class="editor-switch" title="<?= e(t('Un modèle masqué n\'est plus proposé lors d\'une nouvelle signature')) ?>">
                <input type="checkbox" name="active" <?= $values['active'] ? 'checked' : '' ?>>
                <span><?= e(t('Proposé à la signature')) ?></span>
            </label>
            <button type="submit" class="button button--secondary editor-bar__btn"
                    formaction="/admin/apercu-modele.php" formtarget="_blank" formnovalidate data-preview>
                <?= e(t('Aperçu')) ?>
            </button>
            <button type="submit" class="editor-bar__btn"><?= e(t('Enregistrer')) ?></button>
        </header>

        <?php if ($errors !== []): ?>
            <div class="editor-errors">
                <?php foreach ($errors as $error): ?>
                    <div class="error"><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($fromPdf): ?>
            <section class="pdf-import" id="pdf-import">
                <h1><?= e(t('Importer le PDF du client')) ?></h1>
                <p><?= e(t('Choisissez le document vierge, tel que le client l\'a envoyé. Le texte est repris, les zones à remplir et les signatures sont repérées, et vous relisez le tout avant d\'enregistrer.')) ?></p>
                <div class="pdf-drop" id="pdf-drop">
                    <input type="file" id="pdf-file" accept="application/pdf,.pdf" hidden>
                    <button type="button" class="button" id="pdf-pick"><?= e(t('Choisir un PDF')) ?></button>
                    <span class="muted"><?= e(t('ou déposez-le ici')) ?></span>
                </div>
                <div class="error" id="pdf-error" role="alert" hidden></div>
                <p class="muted"><?= e(t('Le PDF reste sur votre ordinateur : il n\'est envoyé nulle part.')) ?></p>
            </section>
        <?php endif; ?>

        <div class="editor-layout" id="editor-layout" <?= $fromPdf ? 'hidden' : '' ?>>
            <main class="editor-main">
                <div id="editor-toolbar" class="editor-toolbar">
                    <span class="ql-formats">
                        <select class="ql-header" title="<?= e(t('Style du paragraphe')) ?>">
                            <option value="1"><?= e(t('Titre')) ?></option>
                            <option value="2"><?= e(t('Sous-titre')) ?></option>
                            <option selected><?= e(t('Texte')) ?></option>
                        </select>
                    </span>
                    <span class="ql-formats">
                        <button type="button" class="ql-bold" title="<?= e(t('Gras')) ?>"></button>
                        <button type="button" class="ql-italic" title="<?= e(t('Italique')) ?>"></button>
                        <button type="button" class="ql-underline" title="<?= e(t('Souligné')) ?>"></button>
                        <button type="button" class="ql-texte" value="petit" title="<?= e(t('Petit texte en italique, pour les mentions légales')) ?>"><?= e(t('petit')) ?></button>
                    </span>
                    <span class="ql-formats">
                        <button type="button" class="ql-list" value="bullet" title="<?= e(t('Liste à puces')) ?>"></button>
                        <button type="button" class="ql-list" value="ordered" title="<?= e(t('Liste numérotée')) ?>"></button>
                    </span>
                    <span class="ql-formats">
                        <select class="ql-align" title="<?= e(t('Alignement')) ?>">
                            <option selected></option>
                            <option value="center"></option>
                            <option value="right"></option>
                            <option value="justify"></option>
                        </select>
                    </span>
                    <span class="ql-formats">
                        <button type="button" class="ql-clean" title="<?= e(t('Retirer la mise en forme')) ?>"></button>
                    </span>
                </div>

                <div class="editor-page<?= $values['minor_enabled'] ? '' : ' minors-off' ?>" id="editor-page">
                    <div class="doc-logo editor-logo" id="canvas-logo" style="text-align:<?= e($values['logo_align']) ?>">
                        <img id="canvas-logo-img" alt="Logo"
                             style="width:<?= (int) $values['logo_width'] ?>px<?= $logoFromId ? '' : ';display:none' ?>"
                             <?= $logoFromId ? 'src="/admin/logo.php?id=' . $logoFromId . '"' : '' ?>>
                        <button type="button" class="editor-logo__empty" id="canvas-logo-empty"
                                <?= $logoFromId ? 'hidden' : '' ?>>+ <?= e(t('Ajouter le logo du client')) ?></button>
                    </div>
                    <div id="content-quill"></div>
                </div>
            </main>

            <?php if ($fromPdf): ?>
                <section class="pdf-original" id="pdf-original" aria-label="<?= e(t('PDF d\'origine')) ?>" hidden></section>
            <?php endif; ?>

            <aside class="editor-side">
                <?php if ($fromPdf): ?>
                    <section class="side-card" id="pdf-report">
                        <h2><?= e(t('À vérifier')) ?></h2>
                        <p class="muted side-hint"><?= e(t('Relisez tout le texte en le comparant au PDF : c\'est lui que la personne signera.')) ?></p>
                        <ul class="pdf-checks" id="pdf-checks"></ul>
                        <button type="button" class="button button--secondary" id="pdf-compare"></button>
                    </section>
                <?php endif; ?>
                <section class="side-card">
                    <h2><?= e(t('Insérer dans le texte')) ?></h2>
                    <p class="muted side-hint"><?= e(t('Cliquez dans le texte à l\'endroit voulu, puis sur un élément ci-dessous.')) ?></p>

                    <?php foreach ($fieldGroups as $groupKey => $groupLabel): ?>
                        <?php $groupFields = array_filter(
                            FieldCatalog::fields(),
                            fn ($f) => ($f['group'] ?? '') === $groupKey && $f['type'] !== 'checkbox'
                        ); ?>
                        <?php $minorAttr = $groupKey === 'mineur' ? ' data-minor' : ''; ?>
                        <h3<?= $minorAttr ?>><?= e($groupLabel) ?></h3>
                        <div class="insert-grid"<?= $minorAttr ?>>
                            <?php foreach ($groupFields as $field): ?>
                                <button type="button" class="insert-btn" data-insert-field="<?= e($field['key']) ?>">
                                    <?= e($field['label']) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <h3><?= e(t('Signatures')) ?></h3>
                    <div class="insert-grid insert-grid--stack">
                        <?php foreach (FieldCatalog::signatures() as $signature): ?>
                            <button type="button" class="insert-btn insert-btn--signature" data-insert-signature="<?= e($signature['key']) ?>"
                                    <?= isset($signature['condition']) ? 'data-minor' : '' ?>>
                                <span><?= e($signature['display']) ?></span>
                                <small class="insert-btn__add">+ <?= e(t('Ajouter')) ?></small>
                                <small class="insert-btn__used">✕ <?= e(t('Retirer')) ?></small>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="side-card">
                    <label class="side-switch">
                        <input type="checkbox" name="minor_enabled" id="minor_enabled" <?= $values['minor_enabled'] ? 'checked' : '' ?>>
                        <span>
                            <strong><?= e(t('Personnes mineures')) ?></strong>
                            <small><?= e(t('Demander si la personne est mineure et faire signer ses représentants légaux.')) ?></small>
                        </span>
                    </label>
                    <div data-minor>
                        <p class="muted side-hint">
                            <?= e(t('Les paragraphes')) ?> <span class="minor-swatch"><?= e(t('surlignés en orange')) ?></span>
                            <?= e(t('n\'apparaissent que si la personne est mineure.')) ?>
                        </p>
                        <button type="button" class="button button--secondary" id="toggle-minor">
                            <?= e(t('Réserver ce paragraphe aux mineurs')) ?>
                        </button>
                    </div>
                    <p class="muted side-hint side-off-hint" data-minor-off>
                        <?= e(t('Désactivé : la case « mineur » n\'est pas proposée. Les passages en orange restent dans le texte (grisés) mais n\'apparaîtront jamais dans le document.')) ?>
                    </p>
                </section>

                <section class="side-card">
                    <h2><?= e(t('Copie par email')) ?></h2>
                    <p class="muted side-hint"><?= e(t('Une fois le document signé, envoyer le PDF :')) ?></p>
                    <label class="side-switch">
                        <input type="checkbox" name="email_copy_signer" id="email_copy_signer" <?= $values['email_copy_signer'] ? 'checked' : '' ?>>
                        <span>
                            <strong><?= e(t('À la personne qui signe')) ?></strong>
                            <small><?= e(t('Son adresse email lui sera demandée dans le formulaire.')) ?></small>
                        </span>
                    </label>
                    <label class="side-switch">
                        <input type="checkbox" name="email_copy_user" <?= $values['email_copy_user'] ? 'checked' : '' ?>>
                        <span>
                            <strong><?= e(t('À l\'utilisateur qui fait remplir la fiche')) ?></strong>
                            <small><?= e(t('Envoyé à l\'adresse de son compte.')) ?></small>
                        </span>
                    </label>
                </section>

                <section class="side-card">
                    <h2><?= e(t('Durée et conservation')) ?></h2>
                    <label for="duration_years"><?= e(t('Durée de l\'autorisation')) ?></label>
                    <div class="input-unit">
                        <input type="number" id="duration_years" name="duration_years" min="1" max="<?= Retention::MAX_DURATION ?>" value="<?= e((string) $values['duration_years']) ?>">
                        <span><?= e(t('ans')) ?></span>
                    </div>
                    <div class="side-warning" id="duration-hint" hidden>
                        <span></span>
                        <button type="button" class="link-button" id="duration-apply"><?= e(t('Utiliser cette durée')) ?></button>
                    </div>
                    <p class="muted side-hint" id="duration-empty" hidden><?= e(t('À renseigner d\'après le texte : sans elle, l\'échéance des documents ne peut pas être calculée.')) ?></p>

                    <label for="retention_years"><?= e(t('Conservation ensuite')) ?></label>
                    <div class="input-unit">
                        <input type="number" id="retention_years" name="retention_years" min="1" max="<?= Retention::MAX_YEARS ?>" value="<?= e((string) $values['retention_years']) ?>" placeholder="<?= Retention::defaultYears() ?>">
                        <span><?= e(t('ans')) ?></span>
                    </div>
                    <p class="muted side-hint"><?= e(t('Temps pendant lequel garder la preuve une fois l\'autorisation terminée. Vide : {n} ans, la valeur des réglages.', ['n' => Retention::defaultYears()])) ?></p>
                    <div class="side-warning" id="retention-hint" hidden></div>

                    <div id="privacy-missing" hidden>
                        <p class="muted side-hint"><?= e(t('Le texte n\'explique pas à la personne ce que deviennent ses données (obligatoire : RGPD).')) ?></p>
                        <button type="button" class="button button--secondary" id="privacy-insert"><?= e(t('Ajouter le paragraphe')) ?></button>
                    </div>
                    <?php if ($model !== null): ?>
                        <p class="muted side-hint"><?= e(t('Les documents déjà signés gardent leurs durées.')) ?></p>
                    <?php endif; ?>
                </section>

                <section class="side-card">
                    <h2><?= e(t('Logo')) ?></h2>
                    <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp" hidden>
                    <div class="logo-actions">
                        <button type="button" class="button button--secondary" id="logo-pick">
                            <?= e($logoFromId ? t('Remplacer') : t('Choisir une image')) ?>
                        </button>
                        <button type="button" class="button button--secondary" id="logo-remove" <?= $logoFromId ? '' : 'hidden' ?>>
                            <?= e(t('Retirer')) ?>
                        </button>
                    </div>

                    <div id="logo-settings" <?= $logoFromId ? '' : 'hidden' ?>>
                        <label for="logo_width"><?= e(t('Taille')) ?> <span class="muted" id="logo-width-value"><?= (int) $values['logo_width'] ?> px</span></label>
                        <input type="range" id="logo_width" name="logo_width" min="60" max="700" step="10"
                               value="<?= (int) $values['logo_width'] ?>">

                        <span class="side-label"><?= e(t('Position')) ?></span>
                        <div class="segmented">
                            <?php foreach (['left' => t('Gauche'), 'center' => t('Centre'), 'right' => t('Droite')] as $align => $alignLabel): ?>
                                <label>
                                    <input type="radio" name="logo_align" value="<?= $align ?>" <?= $values['logo_align'] === $align ? 'checked' : '' ?>>
                                    <span><?= e($alignLabel) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>

                <section class="side-card">
                    <h2><?= e(t('La personne devra remplir')) ?></h2>
                    <ul class="fill-list" id="fill-list"></ul>
                    <div class="side-warning" id="no-signature-warning" hidden>
                        <?= e(t('Aucune zone de signature : ajoutez-en une depuis « Insérer dans le texte ».')) ?>
                    </div>
                </section>

                <section class="side-card">
                    <h2><?= e(t('Textes d\'accompagnement')) ?></h2>
                    <label for="description"><?= e(t('Description courte')) ?></label>
                    <p class="muted side-hint"><?= e(t('Affichée sous le nom du modèle, au moment de le choisir.')) ?></p>
                    <textarea id="description" name="description" rows="2"><?= e($values['description']) ?></textarea>

                    <label for="mention"><?= e(t('Message avant de commencer')) ?></label>
                    <p class="muted side-hint"><?= e(t('Lu par la personne avant de remplir le document.')) ?></p>
                    <textarea id="mention" name="mention" rows="5"><?= e($values['mention']) ?></textarea>
                </section>

                <?php if ($model !== null && empty($model['deleted_at'])): ?>
                    <button type="submit" form="delete-model" class="link-button link-button--danger side-delete"><?= e(t('Supprimer ce modèle')) ?></button>
                <?php endif; ?>
            </aside>
        </div>
    </form>

    <?php if ($model !== null && empty($model['deleted_at'])): ?>
        <?php
        $usage = ModelRepository::usage((int) $model['id']);
        $ask = [t('Supprimer le modèle « {nom} » ?', ['nom' => $model['name']])];
        $ask[] = $usage['documents'] > 0
            ? t('Ses documents ({n}) restent dans l\'historique.', ['n' => $usage['documents']])
            : t('Aucun document n\'a été fait avec ce modèle.');

        if ($usage['links'] > 0) {
            $ask[] = t('Les liens et QR codes encore ouverts ({n}) ne fonctionneront plus.', ['n' => $usage['links']]);
        }

        $ask[] = t('Pour seulement ne plus le proposer, décochez « Proposé à la signature ».');
        ?>
        <form id="delete-model" method="post" action="/admin/modele-form.php?id=<?= (int) $model['id'] ?>" data-ask="<?= e(implode("\n\n", $ask)) ?>">
            <?= Auth::csrfField() ?>
            <input type="hidden" name="action" value="delete">
        </form>
    <?php endif; ?>

    <script src="/assets/vendor/quill/quill.js?v=<?= e(BELSIGN_VERSION) ?>"></script>
    <script nonce="<?= e(csp_nonce()) ?>">
        (function () {
            // Catalogue genere par le serveur (src/FieldCatalog.php) : seule
            // source de verite des champs et signatures (aucune cle saisie
            // a la main).
            var FIELD_CATALOG = <?= json_encode(FieldCatalog::fields(), JSON_UNESCAPED_UNICODE) ?>;
            var SIGNATURE_CATALOG = <?= json_encode(FieldCatalog::signatures(), JSON_UNESCAPED_UNICODE) ?>;
            var I18N = <?= \Belsign\I18n::js([
                'Zone de signature : {nom}', 'Modifications non enregistrées', 'Afficher ce paragraphe pour tout le monde',
                'Réserver ce paragraphe aux mineurs', 'Rien pour l\'instant : insérez des champs dans le texte.',
                'Alignement', 'Style du paragraphe', 'Retirer cette signature du document', 'Ajouter à l\'endroit du curseur', 'Remplacer', 'Choisir une image',
                'Le texte annonce {n} ans.', 'Le texte annonce une conservation de {n} ans : corrigez-le ou changez la durée.',
                'Case « la personne est mineure »', 'Email (pour recevoir une copie)',
                'Lecture du PDF…', 'Choisir un PDF', 'Afficher le PDF d\'origine', 'Masquer le PDF d\'origine',
                'Ce fichier n\'est pas un PDF lisible.', 'Ce PDF est protégé par un mot de passe : demandez une version non protégée.',
                'Ce PDF est trop long (30 pages maximum).', 'Ce fichier est trop lourd (20 Mo maximum).',
                'Ce PDF ne contient pas de texte : c\'est sans doute un document scanné. Demandez au client le fichier d\'origine (Word ou PDF exporté).',
                'L\'import a échoué. Partez plutôt du texte standard.',
                'Champs placés : {liste}', 'Aucun champ reconnu : insérez-les depuis le panneau.',
                'Zone à remplir non reconnue, laissée en pointillés : « {texte} »',
                'Aucune signature reconnue : placez-la depuis le panneau.', 'Signatures placées : {nombre}',
                'La signature de la société est restée en texte : Belsign ne fait signer que la personne et ses représentants légaux.',
                'Partie réservée aux mineurs, en orange : vérifiez où elle commence et où elle s\'arrête.',
                'Aucune partie pour les mineurs. Activez « Personnes mineures » si besoin.',
                'En-tête ou pied de page retiré : « {texte} »', 'Document sur deux colonnes : vérifiez l\'ordre des paragraphes.',
                'Tableau remis en texte simple : vérifiez sa lecture.',
                'Mot avec tiret en fin de ligne, à vérifier : « {texte} »',
                'Déjà rempli dans le PDF, repris dans le texte : « {texte} »',
                'Une même date ou un même lieu revient à plusieurs endroits : la valeur saisie sera identique partout.',
                'Belsign lit uniquement les PDF : ouvrez ce document et exportez-le en PDF.',
                'Cases à cocher laissées en texte : elles ne pourront pas être cochées.',
                'Certains caractères du PDF sont illisibles : corrigez-les dans le texte.',
                'Une partie du texte n\'a peut-être pas été reprise : comparez attentivement avec le PDF.',
            ]) ?>;
            function t(text, vars) {
                var out = I18N[text] || text;
                Object.keys(vars || {}).forEach(function (k) { out = out.replace('{' + k + '}', vars[k]); });
                return out;
            }
            var MINOR_SECTION_HTML = <?= json_encode(ModelTemplates::minorSection(\Belsign\I18n::lang()), JSON_UNESCAPED_UNICODE) ?>;

            var PRIVACY_HTML = <?= json_encode([
                'fr' => ModelTemplates::privacyText(trim(explode(' - ', (string) $values['name'], 2)[0]), 'fr'),
                'en' => ModelTemplates::privacyText(trim(explode(' - ', (string) $values['name'], 2)[0]), 'en'),
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
            var DEFAULT_RETENTION = <?= Retention::defaultYears() ?>;

            function findField(key) {
                return FIELD_CATALOG.filter(function (f) { return f.key === key; })[0] || null;
            }

            function findSignature(key) {
                return SIGNATURE_CATALOG.filter(function (s) { return s.key === key; })[0] || null;
            }

            // ---------- Blots : variable, signature, passage mineur ----------

            var Embed = Quill.import('blots/embed');

            class VariableBlot extends Embed {
                static create(value) {
                    var node = super.create();
                    node.setAttribute('data-key', value.key);
                    node.setAttribute('contenteditable', 'false');
                    node.textContent = value.label;
                    return node;
                }

                static value(node) {
                    return { key: node.getAttribute('data-key'), label: node.textContent };
                }
            }
            VariableBlot.blotName = 'variable';
            VariableBlot.tagName = 'span';
            VariableBlot.className = 'var-chip';
            Quill.register(VariableBlot);

            var BlockEmbed = Quill.import('blots/block/embed');

            class SignatureBlot extends BlockEmbed {
                static create(value) {
                    var node = super.create();
                    node.setAttribute('data-key', value.key);
                    node.setAttribute('data-display', value.display);
                    node.setAttribute('contenteditable', 'false');
                    node.textContent = t('Zone de signature : {nom}', { nom: value.display });
                    return node;
                }

                static value(node) {
                    return { key: node.getAttribute('data-key'), display: node.getAttribute('data-display') };
                }
            }
            SignatureBlot.blotName = 'signature';
            SignatureBlot.tagName = 'div';
            SignatureBlot.className = 'signature-slot';
            Quill.register(SignatureBlot);

            var Parchment = Quill.import('parchment');
            Quill.register(new Parchment.ClassAttributor('condition', 'ql-condition', {
                scope: Parchment.Scope.BLOCK,
                whitelist: ['mineur']
            }), true);

            // Petit texte en italique : paragraphe entier (classe ql-texte-petit).
            Quill.register(new Parchment.ClassAttributor('texte', 'ql-texte', {
                scope: Parchment.Scope.BLOCK,
                whitelist: ['petit']
            }), true);

            var quill = new Quill('#content-quill', {
                theme: 'snow',
                modules: { toolbar: '#editor-toolbar' }
            });

            var form = document.getElementById('model-form');
            var contentTextarea = document.getElementById('content');

            if (contentTextarea.value.trim() !== '') {
                quill.setContents(quill.clipboard.convert({ html: contentTextarea.value }), 'silent');
            }

            // ---------- Etat "modifie / enregistre" ----------

            var status = document.getElementById('save-status');
            var dirty = false;

            function markDirty() {
                if (dirty) { return; }
                dirty = true;
                status.textContent = t('Modifications non enregistrées');
                status.classList.remove('is-saved');
                status.classList.add('is-dirty');
            }

            form.addEventListener('input', markDirty);
            form.addEventListener('change', markDirty);

            window.addEventListener('beforeunload', function (e) {
                if (dirty) { e.preventDefault(); e.returnValue = ''; }
            });

            form.addEventListener('submit', function (e) {
                contentTextarea.value = quill.root.innerHTML;
                // L'apercu s'ouvre dans un nouvel onglet : la page reste
                // "modifiee" tant qu'on n'a pas vraiment enregistre.
                if (!(e.submitter && e.submitter.hasAttribute('data-preview'))) {
                    dirty = false;
                }
            });

            var deleteForm = document.getElementById('delete-model');

            if (deleteForm) {
                deleteForm.addEventListener('submit', function (e) {
                    if (!window.confirm(deleteForm.getAttribute('data-ask'))) { e.preventDefault(); return; }
                    dirty = false;
                });
            }

            // Session fermee ou serveur injoignable : rien n'a ete envoye.
            form.addEventListener('session-refused', markDirty);

            // Menus de la barre d'outils : Quill ne leur donne pas de nom.
            document.querySelectorAll('#editor-toolbar .ql-picker').forEach(function (picker) {
                var label = picker.querySelector('.ql-picker-label');
                if (label) { label.setAttribute('aria-label', picker.classList.contains('ql-align') ? t('Alignement') : t('Style du paragraphe')); }
            });

            document.addEventListener('keydown', function (e) {
                if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
                    e.preventDefault();
                    form.requestSubmit();
                }
            });

            // ---------- Insertion au curseur ----------

            // Les boutons du panneau ne prennent pas le focus (mousedown
            // annule) : la selection reste dans l'editeur. lastRange sert
            // de filet si l'utilisateur a clique ailleurs entre-temps.
            var lastRange = null;
            quill.on('selection-change', function (range) {
                if (range) { lastRange = range; }
                refreshMinorButton();
            });

            function currentRange() {
                return quill.getSelection() || lastRange || { index: Math.max(0, quill.getLength() - 1), length: 0 };
            }

            document.querySelectorAll('.editor-side [data-insert-field], .editor-side [data-insert-signature], #toggle-minor')
                .forEach(function (btn) {
                    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
                });

            document.querySelectorAll('[data-insert-field]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var field = findField(btn.getAttribute('data-insert-field'));
                    var range = currentRange();
                    if (range.length) { quill.deleteText(range.index, range.length, 'user'); }
                    quill.insertEmbed(range.index, 'variable', { key: field.key, label: field.label }, 'user');
                    quill.insertText(range.index + 1, ' ', 'user');
                    // Un champ de representant legal n'a de sens que dans
                    // un passage reserve aux mineurs.
                    if (field.condition === 'mineur') {
                        quill.formatLine(range.index, 1, 'condition', 'mineur', 'user');
                    }
                    quill.setSelection(range.index + 2, 0, 'user');
                });
            });

            function findSignatureNode(key) {
                return quill.root.querySelector('.signature-slot[data-key="' + key + '"]');
            }

            document.querySelectorAll('[data-insert-signature]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var signature = findSignature(btn.getAttribute('data-insert-signature'));
                    var existing = findSignatureNode(signature.key);
                    // Deja dans le texte : le bouton sert a la retirer.
                    if (existing) {
                        var blot = Quill.find(existing);
                        if (blot) { quill.deleteText(quill.getIndex(blot), 1, 'user'); }
                        return;
                    }
                    var range = currentRange();
                    quill.insertEmbed(range.index, 'signature', { key: signature.key, display: signature.display }, 'user');
                    if (signature.condition) {
                        quill.formatLine(range.index, 1, 'condition', signature.condition, 'user');
                    }
                    quill.setSelection(range.index + 1, 0, 'user');
                });
            });

            // ---------- Passages reserves aux mineurs ----------

            var minorButton = document.getElementById('toggle-minor');

            function refreshMinorButton() {
                var range = quill.getSelection() || lastRange;
                var active = !!range && quill.getFormat(range).condition === 'mineur';
                minorButton.classList.toggle('is-active', active);
                minorButton.textContent = active
                    ? t('Afficher ce paragraphe pour tout le monde')
                    : t('Réserver ce paragraphe aux mineurs');
            }

            minorButton.addEventListener('click', function () {
                var range = currentRange();
                var active = quill.getFormat(range).condition === 'mineur';
                quill.formatLine(range.index, range.length || 1, 'condition', active ? false : 'mineur', 'user');
                refreshMinorButton();
            });

            // ---------- Interrupteur "personnes mineures" ----------

            var minorSwitch = document.getElementById('minor_enabled');
            var editorPage = document.getElementById('editor-page');

            function applyMinorState() {
                var on = minorSwitch.checked;
                editorPage.classList.toggle('minors-off', !on);
                document.querySelectorAll('[data-minor]').forEach(function (el) { el.hidden = !on; });
                document.querySelectorAll('[data-minor-off]').forEach(function (el) { el.hidden = on; });
            }

            minorSwitch.addEventListener('change', function () {
                // Activation sur un modele sans partie mineurs : on ajoute
                // la partie standard a la fin du texte, a adapter ensuite.
                if (minorSwitch.checked && !quill.root.querySelector('.ql-condition-mineur')) {
                    var delta = quill.clipboard.convert({ html: MINOR_SECTION_HTML });
                    var Delta = Quill.import('delta');
                    // Paragraphe vide final : si le texte se termine par une
                    // zone de signature, la partie s'insererait sinon avant elle.
                    quill.insertText(quill.getLength(), '\n', 'user');
                    quill.updateContents(new Delta().retain(quill.getLength() - 1).concat(delta), 'user');
                }
                applyMinorState();
                refreshSummary();
            });

            document.getElementById('email_copy_signer').addEventListener('change', function () { refreshSummary(); });

            // ---------- Panneau "la personne devra remplir" + signatures utilisees ----------

            var fillList = document.getElementById('fill-list');
            var noSignature = document.getElementById('no-signature-warning');

            function refreshSummary() {
                var root = quill.root;
                var keys = [];
                root.querySelectorAll('.var-chip[data-key]').forEach(function (el) {
                    var key = el.getAttribute('data-key');
                    if (keys.indexOf(key) === -1) { keys.push(key); }
                });

                var general = [];
                var minor = [];
                var minorsOn = minorSwitch.checked;
                keys.forEach(function (key) {
                    var field = findField(key);
                    if (!field) { return; }
                    (field.condition === 'mineur' ? minor : general).push(field.label);
                });
                if (document.getElementById('email_copy_signer').checked && keys.indexOf('email') === -1) {
                    general.push(t('Email (pour recevoir une copie)'));
                }

                fillList.innerHTML = '';
                function item(text, cls) {
                    var li = document.createElement('li');
                    li.textContent = text;
                    if (cls) { li.className = cls; }
                    fillList.appendChild(li);
                }
                general.forEach(function (label) { item(label); });

                if (minorsOn && (root.querySelector('.ql-condition-mineur') || minor.length)) {
                    item(t('Case « la personne est mineure »'), 'is-minor');
                    // Toujours demandee pour un mineur (FieldCatalog::withBirthDate).
                    if (keys.indexOf('date_naissance') === -1) { item(findField('date_naissance').label, 'is-minor'); }
                    minor.forEach(function (label) { item(label, 'is-minor'); });
                }

                if (!fillList.children.length) {
                    item(t('Rien pour l\'instant : insérez des champs dans le texte.'), 'is-empty');
                }

                var usedSignatures = Array.prototype.map.call(
                    root.querySelectorAll('.signature-slot[data-key]'),
                    function (el) { return el.getAttribute('data-key'); }
                );
                noSignature.hidden = usedSignatures.length > 0;
                document.querySelectorAll('[data-insert-signature]').forEach(function (btn) {
                    var used = usedSignatures.indexOf(btn.getAttribute('data-insert-signature')) !== -1;
                    btn.classList.toggle('is-used', used);
                    btn.title = used ? t('Retirer cette signature du document') : t('Ajouter à l\'endroit du curseur');
                });
            }

            // ---------- Duree, conservation, donnees personnelles ----------

            var durationInput = document.getElementById('duration_years');
            var retentionInput = document.getElementById('retention_years');
            var durationHint = document.getElementById('duration-hint');
            var retentionHint = document.getElementById('retention-hint');

            // Meme regle que Retention::detectYears().
            function announcedDuration() {
                var text = quill.getText().split(/Données personnelles|Personal data/i)[0];
                var m = /(?:durée|period|term)[^.;]{0,40}?(\d{1,2})\s*\)?\s*(?:ans|années?|years?)\b/i.exec(text);
                return m && parseInt(m[1], 10) > 0 ? parseInt(m[1], 10) : null;
            }

            function retentionYears() {
                return parseInt(retentionInput.value, 10) || DEFAULT_RETENTION;
            }

            function refreshRetention() {
                var announced = announcedDuration();
                var differs = announced !== null && announced !== parseInt(durationInput.value, 10);
                durationHint.hidden = !differs;
                durationHint.querySelector('span').textContent = differs ? t('Le texte annonce {n} ans.', { n: announced }) : '';
                document.getElementById('duration-empty').hidden = differs || durationInput.value !== '';

                var text = quill.getText();
                var kept = /(?:puis|and then for)\s+(\d{1,2})\s+(?:ans|years)/i.exec(text.split(/Données personnelles|Personal data/i).slice(1).join(' '));
                var wrong = kept !== null && parseInt(kept[1], 10) !== retentionYears();
                retentionHint.hidden = !wrong;
                retentionHint.textContent = wrong ? t('Le texte annonce une conservation de {n} ans : corrigez-le ou changez la durée.', { n: kept[1] }) : '';
                document.getElementById('privacy-missing').hidden =
                    /données\s+(?:à\s+caractère\s+)?personnel|personal\s+data|RGPD|GDPR/i.test(text);
            }

            durationInput.addEventListener('input', refreshRetention);
            retentionInput.addEventListener('input', refreshRetention);
            document.getElementById('duration-apply').addEventListener('click', function () {
                durationInput.value = announcedDuration();
                refreshRetention();
                markDirty();
            });

            // Avant « Fait a », sinon avant la premiere signature, sinon a la fin.
            document.getElementById('privacy-insert').addEventListener('click', function () {
                var Delta = Quill.import('delta');
                var text = quill.getText();
                var english = (text.match(/\b(?:the|and|of)\b/gi) || []).length > (text.match(/\b(?:le|la|de|et)\b/gi) || []).length;
                var html = PRIVACY_HTML[english ? 'en' : 'fr']
                    .replace('{annees}', retentionYears()).replace('{age}', 18 + retentionYears());
                var delta = quill.clipboard.convert({ html: html });
                var before = Array.prototype.filter.call(quill.root.children, function (el) {
                    return !el.classList.contains('ql-condition-mineur')
                        && (/^\s*(?:Fait\s+(?:à|le|en)|Signed\s+(?:at|in|on)|Done\s+(?:at|in))/i.test(el.textContent) || el.classList.contains('signature-slot'));
                })[0];
                var blot = before ? Quill.find(before) : null;

                if (blot) {
                    // Un paragraphe mis en forme garde deja son retour a la ligne final.
                    var last = delta.ops[delta.ops.length - 1];
                    var closed = typeof last.insert === 'string' && /\n$/.test(last.insert);
                    quill.updateContents(new Delta().retain(quill.getIndex(blot)).concat(delta).concat(new Delta(closed ? [] : [{ insert: '\n' }])), 'user');
                } else {
                    quill.insertText(quill.getLength(), '\n', 'user');
                    quill.updateContents(new Delta().retain(quill.getLength() - 1).concat(delta), 'user');
                }

                var added = Array.prototype.filter.call(quill.root.children, function (el) { return /^(?:Données personnelles|Personal data)$/.test(el.textContent.trim()); })[0];
                if (added) { added.scrollIntoView({ block: 'center' }); }
            });

            quill.on('text-change', function (delta, old, source) {
                refreshSummary();
                refreshRetention();
                if (source === 'user') { markDirty(); }
            });
            applyMinorState();
            refreshSummary();
            refreshRetention();

            // ---------- Logo (apercu en direct dans la page) ----------

            var logoInput = document.getElementById('logo');
            var logoImg = document.getElementById('canvas-logo-img');
            var logoBox = document.getElementById('canvas-logo');
            var logoEmpty = document.getElementById('canvas-logo-empty');
            var logoPick = document.getElementById('logo-pick');
            var logoRemove = document.getElementById('logo-remove');
            var logoSettings = document.getElementById('logo-settings');
            var removeLogoField = document.getElementById('remove_logo');
            var widthInput = document.getElementById('logo_width');
            var widthValue = document.getElementById('logo-width-value');

            function showLogo(src) {
                var has = !!src;
                if (has) { logoImg.src = src; }
                logoImg.style.display = has ? '' : 'none';
                logoEmpty.hidden = has;
                logoRemove.hidden = !has;
                logoSettings.hidden = !has;
                logoPick.textContent = has ? t('Remplacer') : t('Choisir une image');
            }

            logoPick.addEventListener('click', function () { logoInput.click(); });
            logoEmpty.addEventListener('click', function () { logoInput.click(); });

            logoInput.addEventListener('change', function () {
                var file = logoInput.files[0];
                if (!file) { return; }
                removeLogoField.value = '';
                var reader = new FileReader();
                reader.onload = function () { showLogo(reader.result); };
                reader.readAsDataURL(file);
            });

            logoRemove.addEventListener('click', function () {
                logoInput.value = '';
                removeLogoField.value = '1';
                logoImg.removeAttribute('src');
                showLogo(null);
                markDirty();
            });

<?php if ($fromPdf): ?>
            // ---------- Import du PDF du client ----------

            (function () {
                var screen = document.getElementById('pdf-import');
                var drop = document.getElementById('pdf-drop');
                var fileInput = document.getElementById('pdf-file');
                var pick = document.getElementById('pdf-pick');
                var error = document.getElementById('pdf-error');
                var layout = document.getElementById('editor-layout');
                var original = document.getElementById('pdf-original');
                var compare = document.getElementById('pdf-compare');
                var busy = false;
                var ERRORS = {
                    invalid: 'Ce fichier n\'est pas un PDF lisible.',
                    password: 'Ce PDF est protégé par un mot de passe : demandez une version non protégée.',
                    format: 'Belsign lit uniquement les PDF : ouvrez ce document et exportez-le en PDF.',
                    pages: 'Ce PDF est trop long (30 pages maximum).',
                    size: 'Ce fichier est trop lourd (20 Mo maximum).',
                    scan: 'Ce PDF ne contient pas de texte : c\'est sans doute un document scanné. Demandez au client le fichier d\'origine (Word ou PDF exporté).'
                };
                var bar = document.querySelectorAll('.editor-bar__btn, .editor-switch');

                // Rien a enregistrer tant que le PDF n'est pas lu.
                bar.forEach(function (el) { el.hidden = true; });

                function fail(code) {
                    error.textContent = t(ERRORS[code] || 'L\'import a échoué. Partez plutôt du texte standard.');
                    error.hidden = false;
                }

                function toggleOriginal(show) {
                    original.hidden = !show;
                    layout.classList.toggle('is-comparing', show);
                    compare.textContent = show ? t('Masquer le PDF d\'origine') : t('Afficher le PDF d\'origine');
                }

                function showReport(r) {
                    var list = document.getElementById('pdf-checks');
                    function add(text, vars, warn) {
                        var li = document.createElement('li');
                        li.textContent = t(text, vars);
                        if (warn) { li.className = 'is-warning'; }
                        list.appendChild(li);
                    }
                    if (!r.complete) { add('Une partie du texte n\'a peut-être pas été reprise : comparez attentivement avec le PDF.', {}, true); }
                    if (r.garbled) { add('Certains caractères du PDF sont illisibles : corrigez-les dans le texte.', {}, true); }
                    if (r.found.length) {
                        add('Champs placés : {liste}', { liste: r.found.map(function (k) { return findField(k).label; }).join(', ') });
                    } else {
                        add('Aucun champ reconnu : insérez-les depuis le panneau.', {}, true);
                    }
                    r.unknown.forEach(function (text) { add('Zone à remplir non reconnue, laissée en pointillés : « {texte} »', { texte: text }, true); });
                    r.prefilled.forEach(function (text) { add('Déjà rempli dans le PDF, repris dans le texte : « {texte} »', { texte: text }, true); });
                    if (r.repeated.length) { add('Une même date ou un même lieu revient à plusieurs endroits : la valeur saisie sera identique partout.', {}, true); }
                    if (r.signatures.length) {
                        add('Signatures placées : {nombre}', { nombre: r.signatures.length });
                    } else {
                        add('Aucune signature reconnue : placez-la depuis le panneau.', {}, true);
                    }
                    if (r.companySignature) { add('La signature de la société est restée en texte : Belsign ne fait signer que la personne et ses représentants légaux.', {}, true); }
                    if (r.minor) {
                        add('Partie réservée aux mineurs, en orange : vérifiez où elle commence et où elle s\'arrête.', {}, true);
                    } else {
                        add('Aucune partie pour les mineurs. Activez « Personnes mineures » si besoin.');
                    }
                    if (r.columns) { add('Document sur deux colonnes : vérifiez l\'ordre des paragraphes.', {}, true); }
                    if (r.tables) { add('Tableau remis en texte simple : vérifiez sa lecture.', {}, true); }
                    if (r.checkboxes) { add('Cases à cocher laissées en texte : elles ne pourront pas être cochées.', {}, true); }
                    r.removed.forEach(function (text) { add('En-tête ou pied de page retiré : « {texte} »', { texte: text }, true); });
                    r.hyphens.forEach(function (text) { add('Mot avec tiret en fin de ligne, à vérifier : « {texte} »', { texte: text }, true); });
                }

                function load(file) {
                    if (!file || busy) { return; }
                    error.hidden = true;
                    if (file.size > 20 * 1024 * 1024) { fail('size'); return; }
                    busy = true;
                    pick.disabled = true;
                    pick.textContent = t('Lecture du PDF…');

                    import('/assets/js/pdf-import.js?v=<?= e(rawurlencode(BELSIGN_VERSION)) ?>').then(function (lib) {
                        return lib.readPdf(file).then(function (source) {
                            var result = lib.convert(source.pages, { fields: FIELD_CATALOG, signatures: SIGNATURE_CATALOG });

                            screen.hidden = true;
                            layout.hidden = false;
                            bar.forEach(function (el) { el.hidden = false; });
                            quill.setContents(quill.clipboard.convert({ html: result.html }), 'silent');
                            quill.history.clear();
                            minorSwitch.checked = result.report.minor;
                            applyMinorState();

                            if (source.logo) {
                                var files = new DataTransfer();
                                files.items.add(new File([source.logo.blob], 'logo.png', { type: 'image/png' }));
                                logoInput.files = files.files;
                                logoInput.dispatchEvent(new Event('change'));
                                widthInput.value = source.logo.width;
                                widthInput.dispatchEvent(new Event('input'));
                                var radio = document.querySelector('input[name="logo_align"][value="' + source.logo.align + '"]');
                                radio.checked = true;
                                radio.dispatchEvent(new Event('change'));
                            }

                            showReport(result.report);
                            refreshSummary();
                            durationInput.value = announcedDuration() || '';
                            refreshRetention();
                            markDirty();
                            toggleOriginal(true);
                            return lib.renderPages(source.pdf, original).catch(function () { toggleOriginal(false); });
                        });
                    }).catch(function (e) {
                        if (!e || !e.code) { console.error(e); }
                        fail(e && e.code);
                    }).then(function () {
                        busy = false;
                        pick.disabled = false;
                        pick.textContent = t('Choisir un PDF');
                        fileInput.value = '';
                    });
                }

                pick.addEventListener('click', function () { fileInput.click(); });
                fileInput.addEventListener('change', function (e) { e.stopPropagation(); load(fileInput.files[0]); });
                fileInput.addEventListener('input', function (e) { e.stopPropagation(); });
                ['dragover', 'dragleave', 'drop'].forEach(function (name) {
                    screen.addEventListener(name, function (e) {
                        e.preventDefault();
                        drop.classList.toggle('is-over', name === 'dragover');
                        if (name === 'drop') { load(e.dataTransfer.files[0]); }
                    });
                });
                compare.addEventListener('click', function () { toggleOriginal(original.hidden); });
            })();
<?php endif; ?>

            widthInput.addEventListener('input', function () {
                logoImg.style.width = widthInput.value + 'px';
                widthValue.textContent = widthInput.value + ' px';
            });

            document.querySelectorAll('input[name="logo_align"]').forEach(function (radio) {
                radio.addEventListener('change', function () {
                    logoBox.style.textAlign = radio.value;
                });
            });
        })();
    </script>
    <?= \Belsign\Layout::script('session') ?>
</body>
</html>
