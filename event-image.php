<?php
declare(strict_types=1);

// Serves event cover images straight from the database so they survive
// redeploys, restarts and free-plan spin-downs.
require_once __DIR__ . '/config.php';

$path = (string)($_GET['t'] ?? '');
if (!preg_match('#^uploads/events/([a-f0-9]{32})\.(?:jpg|png|webp)$#', $path, $match)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Image not found.');
}
$token = $match[1];

$etag = '"' . $token . '"';
$cacheControl = 'public, max-age=31536000, immutable';
$ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
if ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag)) {
    http_response_code(304);
    header('ETag: ' . $etag);
    header('Cache-Control: ' . $cacheControl);
    exit;
}

try {
    $statement = db()->prepare('SELECT mime, content FROM event_images WHERE id = ? LIMIT 1');
    $statement->execute([$token]);
    $image = $statement->fetch();
} catch (PDOException $exception) {
    $image = false;
}

if (!$image) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Image not found.');
}

$allowed = ['image/jpeg', 'image/png', 'image/webp'];
$mime = in_array($image['mime'], $allowed, true) ? $image['mime'] : 'application/octet-stream';
$content = is_resource($image['content']) ? stream_get_contents($image['content']) : (string)$image['content'];

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($content));
header('Cache-Control: ' . $cacheControl);
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
echo $content;
