<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Codes a usage unique (TOTP, RFC 6238 : HMAC-SHA1, 6 chiffres, 30 s),
 * compatibles avec Google Authenticator, Microsoft Authenticator,
 * 1Password, Bitwarden, etc.
 */
final class Totp
{
    private const PERIOD = 30;
    private const DIGITS = 6;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secret aleatoire de 160 bits, encode en base32 (32 caracteres). */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** Nom affiche dans l'application d'authentification : « belsign - Nom ». */
    public static function issuer(string $name): string
    {
        // Le deux-points separe le nom du compte dans l'adresse.
        $name = trim(str_replace(':', ' ', $name));

        return $name === '' || strtolower($name) === 'belsign' ? 'belsign' : 'belsign - ' . $name;
    }

    /** Adresse a encoder dans le QR code. */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);

        return 'otpauth://totp/' . $label . '?' . http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function code(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$offset]) & 0x7f) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verifie un code (tolerance d'une periode avant/apres pour le decalage
     * d'horloge du telephone). Un code deja utilise (pas <= $lastStep) est
     * refuse : impossible de rejouer un code intercepte.
     *
     * @return int|null le pas de temps valide, a memoriser, ou null
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null): ?int
    {
        $code = preg_replace('/\D/', '', $code) ?? '';

        if (strlen($code) !== self::DIGITS || $secret === '') {
            return null;
        }

        $current = intdiv($time ?? time(), self::PERIOD);

        foreach ([0, -1, 1] as $offset) {
            $step = $current + $offset;

            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }

            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';

        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';

        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text) ?? '');
        $bits = '';

        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $out = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
