<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentPresenter;
use Belsign\DocumentRepository;
use Belsign\ModelRepository;

/*
 * Export groupe des documents de l'historique (memes filtres que la
 * recherche) : archive ZIP avec les PDF signes et un tableau recapitulatif
 * (CSV, ouvrable dans Excel). Sans l'extension zip : tableau seul.
 */

Auth::requireRole('admin');

$filters = [
    'client' => trim((string) ($_GET['client'] ?? '')),
    'nom' => trim((string) ($_GET['nom'] ?? '')),
    'prenom' => trim((string) ($_GET['prenom'] ?? '')),
    'date_autorisation' => trim((string) ($_GET['date_autorisation'] ?? '')),
];
$documents = DocumentRepository::search($filters, 100000);
$pdfDir = realpath(rtrim((string) config('storage.path'), '/') . '/pdfs');
$models = [];

// Tableau recapitulatif : separateur ";" et BOM UTF-8 pour Excel. Pas de
// caractere d'echappement (guillemets doubles, seule forme lue par Excel).
$csv = fopen('php://temp', 'w+');
fwrite($csv, "\xEF\xBB\xBF");
fputcsv($csv, [
    t('Date'), t('Prénom'), t('Nom'), t('Client'), t('Modèle'), t('Mineur'),
    t('Représentant légal 1'), t('Représentant légal 2'), t('Email'), t('Lieu'),
    t('Statut'), t('Fichier PDF'), t('Empreinte SHA-256'), t('Créé par'), t('Créé le'),
], ';', '"', '');

$pdfs = [];

// Un texte saisi commencant par = + - @ serait execute comme une formule par
// Excel : l'apostrophe le force en texte.
$cell = static fn (?string $v): string => preg_match('/^[\s]*[=+\-@]/u', (string) $v) === 1 ? "'" . $v : (string) $v;
$localTime = static fn (?string $utc): string => $utc
    ? (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s')
    : '';

foreach ($documents as $document) {
    $model = $models[$document['model_id']] ??= ModelRepository::find((int) $document['model_id']);
    $file = '';
    $path = (string) ($document['pdf_path'] ?? '');

    if ($path !== '' && $pdfDir !== false && is_file($path) && str_starts_with((string) realpath($path), $pdfDir . DIRECTORY_SEPARATOR) && $model !== null) {
        // Nom date_client_nom_prenom, rendu unique si deux documents se ressemblent.
        $base = substr(DocumentPresenter::downloadName($document, $model), 0, -4);
        $file = $base . '.pdf';

        for ($i = 2; isset($pdfs[$file]); $i++) {
            $file = $base . '_' . $i . '.pdf';
        }

        $pdfs[$file] = $path;
    }

    fputcsv($csv, [
        format_date($document['date_autorisation']),
        $cell($document['prenom']),
        $cell($document['nom']),
        $cell($document['client']),
        $cell($document['model_name']),
        $document['mineur'] ? t('Oui') : t('Non'),
        $cell(trim(($document['representant1_prenom'] ?? '') . ' ' . ($document['representant1_nom'] ?? ''))),
        $cell(trim(($document['representant2_prenom'] ?? '') . ' ' . ($document['representant2_nom'] ?? ''))),
        $cell($document['email'] ?? ''),
        $cell($document['lieu'] ?? ''),
        $document['pdf_path'] ? t('Signé') : t('En attente'),
        $file,
        $document['pdf_sha256'] ?? '',
        $document['created_by_email'] ?? '',
        $localTime($document['created_at']),
    ], ';', '"', '');
}

rewind($csv);
$table = (string) stream_get_contents($csv);
fclose($csv);

$stamp = date('Y-m-d');
$csvName = t('recapitulatif') . '.csv';

if (!class_exists(ZipArchive::class)) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="belsign-export-' . $stamp . '.csv"');
    echo $table;
    exit;
}

$zipPath = rtrim((string) config('storage.path'), '/') . '/temp/export-' . bin2hex(random_bytes(6)) . '.zip';
// Supprimee meme si le telechargement est interrompu.
register_shutdown_function(static function () use ($zipPath): void {
    @unlink($zipPath);
});
$zip = new ZipArchive();

if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new RuntimeException('Export : archive impossible a creer.');
}

$zip->addFromString($csvName, $table);

foreach ($pdfs as $name => $path) {
    $zip->addFile($path, 'PDF/' . $name);
}

if (!$zip->close()) {
    throw new RuntimeException('Export : archive impossible a ecrire (espace disque ?).');
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="belsign-export-' . $stamp . '.zip"');
header('Content-Length: ' . filesize($zipPath));
header('Cache-Control: no-store');
readfile($zipPath);
