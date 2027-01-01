<?php

declare(strict_types=1);

namespace Belsign;

final class UserRepository
{
    private const FIELDS = 'id, email, role, active, lang, totp_secret, totp_enabled_at, totp_last_step, password_changed_at, created_at';

    public static function all(): array
    {
        return Db::connection()
            ->query('SELECT id, email, role, active, lang, totp_enabled_at, created_at FROM users ORDER BY email')
            ->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Db::connection()->prepare('SELECT ' . self::FIELDS . ' FROM users WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function findByEmail(string $email): ?array
    {
        $stmt = Db::connection()->prepare('SELECT ' . self::FIELDS . ' FROM users WHERE lower(email) = ?');
        $stmt->execute([strtolower(trim($email))]);

        return $stmt->fetch() ?: null;
    }

    public static function emailExists(string $email): bool
    {
        return self::findByEmail($email) !== null;
    }

    /**
     * @param array{email:string,password:string,role:string,active:bool,lang?:?string} $data
     */
    public static function create(array $data): int
    {
        $stmt = Db::connection()->prepare(
            'INSERT INTO users (email, password_hash, role, active, lang) VALUES (:email, :password_hash, :role, :active, :lang)'
        );
        $stmt->execute([
            ':email' => strtolower(trim($data['email'])),
            ':password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
            ':role' => $data['role'],
            ':active' => $data['active'] ? 1 : 0,
            ':lang' => I18n::valid($data['lang'] ?? null) ? $data['lang'] : null,
        ]);

        return (int) Db::connection()->lastInsertId();
    }

    /**
     * @param array{role:string,active:bool} $data
     */
    public static function update(int $id, array $data): void
    {
        Db::connection()
            ->prepare("UPDATE users SET role = ?, active = ?, updated_at = datetime('now') WHERE id = ?")
            ->execute([$data['role'], $data['active'] ? 1 : 0, $id]);
    }

    /** Nouveau mot de passe : ferme aussi les autres sessions du compte (voir Auth::user). */
    public static function setPassword(int $id, string $password): void
    {
        Db::connection()
            ->prepare("UPDATE users SET password_hash = ?, password_changed_at = datetime('now'), updated_at = datetime('now') WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public static function enableTotp(int $id, string $secret, int $step): void
    {
        Db::connection()
            ->prepare("UPDATE users SET totp_secret = ?, totp_last_step = ?, totp_enabled_at = datetime('now') WHERE id = ?")
            ->execute([$secret, $step, $id]);
    }

    /** Desactive la double authentification (a reconfigurer a la prochaine connexion). */
    public static function resetTotp(int $id): void
    {
        $db = Db::connection();
        $db->prepare('UPDATE users SET totp_secret = NULL, totp_last_step = NULL, totp_enabled_at = NULL WHERE id = ?')->execute([$id]);
        $db->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$id]);
    }
}
