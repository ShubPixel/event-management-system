<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login('user');
if (!is_post()) redirect('events.php');
verify_csrf();
$eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
$action = post_text('action');
$attendeeName = trim(post_text('attendee_name'));
if (!$eventId || !in_array($action, ['register', 'interest', 'cancel'], true)) {
    flash('error', 'Invalid registration action.');
    redirect('events.php');
}
$pdo = db();
try {
    $pdo->beginTransaction();
    $query = $pdo->prepare('SELECT * FROM events WHERE id = ? FOR UPDATE');
    $query->execute([$eventId]);
    $event = $query->fetch();
    if (!$event) throw new RuntimeException('This event is no longer available.');
    $query = $pdo->prepare('SELECT * FROM event_registrations WHERE event_id = ? AND user_id = ? FOR UPDATE');
    $query->execute([$eventId, user()['id']]);
    $current = $query->fetch();
    $liveState = event_live_state($event);
    if ($action === 'cancel') {
        if (!$current) throw new RuntimeException('No registration was found.');
        if ($liveState !== 'upcoming' || $current['checked_in_at']) throw new RuntimeException('This registration can no longer be cancelled.');
        $pdo->prepare("UPDATE event_registrations SET interest_status='cancelled', pass_token=NULL, pass_code=NULL WHERE id=?")->execute([$current['id']]);
        $pdo->commit();
        flash('success', 'Registration cancelled. The old pass is no longer valid.');
        redirect('my-events.php');
    }
    if ($event['status'] !== 'published' || $liveState !== 'upcoming') throw new RuntimeException('Registration is closed for this event.');
    if ($action === 'interest') {
        if ($current && $current['interest_status'] === 'registered') throw new RuntimeException('You are already registered. Your pass is ready in My events.');
        $pdo->prepare("INSERT INTO event_registrations (event_id,user_id,interest_status) VALUES (?,?,'interested') ON DUPLICATE KEY UPDATE interest_status='interested'")->execute([$eventId, user()['id']]);
        $pdo->commit();
        flash('success', 'Event saved.');
    } else {
        if (mb_strlen($attendeeName) < 2 || mb_strlen($attendeeName) > 100) throw new RuntimeException('Use 2 to 100 characters for the attendee name.');
        if ($current && $current['checked_in_at']) throw new RuntimeException('Checked-in registrations cannot be changed.');
        $count = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id=? AND interest_status='registered'");
        $count->execute([$eventId]);
        if ((!$current || $current['interest_status'] !== 'registered') && (int)$count->fetchColumn() >= (int)$event['capacity']) throw new RuntimeException('This event is full.');
        $existing = $current && $current['interest_status'] === 'registered';
        $token = $existing && $current['pass_token'] ? $current['pass_token'] : bin2hex(random_bytes(32));
        $code = $existing && $current['pass_code'] ? $current['pass_code'] : strtoupper(bin2hex(random_bytes(6)));
        $pdo->prepare("INSERT INTO event_registrations (event_id,user_id,attendee_name,interest_status,pass_token,pass_code) VALUES (?,?,?,'registered',?,?) ON DUPLICATE KEY UPDATE attendee_name=VALUES(attendee_name), interest_status='registered',pass_token=VALUES(pass_token),pass_code=VALUES(pass_code)")->execute([$eventId, user()['id'], $attendeeName, $token, $code]);
        $query->execute([$eventId, user()['id']]);
        $registrationId = (int)$query->fetch()['id'];
        $pdo->commit();
        // Delivery failure never undoes a confirmed place.
        try { queue_registration_email($registrationId); } catch (Throwable $exception) { error_log('Registration email could not be queued.'); }
        flash('success', 'Registration confirmed. Your event pass is ready.');
        redirect('event-pass.php?id=' . $registrationId);
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('error', $exception instanceof RuntimeException && !($exception instanceof PDOException)
        ? $exception->getMessage() : 'Registration could not be updated. Check that upgrade.sql has been imported.');
}
redirect('event-detail.php?id=' . $eventId);
