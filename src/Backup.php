<?php

declare(strict_types=1);

namespace Belsign;

use FilesystemIterator;
use Phar;
use PDO;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Sauvegarde complete des donnees : base SQLite (copie coherente via
 * copyDatabase, meme pendant une signature), PDF signes, signatures et
 * logos, dans une archive datee sous storage/backups/. Les N archives les
 * plus recentes sont conservees.
 *
 * Utilisee par scripts/backup.php (tache planifiee), le bouton
 * « Télécharger une sauvegarde » et la mise a jour en un clic.
 */
final class Backup
{
    public const KEEP_CHOICES = [5, 10, 20, 30];
    private const ENCRYPTED_SUFFIX = '-chiffree.zip';
    /** Archive habituelle, dans l'archive chiffree. Les noms de fichiers, qui
     *  contiennent ceux des personnes, sont ainsi chiffres eux aussi. */
    private const INNER_NAME = 'sauvegarde.zip';

    public static function canEncrypt(): bool
    {
        return class_exists(ZipArchive::class) && method_exists(ZipArchive::class, 'isEncryptionMethodSupported')
            && ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256);
    }

    public static function isEncrypted(): bool
    {
        return (string) config('backup.password', '') !== '';
    }

    /** Mot de passe facile a recopier : 24 caracteres sans ambiguite (environ 118 bits). */
    public static function generatePassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $password = '';

        for ($i = 0; $i < 24; $i++) {
            $password .= ($i > 0 && $i % 6 === 0 ? '-' : '') . $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $password;
    }

    /** @return list<string> sauvegardes lisibles sans mot de passe */
    public static function unencrypted(): array
    {
        return array_values(array_filter(self::all(), static fn (string $path): bool => !str_ends_with($path, self::ENCRYPTED_SUFFIX)));
    }

    /** Relit entierement une sauvegarde chiffree : elle s'ouvre et son contenu est intact. */
    public static function verify(string $path, string $password): bool
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            return false;
        }

        $zip->setPassword($password);
        $copy = Storage::root() . '/temp/verification-' . bin2hex(random_bytes(6)) . '.zip';

        try {
            $in = $zip->getStream(self::INNER_NAME);
            $expected = $zip->statName(self::INNER_NAME);

            if ($in === false || $expected === false || @file_put_contents($copy, $in) !== $expected['size']) {
                return false;
            }

            $inner = new ZipArchive();
            $ok = $inner->open($copy, ZipArchive::CHECKCONS) === true && $inner->locateName('database.sqlite') !== false;

            if ($ok) {
                $inner->close();
            }

            return $ok;
        } finally {
            $zip->close();
            @unlink($copy);
        }
    }

    /** Archive chiffree contenant $plain. */
    private static function encrypt(string $plain, string $target, string $password): bool
    {
        $zip = new ZipArchive();
        $ok = $zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true
            && $zip->addFile($plain, self::INNER_NAME)
            // Deja compressee.
            && $zip->setCompressionName(self::INNER_NAME, ZipArchive::CM_STORE)
            && $zip->setEncryptionName(self::INNER_NAME, ZipArchive::EM_AES_256, $password);
        $ok = @$zip->close() && $ok;
        $check = new ZipArchive();

        // Jamais d'archive en clair qui passerait pour chiffree.
        if (!$ok || $check->open($target) !== true) {
            return false;
        }

        $ok = ($check->statName(self::INNER_NAME)['encryption_method'] ?? 0) === ZipArchive::EM_AES_256;
        $check->close();

        return $ok;
    }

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

    /** Copie coherente de la base, meme si quelqu'un signe au meme moment. */
    private static function copyDatabase(string $target): void
    {
        $db = Db::connection();

        if (version_compare((string) $db->query('SELECT sqlite_version()')->fetchColumn(), '3.27.0', '>=')) {
            $db->exec('VACUUM INTO ' . $db->quote($target));

            return;
        }

        // SQLite plus ancien (certains hebergements mutualises) : VACUUM INTO
        // n'existe pas. Les ecritures attendent pendant la copie du fichier.
        $source = Storage::root() . '/database.sqlite';
        $db->exec('BEGIN IMMEDIATE');

        try {
            $copied = @copy($source, $target) && filesize($target) === filesize($source);
        } finally {
            $db->exec('ROLLBACK');
        }

        if (!$copied) {
            throw new RuntimeException(Storage::fullMessage());
        }

        // Comme VACUUM INTO : les donnees effacees ne restent pas dans la copie.
        $copy = new PDO('sqlite:' . $target, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $copy->exec('VACUUM');

        if ($copy->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException(t('La sauvegarde n\'a pas pu être écrite (espace disque ou droits d\'écriture).'));
        }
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
        $password = (string) config('backup.password', '');

        if ($password !== '' && !self::canEncrypt()) {
            // Mieux vaut une erreur visible qu'une sauvegarde en clair inattendue.
            throw new RuntimeException(t('Les sauvegardes doivent être chiffrées, mais cet hébergement ne le permet plus (extension zip).'));
        }

        $storage = Storage::root();
        $backupDir = $storage . '/backups';
        $tempDir = $storage . '/temp';

        foreach ([$backupDir, $tempDir] as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        // Restes d'une operation coupee net (serveur redemarre...) : ils peuvent
        // contenir la base en clair.
        foreach (glob($tempDir . '/{database-,sauvegarde-,verification-,export-}*', GLOB_BRACE) ?: [] as $left) {
            if (is_file($left) && (int) @filemtime($left) < time() - 3600) {
                @unlink($left);
            }
        }

        // Temps ou memoire depasses : « finally » n'est pas execute, ceci l'est.
        // Zip ecrit a cote de l'archive, avec un suffixe : tout est efface.
        $run = bin2hex(random_bytes(6));
        register_shutdown_function(static function () use ($tempDir, $run): void {
            foreach (glob($tempDir . '/*-' . $run . '*') ?: [] as $left) {
                @unlink($left);
            }
        });

        if (PHP_SAPI !== 'cli') {
            @set_time_limit(300);
        }

        $stamp = date('Y-m-d_His');
        $dbCopy = $tempDir . '/database-' . $run . '.sqlite';
        self::copyDatabase($dbCopy);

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
                $partial = $tempDir . '/sauvegarde-' . $run . '.zip';
                $zip = new ZipArchive();
                $ok = $zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;

                foreach ($ok ? $files : [] as $name => $path) {
                    $ok = $zip->addFile($path, $name) && $ok;
                }

                $ok = $ok && @$zip->close();
                $check = new ZipArchive();

                $ok = $ok && $check->open($partial) === true && $check->numFiles === count($files);

                if ($ok) {
                    $check->close();
                }

                if ($ok && $password !== '') {
                    $archive = $backupDir . '/belsign-' . $stamp . self::ENCRYPTED_SUFFIX;
                    $plain = $partial;
                    $partial = $tempDir . '/sauvegarde-' . $run . '-chiffree.zip';
                    $ok = self::encrypt($plain, $partial, $password);
                    @unlink($plain);
                }

                if (!$ok || !rename($partial, $archive)) {
                    @unlink($partial);
                    throw new RuntimeException(t('La sauvegarde n\'a pas pu être écrite (espace disque ou droits d\'écriture).'));
                }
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
