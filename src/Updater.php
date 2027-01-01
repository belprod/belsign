<?php

declare(strict_types=1);

namespace Belsign;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Mise a jour en un clic depuis les versions publiees sur GitHub.
 *
 * Etapes : place disponible, sauvegarde complete des donnees,
 * telechargement de l'archive et de son empreinte SHA-256, verification,
 * extraction et controle du contenu, puis remplacement des fichiers. Ne
 * touche jamais a config/.env ni a storage/. La base est mise a niveau
 * automatiquement au chargement suivant (Migrator).
 */
final class Updater
{
    private const CACHE_HOURS = 6;
    /** Place necessaire : archive, version extraite et anciens fichiers, avec une marge. */
    private const SPACE_BYTES = 40 * 1048576;

    public static function repo(): string
    {
        $repo = (string) config('app.update_repo', 'belprod/belsign');

        return preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo) === 1 ? $repo : 'belprod/belsign';
    }

    /**
     * Derniere version publiee (mise en cache quelques heures).
     *
     * @return array{version:string,zip:string,sha:string,notes:string,url:string,checked_at:int}|null
     */
    public static function latest(bool $force = false, int $timeout = 10): ?array
    {
        $cached = json_decode((string) Settings::get('update_check', ''), true);

        if (!$force && is_array($cached) && time() - (int) ($cached['checked_at'] ?? 0) < self::CACHE_HOURS * 3600) {
            return $cached['version'] ?? null ? $cached : null;
        }

        $release = json_decode((string) self::http('https://api.github.com/repos/' . self::repo() . '/releases/latest', $timeout), true);

        if (!is_array($release) || !isset($release['tag_name'])) {
            // Echec memorise aussi : sans cela, chaque page attendrait de
            // nouveau la reponse d'un GitHub injoignable.
            Settings::set('update_check', (string) json_encode(['version' => null, 'checked_at' => time()]));

            return null;
        }

        $version = ltrim((string) $release['tag_name'], 'v');
        $assets = [];

        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $assets[(string) $asset['name']] = (string) $asset['browser_download_url'];
        }

        $zipName = 'belsign-' . $version . '.zip';
        $info = [
            'version' => $version,
            'zip' => $assets[$zipName] ?? '',
            'sha' => $assets[$zipName . '.sha256'] ?? '',
            'notes' => mb_substr((string) ($release['body'] ?? ''), 0, 4000),
            'url' => (string) ($release['html_url'] ?? ''),
            'checked_at' => time(),
        ];
        Settings::set('update_check', (string) json_encode($info));

        return $info;
    }

    public static function isNewer(?array $latest): bool
    {
        return $latest !== null
            && preg_match('/^\d+\.\d+\.\d+$/', $latest['version']) === 1
            && version_compare($latest['version'], BELSIGN_VERSION, '>');
    }

    /** Raisons empechant la mise a jour automatique sur cet hebergement. */
    public static function problems(): array
    {
        $problems = [];

        if (!class_exists(ZipArchive::class)) {
            $problems[] = t('L\'extension PHP zip est absente : mettez à jour par FTP.');
        }

        if (!function_exists('curl_init') && !filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
            $problems[] = t('Le serveur ne peut pas télécharger de fichiers (ni curl ni allow_url_fopen).');
        }

        foreach (['', 'public', 'src', 'vendor', 'scripts', 'config', 'storage/temp', 'storage/backups'] as $dir) {
            $path = str_starts_with($dir, 'storage/') ? Storage::root() . substr($dir, 7) : self::root() . '/' . $dir;

            // storage/backups/ n'existe qu'apres la premiere sauvegarde.
            if (!is_writable(is_dir($path) ? $path : dirname($path))) {
                $problems[] = t('Le dossier {dossier} n\'est pas accessible en écriture.', ['dossier' => ($dir !== '' ? $dir : '.') . '/']);
            }
        }

        return $problems;
    }

    /**
     * @return array{version:string,backup:string,files:int}
     */
    public static function apply(array $latest): array
    {
        if (!self::isNewer($latest) || $latest['zip'] === '' || $latest['sha'] === '') {
            throw new RuntimeException(t('Aucune mise à jour applicable.'));
        }

        // Uniquement les fichiers des versions du depot officiel.
        $prefix = 'https://github.com/' . self::repo() . '/releases/download/';

        if (!str_starts_with($latest['zip'], $prefix) || !str_starts_with($latest['sha'], $prefix)) {
            throw new RuntimeException(t('Adresse de téléchargement inattendue.'));
        }

        if (($problems = self::problems()) !== []) {
            throw new RuntimeException(implode(' ', $problems));
        }

        @set_time_limit(300);
        // Fermer l'onglet ne doit pas interrompre le remplacement des fichiers.
        ignore_user_abort(true);
        $lock = fopen(Storage::root() . '/temp/update.lock', 'c');

        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException(t('Une mise à jour est déjà en cours.'));
        }

        $version = $latest['version'];
        $temp = rtrim((string) config('storage.path'), '/') . '/temp/update-' . $version . '-' . bin2hex(random_bytes(4));
        $zipFile = $temp . '.zip';

        try {
            // 1. Sauvegarde complete d'abord, tant que rien n'occupe de place.
            self::cleanup();
            self::checkSpace($temp . '-espace');
            $backup = Backup::create();
            self::checkSpace($temp . '-espace');

            // 2. Telechargement et verification de l'empreinte.
            $expected = strtolower(substr(trim((string) self::http($latest['sha'], 30)), 0, 64));
            $content = self::http($latest['zip'], 120);

            if (preg_match('/^[a-f0-9]{64}$/', $expected) !== 1 || $content === null || !hash_equals($expected, hash('sha256', $content))) {
                throw new RuntimeException(t('L\'archive téléchargée est incomplète ou altérée (empreinte SHA-256 différente).'));
            }

            if (@file_put_contents($zipFile, $content) !== strlen($content)) {
                throw new RuntimeException(Storage::fullMessage());
            }

            unset($content);

            // 3. Extraction et controle du contenu.
            $zip = new ZipArchive();

            if ($zip->open($zipFile) !== true || !$zip->extractTo($temp)) {
                throw new RuntimeException(t('Impossible d\'extraire l\'archive.'));
            }

            $zip->close();
            $source = $temp . '/belsign-' . $version;

            if (trim((string) @file_get_contents($source . '/VERSION')) !== $version || !is_file($source . '/src/bootstrap.php') || !is_file($source . '/public/index.php')) {
                throw new RuntimeException(t('Le contenu de l\'archive est inattendu.'));
            }

            // 4. Remplacement des fichiers (jamais config/.env ni storage/).
            $count = self::replaceFiles($source, self::root(), $temp . '-ancien');
        } finally {
            @unlink($zipFile);
            self::removeTree($temp);
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        Settings::set('update_check', null);

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return ['version' => $version, 'backup' => basename($backup['path']), 'files' => $count];
    }

    /**
     * Essai d'ecriture reel : sur un hebergement mutualise, la place libre
     * annoncee par le serveur ne tient pas compte du quota du compte.
     */
    private static function checkSpace(string $path): void
    {
        $chunk = random_bytes(1048576);
        $file = @fopen($path, 'wb');
        $written = 0;

        if ($file !== false) {
            while ($written < self::SPACE_BYTES && ($n = @fwrite($file, $chunk)) === strlen($chunk)) {
                $written += $n;
            }

            $flushed = @fflush($file);
            @fclose($file);
            @unlink($path);

            if ($flushed && $written >= self::SPACE_BYTES) {
                return;
            }
        }

        throw new RuntimeException(Storage::fullMessage());
    }

    /**
     * Restes d'une mise a jour interrompue. Les anciens fichiers que
     * l'application n'a pas pu remettre en place (-ancien) sont gardes 30
     * jours : ils servent a une remise en place par FTP.
     */
    public static function cleanup(): void
    {
        foreach (glob(Storage::root() . '/temp/update-*') ?: [] as $left) {
            $age = time() - (int) @filemtime($left);

            if ($age < (str_ends_with($left, '-ancien') ? 30 * 86400 : 3600)) {
                continue;
            }

            is_dir($left) ? self::removeTree($left) : @unlink($left);
        }
    }

    private static function root(): string
    {
        return (string) realpath(__DIR__ . '/..');
    }

    /**
     * Remplace les fichiers de l'application. En cas d'echec en cours de
     * route, les anciens fichiers sont remis en place : jamais de melange
     * de deux versions.
     */
    private static function replaceFiles(string $source, string $target, string $previous): int
    {
        $done = [];

        try {
            $count = self::copyTree($source, $target, $previous, $done);
        } catch (\Throwable $e) {
            $restored = true;

            foreach (array_reverse($done) as $relative) {
                $old = $previous . '/' . $relative;
                $restored = (is_file($old) ? @copy($old, $target . '/' . $relative) : @unlink($target . '/' . $relative)) && $restored;
            }

            if (!$restored) {
                // Les originaux sont gardes pour une remise en place par FTP.
                throw new RuntimeException($e->getMessage() . ' ' . t('Anciens fichiers à remettre par FTP : {dossier}.', ['dossier' => 'storage/temp/' . basename($previous)]));
            }

            self::removeTree($previous);

            throw new RuntimeException($e->getMessage() . ' ' . t('La version précédente a été remise en place.'));
        }

        self::removeTree($previous);

        return $count;
    }

    /** @param list<string> $done fichiers deja remplaces, pour un retour en arriere */
    private static function copyTree(string $source, string $target, string $previous, array &$done): int
    {
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = substr($item->getPathname(), strlen($source) + 1);

            if ($relative === 'storage' || str_starts_with($relative, 'storage/') || $relative === 'config/.env') {
                continue;
            }

            $destination = $target . '/' . $relative;

            if ($item->isDir()) {
                if (!is_dir($destination) && !mkdir($destination, 0775, true)) {
                    throw new RuntimeException(t('Impossible de créer {dossier}.', ['dossier' => $relative]));
                }

                continue;
            }

            // Fichier inchange d'une version a l'autre : rien a ecrire, donc
            // rien qui puisse echouer (droits, espace disque).
            if (is_file($destination) && @filesize($destination) === $item->getSize()
                && @hash_file('sha256', $destination) === hash_file('sha256', $item->getPathname())) {
                continue;
            }

            error_clear_last();
            // Ecriture dans un fichier temporaire puis renommage : un fichier
            // n'est jamais lu a moitie ecrit.
            $tmp = $destination . '.update-tmp';
            $old = $previous . '/' . $relative;

            if (is_file($destination)
                && ((!is_dir(dirname($old)) && !mkdir(dirname($old), 0775, true)) || !copy($destination, $old))) {
                throw self::replaceError($relative);
            }

            if (!copy($item->getPathname(), $tmp) || !rename($tmp, $destination)) {
                $error = self::replaceError($relative);
                @unlink($tmp);
                throw $error;
            }

            $done[] = $relative;
            $count++;
        }

        return $count;
    }

    /** Message avec la cause, quand PHP la donne. */
    private static function replaceError(string $relative): RuntimeException
    {
        $reason = (string) (error_get_last()['message'] ?? '');
        $cause = match (true) {
            preg_match('/quota|no space/i', $reason) === 1 => ' ' . t('Espace disque insuffisant.'),
            stripos($reason, 'permission denied') !== false => ' ' . t('Droits d\'écriture insuffisants sur ce fichier ou son dossier.'),
            default => '',
        };

        return new RuntimeException(t('Impossible de remplacer {fichier}.', ['fichier' => $relative]) . $cause);
    }

    private static function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }

    private static function http(string $url, int $timeout): ?string
    {
        $headers = ['User-Agent: Belsign-Updater/' . BELSIGN_VERSION, 'Accept: application/vnd.github+json, application/octet-stream'];

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

            return is_string($body) && $status === 200 ? $body : null;
        }

        $context = stream_context_create(['http' => ['timeout' => $timeout, 'header' => implode("\r\n", $headers), 'follow_location' => 1, 'ignore_errors' => true]]);
        $stream = @fopen($url, 'r', false, $context);

        if ($stream === false) {
            return null;
        }

        $body = stream_get_contents($stream);
        $status = 0;

        // Apres une redirection, seule la derniere ligne de statut compte.
        foreach ((array) (stream_get_meta_data($stream)['wrapper_data'] ?? []) as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $header, $m) === 1) {
                $status = (int) $m[1];
            }
        }

        fclose($stream);

        return is_string($body) && $status === 200 ? $body : null;
    }
}
