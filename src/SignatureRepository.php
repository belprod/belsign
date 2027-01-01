<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Stocke les signatures capturees (canvas) comme fichiers PNG sous
 * storage/uploads/signatures/{document_id}/, hors de la zone publique.
 * asDataUris() les recharge en data URI pour BlockRenderer (aperçu et
 * generation PDF, phases suivantes).
 */
final class SignatureRepository
{
    private const DIRECTORY = 'uploads/signatures';

    /** Taille max d'une signature recue (data URI), et de l'image. */
    private const MAX_DATA_URI = 600_000;
    /** Taille exacte du cadre de signature : au-dela, l'image ne vient pas de l'application. */
    private const MAX_WIDTH = 1200;
    private const MAX_HEIGHT = 600;

    /**
     * Verifie une signature recue du navigateur (data URI PNG) et la
     * re-encode avec GD : seule une vraie image PNG de taille raisonnable
     * est acceptee, sans aucun contenu cache. Retourne le PNG binaire.
     */
    public static function cleanPng(string $dataUri): ?string
    {
        if (strlen($dataUri) > self::MAX_DATA_URI || !str_starts_with($dataUri, 'data:image/png;base64,')) {
            return null;
        }

        $binary = base64_decode(substr($dataUri, strlen('data:image/png;base64,')), true);
        $info = $binary !== false ? @getimagesizefromstring($binary) : false;

        if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] > self::MAX_WIDTH || $info[1] > self::MAX_HEIGHT) {
            return null;
        }

        $image = @imagecreatefromstring($binary);

        if ($image === false) {
            return null;
        }

        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * @param array<string,string> $signatures cle de signature => PNG binaire (voir cleanPng)
     */
    public static function replaceForDocument(int $documentId, array $signatures): void
    {
        self::deleteForDocument($documentId);

        $dir = self::directory($documentId);

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $stmt = Db::connection()->prepare(
            'INSERT INTO signatures (document_id, label, file_path) VALUES (:document_id, :label, :file_path)'
        );

        foreach ($signatures as $label => $png) {
            // Cle issue du catalogue (ContentRenderer::sanitize) ; controle
            // supplementaire car elle sert de nom de fichier.
            if (preg_match('/^[a-z0-9_]{1,40}$/', (string) $label) !== 1) {
                continue;
            }

            $path = $dir . '/' . $label . '.png';

            if (file_put_contents($path, $png, LOCK_EX) === false) {
                throw new \RuntimeException('Impossible d\'enregistrer la signature.');
            }

            $stmt->execute([
                ':document_id' => $documentId,
                ':label' => $label,
                ':file_path' => $path,
            ]);
        }
    }

    /**
     * @return array<string,string> label => data URI PNG
     */
    public static function asDataUris(int $documentId): array
    {
        $stmt = Db::connection()->prepare('SELECT label, file_path FROM signatures WHERE document_id = ?');
        $stmt->execute([$documentId]);

        $signatures = [];

        foreach ($stmt->fetchAll() as $row) {
            $row['file_path'] = (string) Storage::resolve($row['file_path']);

            if (is_file($row['file_path'])) {
                $signatures[$row['label']] = 'data:image/png;base64,'
                    . base64_encode((string) file_get_contents($row['file_path']));
            }
        }

        return $signatures;
    }

    public static function deleteForDocument(int $documentId): void
    {
        $stmt = Db::connection()->prepare('SELECT file_path FROM signatures WHERE document_id = ?');
        $stmt->execute([$documentId]);

        foreach ($stmt->fetchAll() as $row) {
            $row['file_path'] = (string) Storage::resolve($row['file_path']);

            if (is_file($row['file_path'])) {
                unlink($row['file_path']);
            }
        }

        $stmt = Db::connection()->prepare('DELETE FROM signatures WHERE document_id = ?');
        $stmt->execute([$documentId]);
        @rmdir(self::directory($documentId));
    }

    private static function directory(int $documentId): string
    {
        return rtrim((string) config('storage.path'), '/') . '/' . self::DIRECTORY . '/' . $documentId;
    }
}
