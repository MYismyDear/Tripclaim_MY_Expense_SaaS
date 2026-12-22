<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Core/Autoloader.php';

use TripClaim\Core\App;
use TripClaim\Core\Autoloader;
use TripClaim\Core\Database;
use TripClaim\Core\Env;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\SecurityHeaders;

Autoloader::register(__DIR__ . '/../src');
Env::load(__DIR__ . '/../.env');

$appConfig = require __DIR__ . '/../config/app.php';
$dbConfig = require __DIR__ . '/../config/database.php';
$securityConfig = require __DIR__ . '/../config/security.php';

$basePath = (string) (parse_url((string) ($appConfig['url'] ?? ''), PHP_URL_PATH) ?? '');
$request = Request::fromGlobals($basePath);

try {
    $pdo = Database::connect($dbConfig);
    $app = new App($pdo, $appConfig, $securityConfig);
    $response = $app->handle($request);
    $response->send();
} catch (Throwable $e) {
    $nonce = SecurityHeaders::generateNonce();
    $resp = $request->expectsJson()
        ? Response::json(['success' => false, 'error' => 'Service temporarily unavailable.'], 500)
        : Response::html('<h1>500 Service Unavailable</h1><p>Please try again later.</p>', 500);
    SecurityHeaders::apply($resp, $request, $nonce)->send();
}
