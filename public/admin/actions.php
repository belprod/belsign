<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\ActivityLog;
use Belsign\Auth;
use Belsign\DocumentArchive;
use Belsign\DocumentRepository;
use Belsign\DocumentSelection;
use Belsign\Mailer;
use Belsign\Nav;
use Belsign\Retention;

/*
 * Actions sur une selection de documents : telecharger, envoyer par email,
 * supprimer. 1) la selection est recue et figee, 2) elle est relue et
 * confirmee ici, 3) l'action est faite et journalisee.
 */

$user = Auth::requireRole('admin');

/** PDF joints un par un jusqu'a ce nombre, en une archive au-dela. */
const BELSIGN_MAX_ATTACHMENTS = 5;
/** Taille maximale d'un envoi : la plupart des messageries refusent plus de 20 a 25 Mo, encodage compris. */
const BELSIGN_MAX_MAIL_BYTES = 15 * 1024 * 1024;

$plural = static fn (int $n, string $one, string $many): string => t($n > 1 || ($n === 0 && \Belsign\I18n::lang() === 'en') ? $many : $one, ['n' => $n]);
$leave = static function (string $url, ?array $flash = null): never {
    if ($flash !== null) {
        $_SESSION['flash_documents'] = $flash;
    }

    header('Location: ' . $url);
    exit;
};
$token = is_string($_GET['s'] ?? null) ? $_GET['s'] : '';

// ---------- 1. Selection recue ----------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token === '') {
    $back = DocumentSelection::back($_POST['back'] ?? null);
    $action = (string) ($_POST['action'] ?? '');

    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $leave($back, [false, t('Votre session a expiré, veuillez réessayer.')]);
    }

    $filters = [];

    foreach (['client', 'nom', 'prenom', 'date_autorisation'] as $key) {
        $filters[$key] = trim((string) ($_GET[$key] ?? ''));
    }

    $all = ($_POST['all'] ?? '') === '1';
    $ids = is_array($_POST['ids'] ?? null) ? array_filter(array_map('intval', $_POST['ids'])) : [];

    if (!$all && $ids === []) {
        $leave($back, [false, t('Sélectionnez au moins un document.')]);
    }

    if ($action === 'download') {
        $leave('/admin/export.php?' . http_build_query($all ? array_filter($filters, static fn ($v) => $v !== '') : ['ids' => implode(',', $ids)]));
    }

    if (!in_array($action, ['send', 'delete'], true)) {
        $leave($back);
    }

    $ids = array_column(DocumentRepository::search($all ? $filters : ['ids' => $ids], 100000), 'id');
    $leave('/admin/actions.php?s=' . DocumentSelection::store($action, $ids, $back));
}

// ---------- 2. Selection relue ----------

$selection = DocumentSelection::get($token);

if ($selection === null) {
    $leave('/admin/documents.php');
}

$action = $selection['action'];
$back = $selection['back'];
$documents = DocumentRepository::search(['ids' => $selection['ids']], 100000);

if ($action === 'delete') {
    $skipped = array_filter($documents, static fn (array $d): bool => !empty($d['hold_at']));
    $kept = array_filter($documents, static fn (array $d): bool => empty($d['hold_at']));
} else {
    $skipped = array_filter($documents, static fn (array $d): bool => empty($d['pdf_path']));
    $kept = array_filter($documents, static fn (array $d): bool => !empty($d['pdf_path']));
}

$kept = array_values($kept);
$count = count($kept);
$needed = $action === 'delete' ? count(array_filter($kept, [Retention::class, 'isNeeded'])) : 0;
$email = trim((string) ($_POST['email'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));
$errors = [];

// ---------- 3. Confirmation ----------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $count > 0) {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = t('Votre session a expiré, veuillez réessayer.');
    } elseif ($action === 'delete') {
        // Le nombre confirme doit etre celui qui etait affiche.
        if ((int) ($_POST['needed'] ?? -1) !== $needed) {
            $errors[] = t('La situation de certains documents a changé : vérifiez la liste, puis confirmez de nouveau.');
        } elseif ($needed > 0 && ($_POST['ack'] ?? '') !== '1') {
            $errors[] = t('Cochez la case pour confirmer la suppression de documents encore utiles.');
        } else {
            set_time_limit(0);
            $deleted = [];
            $failed = 0;

            foreach ($kept as $document) {
                try {
                    DocumentRepository::delete($document);
                    $deleted[] = ActivityLog::reference($document);
                } catch (Throwable $e) {
                    error_log('Suppression du document ' . $document['id'] . ' : ' . $e->getMessage());
                    $failed++;
                }
            }

            if ($deleted !== []) {
                ActivityLog::add('delete', implode(' ; ', $deleted), (int) $user['id']);
            }

            DocumentSelection::forget($token);
            $done = $plural(count($deleted), '{n} document supprimé.', '{n} documents supprimés.');
            $leave($back, [$failed === 0, $failed === 0 ? $done : $done . ' ' . $plural($failed, '{n} document n\'a pas pu être supprimé.', '{n} documents n\'ont pas pu être supprimés.')]);
        }
    } else {
        $files = DocumentArchive::files($kept);
        $bytes = array_sum(array_map(static fn (array $f): int => (int) filesize($f['path']), $files));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = t('Adresse email invalide.');
        } elseif (mb_strlen($message) > 2000) {
            $errors[] = t('Le message ne doit pas dépasser 2 000 caractères.');
        } elseif (count($files) < $count) {
            $errors[] = t('Le PDF d\'un des documents est introuvable sur le serveur : rien n\'a été envoyé.');
        } elseif ($bytes > BELSIGN_MAX_MAIL_BYTES) {
            $errors[] = t('Cette sélection est trop lourde pour un email ({taille} Mo, 15 Mo maximum). Envoyez-la en plusieurs fois, ou téléchargez-la.', ['taille' => (int) ceil($bytes / 1048576)]);
        } elseif (count($files) > BELSIGN_MAX_ATTACHMENTS && !class_exists(ZipArchive::class)) {
            $errors[] = t('Votre hébergement ne permet pas de créer une archive : envoyez 5 documents au maximum à la fois.');
        } else {
            set_time_limit(120);
            $attachments = [];

            if (count($files) > BELSIGN_MAX_ATTACHMENTS) {
                $attachments['documents-' . date('Y-m-d') . '.zip'] = (string) file_get_contents(DocumentArchive::zip($files));
            } else {
                foreach ($files as $name => $file) {
                    $attachments[$name] = (string) file_get_contents($file['path']);
                }
            }

            $subject = $count === 1
                ? t('Document signé : {titre}', ['titre' => $kept[0]['model_name']])
                : t('{n} documents signés', ['n' => $count]);
            $intro = $count === 1
                ? t('{email} vous transmet un document signé, en pièce jointe.', ['email' => $user['email']])
                : t('{email} vous transmet {n} documents signés, en pièce jointe.', ['email' => $user['email'], 'n' => $count]);
            $body = t('Bonjour,') . "\n\n" . $intro . "\n\n" . ($message !== '' ? $message . "\n\n" : '')
                . t('Ces documents contiennent des données personnelles : ne les transmettez qu\'aux personnes qui en ont besoin.');

            if (Mailer::send($email, $subject, $body, $attachments)) {
                ActivityLog::add('send', $email . ' : ' . implode(' ; ', array_map([ActivityLog::class, 'reference'], $kept)), (int) $user['id']);
                DocumentSelection::forget($token);
                $leave($back, [true, $count === 1
                    ? t('Document envoyé à {email}.', ['email' => $email])
                    : t('{n} documents envoyés à {email}.', ['n' => $count, 'email' => $email])]);
            }

            $errors[] = t('L\'envoi a échoué. Vérifiez l\'adresse et les réglages d\'email du serveur.');
        }
    }
}

$title = $action === 'delete'
    ? $plural($count, 'Supprimer {n} document', 'Supprimer {n} documents')
    : $plural($count, 'Envoyer {n} document par email', 'Envoyer {n} documents par email');
$shown = array_slice($kept, 0, 50);
?>
<!doctype html>
<html lang="<?= e(\Belsign\I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> — <?= e(\Belsign\Branding::name()) ?></title>
    <?= \Belsign\Branding::head() ?>
</head>
<body>
    <?= Nav::render($user) ?>
    <div class="container container--medium">
        <h1><?= e($title) ?></h1>

        <?php foreach ($errors as $error): ?>
            <div class="error" role="alert"><?= e($error) ?></div>
        <?php endforeach; ?>

        <?php if ($skipped !== []): ?>
            <div class="notice">
                <?php if ($action === 'delete'): ?>
                    <?= e($plural(count($skipped), '{n} document gelé ne sera pas supprimé.', '{n} documents gelés ne seront pas supprimés.')) ?>
                <?php else: ?>
                    <?= e($plural(count($skipped), '{n} document pas encore signé ne sera pas envoyé.', '{n} documents pas encore signés ne seront pas envoyés.')) ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($count === 0): ?>
            <p><?= e(t('Aucun document de la sélection n\'est concerné.')) ?></p>
            <p><a class="button button--secondary" href="<?= e($back) ?>"><?= e(t('Retour')) ?></a></p>
        <?php else: ?>
            <ul class="card dash-list selection-list">
                <?php foreach ($shown as $document): ?>
                    <li>
                        <div>
                            <strong><?= e($document['prenom'] . ' ' . $document['nom']) ?></strong>
                            <?= DocumentSelection::tags($document) ?>
                            <span class="muted"><?= e($document['model_name']) ?> · <?= e(format_date($document['date_autorisation'])) ?><?php if ($action === 'delete' && $document['pdf_path'] && $document['retention_until']): ?> · <?= e(t('à conserver jusqu\'au {date}', ['date' => format_date($document['retention_until'])])) ?><?php endif; ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
                <?php if ($count > count($shown)): ?>
                    <li class="muted"><?= e($plural($count - count($shown), 'et {n} autre document', 'et {n} autres documents')) ?></li>
                <?php endif; ?>
            </ul>

            <form method="post" action="/admin/actions.php?s=<?= e($token) ?>" class="card" data-once>
                <?= Auth::csrfField() ?>
                <?php if ($action === 'delete'): ?>
                    <input type="hidden" name="needed" value="<?= $needed ?>">
                    <p><?= e(t('Les PDF, les signatures et les informations saisies seront effacés définitivement du serveur. Les sauvegardes déjà faites les contiennent toujours.')) ?></p>
                    <?php if ($needed > 0): ?>
                        <div class="error">
                            <?= e($plural($needed, '{n} document est encore utile : sans lui, vous ne pourrez plus prouver l\'autorisation.', '{n} documents sont encore utiles : sans eux, vous ne pourrez plus prouver les autorisations.')) ?>
                        </div>
                        <div class="checkbox-field">
                            <input type="checkbox" id="ack" name="ack" value="1" required>
                            <label for="ack"><?= e(t('J\'ai compris, supprimer quand même')) ?></label>
                        </div>
                    <?php endif; ?>
                    <div class="form-actions">
                        <button type="submit" class="button button--danger"><?= e(t('Supprimer définitivement')) ?></button>
                        <a class="button button--secondary" href="<?= e($back) ?>"><?= e(t('Annuler')) ?></a>
                    </div>
                <?php else: ?>
                    <label for="email"><?= e(t('Adresse email du destinataire')) ?></label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="off" required autofocus>
                    <label for="message"><?= e(t('Message (facultatif)')) ?></label>
                    <textarea id="message" name="message" rows="4" maxlength="2000"><?= e($message) ?></textarea>
                    <p class="muted">
                        <?php if ($count > BELSIGN_MAX_ATTACHMENTS): ?>
                            <?= e(t('Les PDF seront réunis dans une archive ZIP.')) ?>
                        <?php else: ?>
                            <?= e(t('Les PDF seront joints à l\'email.')) ?>
                        <?php endif; ?>
                        <?= e(t('Vérifiez bien l\'adresse : un email envoyé ne peut pas être repris.')) ?>
                    </p>
                    <div class="form-actions">
                        <button type="submit"><?= e(t('Envoyer')) ?></button>
                        <a class="button button--secondary" href="<?= e($back) ?>"><?= e(t('Annuler')) ?></a>
                    </div>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
    <script nonce="<?= e(csp_nonce()) ?>">
        // Un seul envoi, meme en cas de double clic.
        document.querySelectorAll('form[data-once]').forEach(function (form) {
            form.addEventListener('submit', function () {
                var button = form.querySelector('button[type="submit"]');
                setTimeout(function () { button.disabled = true; }, 0);
            });
            window.addEventListener('pageshow', function () { form.querySelector('button[type="submit"]').disabled = false; });
        });
    </script>
</body>
</html>
