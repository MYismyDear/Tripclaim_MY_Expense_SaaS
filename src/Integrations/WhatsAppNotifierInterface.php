<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

interface WhatsAppNotifierInterface
{
    public function sendTemplate(string $phoneNumber, string $templateName, array $params): bool;
}
