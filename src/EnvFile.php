<?php

declare(strict_types=1);

namespace Belsign;

use RuntimeException;

/** Modification d'une seule valeur de config/.env, le reste restant tel quel. */
final class EnvFile
{
    public static function set(string $key, ?string $value): void
    {
        $path = (string) realpath(__DIR__ . '/../config/.env');
        $content = $path !== '' ? file_get_contents($path) : false;

        if ($content === false || ($value !== null && preg_match('/[\r\n"\']/', $value) === 1)) {
            throw new RuntimeException('config/.env illisible, ou valeur refusee.');
        }

        $lines = array_filter(
            preg_split('/\R/', rtrim($content)) ?: [],
            static fn (string $line): bool => preg_match('/^\s*' . preg_quote($key, '/') . '\s*=/', $line) !== 1
        );

        if ($value !== null) {
            $lines[] = $key . '="' . $value . '"';
        }

        // Ecrit a cote puis renomme : le fichier n'est jamais a moitie ecrit.
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $mode = fileperms($path) & 0777;

        if (@file_put_contents($tmp, '') === false || !@chmod($tmp, $mode) || @file_put_contents($tmp, implode("\n", $lines) . "\n") === false || !@rename($tmp, $path)) {
            @unlink($tmp);

            throw new RuntimeException('config/.env ne peut pas etre modifie.');
        }
    }
}
