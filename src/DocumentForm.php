<?php

declare(strict_types=1);

namespace Belsign;

use DateTimeImmutable;

/**
 * Saisie d'un document : lecture, controle, enregistrement et affichage du
 * formulaire. Les memes regles s'appliquent a toutes les facons de signer
 * (sur place, lien envoye, QR code, hors connexion).
 */
final class DocumentForm
{
    /** Champs du tournage, communs aux personnes d'une meme journee. */
    public const SHOOT_FIELDS = ['client', 'lieu', 'date_autorisation', 'support_diffusion'];
    private const MAX_LENGTH = 200;

    public static function fields(array $model): array
    {
        // Lieu inscrit dans le texte (« Fait à : ») : un blanc rendrait le document
        // incomplet. Offline::receive reste tolerant, pour ne jamais refuser un
        // document signe sur un appareil prepare avant cette regle.
        return array_map(
            static fn (array $field): array => $field['key'] === 'lieu' ? ['required' => true] + $field : $field,
            FieldCatalog::withBirthDate($model['fields_definition'])
        );
    }

    /** Date reelle au format AAAA-MM-JJ (celui des champs date du navigateur). */
    public static function validDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value && (int) $date->format('Y') >= 1900 && (int) $date->format('Y') <= 2200;
    }

    /** Texte sur une seule ligne, toujours lisible : ni retour a la ligne, ni caractere de controle. */
    public static function line(mixed $raw): string
    {
        $text = mb_scrub(is_scalar($raw) ? (string) $raw : '', 'UTF-8');

        return trim((string) preg_replace('/[\p{Cc}\p{Z}\s\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $text));
    }

    /** Valeurs recues ; un champ masque a l'ecran n'est pas garde. */
    public static function read(array $fields, array $input): array
    {
        $values = [];

        foreach ($fields as $field) {
            $raw = $input[$field['key']] ?? '';
            $values[$field['key']] = $field['type'] === 'checkbox' ? !empty($raw) : self::line($raw);
        }

        foreach ($fields as $field) {
            if (isset($field['condition']) && empty($values[$field['condition']])) {
                $values[$field['key']] = '';
            }
        }

        return $values;
    }

    /** @return array<string,string> cle du champ => message */
    public static function validate(array $fields, array $values): array
    {
        $errors = [];

        foreach ($fields as $field) {
            $key = $field['key'];
            $condition = $field['condition'] ?? null;

            if ($condition !== null && empty($values[$condition])) {
                continue;
            }

            if (!empty($field['required']) && $field['type'] !== 'checkbox' && $values[$key] === '') {
                $errors[$key] = t('Ce champ est obligatoire.');
            } elseif ($field['type'] === 'email' && $values[$key] !== '' && !filter_var($values[$key], FILTER_VALIDATE_EMAIL)) {
                $errors[$key] = t('Adresse email invalide.');
            } elseif ($field['type'] === 'date' && $values[$key] !== '' && !self::validDate((string) $values[$key])) {
                // Verifie cote serveur : la date sert aussi a nommer le PDF.
                $errors[$key] = t('Date invalide.');
            } elseif ($field['type'] !== 'checkbox' && mb_strlen((string) $values[$key]) > self::MAX_LENGTH) {
                $errors[$key] = t('200 caractères maximum.');
            }
        }

        // Age verifie des que la date de naissance est demandee : un mineur ne
        // peut pas signer seul comme un adulte.
        $birth = (string) ($values['date_naissance'] ?? '');

        if ($birth !== '' && !isset($errors['date_naissance'])) {
            $signedOn = self::validDate((string) ($values['date_autorisation'] ?? '')) ? (string) $values['date_autorisation'] : date('Y-m-d');
            $adultOn = (new DateTimeImmutable($birth))->modify('+18 years')->format('Y-m-d');

            if ($birth > date('Y-m-d')) {
                $errors['date_naissance'] = t('Date invalide.');
            } elseif ($adultOn > min($signedOn, date('Y-m-d')) && empty($values['mineur'])) {
                if (array_key_exists('mineur', $values)) {
                    $errors['mineur'] = t('D\'après sa date de naissance, la personne est mineure : cochez cette case et renseignez son représentant légal.');
                } else {
                    $errors['date_naissance'] = t('La personne est mineure, et ce modèle ne prévoit pas la signature des représentants légaux. Utilisez un autre modèle.');
                }
            }
        }

        return $errors;
    }

    /**
     * Enregistre le document et fige le texte que la personne va lire.
     *
     * @param array<string,mixed> $extra source, link_id, offline_id, signed_at, proof
     * @param array<string,mixed>|null $snapshot texte deja fige (hors connexion)
     */
    public static function create(array $model, array $values, int $userId, array $extra = [], ?array $snapshot = null): int
    {
        $minor = (bool) ($values['mineur'] ?? false);
        $text = static fn (string $key): ?string => ($values[$key] ?? '') !== '' ? (string) $values[$key] : null;

        $id = DocumentRepository::create([
            'model_id' => $model['id'],
            'client' => (string) ($values['client'] ?? ''),
            'nom' => (string) ($values['nom'] ?? ''),
            'prenom' => (string) ($values['prenom'] ?? ''),
            'date_autorisation' => $text('date_autorisation') ?? date('Y-m-d'),
            'lieu' => $text('lieu'),
            'domicile' => $text('domicile'),
            'email' => $text('email'),
            'telephone' => $text('telephone'),
            'date_naissance' => $text('date_naissance'),
            'lieu_naissance' => $text('lieu_naissance'),
            'support_diffusion' => $text('support_diffusion'),
            'mineur' => $minor,
            'representant1_nom' => $minor ? (string) $text('representant1_nom') : null,
            'representant1_prenom' => $minor ? (string) $text('representant1_prenom') : null,
            'representant2_nom' => $minor ? $text('representant2_nom') : null,
            'representant2_prenom' => $minor ? $text('representant2_prenom') : null,
            'duration_years' => $model['duration_years'],
            'retention_years' => Retention::yearsFor($model),
            'created_by' => $userId,
        ] + $extra);

        if ($snapshot !== null) {
            DocumentRepository::saveSnapshot($id, $snapshot);
        } else {
            DocumentPresenter::frozenModel((array) DocumentRepository::find($id), $model);
        }

        return $id;
    }

    public static function html(array $fields, array $values, array $errors): string
    {
        $html = '';

        foreach ($fields as $field) {
            $key = $field['key'];
            $aria = (!empty($field['required']) ? ' aria-required="true"' : '')
                . (isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="erreur-' . e($key) . '"' : '');
            $label = '<label for="' . e($key) . '">' . e(FieldCatalog::formLabel($field)) . '</label>';
            $html .= '<div class="' . ($field['type'] === 'checkbox' ? 'checkbox-field' : 'field') . '"'
                . (isset($field['condition']) ? ' data-condition="' . e($field['condition']) . '"' : '') . '>';

            if ($field['type'] === 'checkbox') {
                $html .= '<input type="checkbox" id="' . e($key) . '" name="' . e($key) . '"' . (!empty($values[$key]) ? ' checked' : '') . $aria . '>' . $label;
            } else {
                $html .= $label . '<input type="' . e($field['type']) . '" id="' . e($key) . '" name="' . e($key) . '" value="'
                    . e((string) ($values[$key] ?? '')) . '" maxlength="' . self::MAX_LENGTH . '" autocomplete="off"' . $aria . '>';
            }

            if (isset($errors[$key])) {
                $html .= '<div class="error" id="erreur-' . e($key) . '">' . e($errors[$key]) . '</div>';
            }

            $html .= '</div>';
        }

        return $html . '<script nonce="' . e(csp_nonce()) . '">' . <<<'JS'
            document.querySelectorAll('[data-condition]').forEach(function (group) {
                var toggle = document.getElementById(group.getAttribute('data-condition'));
                if (!toggle) { return; }
                var sync = function () { group.hidden = !toggle.checked; };
                toggle.addEventListener('change', sync);
                sync();
            });
            var firstError = document.querySelector('[aria-invalid]');
            if (firstError) { firstError.focus(); }
            JS . '</script>';
    }

    /** Cadres de signature (assets/js/signature.js). @param array<string,string> $labels */
    public static function pads(array $labels, array $errors = []): string
    {
        $html = '';

        foreach ($labels as $key => $label) {
            $name = FieldCatalog::signatureLabel((string) $key, $label);
            $html .= '<div class="signature-pad"><span class="signature-pad__label" id="label_' . e($key) . '">' . e($name) . '</span>'
                . '<canvas class="signature-canvas" width="1200" height="600" role="img" aria-labelledby="label_' . e($key) . '"></canvas>'
                . '<div class="error" role="alert"' . (isset($errors[$key]) ? '' : ' hidden') . '>' . e($errors[$key] ?? t('Signature manquante.')) . '</div>'
                . '<button type="button" class="signature-clear" aria-label="' . e(t('Effacer') . ' : ' . $name) . '">' . e(t('Effacer')) . '</button>'
                . '<input type="hidden" name="signature_' . e($key) . '" data-image>'
                . '<input type="hidden" name="drawn_' . e($key) . '" data-drawn value=""></div>';
        }

        return $html;
    }
}
