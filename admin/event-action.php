<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
if (!is_post()) redirect('admin/events.php');
verify_csrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
if (!$id) {
    flash('error', 'Invalid event.');
    redirect('admin/events.php');
}

if ($action === 'status') {
    $status = $_POST['status'] ?? '';
    if (!in_array($status, ['draft', 'published', 'completed'], true)) {
        flash('error', 'Choose a valid workflow status.');
        redirect('admin/event-view.php?id=' . $id);
    }
    $statement = db()->prepare('UPDATE events SET status = ? WHERE id = ?');
    $statement->execute([$status, $id]);
    if ($status === 'completed') {
        flash('success', 'Event marked as completed. Feedback is now automatically open to all registered attendees.');
    } else {
        flash('success', 'Event workflow updated to ' . status_label($status) . '.');
    }
    redirect('admin/event-view.php?id=' . $id);
}

if ($action === 'delete') {
    $imagePath = null;
    try {
        $imageStatement = db()->prepare('SELECT image_path FROM events WHERE id = ?');
        $imageStatement->execute([$id]);
        $imagePath = $imageStatement->fetchColumn() ?: null;
    } catch (PDOException $exception) {
        // Keeps event deletion compatible with older databases until upgrade.sql is imported.
    }
    $statement = db()->prepare('DELETE FROM events WHERE id = ?');
    $statement->execute([$id]);
    if ($statement->rowCount()) {
        delete_event_image($imagePath);
        flash('success', 'Event and its uploaded image were deleted successfully.');
    } else {
        flash('error', 'Event not found.');
    }
    redirect('admin/events.php');
}

flash('error', 'Invalid action.');
redirect('admin/events.php');
