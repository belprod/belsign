<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Elements de page communs : sélecteur de langue et gabarit des pages
 * d'authentification (connexion, mot de passe oublie, invitation, double
 * authentification), affichees avant toute connexion.
 */
final class Layout
{
    /** Liens FR / EN vers la page courante (parametre ?lang=). */
    public static function langSwitch(string $class = 'lang-switch'): string
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        parse_str((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY), $query);
        $links = [];

        foreach (array_keys(I18n::LANGS) as $code) {
            $query['lang'] = $code;
            $current = $code === I18n::lang();
            $links[] = '<a href="' . e($path . '?' . http_build_query($query)) . '" hreflang="' . $code . '" lang="' . $code . '"'
                . ($current ? ' aria-current="true" class="is-current"' : '') . '>' . strtoupper($code) . '</a>';
        }

        return '<span class="' . e($class) . '" aria-label="' . e(t('Langue')) . '">' . implode('', $links) . '</span>';
    }

    /** Attributs d'un formulaire protege contre l'expiration de session (assets/js/session.js). */
    public static function sessionGuard(): string
    {
        return 'data-session-guard data-expired="' . e(t('Votre session a expiré, rien n\'est perdu : reconnectez-vous dans un nouvel onglet, puis réessayez ici.'))
            . '" data-login="' . e(t('Se reconnecter')) . '" data-offline="' . e(t('Connexion au serveur impossible. Vérifiez votre réseau, puis réessayez : votre saisie est conservée.')) . '"';
    }

    public static function script(string $name): string
    {
        return '<script src="/assets/js/' . $name . '.js?v=' . e(rawurlencode(BELSIGN_VERSION)) . '"></script>';
    }

    /** Page d'authentification complete : carte centree, logo, langue. */
    public static function authPage(string $title, string $body): void
    {
        $logo = Branding::imageUrl('logo');
        $brand = $logo !== null
            ? '<img class="login-logo" src="' . e($logo) . '" alt="' . e(Branding::name()) . '">'
            : '<p class="auth-brand">' . e(Branding::name()) . '</p>';
        ?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($title) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <div class="container auth">
        <div class="auth-top"><?= self::langSwitch() ?></div>
        <div class="card">
            <?= $brand ?>
            <?= $body ?>
        </div>
    </div>
</body>
</html>
        <?php
    }
}
