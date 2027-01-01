<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Traduction FR/EN de l'interface.
 *
 * Le texte francais du code sert de cle : t('Se connecter') renvoie la
 * traduction de lang/en.php si la langue courante est l'anglais, le texte
 * francais sinon (ou si la traduction manque). Variables : t('Bonjour {nom}',
 * ['nom' => $x]).
 *
 * Langue courante, par ordre de priorite : celle du compte connecte, celle
 * choisie dans le navigateur (cookie, lien FR/EN), la langue de
 * l'installation (reglage "lang"), puis le francais.
 */
final class I18n
{
    public const LANGS = ['fr' => 'Français', 'en' => 'English'];
    public const COOKIE = 'belsign_lang';

    private static string $lang = 'fr';

    /** @var array<string,array<string,string>> */
    private static array $catalogs = [];

    public static function boot(): void
    {
        $cookie = (string) ($_COOKIE[self::COOKIE] ?? '');
        $default = (string) Settings::get('lang', 'fr');

        self::$lang = self::valid($cookie) ? $cookie : (self::valid($default) ? $default : 'fr');
    }

    public static function valid(?string $lang): bool
    {
        return is_string($lang) && isset(self::LANGS[$lang]);
    }

    public static function set(?string $lang): void
    {
        if (self::valid($lang)) {
            self::$lang = $lang;
        }
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    /** Memorise la langue choisie dans le navigateur (lien FR/EN). */
    public static function remember(string $lang): void
    {
        if (!self::valid($lang) || headers_sent()) {
            return;
        }

        setcookie(self::COOKIE, $lang, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $lang;
    }

    public static function translate(string $text, array $vars = [], ?string $lang = null): string
    {
        $lang = self::valid($lang) ? $lang : self::$lang;

        if ($lang !== 'fr') {
            $text = self::catalog($lang)[$text] ?? $text;
        }

        foreach ($vars as $key => $value) {
            $text = str_replace('{' . $key . '}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * Traductions a transmettre au JavaScript d'une page : JSON
     * {texte francais: texte traduit}.
     *
     * @param list<string> $texts
     */
    public static function js(array $texts): string
    {
        $map = [];

        foreach ($texts as $text) {
            $map[$text] = self::translate($text);
        }

        return (string) json_encode($map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /** Date ISO (AAAA-MM-JJ...) au format de la langue : 15/11/2026 ou Nov 15, 2026. */
    public static function date(?string $value, ?string $lang = null): string
    {
        $value = (string) $value;

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) !== 1) {
            return $value;
        }

        if ((self::valid($lang) ? $lang : self::$lang) === 'en') {
            $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

            return $months[(int) $m[2] - 1] . ' ' . (int) $m[3] . ', ' . $m[1];
        }

        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }

    /** @return array<string,string> */
    private static function catalog(string $lang): array
    {
        if (!isset(self::$catalogs[$lang])) {
            $file = __DIR__ . '/../lang/' . $lang . '.php';
            self::$catalogs[$lang] = is_file($file) ? (array) require $file : [];
        }

        return self::$catalogs[$lang];
    }
}
