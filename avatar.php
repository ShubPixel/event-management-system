<?php
declare(strict_types=1);

// Serves profile photos from the database so they survive redeploys.
require_once __DIR__ . '/config.php';

$token = (string)($_GET['t'] ?? '');
if (!preg_match('/\A[a-f0-9]{32}\z/', $token)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Photo not found.');
}

$etag = '"' . $token . '"';
$cacheControl = 'private, max-age=3600';
$ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
$cached = $ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag;

try {
    $fields = $cached ? 'mime' : 'mime, content';
    $statement = db()->prepare("SELECT $fields FROM user_photos WHERE token = ? LIMIT 1");
    $statement->execute([$token]);
    $photo = $statement->fetch();
} catch (PDOException $exception) {
    $photo = false;
}

if (!$photo) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Photo not found.');
}

if ($cached) {
    http_response_code(304);
    header('ETag: ' . $etag);
    header('Cache-Control: ' . $cacheControl);
    exit;
}
$allowed = ['image/jpeg', 'image/png', 'image/webp'];
$mime = in_array($photo['mime'], $allowed, true) ? $photo['mime'] : 'application/octet-stream';
$content = is_resource($photo['content']) ? stream_get_contents($photo['content']) : (string)$photo['content'];

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($content));
header('Cache-Control: ' . $cacheControl);
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
echo $content;
