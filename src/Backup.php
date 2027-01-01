<?php

declare(strict_types=1);

namespace Belsign;

use FilesystemIterator;
use Phar;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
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
    public const KEEP_CHOICES = [5, 10, 20, 30];

    /** Nombre de sauvegardes conservees (Reglages > Sauvegarde). */
    public static function keep(): int
    {
        return max(1, (int) Settings::get('backup_keep', '30'));
    }

    /** @return list<string> archives presentes, de la plus recente a la plus ancienne */
    public static function all(): array
    {
        $archives = glob(Storage::root() . '/backups/belsign-*.{zip,tar.gz}', GLOB_BRACE) ?: [];
        rsort($archives);

        return $archives;
    }

    /**
     * Une sauvegarde incomplete (disque plein...) leve une exception et ne
     * laisse aucun fichier : elle ne passe jamais pour une sauvegarde valable.
     *
     * @return array{path:string,files:int}
     */
    public static function create(?int $keep = null): array
    {
        $keep ??= self::keep();
        $storage = Storage::root();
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
                // Nom provisoire : l'archive n'apparait qu'une fois complete.
                $partial = $tempDir . '/sauvegarde-' . bin2hex(random_bytes(6)) . '.zip';
                $zip = new ZipArchive();
                $ok = $zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;

                foreach ($ok ? $files : [] as $name => $path) {
                    $ok = $zip->addFile($path, $name) && $ok;
                }

                $ok = $ok && @$zip->close();
                $check = new ZipArchive();

                if (!$ok || $check->open($partial) !== true || $check->numFiles !== count($files) || !rename($partial, $archive)) {
                    @unlink($partial);
                    throw new RuntimeException(t('La sauvegarde n\'a pas pu être écrite (espace disque ou droits d\'écriture).'));
                }

                $check->close();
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

        foreach (array_slice(self::all(), max(1, $keep)) as $old) {
            @unlink($old);
        }

        return ['path' => $archive, 'files' => count($files)];
    }
}
