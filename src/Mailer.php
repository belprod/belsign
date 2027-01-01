<?php

declare(strict_types=1);

namespace Belsign;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Envoi des emails : copies PDF des documents signes, invitations,
 * reinitialisation du mot de passe. Best-effort : un echec est journalise
 * et signale par le retour false, sans jamais interrompre l'application.
 *
 * MAIL_DRIVER=log (developpement) : les emails ne partent pas, ils sont
 * ecrits dans storage/logs/mail.log.
 */
final class Mailer
{
    private const TIMEOUT = 15;

    /**
     * Copie a la personne qui a signe. Aucun texte saisi dans le message : par QR
     * code, n'importe qui choisit le nom et l'adresse.
     */
    public static function sendDocumentCopy(
        string $toEmail,
        string $documentTitle,
        string $pdfContent,
        string $pdfFilename = 'document.pdf',
        ?string $lang = null
    ): bool {
        return self::send(
            $toEmail,
            t('Votre document signé : {titre}', ['titre' => $documentTitle], $lang),
            t("Bonjour,\n\nVeuillez trouver ci-joint une copie du document que vous venez de signer :\n« {titre} ».\n\nCordialement.", ['titre' => $documentTitle], $lang),
            [$pdfFilename => $pdfContent],
            '',
            ['lang' => $lang]
        );
    }

    /** Copie a l'utilisateur de l'application qui a fait remplir la fiche. */
    public static function sendUserCopy(
        string $toEmail,
        string $signerName,
        string $documentTitle,
        string $pdfContent,
        string $pdfFilename,
        ?string $lang = null
    ): bool {
        return self::send(
            $toEmail,
            t('Document signé par {nom} : {titre}', ['nom' => $signerName, 'titre' => $documentTitle], $lang),
            t("Bonjour,\n\n{nom} vient de signer le document « {titre} ».\nVous en trouverez une copie ci-jointe.\n\nCordialement.", ['nom' => $signerName, 'titre' => $documentTitle], $lang),
            [$pdfFilename => $pdfContent],
            '',
            ['lang' => $lang]
        );
    }

    /**
     * @param array<string,string> $attachments nom du fichier => contenu (PDF ou ZIP)
     * @param array{title?:string,button?:string,url?:string,code?:string,lang?:?string} $layout
     *   presentation de la version HTML (voir EmailLayout) ; $body reste la version texte
     */
    public static function send(string $toEmail, string $subject, string $body, array $attachments = [], string $recipientName = '', array $layout = []): bool
    {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (config('mail.driver') === 'log') {
            $entry = sprintf(
                "=== %s\nTo: %s\nSubject: %s\nAttachments: %s\n\n%s\n\n",
                date('Y-m-d H:i:s'),
                $toEmail,
                $subject,
                implode(', ', array_keys($attachments)) ?: '-',
                $body
            );

            return file_put_contents(rtrim((string) config('storage.path'), '/') . '/logs/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
        }

        $mail = new PHPMailer(true);
        // Un serveur d'email muet ne doit pas bloquer la personne qui signe
        // (5 minutes par defaut).
        $mail->Timeout = self::TIMEOUT;
        $mail->getSMTPInstance()->Timelimit = self::TIMEOUT;

        try {
            $host = (string) config('mail.host');

            if ($host !== '') {
                $mail->isSMTP();
                $mail->Host = $host;
                $mail->Port = (int) config('mail.port', 587);
                $mail->SMTPAuth = (string) config('mail.username') !== '';
                $mail->Username = (string) config('mail.username');
                $mail->Password = (string) config('mail.password');
                $mail->SMTPSecure = (string) config('mail.encryption', 'tls');
            } else {
                $mail->isMail();
            }

            $mail->CharSet = 'UTF-8';
            $mail->setFrom((string) config('mail.from_address'), Branding::name());
            $mail->addAddress($toEmail, $recipientName);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = EmailLayout::render($subject, $body, $layout, array_keys($attachments));
            $mail->AltBody = $body;
            $logo = EmailLayout::logoPath();

            if ($logo !== null) {
                $mail->addEmbeddedImage($logo, EmailLayout::logoId(), 'logo.png', 'base64', 'image/png');
            }

            foreach ($attachments as $filename => $content) {
                $mail->addStringAttachment($content, $filename, 'base64', str_ends_with($filename, '.zip') ? 'application/zip' : 'application/pdf');
            }

            return $mail->send();
        } catch (PHPMailerException $e) {
            // Adresse masquee : le journal technique ne garde pas de donnees personnelles.
            error_log('Mailer: envoi echoue vers ***' . strrchr($toEmail, '@') . ' - ' . str_replace($toEmail, '***', $e->getMessage()));

            return false;
        }
    }
}
