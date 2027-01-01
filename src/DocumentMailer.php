<?php

declare(strict_types=1);

namespace Belsign;

/** Copies du PDF signe par email, selon les options du modele. */
final class DocumentMailer
{
    private const COPIES_PER_ADDRESS = 5;

    /**
     * @param bool $onlyFailed nouvel essai : seulement les copies pas encore parties
     * @return bool faux si au moins un envoi a echoue
     */
    public static function send(array $document, array $model, string $pdf, string $filename, bool $onlyFailed = false): bool
    {
        $id = (int) $document['id'];
        $signer = trim($document['prenom'] . ' ' . $document['nom']);
        $ok = true;

        if (!empty($model['email_copy_signer']) && !empty($document['email']) && !($onlyFailed && $document['email_sent'])) {
            $sent = ($onlyFailed || !self::tooManyCopies($document)) && Mailer::sendDocumentCopy((string) $document['email'], $model['name'], $pdf, $filename);
            DocumentRepository::setEmailSent($id, $sent);
            $ok = $sent;
        }

        $creator = $document['created_by'] ? UserRepository::find((int) $document['created_by']) : null;
        $wantsUser = $onlyFailed ? $document['user_email_sent'] !== null && !$document['user_email_sent'] : !empty($model['email_copy_user']);

        if ($wantsUser && $creator !== null) {
            $sent = Mailer::sendUserCopy((string) $creator['email'], $signer, $model['name'], $pdf, $filename, $creator['lang'] ?? null);
            DocumentRepository::setUserEmailSent($id, $sent);
            $ok = $sent && $ok;
        }

        return $ok;
    }

    /**
     * QR code : pas plus de quelques copies vers une meme adresse (une famille),
     * pour qu'il ne serve pas a inonder quelqu'un. L'equipe peut toujours renvoyer.
     */
    private static function tooManyCopies(array $document): bool
    {
        if (($document['source'] ?? '') !== 'shoot') {
            return false;
        }

        $stmt = Db::connection()->prepare('SELECT COUNT(*) FROM documents WHERE link_id = ? AND lower(email) = lower(?) AND email_sent = 1');
        $stmt->execute([$document['link_id'], $document['email']]);

        return (int) $stmt->fetchColumn() >= self::COPIES_PER_ADDRESS;
    }

    /** Une copie demandee n'est pas partie : un nouvel essai est possible. */
    public static function hasFailed(array $document): bool
    {
        return !empty($document['pdf_path']) && (
            (!empty($document['email_copy_signer']) && !empty($document['email']) && !$document['email_sent'])
            || ($document['user_email_sent'] !== null && !$document['user_email_sent'])
        );
    }
}
