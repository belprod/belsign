<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Liens a usage unique envoyes par email : invitation a creer un compte
 * ("invite", valable 7 jours) et reinitialisation du mot de passe
 * ("reset", valable 1 heure). Le jeton n'est jamais stocke en clair :
 * seule son empreinte SHA-256 est en base.
 */
final class Tokens
{
    public const TTL_HOURS = ['invite' => 168, 'reset' => 1];

    /**
     * Cree un jeton et retourne sa valeur en clair (a mettre dans le lien).
     * Les jetons non utilises du meme type pour cette adresse sont annules.
     */
    public static function create(string $type, string $email, array $data = []): string
    {
        $email = strtolower(trim($email));
        $token = bin2hex(random_bytes(32));
        $db = Db::connection();

        $db->prepare('DELETE FROM tokens WHERE type = ? AND email = ? AND used_at IS NULL')->execute([$type, $email]);
        $db->prepare(
            "INSERT INTO tokens (type, token_hash, email, user_id, role, lang, created_by, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, datetime('now', ?))"
        )->execute([
            $type,
            hash('sha256', $token),
            $email,
            $data['user_id'] ?? null,
            $data['role'] ?? null,
            $data['lang'] ?? null,
            $data['created_by'] ?? null,
            '+' . self::TTL_HOURS[$type] . ' hours',
        ]);

        return $token;
    }

    /** Jeton valide (non utilise, non expire) du type demande, ou null. */
    public static function find(string $type, string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        $stmt = Db::connection()->prepare(
            "SELECT * FROM tokens WHERE type = ? AND token_hash = ? AND used_at IS NULL AND expires_at > datetime('now')"
        );
        $stmt->execute([$type, hash('sha256', $token)]);

        return $stmt->fetch() ?: null;
    }

    /** Marque le jeton utilise ; false s'il l'etait deja (double envoi). */
    public static function consume(int $id): bool
    {
        $stmt = Db::connection()->prepare("UPDATE tokens SET used_at = datetime('now') WHERE id = ? AND used_at IS NULL");
        $stmt->execute([$id]);

        return $stmt->rowCount() === 1;
    }

    /** Invitations en attente (non utilisees, non expirees). */
    public static function pendingInvites(): array
    {
        return Db::connection()->query(
            "SELECT t.id, t.email, t.role, t.expires_at, t.created_at, u.email AS created_by_email
             FROM tokens t LEFT JOIN users u ON u.id = t.created_by
             WHERE t.type = 'invite' AND t.used_at IS NULL AND t.expires_at > datetime('now')
             ORDER BY t.created_at DESC"
        )->fetchAll();
    }

    public static function revoke(int $id): void
    {
        Db::connection()->prepare("DELETE FROM tokens WHERE id = ? AND used_at IS NULL")->execute([$id]);
    }

    /** Adresse absolue d'une page, pour les liens envoyes par email. */
    public static function url(string $path, array $query = []): string
    {
        $base = rtrim((string) config('app.url', ''), '/');

        if ($base === '') {
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $host = preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $base = ($https ? 'https://' : 'http://') . $host;
        }

        return $base . $path . ($query !== [] ? '?' . http_build_query($query) : '');
    }
}
