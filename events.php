<?php
require_once __DIR__ . '/includes/bootstrap.php';
$search = trim($_GET['q'] ?? '');
$sort = $_GET['sort'] ?? 'soonest';
$sortSql = match ($sort) {
    'latest' => 'e.starts_at DESC',
    'name' => 'e.title ASC',
    'venue' => 'e.venue ASC',
    default => 'e.starts_at ASC',
};
$params = [];
$where = "e.status IN ('published','completed')";
if ($search !== '') {
    $where .= ' AND (e.title LIKE ? OR e.venue LIKE ? OR e.description LIKE ?)';
    $term = '%' . $search . '%';
    $params = [$term, $term, $term];
}
$category = is_string($_GET['category'] ?? null) ? $_GET['category'] : '';
if (in_array($category,event_categories(),true)) { $where .= ' AND e.category = ?'; $params[] = $category; }
$sql = "SELECT e.*, COUNT(CASE WHEN r.interest_status = 'registered' THEN 1 END) AS registered_count FROM events e LEFT JOIN event_registrations r ON r.event_id = e.id WHERE {$where} GROUP BY e.id ORDER BY {$sortSql}";
$statement = db()->prepare($sql);
$statement->execute($params);
$events = $statement->fetchAll();
$pageTitle = 'Explore events';
render_header($pageTitle ?? null);
?>
<section class="page-head container"><span class="eyebrow">DISCOVER</span><h1>Find your next event.</h1><p>New ideas. Good company. Great experiences.</p></section>
<section class="container section-tight"><form class="toolbar" method="get"><label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search events or venues" aria-label="Search events"></label><label class="sort-box">Category<select name="category"><option value="">All interests</option><?php foreach(event_categories() as $option): ?><option <?= $category===$option?'selected':'' ?>><?= e($option) ?></option><?php endforeach; ?></select></label><label class="sort-box">Sort<select name="sort"><?php foreach(['soonest'=>'Soonest','latest'=>'Latest','name'=>'Name','venue'=>'Venue'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $sort===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><button class="button button-small">Search</button></form><div class="result-note"><?= count($events) ?> events</div><div class="event-grid"><?php foreach($events as $event) render_event_card($event); ?><?php if(!$events): ?><div class="empty-state"><h3>No matching events</h3><a class="text-link" href="<?= e(url('events.php')) ?>">Clear filters →</a></div><?php endif; ?></div></section>
<?php render_footer(); ?>
