<?php

declare(strict_types=1);

namespace TripClaim\Core;

/**
 * Lightweight PSR-4 style autoloader for the TripClaim\ namespace.
 */
final class Autoloader
{
    public static function register(string $baseSrcDir): void
    {
        $prefix = 'TripClaim\\';
        $baseDir = rtrim($baseSrcDir, '/\\') . DIRECTORY_SEPARATOR;

        spl_autoload_register(static function (string $class) use ($prefix, $baseDir): void {
            if (!str_starts_with($class, $prefix)) {
                return;
            }

            $relativeClass = substr($class, strlen($prefix));
            $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
