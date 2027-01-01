<?php

declare(strict_types=1);

/**
 * Sert le logo et l'icone de l'application (storage/ n'est pas public).
 * Accessible sans connexion : le logo s'affiche aussi sur la page de
 * connexion. Seuls les deux fichiers connus peuvent etre lus (liste
 * fermee, aucun chemin venant de la requete).
 */

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Branding;

$type = (string) ($_GET['f'] ?? '');
$path = in_array($type, ['logo', 'icon'], true) ? Branding::imagePath($type) : null;

if ($path === null) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
// L'URL contient la date de modification (v=...) : cache long sans risque.
header('Cache-Control: public, max-age=31536000, immutable');
header('Content-Length: ' . filesize($path));
readfile($path);
