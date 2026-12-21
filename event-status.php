<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid event.']);
    exit;
}

$statement = db()->prepare("SELECT id, status, starts_at, ends_at FROM events WHERE id = ? AND (status IN ('published', 'completed') OR ? = 'admin')");
$statement->execute([$id, user()['role'] ?? 'guest']);
$event = $statement->fetch();
if (!$event) {
    http_response_code(404);
    echo json_encode(['error' => 'Event not found.']);
    exit;
}

$state = event_live_state($event);
$response = [
    'state' => $state,
    'label' => status_label($state),
    'feedback_open' => $state === 'completed',
    'feedback_url' => null,
];

if (logged_in() && user()['role'] === 'user' && $state === 'completed') {
    $registration = db()->prepare("SELECT id FROM event_registrations WHERE event_id = ? AND user_id = ? AND interest_status = 'registered'");
    $registration->execute([$id, user()['id']]);
    if ($registration->fetch()) {
        $feedback = db()->prepare('SELECT id FROM feedback WHERE event_id = ? AND user_id = ? LIMIT 1');
        $feedback->execute([$id, user()['id']]);
        if (!$feedback->fetch()) {
            $response['feedback_url'] = url('feedback.php?event_id=' . $id . '&completed=1');
        }
    }
}

echo json_encode($response, JSON_UNESCAPED_SLASHES);
