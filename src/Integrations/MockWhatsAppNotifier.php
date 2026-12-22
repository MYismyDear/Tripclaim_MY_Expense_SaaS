<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

/**
 * Mock WhatsApp Business API adapter logging templated notifications locally.
 */
final class MockWhatsAppNotifier implements WhatsAppNotifierInterface
{
    private string $logFile;

    public function __construct(string $storageRoot)
    {
        $logDir = rtrim($storageRoot, '/\\') . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $this->logFile = $logDir . DIRECTORY_SEPARATOR . 'whatsapp.log';
    }

    public function sendTemplate(string $phoneNumber, string $templateName, array $params): bool
    {
        $payload = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $line = sprintf(
            "[%s UTC] TO=%s TEMPLATE=%s PARAMS=%s\n",
            gmdate('Y-m-d H:i:s'),
            preg_replace('/[^0-9+]/', '', $phoneNumber),
            $templateName,
            $payload
        );

        return @file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX) !== false;
    }
}
