<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/catalog_import.php';
if ($argc < 3) { fwrite(STDERR, "Usage: php scripts/import_products.php FILE.csv STORE [--apply] [--images-only]\nDefault validates and previews without DB writes.\n"); exit(1); }
try {
    $rows = readCatalogCsv($argv[1], $argv[2]);
    if (!in_array('--apply', $argv, true)) { echo 'Validated ' . count($rows) . " rows. Use --apply to import.\n"; exit; }
    require __DIR__ . '/../includes/db.php';
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/003_product_media.sql'));
    $counts = importCatalogRows($pdo, $rows, in_array('--images-only', $argv, true));
    $pdo->commit();
    echo json_encode($counts, JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, $error->getMessage() . "\n"); exit(1);
}
