<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Barre de navigation partagee (topbar + menu burger en mobile).
 * Centralisee ici pour ne pas dupliquer les liens et le script de
 * toggle dans chaque page.
 */
final class Nav
{
    /**
     * Barre reduite du parcours de signature : l'appareil est entre les
     * mains de la personne qui signe, aucun lien vers l'historique, les
     * modeles ou le compte.
     */
    public static function signing(bool $quit = true): string
    {
        // Appareil de la personne (lien, QR code) : rien a quitter.
        if (!$quit) {
            return '<header class="nav nav--signing"><div class="nav-inner"><span class="nav-brand">' . Branding::navBrand() . '</span>'
                . '<div class="nav-signing">' . Layout::langSwitch() . '</div></div></header>';
        }

        return '<header class="nav nav--signing"><div class="nav-inner"><span class="nav-brand">' . Branding::navBrand() . '</span>'
            . '<div class="nav-signing">' . Layout::langSwitch()
            . '<a class="nav-link" id="leave-signing" href="/app/choix-modele.php" data-confirm="'
            . e(t('Quitter la signature ? Rendez d\'abord l\'appareil à la personne qui vous accompagne.')) . '">' . e(t('Quitter')) . '</a>'
            . '</div></div></header>'
            . '<script nonce="' . e(csp_nonce()) . '">document.getElementById("leave-signing").addEventListener("click", function (e) {'
            . ' if (!window.confirm(this.getAttribute("data-confirm"))) { e.preventDefault(); } });</script>';
    }

    public static function render(array $user): string
    {
        $admin = $user['role'] === 'admin';
        $links = $admin ? [
            ['/admin/index.php', t('Tableau de bord')],
            ['/app/choix-modele.php', t('Faire signer')],
            ['/admin/documents.php', t('Historique')],
            ['/admin/modeles.php', t('Modèles')],
            ['/admin/utilisateurs.php', t('Utilisateurs')],
        ] : [['/app/choix-modele.php', t('Nouveau document')]];
        $profile = [['/compte.php', t('Mon compte')]];

        if ($admin) {
            $profile[] = ['/admin/reglages.php', t('Réglages')];
        }

        $profile[] = ['/logout.php', t('Déconnexion')];
        $here = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $html = static fn (array $items): string => implode('', array_map(
            static fn (array $item): string => '<a class="nav-link" href="' . e($item[0]) . '"' . ($item[0] === $here ? ' aria-current="page"' : '') . '>' . e($item[1]) . '</a>',
            $items
        ));
        $linksHtml = $html($links);
        $profileHtml = $html($profile);
        $langHtml = Layout::langSwitch('lang-switch nav-lang');
        $brand = Branding::navBrand();
        $nonce = e(csp_nonce());
        $menuLabel = e(t('Menu'));
        $helpLabel = e(t('Aide'));
        $helpCurrent = $here === '/aide.php' ? ' aria-current="page"' : '';
        $profileLabel = e(t('Mon profil'));
        $email = e($user['email']);
        $initial = e(mb_strtoupper(mb_substr((string) $user['email'], 0, 1)));
        // Peu de liens (espace utilisateur) : ils tiennent en ligne des la tablette.
        $navClass = $admin ? 'nav' : 'nav nav--compact';

        return <<<HTML
            <header class="{$navClass}">
                <div class="nav-inner">
                    <a class="nav-brand" href="/index.php">{$brand}</a>
                    <nav class="nav-links" id="nav-links" aria-label="{$menuLabel}">
                        {$linksHtml}
                        <div class="nav-tools">
                            <a class="nav-help" href="/aide.php" title="{$helpLabel}"{$helpCurrent}><span class="nav-help__mark" aria-hidden="true">?</span><span class="nav-help__label">{$helpLabel}</span></a>
                            {$langHtml}
                            <div class="nav-profile" id="nav-profile">
                                <button class="nav-profile__button" id="nav-profile-button" type="button" aria-label="{$profileLabel}" title="{$email}" aria-expanded="false" aria-controls="nav-profile-menu">
                                    <span class="nav-profile__initial" aria-hidden="true">{$initial}</span>
                                    <svg width="10" height="6" viewBox="0 0 10 6" aria-hidden="true"><path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <div class="nav-profile__menu" id="nav-profile-menu">
                                    <span class="nav-user">{$email}</span>
                                    {$profileHtml}
                                </div>
                            </div>
                        </div>
                    </nav>
                    <button class="nav-toggle" id="nav-toggle" type="button" aria-label="{$menuLabel}" aria-expanded="false" aria-controls="nav-links">
                        <span></span><span></span><span></span>
                    </button>
                </div>
            </header>
            <script nonce="{$nonce}">
                (function () {
                    var toggle = document.getElementById('nav-toggle');
                    var links = document.getElementById('nav-links');
                    var profile = document.getElementById('nav-profile');
                    var button = document.getElementById('nav-profile-button');
                    function setProfile(open) {
                        profile.classList.toggle('is-open', open);
                        button.setAttribute('aria-expanded', open ? 'true' : 'false');
                    }
                    toggle.addEventListener('click', function () {
                        var open = links.classList.toggle('is-open');
                        toggle.classList.toggle('is-open', open);
                        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    });
                    button.addEventListener('click', function () {
                        setProfile(!profile.classList.contains('is-open'));
                    });
                    document.addEventListener('click', function (e) {
                        if (!profile.contains(e.target)) { setProfile(false); }
                    });
                    document.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape' && profile.classList.contains('is-open')) { setProfile(false); button.focus(); }
                    });
                    profile.addEventListener('focusout', function (e) {
                        if (e.relatedTarget && !profile.contains(e.relatedTarget)) { setProfile(false); }
                    });
                })();
            </script>
            HTML;
    }
}
