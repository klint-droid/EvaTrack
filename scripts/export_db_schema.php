<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$connectionName = $argv[2] ?? 'mysql_v2';
$outputPath = $argv[1] ?? (__DIR__ . '/../docs/current_db_schema.sql');

try {
    $conn = DB::connection($connectionName);
    $dbName = $conn->getDatabaseName();
    echo "Connected to database: {$dbName} (connection: {$connectionName})\n";

    $rows = $conn->select('SHOW FULL TABLES');

    $entries = [];
    foreach ($rows as $row) {
        $values = array_values((array) $row);
        $name = (string) ($values[0] ?? '');
        $type = (string) ($values[1] ?? 'BASE TABLE');
        if ($name !== '') {
            $entries[] = ['name' => $name, 'type' => $type];
        }
    }

    usort($entries, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

    $lines = [];
    $lines[] = "-- Database: {$dbName}";
    $lines[] = '-- Generated at: ' . date('Y-m-d H:i:s');
    $lines[] = '';

    $tableCount = 0;
    $viewCount = 0;

    foreach ($entries as $entry) {
        $name = $entry['name'];
        $type = $entry['type'];
        $escapedName = str_replace('`', '``', $name);

        if (strtoupper($type) === 'VIEW') {
            $result = $conn->select("SHOW CREATE VIEW `{$escapedName}`");
            $rowArray = (array) ($result[0] ?? []);
            $ddl = $rowArray['Create View'] ?? array_values($rowArray)[1] ?? '';
            $viewCount++;
        } else {
            $result = $conn->select("SHOW CREATE TABLE `{$escapedName}`");
            $rowArray = (array) ($result[0] ?? []);
            $ddl = $rowArray['Create Table'] ?? array_values($rowArray)[1] ?? '';
            $tableCount++;
        }

        $ddl = rtrim((string) $ddl, "; \r\n");

        $lines[] = '-- ==========================================';
        $lines[] = "-- Table/View: {$name} ({$type})";
        $lines[] = '-- ==========================================';
        $lines[] = "{$ddl};";
        $lines[] = '';
    }

    $outputDir = dirname($outputPath);
    if (!is_dir($outputDir)) {
        mkdir($outputDir, 0777, true);
    }

    $content = implode("\n", $lines);
    if (file_put_contents($outputPath, $content) === false) {
        throw new RuntimeException("Failed to write schema to {$outputPath}");
    }

    echo "Exported {$tableCount} tables and {$viewCount} views to: " . realpath($outputPath) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Error exporting schema: ' . $e->getMessage() . "\n");
    exit(1);
}
