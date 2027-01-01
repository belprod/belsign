<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Version HTML des emails, construite a partir du texte simple : les deux
 * disent donc toujours la meme chose. Mise en page en tableaux et styles en
 * ligne, seuls compris par tous les logiciels d'email (Outlook, Gmail...).
 *
 * Couleurs et logo de Belsign, ou ceux choisis dans les reglages.
 */
final class EmailLayout
{
    /** Corail de Belsign ; plus fonce sur les boutons, pour un texte blanc lisible. */
    private const ACCENT = '#e85360';
    private const ACCENT_BUTTON = '#c54752';
    private const LOGO_ID = 'logo';
    private const FONT = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

    /**
     * @param array{title?:string,button?:string,url?:string,code?:string,lang?:?string} $options
     *   url et code sont retires du texte et montres en bouton et en grand.
     * @param list<string> $files noms des pieces jointes
     */
    public static function render(string $subject, string $body, array $options = [], array $files = []): string
    {
        $lang = I18n::valid($options['lang'] ?? null) ? (string) $options['lang'] : I18n::lang();
        $url = (string) ($options['url'] ?? '');
        $code = (string) ($options['code'] ?? '');
        $content = '';
        $preview = '';

        foreach (preg_split('/\R{2,}/', trim($body)) ?: [] as $paragraph) {
            $after = '';

            if ($url !== '' && str_contains($paragraph, $url)) {
                $paragraph = str_replace($url, '', $paragraph);
                $after .= self::button((string) ($options['button'] ?? $url), $url, $lang);
                $url = '';
            }

            if ($code !== '' && str_contains($paragraph, $code)) {
                $paragraph = str_replace($code, '', $paragraph);
                $after .= self::code($code);
                $code = '';
            }

            $paragraph = trim($paragraph);

            // Apercu dans la liste des emails : la premiere vraie phrase.
            if ($preview === '' && mb_strlen($paragraph) > 30) {
                $preview = mb_strimwidth((string) preg_replace('/\s+/u', ' ', $paragraph), 0, 140, '…');
            }

            $content .= ($paragraph !== '' ? '<p style="margin:0 0 16px;">' . nl2br(e($paragraph), false) . "</p>\n" : '') . $after;
        }

        foreach ($files as $file) {
            $content .= self::file($file);
        }

        $font = self::FONT;
        $accent = self::accent();
        $app = e(Branding::name());
        $title = e($options['title'] ?? $subject);
        $brand = self::brand();
        $preview = e($preview);
        $footer = e(t('Email envoyé automatiquement par {app}.', ['app' => Branding::name()], $lang));
        $subject = e($subject);

        return <<<HTML
<!doctype html>
<html lang="{$lang}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<meta name="supported-color-schemes" content="light only">
<title>{$subject}</title>
</head>
<body style="margin:0;padding:0;background-color:#fafafa;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{$preview}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#fafafa" style="background-color:#fafafa;">
<tr><td align="center" style="padding:32px 16px;">
<!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width:560px;background-color:#ffffff;border:1px solid #eaeaea;border-radius:12px;border-collapse:separate;overflow:hidden;">
<tr><td height="4" bgcolor="{$accent}" style="height:4px;line-height:4px;font-size:0;background-color:{$accent};">&nbsp;</td></tr>
<tr><td style="padding:28px 28px 0;font-family:{$font};font-size:20px;font-weight:700;color:#0a0a0a;">{$brand}</td></tr>
<tr><td style="padding:24px 28px 0;font-family:{$font};">
<h1 style="margin:0;font-size:22px;line-height:30px;font-weight:700;color:#0a0a0a;">{$title}</h1>
</td></tr>
<tr><td style="padding:16px 28px 16px;font-family:{$font};font-size:16px;line-height:25px;color:#333333;word-break:break-word;">
{$content}</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
<p style="margin:20px 0 0;font-family:{$font};font-size:13px;line-height:20px;color:#666666;">{$footer}</p>
</td></tr>
</table>
</body>
</html>
HTML;
    }

    /** Image a joindre a l'email (les adresses web sont souvent bloquees), ou null. */
    public static function logoPath(): ?string
    {
        $custom = Branding::imagePath('logo');

        if ($custom !== null) {
            return $custom;
        }

        $path = __DIR__ . '/../templates/email-logo.png';

        // Application renommee : son nom, pas le logo de Belsign.
        return Branding::name() === 'Belsign' && is_file($path) ? $path : null;
    }

    public static function logoId(): string
    {
        return self::LOGO_ID;
    }

    private static function brand(): string
    {
        $path = self::logoPath();
        $size = $path !== null ? @getimagesize($path) : false;
        $name = e(Branding::name());

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return $name;
        }

        $scale = min(180 / $size[0], 32 / $size[1], 1);

        return sprintf(
            '<img src="cid:%s" width="%d" height="%d" alt="%s" style="display:block;border:0;">',
            self::LOGO_ID, max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale)), $name
        );
    }

    private static function accent(): string
    {
        return Branding::accent() !== Branding::DEFAULT_ACCENT ? Branding::accent() : self::ACCENT;
    }

    private static function button(string $label, string $url, string $lang): string
    {
        $color = Branding::accent() !== Branding::DEFAULT_ACCENT ? Branding::accent() : self::ACCENT_BUTTON;
        $text = Branding::readableOn($color);
        $link = e($url);

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 20px;"><tr>'
            . '<td bgcolor="' . $color . '" style="background-color:' . $color . ';border-radius:8px;">'
            . '<a href="' . $link . '" style="display:inline-block;padding:13px 24px;font-family:' . self::FONT . ';font-size:16px;line-height:22px;font-weight:600;color:' . $text . ';text-decoration:none;">' . e($label) . '</a>'
            . "</td></tr></table>\n"
            . '<p style="margin:0 0 20px;font-size:13px;line-height:20px;color:#666666;">' . e(t('Le bouton ne s\'ouvre pas ? Copiez cette adresse dans votre navigateur :', [], $lang))
            . '<br><a href="' . $link . '" style="color:#666666;word-break:break-all;">' . $link . "</a></p>\n";
    }

    private static function code(string $code): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 20px;"><tr>'
            . '<td align="center" bgcolor="#fafafa" style="background-color:#fafafa;border:1px solid #eaeaea;border-radius:8px;padding:18px;font-family:Menlo,Consolas,monospace;font-size:32px;line-height:40px;font-weight:700;letter-spacing:6px;color:#0a0a0a;">'
            . e($code) . "</td></tr></table>\n";
    }

    private static function file(string $name): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 12px;"><tr>'
            . '<td style="border:1px solid #eaeaea;border-radius:8px;padding:12px 14px;font-size:14px;line-height:20px;color:#0a0a0a;word-break:break-word;">'
            . '<strong style="color:' . (Branding::accent() !== Branding::DEFAULT_ACCENT ? '#0a0a0a' : self::ACCENT_BUTTON) . ';">' . e(strtoupper(pathinfo($name, PATHINFO_EXTENSION))) . '</strong>&nbsp; '
            . e($name) . "</td></tr></table>\n";
    }
}
