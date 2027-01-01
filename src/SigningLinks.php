<?php

declare(strict_types=1);

namespace Belsign;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Liens de signature ouverts sans compte (public/signer.php) :
 *  - "remote" : envoye par email a une personne, 7 jours, un seul document,
 *    ouvert par un code envoye a la meme adresse ;
 *  - "shoot" : QR code d'un tournage, valable le jour choisi, un document
 *    par personne, que l'equipe verifie.
 */
final class SigningLinks
{
    public const REMOTE_DAYS = 7;
    private const CODE_MINUTES = 15;
    private const CODE_TRIES = 5;
    private const CODE_SENDS = 5;
    /** Au-dela, un QR code diffuse par erreur ne remplit plus la base. */
    private const SHOOT_MAX = 500;
    /** Delai de conservation des liens termines (jours). */
    private const KEEP_DAYS = 30;

    /** @return array{id:int,url:string} */
    public static function createRemote(array $model, string $email, array $prefill, string $lang, int $userId): array
    {
        $token = bin2hex(random_bytes(32));
        $id = self::insert('remote', $token, $model, [
            'email' => strtolower(trim($email)), 'lang' => $lang, 'prefill' => $prefill,
            'starts_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('Y-m-d H:i:s', time() + self::REMOTE_DAYS * 86400),
        ], $userId);

        return ['id' => $id, 'url' => self::url($token, $lang)];
    }

    /** @param string $day jour du tournage (AAAA-MM-JJ, heure locale) */
    public static function createShoot(array $model, string $title, string $day, array $prefill, int $userId): int
    {
        $token = bin2hex(random_bytes(16));
        $utc = new DateTimeZone('UTC');

        return self::insert('shoot', $token, $model, [
            'token' => $token, 'title' => $title, 'prefill' => $prefill,
            'starts_at' => (new DateTimeImmutable($day . ' 00:00:00'))->setTimezone($utc)->format('Y-m-d H:i:s'),
            'expires_at' => (new DateTimeImmutable($day . ' 23:59:59'))->setTimezone($utc)->format('Y-m-d H:i:s'),
        ], $userId);
    }

    private static function insert(string $type, string $token, array $model, array $data, int $userId): int
    {
        self::purge();
        Db::connection()->prepare(
            'INSERT INTO signing_links (type, token_hash, token, model_id, title, email, lang, prefill, created_by, starts_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $type, hash('sha256', $token), $data['token'] ?? null, $model['id'], $data['title'] ?? null, $data['email'] ?? null,
            $data['lang'] ?? null, json_encode(array_filter($data['prefill'], static fn ($v) => $v !== ''), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $userId, $data['starts_at'], $data['expires_at'],
        ]);

        return (int) Db::connection()->lastInsertId();
    }

    public static function url(string $token, ?string $lang = null): string
    {
        return Tokens::url('/signer.php', ['l' => $token] + ($lang !== null ? ['lang' => $lang] : []));
    }

    /** Lien correspondant au jeton, meme termine (voir state), ou null. */
    public static function findByToken(mixed $token): ?array
    {
        if (!is_string($token) || preg_match('/^[a-f0-9]{32,64}$/', $token) !== 1) {
            return null;
        }

        return self::one('l.token_hash = ?', hash('sha256', $token));
    }

    public static function find(int $id): ?array
    {
        return self::one('l.id = ?', $id);
    }

    private static function one(string $where, mixed $value): ?array
    {
        $stmt = Db::connection()->prepare(
            'SELECT l.*, m.name AS model_name FROM signing_links l JOIN models m ON m.id = l.model_id WHERE ' . $where
        );
        $stmt->execute([$value]);
        $link = $stmt->fetch();

        if (!$link) {
            return null;
        }

        $link['prefill'] = (array) json_decode((string) $link['prefill'], true);

        return $link;
    }

    /** @return 'open'|'used'|'revoked'|'early'|'expired' */
    public static function state(array $link): string
    {
        $now = gmdate('Y-m-d H:i:s');

        return match (true) {
            !empty($link['revoked_at']) => 'revoked',
            !empty($link['used_at']) => 'used',
            $link['starts_at'] > $now => 'early',
            $link['expires_at'] < $now => 'expired',
            default => 'open',
        };
    }

    public static function isFull(array $link): bool
    {
        $stmt = Db::connection()->prepare('SELECT COUNT(*) FROM documents WHERE link_id = ?');
        $stmt->execute([$link['id']]);

        return (int) $stmt->fetchColumn() >= self::SHOOT_MAX;
    }

    /** Liens crees par un utilisateur (tous pour un administrateur). */
    public static function visible(array $user, string $type): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT l.id, l.type, l.title, l.email, l.starts_at, l.expires_at, l.used_at, l.revoked_at, l.document_id, m.name AS model_name,
                    (SELECT COUNT(*) FROM documents d WHERE d.link_id = l.id AND d.pdf_path IS NOT NULL) AS signed,
                    (SELECT COUNT(*) FROM documents d WHERE d.link_id = l.id AND d.pdf_path IS NOT NULL AND d.checked_at IS NULL) AS unchecked
             FROM signing_links l JOIN models m ON m.id = l.model_id
             WHERE l.type = ? AND (l.created_by = ? OR ?) ORDER BY l.id DESC LIMIT 30'
        );
        $stmt->execute([$type, $user['id'], $user['role'] === 'admin' ? 1 : 0]);

        return $stmt->fetchAll();
    }

    public static function canManage(array $link, array $user): bool
    {
        return $user['role'] === 'admin' || (int) $link['created_by'] === (int) $user['id'];
    }

    public static function revoke(int $id): void
    {
        Db::connection()->prepare("UPDATE signing_links SET revoked_at = datetime('now') WHERE id = ? AND used_at IS NULL")->execute([$id]);
    }

    public static function setDocument(int $id, ?int $documentId): void
    {
        Db::connection()->prepare('UPDATE signing_links SET document_id = ? WHERE id = ?')->execute([$documentId, $id]);
    }

    public static function markUsed(int $id): void
    {
        Db::connection()->prepare("UPDATE signing_links SET used_at = datetime('now') WHERE id = ? AND used_at IS NULL")->execute([$id]);
    }

    /** Documents recus par un QR code, du plus recent au plus ancien. */
    public static function documents(int $linkId): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT id, prenom, nom, mineur, pdf_path, signed_at, created_at, checked_at FROM documents WHERE link_id = ? ORDER BY id DESC'
        );
        $stmt->execute([$linkId]);

        return $stmt->fetchAll();
    }

    // ---------- Code envoye par email ----------

    /** @return 'sent'|'limit'|'failed' */
    public static function sendCode(array $link): string
    {
        // Compte avant l'envoi, en une seule requete : deux clics simultanes
        // ne depassent pas la limite.
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $stmt = Db::connection()->prepare(
            'UPDATE signing_links SET code_hash = ?, code_expires_at = ?, code_tries = 0, code_sends = code_sends + 1 WHERE id = ? AND code_sends < ?'
        );
        $stmt->execute([password_hash($code, PASSWORD_DEFAULT), gmdate('Y-m-d H:i:s', time() + self::CODE_MINUTES * 60), $link['id'], self::CODE_SENDS]);

        if ($stmt->rowCount() !== 1) {
            return 'limit';
        }

        return Mailer::send(
            (string) $link['email'],
            t('Votre code : {code}', ['code' => $code]),
            t("Bonjour,\n\nVoici le code à saisir pour lire et signer votre document : {code}\n\nIl est valable {n} minutes. Si vous n'avez rien demandé, ignorez ce message.", ['code' => $code, 'n' => self::CODE_MINUTES]),
            layout: ['title' => t('Votre code'), 'code' => $code]
        ) ? 'sent' : 'failed';
    }

    public static function checkCode(array $link, string $code): bool
    {
        $stmt = Db::connection()->prepare(
            'UPDATE signing_links SET code_tries = code_tries + 1 WHERE id = ? AND code_hash IS NOT NULL AND code_tries < ? AND code_expires_at > ?'
        );
        $stmt->execute([$link['id'], self::CODE_TRIES, gmdate('Y-m-d H:i:s')]);

        if ($stmt->rowCount() !== 1 || !password_verify(preg_replace('/\D/', '', $code) ?? '', (string) $link['code_hash'])) {
            return false;
        }

        // Un code ne sert qu'une fois.
        Db::connection()->prepare('UPDATE signing_links SET code_hash = NULL WHERE id = ?')->execute([$link['id']]);

        return true;
    }

    /** Previent la personne qui a envoye le lien (sauf si elle recoit deja une copie du PDF). */
    public static function notifyCreator(array $link, array $document, array $model): void
    {
        $creator = UserRepository::find((int) $link['created_by']);

        if ($creator === null || !$creator['active'] || !empty($model['email_copy_user'])) {
            return;
        }

        $lang = $creator['lang'] ?? null;
        $name = trim($document['prenom'] . ' ' . $document['nom']);
        Mailer::send(
            (string) $creator['email'],
            t('{nom} a signé : {titre}', ['nom' => $name, 'titre' => $model['name']], $lang),
            t("Bonjour,\n\n{nom} a signé à distance le document « {titre} ».\nVous le retrouvez dans {app}.\n\nCordialement.", ['nom' => $name, 'titre' => $model['name'], 'app' => Branding::name()], $lang),
            layout: ['lang' => $lang]
        );
    }

    /** Liens termines depuis plus de 30 jours : l'adresse email n'a plus de raison d'etre gardee. */
    public static function purge(): void
    {
        $limit = gmdate('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400);
        Db::connection()->prepare('DELETE FROM signing_links WHERE expires_at < ? OR used_at < ? OR revoked_at < ?')->execute([$limit, $limit, $limit]);
    }
}
