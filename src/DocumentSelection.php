<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Selection de documents en attente de confirmation (admin/actions.php).
 * La liste des identifiants est gardee en session : ce qui est confirme est
 * exactement ce qui a ete affiche, meme si de nouveaux documents arrivent.
 */
final class DocumentSelection
{
    private const KEY = 'document_selections';
    /** Selections ouvertes en meme temps (plusieurs onglets). */
    private const KEEP = 5;

    public static function store(string $action, array $ids, string $back): string
    {
        $token = bin2hex(random_bytes(8));
        $_SESSION[self::KEY] = array_slice($_SESSION[self::KEY] ?? [], 1 - self::KEEP, null, true)
            + [$token => ['action' => $action, 'ids' => array_map('intval', $ids), 'back' => $back]];

        return $token;
    }

    /** @return array{action:string,ids:list<int>,back:string}|null */
    public static function get(string $token): ?array
    {
        return $_SESSION[self::KEY][$token] ?? null;
    }

    public static function forget(string $token): void
    {
        unset($_SESSION[self::KEY][$token]);
    }

    /** Page de retour : uniquement les pages qui proposent une selection. */
    public static function back(mixed $url): string
    {
        return is_string($url) && preg_match('#^/admin/(?:documents|conservation)\.php(?:\?[^\s\\\\]*)?$#', $url) === 1 ? $url : '/admin/documents.php';
    }

    /** Barre d'actions d'une liste ; les cases y sont liees par form="$id". */
    public static function bar(string $id, string $back, string $query = '', int $total = 0, bool $send = true): string
    {
        $html = '<form method="post" id="' . e($id) . '" class="selection-bar" data-selection action="/admin/actions.php' . ($query !== '' ? '?' . e($query) : '') . '">'
            . Auth::csrfField()
            . '<input type="hidden" name="back" value="' . e($back) . '">'
            . '<span class="selection-bar__count" role="status" data-count data-one="' . e(t('{n} document sélectionné')) . '" data-many="' . e(t('{n} documents sélectionnés')) . '"></span>';

        if ($total > 0) {
            $html .= '<input type="hidden" name="all" value="">'
                . '<button type="button" class="link-button" data-select-all data-total="' . $total . '" hidden>' . e(t('Sélectionner les {n} documents trouvés', ['n' => $total])) . '</button>';
        }

        return $html . '<span class="selection-bar__actions">'
            . '<button type="submit" class="button button--secondary" name="action" value="download">' . e(t('Télécharger')) . '</button>'
            . ($send ? '<button type="submit" class="button button--secondary" name="action" value="send">' . e(t('Envoyer par email')) . '</button>' : '')
            . '<button type="submit" class="button button--danger" name="action" value="delete">' . e(t('Supprimer')) . '</button>'
            . '</span></form>';
    }

    /** Case « tout selectionner » (affichee par selection.js). */
    public static function pageCheckbox(string $id): string
    {
        return '<label class="select-page" hidden><input type="checkbox" data-select-page="' . e($id) . '"> ' . e(t('Tout sélectionner')) . '</label>';
    }

    public static function checkbox(string $id, array $document): string
    {
        return '<input type="checkbox" name="ids[]" form="' . e($id) . '" value="' . (int) $document['id'] . '" aria-label="'
            . e(t('Sélectionner le document de {nom}', ['nom' => $document['prenom'] . ' ' . $document['nom']])) . '">';
    }

    /** Etiquettes d'etat d'un document. */
    public static function tags(array $document): string
    {
        $tags = [];

        if (!empty($document['mineur'])) {
            $tags[] = [t('Mineur'), ''];
        }

        if (empty($document['pdf_path'])) {
            $tags[] = [t('En attente'), ' dash-tag--warn'];
        }

        if (($document['source'] ?? null) === 'remote') {
            $tags[] = [t('À distance'), ''];
        } elseif (($document['source'] ?? null) === 'shoot' && !empty($document['pdf_path']) && empty($document['checked_at'])) {
            $tags[] = [t('À vérifier'), ' dash-tag--warn'];
        }

        if (!empty($document['withdrawn_at'])) {
            $tags[] = [t('Consentement retiré'), ' dash-tag--warn'];
        }

        if (!empty($document['hold_at'])) {
            $tags[] = [t('Gelé'), ''];
        } elseif (!empty($document['pdf_path']) && Retention::isOver($document)) {
            $tags[] = [t('À supprimer'), ' dash-tag--warn'];
        }

        return implode(' ', array_map(static fn (array $tag): string => '<span class="dash-tag' . $tag[1] . '">' . e($tag[0]) . '</span>', $tags));
    }
}
