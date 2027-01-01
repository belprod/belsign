<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Personnalisation de l'application (admin/reglages.php) : nom, logo,
 * icone d'onglet et couleur d'accent.
 *
 * Les images envoyees sont toujours re-encodees en PNG par GD (jamais
 * stockees telles quelles) : redimensionnees pour rester legeres, et
 * debarrassees de tout contenu cache (fichier polyglotte, metadonnees).
 * Le SVG n'est pas accepte (il peut embarquer du script).
 */
final class Branding
{
    public const DEFAULT_ACCENT = '#0a0a0a';

    /** Largeur max (px) des images stockees, par type. */
    private const MAX_SIZE = ['logo' => 480, 'icon' => 192];

    public static function name(): string
    {
        $name = trim((string) Settings::get('app_name', ''));

        return $name !== '' ? $name : (string) config('app.name', 'Belsign');
    }

    public static function accent(): string
    {
        $accent = (string) Settings::get('accent_color', '');

        return self::isHexColor($accent) ? strtolower($accent) : self::DEFAULT_ACCENT;
    }

    public static function isHexColor(string $value): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }

    /** Chemin disque de l'image, ou null si absente. */
    public static function imagePath(string $type): ?string
    {
        if (!isset(self::MAX_SIZE[$type])) {
            return null;
        }

        $path = self::dir() . '/' . $type . '.png';

        return is_file($path) ? $path : null;
    }

    /** URL publique (avec version pour le cache navigateur), ou null. */
    public static function imageUrl(string $type): ?string
    {
        $path = self::imagePath($type);

        return $path !== null ? '/brand.php?f=' . $type . '&v=' . filemtime($path) : null;
    }

    /**
     * Enregistre une image envoyee (re-encodee en PNG, voir ImageUpload).
     * Retourne un message d'erreur, ou null si tout s'est bien passe.
     */
    public static function storeImage(string $type, array $upload): ?string
    {
        if (!isset(self::MAX_SIZE[$type])) {
            return t('Type d\'image inconnu.');
        }

        return ImageUpload::storeAsPng($upload, self::MAX_SIZE[$type], self::dir() . '/' . $type . '.png');
    }

    public static function removeImage(string $type): void
    {
        $path = self::imagePath($type);

        if ($path !== null) {
            unlink($path);
        }
    }

    /**
     * Balises a placer dans <head> de chaque page : feuille de style,
     * icone d'onglet et variables CSS de la couleur d'accent.
     */
    public static function head(): string
    {
        $accent = self::accent();
        $html = '<link rel="stylesheet" href="/assets/css/app.css?v=' . self::assetVersion() . '">';
        $icon = self::imageUrl('icon') ?? self::imageUrl('logo');

        if ($icon !== null) {
            $html .= "\n    " . '<link rel="icon" type="image/png" href="' . e($icon) . '">';
        }

        $html .= "\n    " . '<meta name="theme-color" content="' . e($accent) . '">';

        if ($accent !== self::DEFAULT_ACCENT) {
            // Couleur validee (#rrggbb) : aucune injection possible.
            $html .= "\n    " . '<style>:root{--color-primary:' . $accent
                . ';--color-primary-hover:' . self::shade($accent)
                . ';--color-primary-fg:' . self::readableOn($accent) . '}</style>';
        }

        return $html;
    }

    /** Marque affichee dans la barre de navigation : logo ou nom. */
    public static function navBrand(): string
    {
        $logo = self::imageUrl('logo');
        $name = e(self::name());

        return $logo !== null
            ? '<img class="nav-logo" src="' . e($logo) . '" alt="' . $name . '">'
            : $name;
    }

    /** Texte noir ou blanc, selon ce qui contraste le mieux avec la couleur. */
    public static function readableOn(string $hex): string
    {
        return self::luminance($hex) > 0.45 ? '#0a0a0a' : '#ffffff';
    }

    /** Variante pour le survol : assombrie, ou eclaircie si deja tres sombre. */
    private static function shade(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        $factor = self::luminance($hex) < 0.05 ? 1.0 : 0.85;
        $mix = static fn (int $c): int => $factor >= 1.0
            ? (int) round($c + (255 - $c) * 0.15)
            : (int) round($c * $factor);

        return sprintf('#%02x%02x%02x', $mix($r), $mix($g), $mix($b));
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(
            static function (int $c): float {
                $c /= 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            },
            sscanf($hex, '#%02x%02x%02x')
        );

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private static function dir(): string
    {
        return rtrim((string) config('storage.path'), '/') . '/uploads/brand';
    }

    /** Version de la feuille de style, pour forcer son rechargement apres une mise a jour. */
    private static function assetVersion(): string
    {
        $css = __DIR__ . '/../public/assets/css/app.css';

        return is_file($css) ? (string) filemtime($css) : '1';
    }
}
