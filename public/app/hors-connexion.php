<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Branding;
use Belsign\I18n;
use Belsign\Layout;

/*
 * Signature sans reseau. Cette page est gardee par le navigateur
 * (app/sw.js) : elle ne contient aucune donnee et s'ouvre donc sans
 * connexion. Preparer l'appareil et envoyer les documents demandent un compte.
 */

$logo = Branding::imageUrl('logo');
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e(t('Signer hors connexion')) ?> — <?= e(Branding::name()) ?></title>
    <?= Branding::head() ?>
</head>
<body>
    <header class="nav nav--signing">
        <div class="nav-inner">
            <span class="nav-brand"><?= Branding::navBrand() ?></span>
            <div class="nav-signing">
                <span class="dash-tag" id="network" role="status"></span>
                <a class="nav-link" id="leave" href="/app/choix-modele.php"><?= e(t('Quitter')) ?></a>
            </div>
        </div>
    </header>
    <div id="offline" data-version="<?= e(BELSIGN_VERSION) ?>"><noscript><div class="container"><div class="error"><?= e(t('Cette page a besoin de JavaScript.')) ?></div></div></noscript></div>
    <script nonce="<?= e(csp_nonce()) ?>">
        window.BELSIGN_LANG = <?= json_encode(I18n::lang()) ?>;
        window.BELSIGN_I18N = <?= I18n::js([
            'En ligne', 'Hors connexion', 'Signer hors connexion',
            'Préparez cet appareil pendant que vous avez du réseau. Vous pourrez ensuite faire signer sans connexion.',
            'Préparer cet appareil', 'Mettre à jour les modèles', 'Préparation…', 'Appareil prêt. Modèles à jour au {date}.',
            'Ouvrez cette même page sur le lieu du tournage, sans réseau. Gardez son adresse en favori.',
            'Connectez-vous d\'abord à Belsign, puis revenez ici.', 'Se connecter', 'La préparation a échoué. Vérifiez votre réseau, puis réessayez.',
            'Ce navigateur ne permet pas le mode hors connexion. Utilisez une adresse en https:// et un navigateur à jour, hors navigation privée.',
            'Ces modèles datent de plus de 7 jours : mettez-les à jour dès que possible.',
            '{n} document à envoyer', '{n} documents à envoyer', 'Chiffrés sur cet appareil : seul votre serveur peut les lire. N\'effacez pas les données du navigateur.',
            'Envoyez-les dans les 7 jours : au-delà, certains navigateurs (Safari) effacent ce qu\'ils gardent.',
            'Envoyer maintenant', 'Envoi…', 'Ils partiront dès le retour du réseau.', 'Connectez-vous à Belsign pour les envoyer.',
            'Tous les documents ont été envoyés.', 'Signé le {date}', 'Supprimer de cet appareil', 'Supprimer définitivement ce document signé de cet appareil ? Il n\'a pas été envoyé.',
            'Choisir un modèle', 'J\'ai lu, je continue', 'À lire avant de commencer', 'Renseignez le document', 'Continuer vers la signature', 'Retour',
            'Ce champ est obligatoire.', 'Adresse email invalide.', 'Date invalide.',
            'D\'après sa date de naissance, la personne est mineure : cochez cette case et renseignez son représentant légal.',
            'La personne est mineure, et ce modèle ne prévoit pas la signature des représentants légaux. Utilisez un autre modèle.',
            'Lisez le document en entier', 'Aller à la signature', 'Signature', 'En signant, vous acceptez le document ci-dessus.', 'Signer le document',
            'Signature manquante.', 'Effacer', 'Signature du signataire', 'Signature du représentant légal 1', 'Signature du représentant légal 2',
            'Document signé', 'Il est gardé chiffré sur cet appareil et sera envoyé dès le retour du réseau.', 'Faire signer une autre personne',
            'Le document n\'a pas pu être enregistré sur cet appareil. Ne fermez pas cette page et réessayez.',
        ]) ?>;
    </script>
    <?= Layout::script('signature') ?>
    <?= Layout::script('hors-connexion') ?>
</body>
</html>
