<?php
require_once __DIR__ . '/includes/bootstrap.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$statement = db()->prepare("SELECT e.*, u.name AS creator_name, u.photo_path AS creator_photo, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id AND r.interest_status = 'registered') AS registered_count FROM events e JOIN users u ON u.id = e.created_by WHERE e.id = ? AND (e.status IN ('published','completed') OR ? = 'admin')");
$statement->execute([$id ?: 0, user()['role'] ?? 'guest']);
$event = $statement->fetch();
if (!$event) {
    http_response_code(404);
    $pageTitle = 'Event not found';
    render_header($pageTitle ?? null);
    echo '<section class="empty-state page-empty"><h1>Event not found</h1><p>This event is unavailable or may have been removed.</p><a class="button" href="' . e(url('events.php')) . '">Browse events</a></section>';
    render_footer();
    exit;
}

$liveState = event_live_state($event);
$imageUrl = event_image_url($event['image_path'] ?? null);
$registration = null;
$hasFeedback = false;
if (logged_in() && user()['role'] === 'user') {
    $registrationStatement = db()->prepare('SELECT id, interest_status, attendee_name FROM event_registrations WHERE event_id = ? AND user_id = ?');
    $registrationStatement->execute([$event['id'], user()['id']]);
    $registration = $registrationStatement->fetch() ?: null;
    if ($registration && $registration['interest_status'] === 'registered') {
        $feedbackStatement = db()->prepare('SELECT id FROM feedback WHERE event_id = ? AND user_id = ? LIMIT 1');
        $feedbackStatement->execute([$event['id'], user()['id']]);
        $hasFeedback = (bool)$feedbackStatement->fetchColumn();
    }
}

$pageTitle = $event['title'];
render_header($pageTitle ?? null);
?>
<section class="detail-hero container" data-event-status-url="<?= e(url('event-status.php?id=' . $event['id'])) ?>">
    <div class="detail-copy">
        <a class="back-link" href="<?= e(url('events.php')) ?>">← Explore events</a>
        <span class="<?= e(status_class($liveState)) ?> live-status" data-live-status data-start="<?= e(event_iso($event['starts_at'])) ?>" data-end="<?= e(event_iso($event['ends_at'])) ?>"><?= e(status_label($liveState)) ?></span>
        <h1><?= e($event['title']) ?></h1>
        <?php if ($imageUrl): ?><figure class="detail-cover"><img src="<?= e($imageUrl) ?>" alt="<?= e($event['title']) ?> event cover"></figure><?php endif; ?>
        <p><?= e($event['description']) ?></p>
        <div class="live-timeline" aria-label="Event live status timeline">
            <span class="<?= $liveState === 'upcoming' ? 'active' : '' ?>"><i></i>Upcoming</span>
            <span class="<?= $liveState === 'ongoing' ? 'active' : '' ?>"><i></i>Ongoing</span>
            <span class="<?= $liveState === 'completed' ? 'active' : '' ?>"><i></i>Completed</span>
        </div>
    </div>
    <aside class="booking-card" <?= $registration && $registration['interest_status'] === 'registered' && !$hasFeedback ? 'data-feedback-redirect="' . e(url('feedback.php?event_id=' . $event['id'] . '&completed=1')) . '"' : '' ?>>
        <div class="booking-top"><div class="detail-date"><strong><?= date('d', strtotime($event['starts_at'])) ?></strong><span><?= strtoupper(date('M Y', strtotime($event['starts_at']))) ?></span></div><span class="live-countdown" data-live-countdown data-start="<?= e(event_iso($event['starts_at'])) ?>" data-end="<?= e(event_iso($event['ends_at'])) ?>"></span></div>
        <dl>
            <div><dt>Date & time</dt><dd><?= date('l, j F Y', strtotime($event['starts_at'])) ?><br><?= date('g:i A', strtotime($event['starts_at'])) ?> – <?= date('g:i A', strtotime($event['ends_at'])) ?></dd></div>
            <div><dt>Venue</dt><dd><?= e($event['venue']) ?></dd></div>
            <div><dt>Availability</dt><dd><?= (int)$event['registered_count'] ?> of <?= (int)$event['capacity'] ?> places reserved</dd></div>
        </dl>

        <?php if ($registration && $registration['interest_status'] === 'registered'): ?><a class="button button-full pass-button" href="<?= e(url('event-pass.php?id=' . $registration['id'])) ?>">View / Print QR pass ↗</a><?php endif; ?>
        <?php if ($liveState === 'upcoming' && $event['status'] === 'published' && logged_in() && user()['role'] === 'user'): ?>
            <?php if ($registration && $registration['interest_status'] === 'registered'): ?>
                <div class="registration-confirmed"><span>✓</span><div><strong>Registration confirmed</strong><small>Attendee: <?= e($registration['attendee_name'] ?: user()['name']) ?></small></div></div>
                <form method="post" action="<?= e(url('event-action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>"><input type="hidden" name="action" value="register"><label>Change attendee name<input type="text" name="attendee_name" value="<?= e($registration['attendee_name'] ?: user()['name']) ?>" minlength="2" maxlength="100" required></label><button class="button button-full" type="submit">Update registration</button></form>
                <form class="cancel-form" method="post" action="<?= e(url('event-action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>"><input type="hidden" name="action" value="cancel"><button type="submit">Cancel registration</button></form>
            <?php else: ?>
                <form class="registration-form" method="post" action="<?= e(url('event-action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>"><input type="hidden" name="action" value="register"><label>Attendee name<input type="text" name="attendee_name" value="<?= e(user()['name']) ?>" minlength="2" maxlength="100" placeholder="Type the attendee name" required><small>This name will appear on the registration.</small></label><button class="button button-full" type="submit">Register my place →</button></form>
                <form class="interest-form" method="post" action="<?= e(url('event-action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>"><input type="hidden" name="action" value="interest"><button type="submit"><?= $registration && $registration['interest_status'] === 'interested' ? '✓ Saved for later' : 'Save for later' ?></button></form>
            <?php endif; ?>
        <?php elseif (!logged_in() && $liveState === 'upcoming'): ?>
            <a class="button button-full" href="<?= e(url('login.php?next=' . rawurlencode('event-detail.php?id=' . $event['id']))) ?>">Sign in to register →</a>
            <p class="booking-note">Create an account, type the attendee name and confirm the place.</p>
        <?php elseif ($liveState === 'ongoing'): ?>
            <div class="live-notice"><i></i><div><strong>The event is happening now</strong><small><?= $registration && $registration['interest_status'] === 'registered' ? 'You are registered for this event.' : 'New registration is now closed.' ?></small></div></div>
        <?php elseif ($liveState === 'completed'): ?>
            <?php if ($registration && $registration['interest_status'] === 'registered' && !$hasFeedback): ?>
                <div class="feedback-invite"><span>★</span><h3>How was the event?</h3><p>Your experience helps make the next one better.</p><a class="button button-full" href="<?= e(url('feedback.php?event_id=' . $event['id'] . '&completed=1')) ?>">Give feedback →</a></div>
            <?php elseif ($hasFeedback): ?>
                <div class="registration-confirmed"><span>✓</span><div><strong>Feedback received</strong><small>Thank you for sharing your experience.</small></div></div>
            <?php else: ?>
                <div class="notice">This event has been completed.</div>
            <?php endif; ?>
        <?php endif; ?>
    </aside>
</section>
<section class="container detail-strip"><div class="host-block"><?= avatar_html(['name' => $event['creator_name'], 'photo_path' => $event['creator_photo']], 'avatar avatar-small') ?><div><span>Hosted by</span><strong><?= e($event['creator_name']) ?></strong></div></div><div><span>Capacity</span><strong><?= (int)$event['capacity'] ?> guests</strong></div><div><span>Event ID</span><strong>#EV<?= str_pad((string)$event['id'], 4, '0', STR_PAD_LEFT) ?></strong></div></section>
<?php render_footer(); ?>
