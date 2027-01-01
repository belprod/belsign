<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Reglages de l'instance modifiables depuis l'administration (cle/valeur,
 * table settings). Lus une seule fois par requete.
 */
final class Settings
{
    /** @var array<string,string>|null */
    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        if (self::$cache === null) {
            try {
                self::$cache = Db::connection()->query('SELECT key, value FROM settings')->fetchAll(\PDO::FETCH_KEY_PAIR);
            } catch (\PDOException) {
                // Base pas encore installee ou migree : valeurs par defaut.
                self::$cache = [];
            }
        }

        return self::$cache[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        if ($value === null) {
            Db::connection()->prepare('DELETE FROM settings WHERE key = ?')->execute([$key]);
            unset(self::$cache[$key]);

            return;
        }

        Db::connection()
            ->prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value')
            ->execute([$key, $value]);
        self::$cache[$key] = $value;
    }
}
