<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

interface MailerInterface
{
    public function send(string $toEmail, string $subject, string $textBody): bool;
}
