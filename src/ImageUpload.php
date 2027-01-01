<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Enregistrement sur des images envoyees par les administrateurs (logo de
 * l'application, icone, logos des modeles).
 *
 * L'image n'est jamais stockee telle quelle : elle est decodee puis
 * re-encodee en PNG par GD, et redimensionnee. Un fichier piege (image
 * polyglotte contenant du HTML ou du PHP, metadonnees) ne survit pas a
 * cette conversion. Le SVG n'est pas accepte (il peut contenir du script).
 */
final class ImageUpload
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** @return string|null message d'erreur, ou null en cas de succes */
    public static function storeAsPng(array $upload, int $maxSide, string $destination): ?string
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $upload['tmp_name'])) {
            return t('L\'image n\'a pas pu être envoyée, réessayez.');
        }

        if ((int) $upload['size'] > self::MAX_BYTES) {
            return t('L\'image ne doit pas dépasser 2 Mo.');
        }

        $info = @getimagesize($upload['tmp_name']);
        $loaders = [
            IMAGETYPE_PNG => 'imagecreatefrompng',
            IMAGETYPE_JPEG => 'imagecreatefromjpeg',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
        ];

        if ($info === false || !isset($loaders[$info[2]]) || !function_exists($loaders[$info[2]])) {
            return t('L\'image doit être au format PNG, JPEG ou WebP.');
        }

        // Garde-fou memoire : une image enorme ferait echouer GD.
        if ($info[0] * $info[1] > 25_000_000) {
            return t('L\'image est trop grande (25 millions de pixels maximum).');
        }

        $source = @$loaders[$info[2]]($upload['tmp_name']);

        if ($source === false) {
            return t('L\'image est illisible ou endommagée.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $image = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $dir = dirname($destination);

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $ok = imagepng($image, $destination, 9);

        return $ok ? null : t('L\'image n\'a pas pu être enregistrée (droits d\'écriture sur storage/ ?).');
    }
}
