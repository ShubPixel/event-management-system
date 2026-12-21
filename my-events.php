<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login('user');

$filter = $_GET['status'] ?? '';
$params = [user()['id']];
$where = '';
if (in_array($filter, ['interested', 'registered', 'cancelled'], true)) {
    $where = ' AND r.interest_status = ?';
    $params[] = $filter;
}
$statement = db()->prepare("SELECT e.*, r.id AS registration_id, r.interest_status, r.attendee_name, r.updated_at AS activity_at, f.id AS feedback_id FROM event_registrations r JOIN events e ON e.id = r.event_id LEFT JOIN feedback f ON f.event_id = e.id AND f.user_id = r.user_id WHERE r.user_id = ? {$where} ORDER BY e.starts_at ASC");
$statement->execute($params);
$events = $statement->fetchAll();

$pageTitle = 'My events';
render_header($pageTitle ?? null);
?>
<section class="page-head container"><span class="eyebrow">Personal schedule</span><h1>My events</h1><p>Your registrations and saved events.</p></section>
<section class="container section-tight">
    <div class="filter-tabs"><a class="<?= $filter === '' ? 'active' : '' ?>" href="?">All</a><a class="<?= $filter === 'registered' ? 'active' : '' ?>" href="?status=registered">Registered</a><a class="<?= $filter === 'interested' ? 'active' : '' ?>" href="?status=interested">Interested</a><a class="<?= $filter === 'cancelled' ? 'active' : '' ?>" href="?status=cancelled">Cancelled</a></div>
    <div class="dashboard-list">
    <?php foreach ($events as $event): $liveState = event_live_state($event); ?>
        <div class="dashboard-event my-event-row">
            <span class="event-date"><?= date('d', strtotime($event['starts_at'])) ?><small><?= strtoupper(date('M', strtotime($event['starts_at']))) ?></small></span>
            <div><h3><a href="<?= e(url('event-detail.php?id=' . $event['id'])) ?>"><?= e($event['title']) ?></a></h3><p><?= e($event['venue']) ?> · <?= date('D, g:i A', strtotime($event['starts_at'])) ?><?php if ($event['interest_status'] === 'registered'): ?> · Attendee: <?= e($event['attendee_name'] ?: user()['name']) ?><?php endif; ?></p><div class="row-badges"><span class="<?= e(status_class($liveState)) ?> live-status" data-live-status data-start="<?= e(event_iso($event['starts_at'])) ?>" data-end="<?= e(event_iso($event['ends_at'])) ?>"><?= e(status_label($liveState)) ?></span><span class="<?= e(status_class($event['interest_status'])) ?>"><?= e(status_label($event['interest_status'])) ?></span></div></div>
            <div class="row-action">
                <?php if ($event['interest_status'] === 'registered'): ?><a class="button button-small button-ghost" href="<?= e(url('event-pass.php?id=' . $event['registration_id'])) ?>">View pass ↗</a><?php endif; ?>
                <?php if ($liveState === 'completed' && $event['interest_status'] === 'registered' && !$event['feedback_id']): ?><a class="button button-small" href="<?= e(url('feedback.php?event_id=' . $event['id'] . '&completed=1')) ?>">Give feedback</a>
                <?php elseif ($liveState === 'upcoming' && $event['interest_status'] === 'interested'): ?><a class="button button-small" href="<?= e(url('event-detail.php?id=' . $event['id'])) ?>">Register now</a>
                <?php elseif ($liveState === 'upcoming' && $event['interest_status'] === 'registered'): ?><form method="post" action="<?= e(url('event-action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>"><input type="hidden" name="action" value="cancel"><button class="text-button danger" type="submit">Cancel</button></form>
                <?php else: ?><a class="text-link" href="<?= e(url('event-detail.php?id=' . $event['id'])) ?>">View →</a><?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$events): ?><div class="empty-state"><h3>No events here yet</h3><p>Explore the programme and register for your first event.</p><a class="button button-small" href="<?= e(url('events.php')) ?>">Explore events</a></div><?php endif; ?>
    </div>
</section>
<?php render_footer(); ?>
