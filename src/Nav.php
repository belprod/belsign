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
        $links = [];

        if ($user['role'] === 'admin') {
            $links[] = ['/admin/index.php', t('Tableau de bord')];
            $links[] = ['/admin/modeles.php', t('Modèles')];
            $links[] = ['/admin/documents.php', t('Historique')];
            $links[] = ['/admin/utilisateurs.php', t('Utilisateurs')];
            $links[] = ['/admin/reglages.php', t('Réglages')];
            $links[] = ['/app/choix-modele.php', t('Faire signer')];
        } else {
            $links[] = ['/app/choix-modele.php', t('Nouveau document')];
        }

        $linksHtml = '';

        foreach ($links as [$href, $label]) {
            $linksHtml .= '<a class="nav-link" href="' . e($href) . '">' . e($label) . '</a>';
        }

        $linksHtml .= '<a class="nav-link" href="/aide.php">' . e(t('Aide')) . '</a>';
        $linksHtml .= '<a class="nav-link" href="/compte.php" title="' . e($user['email']) . '">' . e(t('Mon compte')) . '</a>';
        $linksHtml .= Layout::langSwitch('lang-switch nav-lang');
        $linksHtml .= '<a class="nav-link nav-link--muted" href="/logout.php">' . e(t('Déconnexion')) . '</a>';

        $brand = Branding::navBrand();
        $nonce = e(csp_nonce());
        $menuLabel = e(t('Menu'));
        // Peu de liens (espace utilisateur) : ils tiennent en ligne des la tablette.
        $navClass = count($links) <= 2 ? 'nav nav--compact' : 'nav';

        return <<<HTML
            <header class="{$navClass}">
                <div class="nav-inner">
                    <a class="nav-brand" href="/index.php">{$brand}</a>
                    <nav class="nav-links" id="nav-links">
                        {$linksHtml}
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
                    if (!toggle || !links) {
                        return;
                    }
                    toggle.addEventListener('click', function () {
                        var open = links.classList.toggle('is-open');
                        toggle.classList.toggle('is-open', open);
                        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    });
                })();
            </script>
            HTML;
    }
}
