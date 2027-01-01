<?php

declare(strict_types=1);

namespace Belsign;

use FilesystemIterator;
use Phar;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Sauvegarde complete des donnees : base SQLite (copie coherente via
 * VACUUM INTO, meme pendant une signature), PDF signes, signatures et
 * logos, dans une archive datee sous storage/backups/. Les N archives les
 * plus recentes sont conservees.
 *
 * Utilisee par scripts/backup.php (tache planifiee), le bouton
 * « Télécharger une sauvegarde » et la mise a jour en un clic.
 */
final class Backup
{
    /** @return array{path:string,files:int} */
    public static function create(int $keep = 30): array
    {
        $storage = rtrim((string) config('storage.path'), '/');
        $backupDir = $storage . '/backups';
        $tempDir = $storage . '/temp';

        foreach ([$backupDir, $tempDir] as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $stamp = date('Y-m-d_His');
        $dbCopy = $tempDir . '/database-' . $stamp . '-' . bin2hex(random_bytes(4)) . '.sqlite';
        Db::connection()->exec('VACUUM INTO ' . Db::connection()->quote($dbCopy));

        // Fichiers a archiver : chemin dans l'archive => chemin sur disque.
        $files = ['database.sqlite' => $dbCopy];

        foreach (['pdfs', 'uploads'] as $dir) {
            $root = $storage . '/' . $dir;

            if (!is_dir($root)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getFilename() !== '.gitkeep') {
                    $files[$dir . '/' . substr($file->getPathname(), strlen($root) + 1)] = $file->getPathname();
                }
            }
        }

        try {
            if (class_exists(ZipArchive::class)) {
                $archive = $backupDir . '/belsign-' . $stamp . '.zip';
                $zip = new ZipArchive();
                $zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE);

                foreach ($files as $name => $path) {
                    $zip->addFile($path, $name);
                }

                $zip->close();
            } else {
                // Repli si l'extension zip est absente de l'hebergement.
                $tar = $backupDir . '/belsign-' . $stamp . '.tar';
                $phar = new PharData($tar);

                foreach ($files as $name => $path) {
                    $phar->addFile($path, $name);
                }

                $phar->compress(Phar::GZ);
                unset($phar);
                unlink($tar);
                $archive = $tar . '.gz';
            }
        } finally {
            @unlink($dbCopy);
        }

        $archives = glob($backupDir . '/belsign-*.{zip,tar.gz}', GLOB_BRACE) ?: [];
        rsort($archives);

        foreach (array_slice($archives, max(1, $keep)) as $old) {
            @unlink($old);
        }

        return ['path' => $archive, 'files' => count($files)];
    }
}
