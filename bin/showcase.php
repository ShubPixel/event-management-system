<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
require __DIR__ . '/../includes/functions.php';
$pdo = db();
event_images_table();
try {
    $pdo->beginTransaction();
    $owner = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_super_admin=1 ORDER BY id LIMIT 1 FOR UPDATE")->fetchColumn();
    if (!$owner || $pdo->query('SELECT 1 FROM events LIMIT 1')->fetchColumn()) {
        $pdo->rollBack();
        exit("Showcase skipped: existing events or no owner.\n");
    }
    $insert = $pdo->prepare("INSERT INTO events
        (title, category, description, venue, starts_at, ends_at, capacity, image_path, status, created_by)
        VALUES (?,?,?,?,?,?,?,?,'published',?)");
    $rows = json_decode(file_get_contents(__DIR__.'/showcase/events.json'), true, 16, JSON_THROW_ON_ERROR);
    foreach ($rows as [$photo,$title,$category,$day,$start,$end,$venue,$capacity,$description]) {
        $path = store_event_image(['tmp_name'=>__DIR__."/showcase/$photo.jpg"]);
        $insert->execute([$title,$category,$description."\n\nShowcase listing: the schedule and venue are illustrative.",
            $venue,"$day $start:00","$day $end:00",$capacity,$path,$owner]);
    }
    $pdo->commit();
    echo "Showcase published.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Showcase import failed: '.$e->getCode());
}
