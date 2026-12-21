<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login('user');

// Open the feedback page once when a registered event has just become complete.
$reviewStatement = db()->prepare("SELECT e.id, e.title, e.status, e.starts_at, e.ends_at FROM event_registrations r JOIN events e ON e.id = r.event_id LEFT JOIN feedback f ON f.event_id = e.id AND f.user_id = r.user_id WHERE r.user_id = ? AND r.interest_status = 'registered' AND f.id IS NULL ORDER BY e.ends_at DESC");
$reviewStatement->execute([user()['id']]);
foreach ($reviewStatement->fetchAll() as $reviewEvent) {
    if (event_live_state($reviewEvent) === 'completed' && empty($_SESSION['feedback_prompted'][$reviewEvent['id']])) {
        $_SESSION['feedback_prompted'][$reviewEvent['id']] = true;
        flash('success', $reviewEvent['title'] . ' is complete. Tell us how it went.');
        redirect('feedback.php?event_id=' . $reviewEvent['id'] . '&completed=1');
    }
}

$countsStmt = db()->prepare("SELECT SUM(interest_status='registered') registered, SUM(interest_status='interested') interested, COUNT(CASE WHEN interest_status='registered' AND checked_in_at IS NOT NULL THEN 1 END) attended FROM event_registrations WHERE user_id=?");
$countsStmt->execute([user()['id']]); $counts=$countsStmt->fetch();
$query=db()->prepare("SELECT e.*,r.id AS registration_id,r.interest_status FROM event_registrations r JOIN events e ON e.id=r.event_id WHERE r.user_id=? AND r.interest_status='registered' AND e.status='published' AND e.ends_at>? ORDER BY e.starts_at LIMIT 3");
$query->execute([user()['id'],date('Y-m-d H:i:s')]); $upcoming=$query->fetchAll();
$recommended=recommended_events((int)user()['id']);
$pageTitle='Dashboard'; render_header($pageTitle ?? null);
?>
<section class="dashboard-head container"><div><span class="eyebrow">YOUR EVENT SPACE</span><h1>Hello, <?= e(explode(' ',user()['name'])[0]) ?><span class="greeting-dot">.</span></h1><p class="dashboard-uid">UID: <?= e(account_uid((int)user()['id'])) ?></p></div><a class="button" href="<?= e(url('events.php')) ?>">Explore events ↗</a></section>
<section class="stats-grid container"><article><span>My passes <i>▤</i></span><strong><?= (int)$counts['registered'] ?></strong></article><article><span>Saved events <i>♡</i></span><strong><?= (int)$counts['interested'] ?></strong></article><article><span>Attended <i>✓</i></span><strong><?= (int)$counts['attended'] ?></strong></article></section>
<section class="section container"><div class="section-heading"><h2>Next on your calendar</h2><a class="text-link" href="<?= e(url('my-events.php')) ?>">View all →</a></div><div class="dashboard-list">
<?php foreach($upcoming as $event): ?><div class="dashboard-event"><span class="event-date"><?= date('d',strtotime($event['starts_at'])) ?><small><?= date('M',strtotime($event['starts_at'])) ?></small></span><div><h3><a href="<?= e(url('event-detail.php?id='.$event['id'])) ?>"><?= e($event['title']) ?></a></h3><p><?= date('D, g:i A',strtotime($event['starts_at'])) ?> · <?= e($event['venue']) ?></p></div><a class="button button-small button-ghost" href="<?= e(url('event-pass.php?id='.$event['registration_id'])) ?>">View pass ↗</a></div><?php endforeach; ?>
<?php if(!$upcoming): ?><div class="empty-state"><h3>Your next event is waiting</h3><p>Register for an event to get your QR pass.</p></div><?php endif; ?>
</div></section>
<section class="section container"><div class="section-heading"><div><h2>Picked for you</h2><p>Based on your interests and upcoming events.</p></div><a class="text-link" href="<?= e(url('interests.php')) ?>">Edit interests →</a></div><div class="event-grid"><?php foreach($recommended as $event) render_event_card($event); ?><?php if(!$recommended): ?><div class="empty-state"><h3>You're all caught up</h3><p>New events will appear here when available.</p></div><?php endif; ?></div></section>
<?php render_footer(); ?>
