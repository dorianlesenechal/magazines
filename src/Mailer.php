<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use RuntimeException;

/**
 * Sends e-mail through the SMTP server configured in the settings table.
 *
 * The SMTP password is stored encrypted (AES-256-GCM) and is only decrypted
 * in memory while building the transport. It is never logged or echoed.
 */
final class Mailer
{
    private const TIMEOUT_SECONDS = 10;

    /**
     * Sends an HTML e-mail with a plain-text alternative.
     *
     * @throws RuntimeException With the SMTP error text when delivery fails.
     */
    public function send(string $to, string $subject, string $htmlBody, string $textBody): void
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Invalid recipient address.');
        }

        $mail = $this->createTransport();

        try {
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody;
            $mail->send();
        } catch (MailException $e) {
            throw new RuntimeException('Mail delivery failed: ' . $mail->ErrorInfo, 0, $e);
        }
    }

    /**
     * Sends a test message to the site administrator address.
     *
     * @throws RuntimeException With the SMTP error text when delivery fails.
     */
    public static function sendTest(?string $recipient = null): void
    {
        $adminEmail = $recipient ?? Settings::get('site_admin_email');

        if ($adminEmail === null || $adminEmail === '') {
            throw new RuntimeException('site_admin_email is not configured.');
        }

        (new self())->send(
            $adminEmail,
            'SMTP test message',
            '<p>This is a test message from your PDF reader. SMTP settings are working.</p>',
            'This is a test message from your PDF reader. SMTP settings are working.'
        );
    }

    /**
     * Builds a configured PHPMailer instance from the settings table.
     *
     * @throws RuntimeException When required settings are missing or the password cannot be decrypted.
     */
    private function createTransport(): PHPMailer
    {
        $host = trim((string) Settings::get('smtp_host'));
        if ($host === '') {
            throw new RuntimeException('SMTP host is not configured.');
        }

        $port = (int) (Settings::get('smtp_port') ?? '587');
        $encryption = strtolower(trim((string) Settings::get('smtp_encryption')));
        $user = (string) Settings::get('smtp_user');
        $fromAddress = trim((string) Settings::get('mail_from_address'));
        $fromName = (string) Settings::get('mail_from_name');

        if ($fromAddress === '' || filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('mail_from_address is not a valid e-mail address.');
        }

        $password = $this->decryptPassword((string) Settings::get('smtp_password_enc'));

        $mail = new PHPMailer(true);
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->isSMTP();
        $mail->SMTPDebug = SMTP::DEBUG_OFF;
        $mail->Debugoutput = static function (): void {
            // Intentionally empty: SMTP debug output is disabled.
        };
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->Timeout = self::TIMEOUT_SECONDS;
        $mail->SMTPAuth = $user !== '';
        $mail->Username = $user;
        $mail->Password = $password;

        $mail->SMTPSecure = match ($encryption) {
            'tls' => PHPMailer::ENCRYPTION_STARTTLS,
            'ssl' => PHPMailer::ENCRYPTION_SMTPS,
            default => '',
        };

        $mail->setFrom($fromAddress, $fromName);

        return $mail;
    }

    /**
     * Decrypts the stored SMTP password. Returns an empty string when none is stored.
     *
     * @throws RuntimeException When the stored value cannot be decrypted.
     */
    private function decryptPassword(string $encrypted): string
    {
        if ($encrypted === '') {
            return '';
        }

        try {
            return Crypto::decrypt($encrypted);
        } catch (\Throwable) {
            // Do not include the ciphertext or any secret in the message.
            throw new RuntimeException('SMTP password could not be decrypted. Check APP_KEY.');
        }
    }
}
