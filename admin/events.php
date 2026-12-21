<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');

$search = trim($_GET['q'] ?? '');
$sort = $_GET['sort'] ?? 'newest';
$sortSql = match ($sort) {
    'name' => 'e.title ASC',
    'date' => 'e.starts_at ASC',
    'status' => 'e.status ASC',
    default => 'e.created_at DESC',
};
$params = [];
$where = '1=1';
if ($search !== '') {
    $where .= ' AND (e.title LIKE ? OR e.venue LIKE ?)';
    $term = '%' . $search . '%';
    $params = [$term, $term];
}
$statement = db()->prepare("SELECT e.*, COUNT(CASE WHEN r.interest_status = 'registered' THEN 1 END) registered_count FROM events e LEFT JOIN event_registrations r ON r.event_id = e.id WHERE {$where} GROUP BY e.id ORDER BY {$sortSql}");
$statement->execute($params);
$events = $statement->fetchAll();
$pageTitle = 'Manage events';
render_header($pageTitle ?? null);
?>
<section class="dashboard-head container"><div><span class="eyebrow">Admin / Events</span><h1>Event management.</h1><p>Create, review and move events through the workflow.</p></div><a class="button" href="<?= e(url('admin/event-form.php')) ?>">+ Add event</a></section>
<section class="container section-tight">
    <form class="toolbar" method="get"><label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search events or venues"></label><label class="sort-box">Sort by<select name="sort" onchange="this.form.submit()"><option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Recently added</option><option value="date" <?= $sort === 'date' ? 'selected' : '' ?>>Event date</option><option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name</option><option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>Workflow</option></select></label><button class="button button-small" type="submit">Search</button></form>
    <div class="table-wrap"><table><thead><tr><th>Event</th><th>Date & venue</th><th>Capacity</th><th>Live status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($events as $event): $liveState = event_live_state($event); $imageUrl = event_image_url($event['image_path'] ?? null); ?>
        <tr><td><div class="event-table-entry"><?php if ($imageUrl): ?><img src="<?= e($imageUrl) ?>" alt="" loading="lazy"><?php else: ?><span>EV</span><?php endif; ?><div><strong><?= e($event['title']) ?></strong><small>#EV<?= str_pad((string)$event['id'], 4, '0', STR_PAD_LEFT) ?> · <?= e(status_label($event['status'])) ?> workflow</small></div></div></td><td><?= date('d M Y, g:i A', strtotime($event['starts_at'])) ?><small><?= e($event['venue']) ?></small></td><td><?= (int)$event['registered_count'] ?> / <?= (int)$event['capacity'] ?></td><td><span class="<?= e(status_class($liveState)) ?> live-status" data-live-status data-start="<?= e(event_iso($event['starts_at'])) ?>" data-end="<?= e(event_iso($event['ends_at'])) ?>"><?= e(status_label($liveState)) ?></span></td><td><div class="actions"><a href="<?= e(url('admin/event-view.php?id=' . $event['id'])) ?>">View</a><a href="<?= e(url('admin/event-form.php?id=' . $event['id'])) ?>">Edit</a><button class="link-danger" type="button" data-confirm-form="delete-event-<?= (int)$event['id'] ?>">Delete</button><form id="delete-event-<?= (int)$event['id'] ?>" method="post" action="<?= e(url('admin/event-action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$event['id'] ?>"></form></div></td></tr>
    <?php endforeach; ?>
    <?php if (!$events): ?><tr><td colspan="5" class="table-empty">No events match your search.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<dialog class="confirm-dialog"><form method="dialog"><span class="dialog-icon">!</span><h2>Delete this event?</h2><p>This permanently removes the event, its registrations and connected feedback references.</p><div><button class="button button-ghost" value="cancel">Cancel</button><button class="button button-danger" value="confirm">Delete event</button></div></form></dialog>
<?php render_footer(); ?>
