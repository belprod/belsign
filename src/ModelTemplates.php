<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Point de depart d'un nouveau modele : on ne cree jamais un modele
 * vierge. Le texte standard est un consentement a la fixation,
 * reproduction et exploitation de l'image, avec sa section representants
 * legaux pour les mineurs. Il existe en francais et en anglais (la langue
 * du document est choisie a la creation du modele).
 *
 * Le HTML suit le contrat de l'editeur (voir ContentRenderer) : puces
 * de variable, zones de signature et classe ql-condition-mineur.
 */
final class ModelTemplates
{
    public static function standardName(string $client, string $lang = 'fr'): string
    {
        return $client . ($lang === 'en' ? ' - Image release' : ' - Autorisation droit à l\'image');
    }

    public static function standardDescription(string $lang = 'fr'): string
    {
        return $lang === 'en'
            ? 'Consent to the recording, reproduction and use of one\'s image and voice.'
            : 'Consentement à la fixation, reproduction et exploitation de l\'image ou d\'un autre attribut de la personnalité.';
    }

    public static function standardMention(string $lang = 'fr'): string
    {
        return $lang === 'en'
            ? 'You are about to consent to the recording, reproduction and use of your image and voice, under the conditions described in this document (duration, media, territories). Please read it carefully before continuing.'
            : 'Vous allez donner votre consentement à la fixation, à la reproduction et à l\'exploitation de votre image et de votre voix, dans les conditions décrites dans ce document (durée, supports, territoires). Merci de le lire attentivement avant de continuer.';
    }

    public static function standardContent(string $client, string $lang = 'fr'): string
    {
        $privacy = self::privacySection($client, $lang);
        $c = htmlspecialchars($client, ENT_QUOTES, 'UTF-8');

        if ($lang === 'en') {
            return '<p><strong>' . $c . '</strong></p>'
                . '<h1>Consent to the recording, reproduction and use of image and voice</h1>'
                . '<p>I, the undersigned: ' . self::v('prenom', 'First name') . ' ' . self::v('nom', 'Last name') . '</p>'
                . '<p>Residing at: ' . self::v('domicile', 'Home address') . '</p>'
                . '<p>Authorise ' . $c . ' to record, reproduce and use my image and my voice as part of photographs and/or filming, on the media listed below, for communication purposes.</p>'
                . '<p>This authorisation allows ' . $c . ', as well as its successors and any person accredited or authorised by it, to record, reproduce and publicly present my image and my voice, in whole or in part, together or separately, on the media described below.</p>'
                . '<p>This authorisation is granted for use:</p>'
                . '<ol>'
                . '<li data-list="bullet">For a period of 5 years from the date of signature,</li>'
                . '<li data-list="bullet">In all territories: worldwide, all countries,</li>'
                . '<li data-list="bullet">On all physical and digital media, in all formats known or yet to be invented, including but not limited to: print (photographic prints), catalogues and publications, digital media, all audiovisual media including cinema and television, the internet (including intranets, extranets, blogs and social networks) on all devices (smartphones, tablets, etc.), advertising (television and cinema commercials), internal communication, promotional materials (point-of-sale, posters in all locations and sizes, public transport, airports, etc.) and merchandise (postcards, posters, T-shirts, derivative products, etc.),</li>'
                . '<li data-list="bullet">Of my image as such, edited or not, and/or included in a printed, digital or audiovisual work such as a programme, report, documentary or promotional trailer.</li>'
                . '</ol>'
                . '<p><strong>This authorisation is granted free of charge.</strong></p>'
                . '<p>This authorisation is issued in two copies: the first is given to me, the second will be kept by ' . $c . '.</p>'
                . '<p><em>Subject to all of the above conditions, I give my free and informed consent.</em></p>'
                . $privacy
                . '<p>Signed at: ' . self::v('lieu', 'Place') . '</p>'
                . '<p>On: ' . self::v('date_autorisation', 'Date') . '</p>'
                . '<p>Signature of the person concerned:</p>'
                . '<p><em>(Preceded by the words "read and approved")</em></p>'
                . self::signature('signataire', 'Signature of the signatory', false, 'Signature area')
                . self::minorSection('en');
        }

        return '<p><strong>' . $c . '</strong></p>'
            . '<h1>Consentement à la fixation, reproduction et exploitation de l\'image ou d\'un autre attribut de la personnalité</h1>'
            . '<p>Je soussigné(e) : ' . self::v('prenom', 'Prénom') . ' ' . self::v('nom', 'Nom') . '</p>'
            . '<p>Domicilié(e) au : ' . self::v('domicile', 'Domicile (adresse)') . '</p>'
            . '<p>Autorise ' . $c . ' à reproduire et exploiter mon image et ma voix dans le cadre de photographies / tournages sur les supports visés ci-après, aux fins de communication.</p>'
            . '<p>Cette autorisation emporte la possibilité pour ' . $c . ' ainsi que ses ayants droit éventuels ou toute personne accréditée ou autorisée par elle à enregistrer, à reproduire et à représenter mon image et ma voix, en partie ou en intégralité, ensemble ou séparément, sur les médias / supports détaillés ci-dessous.</p>'
            . '<p>Cette autorisation est valable pour une utilisation :</p>'
            . '<ol>'
            . '<li data-list="bullet">Pour une durée de : 5 ans à compter de la signature de la présente,</li>'
            . '<li data-list="bullet">Sur tous les territoires : monde, tous pays,</li>'
            . '<li data-list="bullet">Sur tous les supports matériels et immatériels, en tous formats connus ou inconnus à ce jour, et notamment, sans que cette liste ne soit exhaustive : support papier (tirages des photographies), catalogues et éditions diverses, CDROM / DVDROM et autres supports numériques connus et inconnus à ce jour, tout support audiovisuel, notamment cinéma, TV et par tous moyens inhérents à ce mode de communication, internet (incluant Intranet, Extranet, Blogs, réseaux sociaux), tous vecteurs de réception confondus (smartphones, tablettes, etc.), médias presse (spots publicitaires télévisuels, spots publicitaires cinématographiques), supports de communication interne, supports promotionnels (PLV, ILV, campagnes d\'affichage en tous lieux, toutes dimensions et sur tous supports (urbain, aéroports, gares, transports en commun, etc.)), supports destinés à la vente (produits de merchandising : cartes postales, posters, tee-shirt, produits dérivés, etc.),</li>'
            . '<li data-list="bullet">De mon image en tant que telle, modifiée ou non, et/ou intégrée dans une œuvre papier, numérique ou audiovisuelle, telle qu\'une émission, un reportage, un documentaire, une bande annonce promotionnelle, etc.</li>'
            . '</ol>'
            . '<p><strong>La présente autorisation est consentie à titre gratuit.</strong></p>'
            . '<p>La présente autorisation est délivrée en deux exemplaires, dont le premier m\'est remis, le second sera conservé par ' . $c . '.</p>'
            . '<p><em>Sous réserve du respect de l\'ensemble de ces conditions, je délivre mon consentement libre et éclairé.</em></p>'
            . $privacy
            . '<p>Fait à : ' . self::v('lieu', 'Lieu') . '</p>'
            . '<p>Le : ' . self::v('date_autorisation', 'Date') . '</p>'
            . '<p>Signature manuscrite de l\'intéressé(e) :</p>'
            . '<p><em>(Précédée de la mention « lu et approuvé – bon pour accord »)</em></p>'
            . self::signature('signataire', 'Signature du signataire')
            . self::minorSection('fr');
    }

    /**
     * Information sur les donnees personnelles (RGPD, art. 13). Aussi inseree
     * par l'editeur dans un modele existant, a la demande.
     */
    public static function privacySection(string $client, string $lang = 'fr', ?int $years = null): string
    {
        $years ??= Retention::defaultYears();

        return strtr(self::privacyText($client, $lang), ['{annees}' => (string) $years, '{age}' => (string) (18 + $years)]);
    }

    /** Meme texte, avec {annees} et {age} a completer (editeur). */
    public static function privacyText(string $client, string $lang = 'fr'): string
    {
        $c = htmlspecialchars($client, ENT_QUOTES, 'UTF-8');
        $contact = htmlspecialchars(trim((string) Settings::get('privacy_contact', '')), ENT_QUOTES, 'UTF-8');

        if ($lang === 'en') {
            return '<p class="ql-texte-petit"><strong>Personal data</strong></p>'
                . '<p class="ql-texte-petit">The information in this document is processed by ' . $c . ', the data controller, to manage and prove this authorisation, on the basis of my consent and then of the legitimate interest in keeping proof of it. '
                . 'It is kept for the duration of the authorisation and then for {annees} years and, if the person is a minor, at least until they turn {age}. '
                . 'It is only accessible to the people in charge of the production and their service providers. '
                . 'I may ask to access, correct or erase this data, object to or restrict its processing, and withdraw my consent for the future, by contacting ' . ($contact !== '' ? $contact : $c) . '. '
                . 'I may also lodge a complaint with the data protection authority (in France, the CNIL: www.cnil.fr).</p>';
        }

        return '<p class="ql-texte-petit"><strong>Données personnelles</strong></p>'
            . '<p class="ql-texte-petit">Les informations de ce document sont traitées par ' . $c . ', responsable du traitement, pour gérer et prouver la présente autorisation, sur la base de mon consentement, puis de l\'intérêt légitime à en garder la preuve. '
            . 'Elles sont conservées pendant la durée de l\'autorisation, puis {annees} ans et, si la personne est mineure, au moins jusqu\'à ses {age} ans. '
            . 'Elles sont réservées aux personnes chargées de la production et à leurs prestataires. '
            . 'Je peux demander l\'accès à ces données, leur rectification, leur effacement ou la limitation de leur traitement, m\'y opposer, et retirer mon consentement pour l\'avenir, en m\'adressant à ' . ($contact !== '' ? $contact : $c) . '. '
            . 'Je peux aussi adresser une réclamation à la CNIL (www.cnil.fr).</p>';
    }

    /**
     * Partie "representants legaux", reservee aux mineurs. Aussi inseree
     * seule par l'editeur quand on active les mineurs sur un modele qui
     * n'en a pas encore.
     */
    public static function minorSection(string $lang = 'fr'): string
    {
        $m = ' class="ql-condition-mineur"';

        if ($lang === 'en') {
            return '<p' . $m . '><em>If the person is a minor:</em></p>'
                . '<p' . $m . '><em>(If the person has two legal guardians, both must sign)</em></p>'
                . '<p' . $m . '>I/We, the undersigned: ' . self::v('representant1_prenom', 'Legal guardian\'s first name') . ' '
                . self::v('representant1_nom', 'Legal guardian\'s last name') . ' / '
                . self::v('representant2_prenom', 'Second guardian\'s first name (optional)') . ' '
                . self::v('representant2_nom', 'Second guardian\'s last name (optional)') . '</p>'
                . '<p' . $m . '>Legal guardian(s) of the person named above, confirm my/our consent to the foregoing.</p>'
                . '<p' . $m . '>Signature(s) of the legal guardian(s):</p>'
                . '<p' . $m . '><em>(Preceded by the words "read and approved")</em></p>'
                . self::signature('representant1', 'Signature of legal guardian 1', true, 'Signature area')
                . self::signature('representant2', 'Signature of legal guardian 2', true, 'Signature area');
        }

        return '<p' . $m . '><em>Dans le cas où la personne est mineure :</em></p>'
            . '<p' . $m . '><em>(Si la personne a 2 représentants légaux, ceux-ci doivent tous signer)</em></p>'
            . '<p' . $m . '>Je/nous soussigné(e)(s) : ' . self::v('representant1_prenom', 'Prénom du représentant légal') . ' '
            . self::v('representant1_nom', 'Nom du représentant légal') . ' / '
            . self::v('representant2_prenom', 'Prénom du second représentant (optionnel)') . ' '
            . self::v('representant2_nom', 'Nom du second représentant (optionnel)') . '</p>'
            . '<p' . $m . '>Représentant(s) légal/légaux de la personne désignée en tête de la présente, confirme/confirmons mon/notre consentement à ce qui précède.</p>'
            . '<p' . $m . '>Signature(s) manuscrite(s) du/des représentant(s) légal/légaux :</p>'
            . '<p' . $m . '><em>(Précédée(s) de la mention « lu et approuvé – bon pour accord »)</em></p>'
            . self::signature('representant1', 'Signature du représentant légal 1', true)
            . self::signature('representant2', 'Signature du représentant légal 2', true);
    }

    private static function v(string $key, string $label): string
    {
        return '<span class="var-chip" data-key="' . $key . '">' . htmlspecialchars($label, ENT_NOQUOTES, 'UTF-8') . '</span>';
    }

    private static function signature(string $key, string $display, bool $mineur = false, string $prefix = 'Zone de signature'): string
    {
        $display = htmlspecialchars($display, ENT_QUOTES, 'UTF-8');

        return '<div class="signature-slot' . ($mineur ? ' ql-condition-mineur' : '') . '" data-key="' . $key
            . '" data-display="' . $display . '">' . $prefix . ' : ' . $display . '</div>';
    }
}
