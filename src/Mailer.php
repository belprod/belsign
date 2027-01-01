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

    /** Envoi par le serveur SMTP indique, sinon par la fonction mail() de PHP. */
    private static function transport(array $config): PHPMailer
    {
        $mail = new PHPMailer(true);
        // Un serveur d'email muet ne doit pas bloquer la personne qui signe
        // (5 minutes par defaut).
        $mail->Timeout = self::TIMEOUT;
        $mail->getSMTPInstance()->Timelimit = self::TIMEOUT;

        if ((string) $config['host'] === '') {
            $mail->isMail();

            return $mail;
        }

        $mail->isSMTP();
        $mail->Host = (string) $config['host'];
        $mail->Port = (int) $config['port'];
        $mail->SMTPAuth = (string) $config['username'] !== '';
        $mail->Username = (string) $config['username'];
        $mail->Password = (string) $config['password'];
        $mail->SMTPSecure = (string) $config['encryption'];

        return $mail;
    }

    /** Port et chiffrement qui ne vont pas ensemble : aucun email ne partirait. */
    public static function mismatch(int $port, string $encryption): ?string
    {
        return match (true) {
            $port === 465 && $encryption !== 'ssl' => t('Le port 465 s\'utilise avec le chiffrement SSL.'),
            $port === 587 && $encryption === 'ssl' => t('Le port 587 s\'utilise avec le chiffrement TLS.'),
            default => null,
        };
    }

    /**
     * Essai des parametres SMTP, sans envoyer d'email : connexion, identifiant
     * et mot de passe, puis adresses acceptees par le serveur.
     *
     * @param array{host:string,port:int,username:string,password:string,encryption:string} $config
     * @return string|null ce qui ne va pas, ou null si tout est bon
     */
    public static function test(array $config, string $from, string $to): ?string
    {
        if (($mismatch = self::mismatch($config['port'], $config['encryption'])) !== null) {
            return $mismatch;
        }

        $mail = self::transport($config);
        $smtp = $mail->getSMTPInstance();

        try {
            $mail->smtpConnect();
            $refused = static fn (): bool => (int) ($smtp->getError()['smtp_code'] ?? 0) >= 500;

            // Un refus provisoire (4xx) n'est pas une erreur de reglage.
            if (!$smtp->mail($from) && $refused()) {
                error_log('Test SMTP : expediteur refuse - ' . ($smtp->getError()['detail'] ?? ''));

                return t('Le serveur d\'email refuse l\'adresse d\'expédition {email}. Utilisez l\'adresse de la boîte email dont vous donnez l\'identifiant.', ['email' => $from]);
            }

            if ($smtp->getError()['error'] === '' && !$smtp->recipient($to) && $refused()) {
                error_log('Test SMTP : destinataire refuse - ' . ($smtp->getError()['detail'] ?? ''));

                return t('Le serveur d\'email refuse d\'envoyer à {email}. Vérifiez cette adresse, et indiquez l\'identifiant et le mot de passe de la boîte email.', ['email' => $to]);
            }

            return null;
        } catch (PHPMailerException $e) {
            error_log('Test SMTP : ' . $e->getMessage());

            return stripos($e->getMessage(), 'authenticate') !== false
                ? t('Le serveur d\'email refuse l\'identifiant ou le mot de passe. L\'identifiant est en général l\'adresse email complète.')
                : t('Connexion impossible au serveur d\'email {serveur}, port {port}. Vérifiez le serveur, le port et le chiffrement.', ['serveur' => $config['host'], 'port' => $config['port']]);
        } finally {
            $smtp->quit();
            $smtp->close();
        }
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

        $mail = self::transport((array) config('mail'));

        try {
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
