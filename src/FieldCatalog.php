<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Vocabulaire fixe de l'application (autorisations de tournage). Source
 * unique de verite pour les variables et signatures utilisables dans un
 * modele : l'administrateur ne choisit que dans cette liste (jamais de
 * cle, libelle ou condition saisis a la main), et le formulaire de
 * saisie (fields_definition d'un modele) est entierement deduit des
 * variables realement utilisees dans son contenu — voir
 * ModelRepository/modele-form.php. Ce fichier est la contrepartie PHP
 * du catalogue JS embarque dans modele-form.php (garder les deux
 * synchronises).
 */
final class FieldCatalog
{
    /**
     * "group" sert uniquement a ranger les champs par theme dans le
     * panneau d'insertion de l'editeur (voir groups()).
     *
     * @return array<int,array{key:string,label:string,type:string,required:bool,group:string,condition?:string}>
     */
    public static function fields(): array
    {
        return [
            ['key' => 'client', 'label' => t('Client / production'), 'type' => 'text', 'required' => true, 'group' => 'tournage'],
            ['key' => 'nom', 'label' => t('Nom'), 'type' => 'text', 'required' => true, 'group' => 'personne'],
            ['key' => 'prenom', 'label' => t('Prénom'), 'type' => 'text', 'required' => true, 'group' => 'personne'],
            ['key' => 'date_autorisation', 'label' => t('Date'), 'type' => 'date', 'required' => true, 'group' => 'tournage'],
            ['key' => 'lieu', 'label' => t('Lieu'), 'type' => 'text', 'required' => false, 'group' => 'tournage'],
            ['key' => 'domicile', 'label' => t('Domicile (adresse)'), 'type' => 'text', 'required' => false, 'group' => 'personne'],
            ['key' => 'email', 'label' => t('Email'), 'type' => 'email', 'required' => false, 'group' => 'personne'],
            ['key' => 'telephone', 'label' => t('Téléphone'), 'type' => 'tel', 'required' => false, 'group' => 'personne'],
            ['key' => 'date_naissance', 'label' => t('Date de naissance'), 'type' => 'date', 'required' => true, 'group' => 'personne'],
            ['key' => 'lieu_naissance', 'label' => t('Lieu de naissance'), 'type' => 'text', 'required' => true, 'group' => 'personne'],
            ['key' => 'support_diffusion', 'label' => t('Support de diffusion'), 'type' => 'text', 'required' => true, 'group' => 'tournage'],
            ['key' => 'mineur', 'label' => t('Case à cocher : personne mineure'), 'type' => 'checkbox', 'required' => false, 'group' => 'mineur'],
            ['key' => 'representant1_nom', 'label' => t('Nom du représentant légal'), 'type' => 'text', 'required' => true, 'condition' => 'mineur', 'group' => 'mineur'],
            ['key' => 'representant1_prenom', 'label' => t('Prénom du représentant légal'), 'type' => 'text', 'required' => true, 'condition' => 'mineur', 'group' => 'mineur'],
            ['key' => 'representant2_nom', 'label' => t('Nom du second représentant (optionnel)'), 'type' => 'text', 'required' => false, 'condition' => 'mineur', 'group' => 'mineur'],
            ['key' => 'representant2_prenom', 'label' => t('Prénom du second représentant (optionnel)'), 'type' => 'text', 'required' => false, 'condition' => 'mineur', 'group' => 'mineur'],
        ];
    }

    /**
     * Date de naissance demandee pour toute personne mineure, meme si le texte
     * ne la contient pas : elle fixe la duree de conservation (Retention).
     */
    public static function withBirthDate(array $fields): array
    {
        $keys = array_column($fields, 'key');
        $minor = array_search('mineur', $keys, true);

        if ($minor === false || in_array('date_naissance', $keys, true)) {
            return $fields;
        }

        array_splice($fields, $minor + 1, 0, [
            ['key' => 'date_naissance', 'label' => t('Date de naissance'), 'type' => 'date', 'required' => true, 'condition' => 'mineur'],
        ]);

        return $fields;
    }

    /**
     * Libelles des groupes de champs, dans l'ordre d'affichage de l'editeur.
     *
     * @return array<string,string>
     */
    public static function groups(): array
    {
        return [
            'personne' => t('La personne'),
            'tournage' => t('Le tournage'),
            'mineur' => t('Représentants légaux (si mineur)'),
        ];
    }

    /**
     * @return array<int,array{key:string,display:string,condition?:string}>
     */
    public static function signatures(): array
    {
        return [
            ['key' => 'signataire', 'display' => t('Signature du signataire')],
            ['key' => 'representant1', 'display' => t('Signature du représentant légal 1'), 'condition' => 'mineur'],
            ['key' => 'representant2', 'display' => t('Signature du représentant légal 2'), 'condition' => 'mineur'],
        ];
    }

    /**
     * Libelle a afficher dans le formulaire de saisie, dans la langue
     * courante : celui du catalogue pour un champ connu (le libelle
     * enregistre dans le modele est dans la langue de son auteur).
     */
    public static function formLabel(array $field): string
    {
        if ($field['key'] === 'mineur') {
            return t('La personne est mineure');
        }

        if ($field['key'] === 'email' && str_starts_with((string) $field['label'], 'Email (')) {
            return t('Email (pour recevoir une copie du document)');
        }

        return self::find((string) $field['key'])['label'] ?? (string) $field['label'];
    }

    /** Libelle d'une zone de signature dans la langue courante. */
    public static function signatureLabel(string $key, string $fallback): string
    {
        foreach (self::signatures() as $signature) {
            if ($signature['key'] === $key) {
                return $signature['display'];
            }
        }

        return $fallback;
    }

    public static function find(string $key): ?array
    {
        foreach (self::fields() as $field) {
            if ($field['key'] === $key) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Document fictif utilise pour previsualiser un modele (voir
     * public/admin/apercu-modele.php) sans avoir a saisir de vraies
     * donnees. Le flag mineur est active pour que les sections et
     * signatures conditionnelles soient aussi visibles dans l'apercu.
     */
    public static function sampleDocument(): array
    {
        return [
            'id' => 0,
            'client' => 'Ma Prod SAS',
            'nom' => 'Dupont',
            'prenom' => 'Jean',
            'date_autorisation' => date('Y-m-d'),
            'lieu' => 'Paris',
            'domicile' => '12 rue de la Paix, 75002 Paris',
            'email' => 'jean.dupont@exemple.fr',
            'telephone' => '06 12 34 56 78',
            'date_naissance' => '1990-05-14',
            'lieu_naissance' => 'Lyon',
            'support_diffusion' => 'Site internet et réseaux sociaux',
            'mineur' => 1,
            'representant1_nom' => 'Martin',
            'representant1_prenom' => 'Sophie',
            'representant2_nom' => 'Bernard',
            'representant2_prenom' => 'Luc',
        ];
    }

    /**
     * Deduit le formulaire de saisie d'un modele a partir des variables
     * reellement utilisees dans son contenu (dans l'ordre d'apparition).
     * Aucune personnalisation par modele : libelle/type/obligatoire
     * viennent toujours du catalogue.
     *
     * La case "mineur" n'est jamais une puce dans le texte : c'est un
     * interrupteur. Elle est ajoutee des que le contenu a un passage
     * reserve aux mineurs ou un champ conditionne par "mineur" (sinon la
     * section representants legaux ne pourrait jamais s'afficher), juste
     * avant le premier champ conditionnel.
     *
     * Options du modele :
     *  - $minorEnabled faux : ni case "mineur" ni champs de representants
     *    (le texte reserve aux mineurs reste dans le modele mais n'est
     *    jamais affiche, voir DocumentPresenter) ;
     *  - $askEmail vrai : l'email est demande pour envoyer la copie PDF,
     *    meme s'il n'apparait pas dans le texte.
     *
     * @return array<int,array{key:string,label:string,type:string,required:bool,condition?:string}>
     */
    public static function deriveFieldsDefinition(string $html, bool $minorEnabled = true, bool $askEmail = false): array
    {
        $fields = [];

        foreach (ContentRenderer::usedVariableKeys($html) as $key) {
            $entry = self::find($key);

            if ($entry === null || $key === 'mineur') {
                continue;
            }

            if (!$minorEnabled && ($entry['condition'] ?? null) === 'mineur') {
                continue;
            }

            $fields[] = $entry;
        }

        if ($askEmail && !in_array('email', array_column($fields, 'key'), true)) {
            $fields[] = ['key' => 'email', 'label' => t('Email (pour recevoir une copie du document)'), 'type' => 'email', 'required' => false];
        }

        if (!$minorEnabled) {
            return $fields;
        }

        $hasConditional = str_contains($html, 'ql-condition-mineur')
            || array_filter($fields, fn ($f) => ($f['condition'] ?? null) === 'mineur') !== [];

        if (!$hasConditional) {
            return $fields;
        }

        $mineur = ['key' => 'mineur', 'label' => t('La personne est mineure'), 'type' => 'checkbox', 'required' => false];
        $conditional = array_filter($fields, fn ($f) => ($f['condition'] ?? null) === 'mineur');
        $unconditional = array_filter($fields, fn ($f) => ($f['condition'] ?? null) !== 'mineur');

        return array_values([...$unconditional, $mineur, ...$conditional]);
    }
}
