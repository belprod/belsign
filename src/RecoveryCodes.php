<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Codes de secours de la double authentification : 8 codes a usage
 * unique, affiches une seule fois a la configuration. Ils permettent de
 * se connecter si le telephone est perdu. Stockes sous forme d'empreinte.
 */
final class RecoveryCodes
{
    private const COUNT = 8;
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return list<string> les nouveaux codes, en clair (a afficher une fois) */
    public static function regenerate(int $userId): array
    {
        $db = Db::connection();
        $db->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$userId]);
        $insert = $db->prepare('INSERT INTO recovery_codes (user_id, code_hash) VALUES (?, ?)');
        $codes = [];

        for ($i = 0; $i < self::COUNT; $i++) {
            $code = '';

            for ($j = 0; $j < 10; $j++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            $code = substr($code, 0, 5) . '-' . substr($code, 5);
            $codes[] = $code;
            $insert->execute([$userId, self::hash($code)]);
        }

        return $codes;
    }

    public static function consume(int $userId, string $code): bool
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $code) ?? '');

        if (strlen($normalized) !== 10) {
            return false;
        }

        $stmt = Db::connection()->prepare(
            "UPDATE recovery_codes SET used_at = datetime('now') WHERE user_id = ? AND code_hash = ? AND used_at IS NULL"
        );
        $stmt->execute([$userId, self::hash(substr($normalized, 0, 5) . '-' . substr($normalized, 5))]);

        return $stmt->rowCount() === 1;
    }

    public static function remaining(int $userId): int
    {
        $stmt = Db::connection()->prepare('SELECT COUNT(*) FROM recovery_codes WHERE user_id = ? AND used_at IS NULL');
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    private static function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
