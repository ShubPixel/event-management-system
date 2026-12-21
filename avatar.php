<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
header('Cache-Control: private, no-store');

$token = $_GET['t'] ?? '';
if (!logged_in() || !is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Photo not found.');
}

// Previously public links identify a photo; always check the current viewer.
$viewer = user();
$admin = $viewer['role'] === 'admin' && !account_field_errors($viewer);
session_write_close();

try {
    $sql = 'SELECT mime, content FROM user_photos WHERE token = ?';
    $statement = db()->prepare($admin ? $sql : $sql . ' AND user_id = ?');
    $statement->execute($admin ? [$token] : [$token, $viewer['id']]);
    $photo = $statement->fetch();
} catch (PDOException $exception) {
    $photo = false;
}

if (!$photo) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Photo not found.');
}

$allowed = ['image/jpeg', 'image/png', 'image/webp'];
$mime = in_array($photo['mime'], $allowed, true) ? $photo['mime'] : 'application/octet-stream';
$content = is_resource($photo['content']) ? stream_get_contents($photo['content']) : (string)$photo['content'];

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($content));
header('X-Content-Type-Options: nosniff');
echo $content;
