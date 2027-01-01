<?php

declare(strict_types=1);

namespace Belsign;

use PDO;

final class Db
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection === null) {
            $path = config('storage.path') . '/database.sqlite';

            // Pdo\Sqlite (PHP 8.4+) remplace sqliteCreateFunction, depreciee.
            $modern = class_exists(\Pdo\Sqlite::class);
            $pdo = $modern ? new \Pdo\Sqlite('sqlite:' . $path) : new PDO('sqlite:' . $path);
            $modern
                ? $pdo->createFunction('belsign_fold', [self::class, 'fold'], 1)
                : $pdo->sqliteCreateFunction('belsign_fold', [self::class, 'fold'], 1);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA foreign_keys = ON');

            self::$connection = $pdo;
        }

        return self::$connection;
    }

    /** Texte compare sans accents ni majuscules (« Élodie » = « elodie »). */
    public static function fold(?string $text): string
    {
        static $transliterator = null;
        $transliterator ??= \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $text = (string) $text;

        return $transliterator?->transliterate($text) ?: mb_strtolower($text);
    }
}
