<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login('admin');

$pageTitle = 'Feedback Management';

$feedbacks = db()->query("
    SELECT
        f.id,
        f.rating,
        f.message,
        f.created_at,
        u.name AS user_name,
        u.photo_path,
        u.email,
        e.title AS event_title
    FROM feedback f
    LEFT JOIN users u ON f.user_id = u.id
    LEFT JOIN events e ON f.event_id = e.id
    ORDER BY f.created_at DESC
")->fetchAll();

$ratingTotal = 0;
foreach ($feedbacks as $feedback) {
    $ratingTotal += (int)$feedback['rating'];
}
$averageRating = $feedbacks ? round($ratingTotal / count($feedbacks), 1) : 0;

render_header($pageTitle);
?>
<section class="dashboard-head container">
    <div><span class="eyebrow">Attendee voice</span><h1>Feedback panel.</h1><p>Ratings and notes shared after completed events.</p></div>
    <div class="head-meta"><strong><?= count($feedbacks) ?></strong><span>responses<?= $feedbacks ? ' · ' . e(number_format($averageRating, 1)) . ' average' : '' ?></span></div>
</section>
<section class="container section-tight">
    <?php if (!$feedbacks): ?>
        <div class="empty-state">
            <span class="eyebrow">Nothing here yet</span>
            <h3>No feedback received yet.</h3>
            <p>Once an event is marked completed, registered attendees can rate it here.</p>
            <a class="button button-ghost" href="<?= e(url('admin/events.php')) ?>">Review events</a>
        </div>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Attendee</th><th>Event</th><th>Rating</th><th>Feedback</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($feedbacks as $feedback): ?>
                <?php $rating = max(0, min(5, (int)$feedback['rating'])); ?>
                <tr>
                    <td><div class="user-cell"><?= avatar_html(['name'=>$feedback['user_name'], 'photo_path'=>$feedback['photo_path']], 'user-thumb') ?><div><strong><?= e($feedback['user_name'] ?: 'Deleted account') ?></strong><small><?= e($feedback['email'] ?: 'No email') ?></small></div></div></td>
                    <td><?= e($feedback['event_title'] ?? 'Event removed') ?></td>
                    <td><span class="stars" aria-label="<?= $rating ?> out of 5"><?= str_repeat('★', $rating) ?><span><?= str_repeat('★', 5 - $rating) ?></span></span><small><?= $rating ?> / 5</small></td>
                    <td class="feedback-cell"><?= nl2br(e($feedback['message'])) ?></td>
                    <td><?= date('d M Y', strtotime($feedback['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php render_footer(); ?>
