<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
$pdo = db();
// Only seed the original administrator on first upgrade, never from a mutable email or roll number.
if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'is_super_admin'")->fetch()) {
    $pdo->exec('ALTER TABLE users ADD COLUMN is_super_admin TINYINT(1) NOT NULL DEFAULT 0');
    $pdo->exec("UPDATE users SET is_super_admin=1 WHERE id=1 AND role='admin'");
}
