<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
$pdo = db();
$pdo->exec(file_get_contents(__DIR__ . '/../deploy/homepage.sql'));
if (!$pdo->query("SHOW COLUMNS FROM homepage_highlights LIKE 'display_mode'")->fetch()) {
    $pdo->exec('ALTER TABLE homepage_highlights ADD COLUMN display_mode VARCHAR(12) NULL');
}
