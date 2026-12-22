<?php

declare(strict_types=1);

return [
    'name' => $_ENV['APP_NAME'] ?? 'TripClaim MY',
    'env' => $_ENV['APP_ENV'] ?? 'local',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? 'false', FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost/TripClaim_MY/public'), '/'),
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Asia/Kuala_Lumpur',
    'storage_path' => realpath(__DIR__ . '/../storage') ?: (__DIR__ . '/../storage'),
    'mail_driver' => $_ENV['MAIL_DRIVER'] ?? 'log',
    'mail_from_address' => $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@tripclaim.my',
    'mail_from_name' => $_ENV['MAIL_FROM_NAME'] ?? 'TripClaim MY',
    'fx_driver' => $_ENV['FX_DRIVER'] ?? 'cached',
    'ocr_driver' => $_ENV['OCR_DRIVER'] ?? 'mock',
    'whatsapp_driver' => $_ENV['WHATSAPP_DRIVER'] ?? 'mock',
    'subscriptions' => [
        'starter' => [
            'name' => 'Starter',
            'price_myr' => '39.00',
            'max_employees' => 10,
            'features' => ['claims', 'trips', 'basic_approvals'],
        ],
        'business' => [
            'name' => 'Business',
            'price_myr' => '89.00',
            'max_employees' => 30,
            'features' => ['claims', 'trips', 'basic_approvals', 'cash_advances', 'multi_currency', 'mileage', 'budgets'],
        ],
        'professional' => [
            'name' => 'Professional',
            'price_myr' => '169.00',
            'max_employees' => 100,
            'features' => ['claims', 'trips', 'basic_approvals', 'cash_advances', 'multi_currency', 'mileage', 'budgets', 'ocr', 'advanced_approvals', 'project_expenses', 'advanced_reports'],
        ],
    ],
];
