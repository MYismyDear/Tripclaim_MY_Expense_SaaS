<?php

declare(strict_types=1);

/**
 * CLI Migration & Seed Runner for TripClaim MY.
 *
 * Usage:
 *   php database/migrate.php init [--dry-run]   (Idempotent: runs up if tables missing, then seed)
 *   php database/migrate.php up [--dry-run]
 *   php database/migrate.php seed [--dry-run]
 *   php database/migrate.php down [--dry-run]
 */

require_once __DIR__ . '/../src/Core/Autoloader.php';

use TripClaim\Core\Autoloader;
use TripClaim\Core\Database;
use TripClaim\Core\Env;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from CLI.\n");
    exit(1);
}

Autoloader::register(__DIR__ . '/../src');
Env::load(__DIR__ . '/../.env');

$action = $argv[1] ?? '';
$dryRun = in_array('--dry-run', array_slice($argv, 2), true);

$files = [
    'up' => __DIR__ . '/migrations/001_initial_schema.sql',
    'down' => __DIR__ . '/migrations/001_initial_schema_rollback.sql',
    'seed' => __DIR__ . '/seeds/001_seed_reference_data.sql',
];

/**
 * @return array<int, string>
 */
$parseSqlFile = static function (string $sqlFile): array {
    if (!is_file($sqlFile)) {
        throw new RuntimeException("SQL file not found: {$sqlFile}");
    }
    $sql = file_get_contents($sqlFile);
    if ($sql === false) {
        throw new RuntimeException("Failed to read SQL file: {$sqlFile}");
    }

    $lines = preg_split('/\R/', $sql) ?: [];
    $cleanLines = [];
    foreach ($lines as $line) {
        if (str_starts_with(ltrim($line), '--')) {
            continue;
        }
        $cleanLines[] = $line;
    }

    $normalized = str_replace("\r\n", "\n", implode("\n", $cleanLines));
    $rawStatements = preg_split('/;\s*(?:\n|$)/', $normalized) ?: [];

    return array_values(array_filter(
        array_map(static fn(string $stmt): string => trim($stmt, " \t\n\r;"), $rawStatements),
        static fn(string $stmt): bool => $stmt !== ''
    ));
};

if ($action === 'init') {
    if ($dryRun) {
        $upCount = count($parseSqlFile($files['up']));
        $seedCount = count($parseSqlFile($files['seed']));
        fwrite(STDOUT, "[DRY-RUN] init would run up ({$upCount} statements) if uninitialized, then seed ({$seedCount} statements).\n");
        exit(0);
    }

    try {
        $config = require __DIR__ . '/../config/database.php';
        $pdo = Database::connect($config);

        $existsStmt = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'roles'"
        );
        $hasSchema = ((int) $existsStmt->fetchColumn()) > 0;

        if (!$hasSchema) {
            $upStmts = $parseSqlFile($files['up']);
            foreach ($upStmts as $statement) {
                $pdo->exec($statement);
            }
            fwrite(STDOUT, "Initialized schema (" . count($upStmts) . " statements).\n");
        } else {
            fwrite(STDOUT, "Schema already initialized; skipping up migration.\n");
        }

        $seedStmts = $parseSqlFile($files['seed']);
        foreach ($seedStmts as $statement) {
            $pdo->exec($statement);
        }
        fwrite(STDOUT, "Seed verified (" . count($seedStmts) . " statements).\n");
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, "Migration 'init' failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

if (!isset($files[$action])) {
    fwrite(STDERR, "Usage: php database/migrate.php [init|up|seed|down] [--dry-run]\n");
    exit(1);
}

try {
    $statements = $parseSqlFile($files[$action]);
    if ($dryRun) {
        fwrite(STDOUT, "[DRY-RUN] Parsed '{$action}' (" . count($statements) . " statements) from " . basename($files[$action]) . ".\n");
        exit(0);
    }

    $config = require __DIR__ . '/../config/database.php';
    $pdo = Database::connect($config);

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }

    fwrite(STDOUT, "Successfully executed '{$action}' (" . count($statements) . " statements).\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "Migration '{$action}' failed: " . $e->getMessage() . "\n");
    exit(1);
}
