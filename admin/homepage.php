<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
if (!is_super_admin()) {
    http_response_code(403);
    exit('Only a Super Admin can manage homepage highlights.');
}
require_once __DIR__ . '/../includes/homepage.php';
if (is_post()) verify_csrf();
$settings = homepage_settings();
$events = homepage_events(date('Y-m-d H:i:s'), $settings, true);
$cards = homepage_cards($settings, $events);
$mode = is_post() ? post_text('mode') : homepage_mode($settings);
$choices = [];
$hidden = [];
$errors = [];
if (!in_array($mode, ['automatic', 'permanent'], true)) {
    $errors['mode'] = 'Choose Automatic or Permanent for both cards.';
}
foreach (HOME_SLOTS as $slot) {
    $row = $settings[$slot] ?? [];
    $pin = $row['event_id'] ?? null;
    $choice = $pin ?? ($cards[$slot]['event']['id'] ?? null);
    $hidden[$slot] = is_post() ? isset($_POST["hide_$slot"]) : !empty($row['is_hidden']);
    $choices[$slot] = is_post() ? post_text("choice_$slot") : (string)$choice;
    if (is_post() && $mode === 'permanent' && !$hidden[$slot] && !isset($events[$choices[$slot]])) {
        $errors[$slot] = 'Choose a live or upcoming published event.';
    }
}
if ($mode === 'permanent' && !$hidden[1] && !$hidden[2] && $choices[1] === $choices[2] && isset($events[$choices[1]])) {
    $errors[2] = 'Choose a different event for the second card.';
}
if (is_post() && !$errors) {
    $params = [];
    foreach (HOME_SLOTS as $slot) {
        $params[] = $mode;
        $params[] = "Event $slot";
        $params[] = $mode === 'automatic' ? ($settings[$slot]['event_id'] ?? null) : ($events[$choices[$slot]]['id'] ?? null);
        $params[] = (int)$hidden[$slot];
    }
    try {
        db()->prepare('INSERT INTO homepage_highlights (slot, display_mode, label, event_id, is_hidden)
            VALUES (1,?,?,?,?), (2,?,?,?,?) ON DUPLICATE KEY UPDATE
            display_mode=VALUES(display_mode), event_id=VALUES(event_id), is_hidden=VALUES(is_hidden)')->execute($params);
        flash('success', 'Homepage highlights saved.');
        redirect('admin/homepage.php');
    } catch (PDOException $error) {
        flash('error', 'Could not save. Refresh the event list and try again.');
    }
}
render_header('Homepage highlights');
?>
<section class="dashboard-head container">
    <div><span class="eyebrow">Super Admin</span><h1>Homepage highlights</h1>
        <p>Choose the two cards beside the opening animation.</p>
    </div>
    <a class="button button-ghost" href="<?= e(url('index.php')) ?>">View homepage ↗</a>
</section>
<section class="container section-tight highlight-editor">
    <form class="form-card" method="post">
        <?= csrf_field() ?>
        <label>Display mode · both cards
            <select name="mode" id="highlight-mode">
                <option value="automatic" <?= $mode === 'automatic' ? 'selected' : '' ?>>Automatic</option>
                <option value="permanent" <?= $mode === 'permanent' ? 'selected' : '' ?>>Permanent</option>
            </select>
            <small class="field-error"><?= e($errors['mode'] ?? '') ?></small>
        </label>
        <p>Automatic rotates through live and upcoming events every 5 seconds. Permanent keeps your selections fixed. Labels change from Upcoming to Live at the start, and events disappear when they end.</p>
        <?php foreach (HOME_SLOTS as $slot): ?>
            <h2>Event <?= $slot ?></h2>
            <label class="remove-image"><input type="checkbox" name="hide_<?= $slot ?>" <?= $hidden[$slot] ? 'checked' : '' ?>> Hide this card</label>
            <label data-permanent>Fixed event
                <select name="choice_<?= $slot ?>">
                    <option value="">Choose a live or upcoming event</option>
                    <?php foreach ($events as $event): ?>
                        <option value="<?= (int)$event['id'] ?>" <?= $choices[$slot] === (string)$event['id'] ? 'selected' : '' ?>>
                            <?= e($event['title']) ?> · <?= date('d M Y, H:i', strtotime($event['starts_at'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if (isset($errors[$slot])): ?><p class="field-error" role="alert"><?= e($errors[$slot]) ?></p><?php endif; ?>
        <?php endforeach; ?>
        <button class="button" type="submit">Save highlights</button>
    </form>
    <aside><h2>Currently on the homepage</h2>
        <p><?= ucfirst(homepage_mode($settings)) ?> mode</p>
        <?php if ($cards): ?><?php render_homepage_cards($settings, $events); ?>
        <?php else: ?><p>No cards are visible. Select a live or upcoming published event to feature it.</p><?php endif; ?>
    </aside>
</section>
<script>
const highlightMode = document.getElementById('highlight-mode');
function updateModeFields() {
    document.querySelectorAll('[data-permanent]').forEach(field => {
        field.hidden = highlightMode.value !== 'permanent';
    });
}
highlightMode.addEventListener('change', updateModeFields);
updateModeFields();
</script>
<?php render_footer(); ?>
