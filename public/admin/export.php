<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\DocumentArchive;
use Belsign\DocumentRepository;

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

// Selection de l'historique : seulement ces documents.
if (is_string($_GET['ids'] ?? null)) {
    $filters = ['ids' => explode(',', $_GET['ids'])];
}

$documents = DocumentRepository::search($filters, 100000);
$files = DocumentArchive::files($documents);
$names = [];

foreach ($files as $name => $file) {
    $names[$file['id']] = $name;
}

// Tableau recapitulatif : separateur ";" et BOM UTF-8 pour Excel. Pas de
// caractere d'echappement (guillemets doubles, seule forme lue par Excel).
$csv = fopen('php://temp', 'w+');
fwrite($csv, "\xEF\xBB\xBF");
fputcsv($csv, [
    t('Date'), t('Prénom'), t('Nom'), t('Client'), t('Modèle'), t('Mineur'),
    t('Représentant légal 1'), t('Représentant légal 2'), t('Email'), t('Lieu'),
    t('Statut'), t('Fichier PDF'), t('Empreinte SHA-256'), t('Créé par'), t('Créé le'),
    t('Fin de l\'autorisation'), t('À conserver jusqu\'au'), t('Consentement retiré le'), t('Gelé'),
], ';', '"', '');

// Un texte saisi commencant par = + - @ serait execute comme une formule par
// Excel : l'apostrophe le force en texte.
$cell = static fn (?string $v): string => preg_match('/^[\s]*[=+\-@]/u', (string) $v) === 1 ? "'" . $v : (string) $v;
$localTime = static fn (?string $utc): string => $utc
    ? (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s')
    : '';

foreach ($documents as $document) {
    $file = $names[(int) $document['id']] ?? '';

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
        $document['pdf_path'] ? format_date($document['authorization_end']) : '',
        $document['pdf_path'] ? format_date($document['retention_until']) : '',
        format_date($document['withdrawn_at']),
        $document['hold_at'] ? t('Oui') : t('Non'),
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

$zipPath = DocumentArchive::zip($files, [$csvName => $table], 'PDF/');

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="belsign-export-' . $stamp . '.zip"');
header('Content-Length: ' . filesize($zipPath));
header('Cache-Control: no-store');
readfile($zipPath);
