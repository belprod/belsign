<?php

declare(strict_types=1);

namespace Belsign;

/**
 * Invitation d'un nouvel utilisateur ou administrateur : la personne recoit
 * un lien (7 jours) pour creer son compte et choisir son mot de passe.
 */
final class Invitations
{
    /**
     * @return array{link:string,sent:bool,email:string} le lien est montre a
     *   l'administrateur, pour le transmettre lui-meme si l'email n'arrive pas.
     */
    public static function send(string $email, string $role, ?string $lang, int $invitedBy): array
    {
        $role = $role === 'admin' ? 'admin' : 'user';
        $lang = I18n::valid($lang) ? $lang : I18n::lang();
        $token = Tokens::create('invite', $email, ['role' => $role, 'lang' => $lang, 'created_by' => $invitedBy]);
        $link = Tokens::url('/invitation.php', ['token' => $token]);

        $sent = Mailer::send(
            $email,
            t('Invitation à rejoindre {app}', ['app' => Branding::name()], $lang),
            t("Bonjour,\n\nVous êtes invité(e) à rejoindre {app} en tant que {role}.\n\nPour créer votre compte et choisir votre mot de passe, ouvrez ce lien (valable 7 jours) :\n{lien}\n\nÀ bientôt.", [
                'app' => Branding::name(),
                'role' => $role === 'admin' ? t('administrateur', [], $lang) : t('utilisateur', [], $lang),
                'lien' => $link,
            ], $lang),
            layout: ['button' => t('Créer mon compte', [], $lang), 'url' => $link, 'lang' => $lang]
        );

        return ['link' => $link, 'sent' => $sent, 'email' => strtolower(trim($email))];
    }
}
