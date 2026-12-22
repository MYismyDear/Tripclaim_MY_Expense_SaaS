<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

/**
 * Development/local email adapter that writes redacted email notifications to storage/logs/mail.log.
 */
final class LogMailer implements MailerInterface
{
    private string $logFile;
    private string $fromAddress;

    public function __construct(string $storageRoot, string $fromAddress = 'noreply@tripclaim.my')
    {
        $logDir = rtrim($storageRoot, '/\\') . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $this->logFile = $logDir . DIRECTORY_SEPARATOR . 'mail.log';
        $this->fromAddress = $fromAddress;
    }

    public function send(string $toEmail, string $subject, string $textBody): bool
    {
        $entry = sprintf(
            "[%s UTC] FROM=%s TO=%s SUBJECT=%s\n%s\n%s\n",
            gmdate('Y-m-d H:i:s'),
            $this->fromAddress,
            $toEmail,
            str_replace(["\r", "\n"], ' ', $subject),
            $textBody,
            str_repeat('-', 60)
        );

        return @file_put_contents($this->logFile, $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}
