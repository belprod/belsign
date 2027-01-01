<?php

declare(strict_types=1);

namespace Belsign;

use DOMDocument;
use DOMXPath;

/**
 * Transforme le HTML enregistre par l'editeur riche (Quill) en document
 * final : retire les sections conditionnelles non applicables, remplace
 * les "puces" de variable par leur valeur, et les zones de signature par
 * l'image correspondante (ou un espace en attente).
 *
 * Contrat HTML produit par l'editeur (voir public/admin/modele-form.php) :
 *   - variable   : <span class="var-chip" data-key="prenom">Prénom</span>
 *   - signature  : <div class="signature-slot" data-key="signataire">...</div>
 *   - conditionnel : n'importe quel bloc portant la classe
 *     "ql-condition-mineur", retire entierement si le flag "mineur" est faux.
 *
 * DOMDocument (extension coeur de PHP) est utilise plutot qu'une
 * substitution par regex : plus robuste face a du HTML imbrique, et les
 * valeurs inserees sont echappees automatiquement par l'API DOM.
 */
final class ContentRenderer
{
    public static function render(string $html, array $context): string
    {
        if (trim($html) === '') {
            return '';
        }

        $variables = $context['variables'] ?? [];
        $signatures = $context['signatures'] ?? [];
        $flags = $context['flags'] ?? [];

        // Nettoye aussi a l'affichage : protege meme un contenu enregistre
        // avant l'introduction du filtre, ou modifie directement en base.
        $dom = self::loadFragment(self::sanitize($html));
        $xpath = new DOMXPath($dom);

        foreach (self::queryByClass($xpath, 'span', 'ql-ui') as $node) {
            $node->parentNode?->removeChild($node);
        }

        foreach (self::queryByClass($xpath, '*', 'ql-condition-mineur') as $node) {
            if (empty($flags['mineur'])) {
                $node->parentNode?->removeChild($node);
            } else {
                self::removeClassToken($node, 'ql-condition-mineur');
            }
        }

        foreach (self::queryByClass($xpath, 'span', 'var-chip') as $node) {
            $key = $node->getAttribute('data-key');
            $value = (string) ($variables[$key] ?? '');
            $node->parentNode?->replaceChild($dom->createTextNode($value), $node);
        }

        foreach (self::queryByClass($xpath, 'div', 'signature-slot') as $node) {
            $key = $node->getAttribute('data-key');

            // Zone liee a un flag faux (ex. "representant2" sans second
            // representant) : retiree plutot qu'affichee vide.
            if (array_key_exists($key, $flags) && !$flags[$key]) {
                $node->parentNode?->removeChild($node);
                continue;
            }

            $node->parentNode?->replaceChild(self::signatureNode($dom, $signatures[$key] ?? null), $node);
        }

        return self::exportBody($dom);
    }

    /** Balises conservees ; les autres sont remplacees par leur contenu. */
    private const ALLOWED_TAGS = ['p', 'br', 'span', 'div', 'h1', 'h2', 'h3', 'ol', 'ul', 'li', 'strong', 'b', 'em', 'i', 'u', 's', 'a', 'blockquote'];

    /** Balises supprimees avec tout leur contenu. */
    private const DROPPED_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base', 'form', 'input', 'button', 'textarea', 'select', 'img', 'video', 'audio', 'source', 'frame', 'frameset'];

    /**
     * Filtre le HTML d'un modele par liste blanche : seules les balises de
     * mise en forme de l'editeur, les classes ql-* / var-chip /
     * signature-slot et les attributs data-* connus sont conserves. Aucun
     * attribut d'evenement (on*), aucun style, aucun lien javascript:.
     * Les cles de champ et de signature doivent exister dans le catalogue
     * (elles servent aussi a nommer des fichiers).
     */
    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = self::loadFragment($html);
        $body = $dom->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return '';
        }

        $fieldKeys = array_column(FieldCatalog::fields(), 'key');
        $signatureKeys = array_column(FieldCatalog::signatures(), 'key');

        // Copie de la liste : le DOM est modifie pendant le parcours.
        $elements = iterator_to_array($body->getElementsByTagName('*'));

        foreach (array_reverse($elements) as $node) {
            /** @var \DOMElement $node */
            $tag = strtolower($node->nodeName);

            if (in_array($tag, self::DROPPED_TAGS, true)) {
                $node->parentNode?->removeChild($node);
                continue;
            }

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($node->firstChild !== null) {
                    $node->parentNode?->insertBefore($node->firstChild, $node);
                }
                $node->parentNode?->removeChild($node);
                continue;
            }

            foreach (iterator_to_array($node->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = $attribute->value;
                $keep = match ($name) {
                    'class' => true,
                    'data-key' => preg_match('/^[a-z0-9_]{1,40}$/', $value) === 1,
                    'data-display' => mb_strlen($value) <= 120,
                    'data-list' => in_array($value, ['bullet', 'ordered', 'checked', 'unchecked'], true),
                    'href' => $tag === 'a' && preg_match('#^(https?://|mailto:)#i', trim($value)) === 1,
                    'contenteditable' => $value === 'false',
                    default => false,
                };

                if (!$keep) {
                    $node->removeAttribute($attribute->name);
                }
            }

            if ($node->hasAttribute('class')) {
                $tokens = array_filter(
                    preg_split('/\s+/', $node->getAttribute('class')) ?: [],
                    static fn (string $c): bool => preg_match('/^(ql-[a-z0-9-]{1,40}|var-chip|signature-slot)$/', $c) === 1
                );
                $tokens === [] ? $node->removeAttribute('class') : $node->setAttribute('class', implode(' ', $tokens));
            }

            if ($tag === 'a' && $node->hasAttribute('href')) {
                $node->setAttribute('rel', 'noopener noreferrer');
            }

            // Puce de champ ou zone de signature inconnue du catalogue : retiree.
            if (self::hasClass($node, 'var-chip') && !in_array($node->getAttribute('data-key'), $fieldKeys, true)) {
                $node->parentNode?->removeChild($node);
            } elseif (self::hasClass($node, 'signature-slot') && !in_array($node->getAttribute('data-key'), $signatureKeys, true)) {
                $node->parentNode?->removeChild($node);
            }
        }

        return self::exportBody($dom);
    }

    /**
     * Introspection des zones de signature attendues par un contenu,
     * sans les remplacer — utilise pour savoir quelles signatures
     * demander avant de generer le document final.
     *
     * @return array<int,array{key:string,display:string,conditional:bool}>
     */
    public static function signatureSlots(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = self::loadFragment(self::sanitize($html));
        $xpath = new DOMXPath($dom);
        $slots = [];

        foreach (self::queryByClass($xpath, 'div', 'signature-slot') as $node) {
            $key = $node->getAttribute('data-key');

            if ($key === '') {
                continue;
            }

            $slots[] = [
                'key' => $key,
                'display' => $node->getAttribute('data-display') ?: 'Signature',
                'conditional' => self::hasClass($node, 'ql-condition-mineur'),
            ];
        }

        return $slots;
    }

    /**
     * Cles de variable utilisees dans un contenu, dans l'ordre de leur
     * premiere apparition — utilise pour deduire automatiquement le
     * formulaire de saisie d'un modele (voir FieldCatalog).
     *
     * @return string[]
     */
    public static function usedVariableKeys(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = self::loadFragment(self::sanitize($html));
        $xpath = new DOMXPath($dom);
        $keys = [];

        foreach (self::queryByClass($xpath, 'span', 'var-chip') as $node) {
            $key = $node->getAttribute('data-key');

            if ($key !== '' && !in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private static function hasClass(\DOMElement $node, string $class): bool
    {
        return str_contains(' ' . $node->getAttribute('class') . ' ', ' ' . $class . ' ');
    }

    private static function removeClassToken(\DOMElement $node, string $class): void
    {
        $remaining = array_filter(
            explode(' ', $node->getAttribute('class')),
            static fn (string $token): bool => $token !== '' && $token !== $class
        );

        if ($remaining === []) {
            $node->removeAttribute('class');
        } else {
            $node->setAttribute('class', implode(' ', $remaining));
        }
    }

    private static function signatureNode(DOMDocument $dom, ?string $dataUri): \DOMElement
    {
        $box = $dom->createElement('div');
        $box->setAttribute('class', $dataUri ? 'signature-box' : 'signature-box signature-placeholder');

        if ($dataUri) {
            $img = $dom->createElement('img');
            $img->setAttribute('src', $dataUri);
            $img->setAttribute('alt', 'Signature');
            $box->appendChild($img);
        } else {
            $box->appendChild($dom->createTextNode('Signature'));
        }

        return $box;
    }

    /**
     * @return \DOMElement[]
     */
    private static function queryByClass(DOMXPath $xpath, string $tag, string $class): array
    {
        $query = sprintf(
            '//%s[contains(concat(" ", normalize-space(@class), " "), " %s ")]',
            $tag,
            $class
        );

        return iterator_to_array($xpath->query($query) ?: new \ArrayIterator([]));
    }

    private static function loadFragment(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>');
        libxml_clear_errors();

        return $dom;
    }

    private static function exportBody(DOMDocument $dom): string
    {
        $body = $dom->getElementsByTagName('body')->item(0);
        $html = '';

        if ($body !== null) {
            foreach (iterator_to_array($body->childNodes) as $child) {
                $html .= $dom->saveHTML($child);
            }
        }

        return $html;
    }
}
