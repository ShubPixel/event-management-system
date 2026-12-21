<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
$eventId = filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT) ?: 0;
$events = report_events($eventId);
if (($_GET['export'] ?? '') === 'csv') {
    $rows = array_map(fn($e) => [$e['id'],$e['title'],$e['category'],event_live_state($e),$e['starts_at'],$e['capacity'],$e['registrations'],$e['attended'],$e['responses'],$e['average_rating']], $events);
    csv_download('event-report.csv',['Event ID','Event','Category','Status','Starts','Capacity','Registered','Attended','Reviews','Rating'],$rows);
}
$totals = ['registrations'=>0,'attended'=>0,'responses'=>0];
foreach ($events as $event) foreach ($totals as $key=>$value) $totals[$key] += (int)$event[$key];
$pageTitle = 'Reports';
render_header($pageTitle ?? null);
?>
<section class="dashboard-head container"><div><span class="eyebrow">Event Management System</span><h1>Reports</h1><p><?= date('d M Y · g:i A') ?></p></div><div class="actions no-print"><a class="button button-ghost" href="?export=csv&amp;event_id=<?= $eventId ?>">Export CSV</a><button class="button" data-print>Print / Save PDF</button></div></section>
<section class="stats-grid stats-grid-four container"><article><span>Events</span><strong><?= count($events) ?></strong></article><article><span>Registrations</span><strong><?= $totals['registrations'] ?></strong></article><article><span>Attended</span><strong><?= $totals['attended'] ?></strong></article><article><span>Reviews</span><strong><?= $totals['responses'] ?></strong></article></section>
<section class="section container"><div class="section-heading"><h2>Attendance by event</h2></div><div class="report-chart">
<?php foreach ($events as $event): $percent = (int)$event['registrations'] ? round((int)$event['attended']/(int)$event['registrations']*100) : 0; ?>
<div class="chart-row"><span><?= e($event['title']) ?></span><div class="chart-track"><div style="width:<?= $percent ?>%"></div></div><strong><?= $percent ?>%</strong></div>
<?php endforeach; ?><?php if (!$events): ?><p class="muted">No events to report yet.</p><?php endif; ?></div>
<div class="table-wrap"><table><thead><tr><th>Event</th><th>Status</th><th>Registered</th><th>Attended</th><th>Rating</th></tr></thead><tbody>
<?php foreach ($events as $event): ?><tr><td><strong><?= e($event['title']) ?></strong><small><?= date('d M Y',strtotime($event['starts_at'])) ?></small></td><td><?= e(status_label(event_live_state($event))) ?></td><td><?= (int)$event['registrations'] ?> / <?= (int)$event['capacity'] ?></td><td><?= (int)$event['attended'] ?></td><td><?= e((string)($event['average_rating'] ?? '—')) ?><small><?= (int)$event['responses'] ?> reviews</small></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?php render_footer(); ?>
