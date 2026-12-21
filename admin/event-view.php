<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$statement = db()->prepare("SELECT e.*, u.name creator_name, u.photo_path creator_photo, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id AND r.interest_status = 'registered') registered_count FROM events e JOIN users u ON u.id = e.created_by WHERE e.id = ?");
$statement->execute([$id ?: 0]);
$event = $statement->fetch();
if (!$event) {
    flash('error', 'Event not found.');
    redirect('admin/events.php');
}

$attendeeStatement = db()->prepare("SELECT u.name AS account_name, u.photo_path, COALESCE(r.attendee_name, u.name) AS attendee_name, u.email, u.id AS account_id, u.college, r.id AS registration_id, r.checked_in_at, r.interest_status, r.updated_at FROM event_registrations r JOIN users u ON u.id = r.user_id WHERE r.event_id = ? ORDER BY r.updated_at DESC");
$attendeeStatement->execute([$id]);
$attendees = $attendeeStatement->fetchAll();
$liveState = event_live_state($event);
$imageUrl = event_image_url($event['image_path'] ?? null);
$pageTitle = 'Event details';
render_header($pageTitle ?? null);
?>
<section class="dashboard-head container"><div><a class="back-link" href="<?= e(url('admin/events.php')) ?>">← Event management</a><span class="<?= e(status_class($liveState)) ?> live-status" data-live-status data-start="<?= e(event_iso($event['starts_at'])) ?>" data-end="<?= e(event_iso($event['ends_at'])) ?>"><?= e(status_label($liveState)) ?></span><h1><?= e($event['title']) ?></h1><p><?= e($event['venue']) ?> · <?= date('d M Y, g:i A', strtotime($event['starts_at'])) ?></p></div><div class="actions"><a class="button button-ghost" href="<?= e(url('admin/check-in.php?event_id='.$event['id'])) ?>">Check-in</a><a class="button" href="<?= e(url('admin/event-form.php?id='.$event['id'])) ?>">Edit event</a></div></section>
<section class="container admin-detail-grid section-tight">
    <article class="detail-panel"><?php if ($imageUrl): ?><figure class="admin-event-cover"><img src="<?= e($imageUrl) ?>" alt="<?= e($event['title']) ?> cover image"></figure><?php endif; ?><h2>Event details</h2><p><?= nl2br(e($event['description'])) ?></p><dl><div><dt>Starts</dt><dd><?= date('l, d F Y · g:i A', strtotime($event['starts_at'])) ?></dd></div><div><dt>Ends</dt><dd><?= date('l, d F Y · g:i A', strtotime($event['ends_at'])) ?></dd></div><div><dt>Created by</dt><dd class="host-block"><?= avatar_html(['name' => $event['creator_name'], 'photo_path' => $event['creator_photo']], 'avatar avatar-small') ?><span><?= e($event['creator_name']) ?></span></dd></div><div><dt>Registration</dt><dd><?= (int)$event['registered_count'] ?> of <?= (int)$event['capacity'] ?> places</dd></div></dl></article>
    <aside class="workflow-panel"><span class="eyebrow">Admin workflow</span><h2>Publication state</h2><p>Marking this event Completed instantly opens feedback for every registered attendee.</p><div class="workflow"><span class="<?= $event['status'] === 'draft' ? 'active' : '' ?>">1 <b>Pending</b></span><i></i><span class="<?= $event['status'] === 'published' ? 'active' : '' ?>">2 <b>Approved</b></span><i></i><span class="<?= $event['status'] === 'completed' ? 'active' : '' ?>">3 <b>Completed</b></span></div><form method="post" action="<?= e(url('admin/event-action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$event['id'] ?>"><label>Change workflow<select name="status"><option value="draft" <?= $event['status'] === 'draft' ? 'selected' : '' ?>>Pending</option><option value="published" <?= $event['status'] === 'published' ? 'selected' : '' ?>>Approved</option><option value="completed" <?= $event['status'] === 'completed' ? 'selected' : '' ?>>Completed — open feedback</option></select></label><button class="button button-full" type="submit">Update workflow</button></form></aside>
</section>
<section class="section container"><div class="section-heading"><div><span class="eyebrow">People</span><h2>Attendee activity</h2></div><span><?= count($attendees) ?> response<?= count($attendees) === 1 ? '' : 's' ?></span></div><div class="table-wrap"><table><thead><tr><th>Attendee name</th><th>Account / UID</th><th>College</th><th>Registration</th><th>Entry / Pass</th></tr></thead><tbody>
<?php foreach ($attendees as $person): ?><tr><td><div class="user-cell"><?= avatar_html(['name' => $person['attendee_name'], 'photo_path' => $person['photo_path']], 'user-thumb') ?><div><strong><?= e($person['attendee_name']) ?></strong><small>UID: <?= e(account_uid((int)$person['account_id'])) ?></small></div></div></td><td><?= e($person['account_name']) ?><small><?= e($person['email']) ?></small></td><td><?= e($person['college'] ?: 'Not added yet') ?></td><td><span class="<?= e(status_class($person['interest_status'])) ?>"><?= e(status_label($person['interest_status'])) ?></span></td><td><?php if ($person['interest_status'] === 'registered'): ?><small><?= $person['checked_in_at'] ? 'Checked in' : 'Not arrived' ?></small><a class="table-action" href="<?= e(url('event-pass.php?id='.$person['registration_id'])) ?>">View pass →</a><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$attendees): ?><tr><td colspan="5" class="table-empty">No attendee activity yet.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php render_footer(); ?>
