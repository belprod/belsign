<?php

declare(strict_types=1);

namespace Belsign;

use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * Signature hors connexion. L'appareil emporte les textes et une cle
 * publique : chaque document signe y est chiffre aussitot, et seul ce serveur
 * (cle privee) peut le relire. Un appareil vole ne revele rien, et aucun code
 * n'est a retenir.
 */
final class Offline
{
    private const KEY = 'offline_private_key';

    /** Cle publique (DER, base64) ; la paire est creee au premier appel. */
    public static function publicKey(): string
    {
        $details = openssl_pkey_get_details(self::privateKey());

        if ($details === false) {
            throw new RuntimeException('Hors connexion : cle illisible.');
        }

        return (string) preg_replace('/-----[^-]+-----|\s/', '', $details['key']);
    }

    private static function privateKey(): \OpenSSLAsymmetricKey
    {
        $pem = Settings::get(self::KEY);

        if ($pem === null) {
            $pair = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 3072]);

            if ($pair === false || !openssl_pkey_export($pair, $pem)) {
                throw new RuntimeException('Hors connexion : cle impossible a creer (' . openssl_error_string() . ').');
            }

            // Deux preparations en meme temps : la premiere cle enregistree gagne.
            Db::connection()->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)')->execute([self::KEY, $pem]);
            $pem = (string) Db::connection()->query("SELECT value FROM settings WHERE key = '" . self::KEY . "'")->fetchColumn();
        }

        $key = openssl_pkey_get_private($pem);

        return $key !== false ? $key : throw new RuntimeException('Hors connexion : cle privee illisible.');
    }

    /** Modeles proposes, avec leur texte fige sur le serveur. */
    public static function packs(): array
    {
        $packs = [];

        foreach (ModelRepository::active() as $row) {
            $model = (array) ModelRepository::find((int) $row['id']);
            $data = DocumentPresenter::snapshotOf($model);
            $data['content'] = ContentRenderer::sanitize((string) $data['content']);
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $id = hash('sha256', $model['id'] . '|' . $json);
            Db::connection()->prepare('INSERT OR IGNORE INTO offline_packs (id, model_id, data) VALUES (?, ?, ?)')->execute([$id, $model['id'], $json]);

            $packs[] = [
                'id' => $id,
                'name' => $model['name'],
                'description' => (string) $model['description'],
                'mention' => trim((string) $model['mention']),
                'logo' => DocumentPresenter::logoHtml($data),
                'content' => $data['content'],
                'fields' => array_map(static fn (array $f): array => [
                    'key' => $f['key'], 'label' => FieldCatalog::formLabel($f), 'type' => $f['type'],
                    'required' => !empty($f['required']), 'condition' => $f['condition'] ?? null,
                ], DocumentForm::fields($model)),
            ];
        }

        return $packs;
    }

    /**
     * Document recu d'un appareil. Peut etre renvoye sans risque : le meme
     * identifiant ne cree jamais deux documents.
     *
     * @param array{id:string,key:string,iv:string,data:string} $record
     * @return string|null message d'erreur, ou null si le document est enregistre
     */
    public static function receive(array $record, int $userId): ?string
    {
        $id = strtolower($record['id']);

        if (preg_match('/^[a-f0-9-]{36}$/', $id) !== 1) {
            return t('Document illisible.');
        }

        $document = DocumentRepository::findOffline($id);

        if ($document !== null && !empty($document['pdf_path'])) {
            return null;
        }

        $content = self::decrypt($record);

        if ($content === null) {
            return t('Ce document ne peut pas être déchiffré par ce serveur.');
        }

        $stmt = Db::connection()->prepare('SELECT model_id, data FROM offline_packs WHERE id = ?');
        $stmt->execute([(string) ($content['pack'] ?? '')]);
        $pack = $stmt->fetch();
        $model = $pack ? ModelRepository::find((int) $pack['model_id']) : null;

        if ($model === null) {
            return t('Le texte signé est introuvable sur ce serveur.');
        }

        // Champs du texte signe, meme si le modele a change depuis.
        $snapshot = json_decode((string) $pack['data'], true, 512, JSON_THROW_ON_ERROR);
        $fields = FieldCatalog::withBirthDate(FieldCatalog::deriveFieldsDefinition((string) $snapshot['content'], (bool) $snapshot['minor_enabled'], (bool) $snapshot['ask_email']));
        $values = DocumentForm::read($fields, (array) ($content['values'] ?? []));
        $errors = DocumentForm::validate($fields, $values);

        if ($errors !== []) {
            $key = array_key_first($errors);

            return (FieldCatalog::find($key)['label'] ?? $key) . ' : ' . $errors[$key];
        }

        if ($document === null) {
            $documentId = DocumentForm::create($model, $values, $userId, [
                'source' => 'offline', 'offline_id' => $id, 'signed_at' => self::signedAt($content['signed_at'] ?? null),
            ], $snapshot);
            $document = (array) DocumentRepository::find($documentId);
        }

        if (DocumentRepository::isLocked($document)) {
            return t('Validation en cours : réessayez dans un instant.');
        }

        $documentId = (int) $document['id'];
        $input = [];

        foreach ((array) ($content['signatures'] ?? []) as $key => $png) {
            $input['signature_' . $key] = $png;
            $input['drawn_' . $key] = '1';
        }

        [$signatures, $errors] = DocumentSigner::read(DocumentPresenter::signatureLabels($document, array_merge($model, $snapshot)), $input);

        if ($errors !== []) {
            // Rien d'incomplet ne reste dans l'historique : l'original est sur l'appareil.
            DocumentRepository::delete($document);

            return (string) reset($errors);
        }

        SignatureRepository::replaceForDocument($documentId, $signatures);

        return DocumentSigner::finalize($documentId) === 'ok' ? null : t('Le PDF n\'a pas pu être généré. Réessayez dans un instant.');
    }

    private static function decrypt(array $record): ?array
    {
        $key = base64_decode($record['key'], true);
        $iv = base64_decode($record['iv'], true);
        $data = base64_decode($record['data'], true);

        try {
            // Rempli par WebCrypto : RSA-OAEP pour la cle, AES-256-GCM pour le contenu
            // (l'etiquette d'authentification est a la fin).
            if ($key === false || $iv === false || $data === false || strlen($iv) !== 12 || strlen($data) < 17
                || !openssl_private_decrypt($key, $secret, self::privateKey(), OPENSSL_PKCS1_OAEP_PADDING) || strlen($secret) !== 32) {
                return null;
            }

            $json = openssl_decrypt(substr($data, 0, -16), 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, $iv, substr($data, -16));
            $content = $json !== false ? json_decode($json, true) : null;
        } catch (Throwable $e) {
            error_log('Hors connexion : ' . $e->getMessage());

            return null;
        }

        return is_array($content) ? $content : null;
    }

    /** Heure de l'appareil, jamais dans le futur. */
    private static function signedAt(mixed $value): string
    {
        $time = is_string($value) ? strtotime($value) : false;

        return gmdate('Y-m-d H:i:s', $time !== false && $time > 0 ? min($time, time()) : time());
    }
}
