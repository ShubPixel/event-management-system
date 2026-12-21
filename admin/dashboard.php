<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');

$stats = db()->query("SELECT
    (SELECT COUNT(*) FROM events) AS events,
    (SELECT COUNT(*) FROM users) AS users,
    COUNT(*) AS registrations, COUNT(checked_in_at) AS attended
    FROM event_registrations WHERE interest_status='registered'")->fetch();
$events = db()->query("SELECT e.id, e.title, e.starts_at, e.ends_at, e.status,
    (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.interest_status='registered') registered_count
    FROM events e ORDER BY e.created_at DESC LIMIT 5")->fetchAll();
$attended = $stats['attended'];
$pageTitle='Overview'; render_header($pageTitle ?? null);
?>
<section class="dashboard-head container"><div class="dashboard-identity"><?= avatar_html(user(), 'avatar') ?><div><span class="eyebrow">ADMIN OVERVIEW</span><h1><?= e(user()['name']) ?></h1><p class="dashboard-uid">UID: <?= e(account_uid((int)user()['id'])) ?></p></div></div><a class="button" href="<?= e(url('admin/event-form.php')) ?>">+ Create event</a></section>
<section class="stats-grid stats-grid-four container">
    <article><span>Events <i>▦</i></span><strong><?= $stats['events'] ?></strong></article>
    <article><span><a href="<?= e(url('admin/users.php')) ?>">Total users ↗</a></span><strong><?= $stats['users'] ?></strong></article>
    <article><span><a href="<?= e(url('admin/registrations.php')) ?>">Event registrations ↗</a></span><strong><?= $stats['registrations'] ?></strong></article>
    <article><span>Checked in <i>✓</i></span><strong><?= $attended ?></strong></article>
</section>
<section class="section container"><div class="quick-actions"><a href="<?= e(url('admin/check-in.php')) ?>"><span class="quick-icon">⌁</span><span><strong>Event check-in</strong><small>Scan a pass at the entrance</small></span><b>↗</b></a><a href="<?= e(url('admin/reports.php')) ?>"><span class="quick-icon">▥</span><span><strong>Event reports</strong><small>Attendance and feedback</small></span><b>↗</b></a></div></section>
<section class="section container"><div class="section-heading"><h2>Recent events</h2><a class="text-link" href="<?= e(url('admin/events.php')) ?>">Manage events →</a></div><div class="table-wrap"><table><thead><tr><th>Event</th><th>Date</th><th>Registered</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach($events as $event): $liveState=event_live_state($event); ?><tr><td><strong><?= e($event['title']) ?></strong><small>EV<?= str_pad((string)$event['id'],4,'0',STR_PAD_LEFT) ?></small></td><td><?= date('d M Y',strtotime($event['starts_at'])) ?></td><td><?= (int)$event['registered_count'] ?></td><td><span class="<?= e(status_class($liveState)) ?>" data-live-status data-start="<?= e(event_iso($event['starts_at'])) ?>" data-end="<?= e(event_iso($event['ends_at'])) ?>"><?= e(status_label($liveState)) ?></span></td><td><a class="table-action" href="<?= e(url('admin/event-view.php?id='.$event['id'])) ?>">Manage ↗</a></td></tr><?php endforeach; ?><?php if(!$events): ?><tr><td colspan="5" class="table-empty">Create your first event to get started.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php render_footer(); ?>
