<?php

declare(strict_types=1);

final class MailerTest extends DatabaseTestCase
{
    /** @var array<string, ?string> */
    private array $originalSettings = [];

    public function testSendTestTargetsSiteAdminEmailThroughMailpit(): void
    {
        $recipient = 'site-admin-' . bin2hex(random_bytes(6)) . '@example.test';
        $settings = [
            'site_admin_email' => $recipient,
            'smtp_host' => (string) getenv('MAILPIT_SMTP_HOST'),
            'smtp_port' => (string) getenv('MAILPIT_SMTP_PORT'),
            'smtp_encryption' => '',
            'smtp_user' => '',
            'smtp_password_enc' => '',
            'mail_from_address' => 'reader@example.test',
            'mail_from_name' => 'Magazine Reader Tests',
        ];

        foreach ($settings as $key => $value) {
            $this->rememberSetting($key);
            Settings::set($key, $value);
        }

        Mailer::sendTest();

        $apiUrl = rtrim((string) getenv('MAILPIT_API_URL'), '/');
        $context = stream_context_create(['http' => ['timeout' => 10]]);
        $json = file_get_contents($apiUrl . '/api/v1/messages', false, $context);
        self::assertNotFalse($json, 'Mailpit API did not return messages.');
        $payload = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $messages = $payload['messages'] ?? [];

        $recipientFound = false;
        foreach ($messages as $message) {
            foreach (($message['To'] ?? []) as $to) {
                if (strcasecmp((string) ($to['Address'] ?? ''), $recipient) === 0
                    && ($message['Subject'] ?? '') === 'SMTP test message') {
                    $recipientFound = true;
                }
            }
        }

        self::assertTrue($recipientFound, 'Mailpit did not receive the test message at site_admin_email.');
    }

    protected function tearDown(): void
    {
        foreach ($this->originalSettings as $key => $value) {
            if ($value === null) {
                $this->pdo->prepare('DELETE FROM settings WHERE `key` = ?')->execute([$key]);
            } else {
                Settings::set($key, $value);
            }
        }

        parent::tearDown();
    }

    private function rememberSetting(string $key): void
    {
        if (array_key_exists($key, $this->originalSettings)) {
            return;
        }

        $this->originalSettings[$key] = Settings::get($key);
    }
}
