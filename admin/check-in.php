<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
header('Cache-Control: private, no-store');
$eventId = (int)(is_post() ? post_text('event_id') : ($_GET['event_id'] ?? 0));
$code = post_text('code');
$result = null;
$error = '';
$events = db()->query("SELECT id,title FROM events WHERE status <> 'draft' ORDER BY starts_at DESC")->fetchAll();
if (is_post()) {
    verify_csrf();
    try { $result = check_in_pass($eventId, $code, (int)user()['id'], post_text('action') === 'admit'); }
    catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException && !($exception instanceof PDOException)
            ? $exception->getMessage() : 'Unable to check this pass. Please try again.';
    }
}
$pageTitle = 'Check-in';
render_header($pageTitle ?? null);
?>
<section class="page-head container"><span class="eyebrow">Event entrance</span><h1>Check-in</h1><p>Select the event, then scan a pass.</p></section>
<section class="container checkin-layout section-tight">
    <div class="form-card"><form method="post" id="scan-form"><?= csrf_field() ?>
        <label>Event<select name="event_id" id="scan-event" required><option value="">Select event</option><?php foreach ($events as $event): ?><option value="<?= (int)$event['id'] ?>" <?= $eventId === (int)$event['id'] ? 'selected' : '' ?>><?= e($event['title']) ?></option><?php endforeach; ?></select></label>
        <label>Pass code<input name="code" id="scan-code" value="<?= e($code) ?>" placeholder="12-character code or scanned QR" autocomplete="off" maxlength="100" required></label>
        <button class="button button-full" name="action" value="verify">Verify pass</button>
    </form><div class="scanner-tools"><button class="button button-ghost" id="start-camera" type="button">Open camera</button><button class="button button-ghost" id="stop-camera" type="button" hidden>Stop camera</button><label class="scan-file">Scan an image<input type="file" id="scan-file" accept="image/*"></label></div><div id="qr-reader"></div><p id="scan-message" class="muted" role="status">You can also use a USB scanner or enter the printed code.</p></div>
    <div class="checkin-result" aria-live="polite">
    <?php if ($error): ?><div class="result-icon result-error">×</div><h2>Entry not allowed</h2><p><?= e($error) ?></p>
    <?php elseif ($result): ?>
        <div class="result-icon"><?= $result['result'] === 'already' ? '↻' : '✓' ?></div><h2><?= e(['ready'=>'Pass verified','early'=>'Valid for a later event','already'=>'Already checked in','admitted'=>'Welcome in!'][$result['result']]) ?></h2>
        <h3><?= e($result['attendee_name'] ?: $result['name']) ?></h3><p>UID: <?= e(account_uid((int)$result['user_id'])) ?></p>
        <?php if ($result['checked_in_at']): ?><p>Entry recorded <?= date('d M Y · g:i A', strtotime($result['checked_in_at'])) ?></p><?php endif; ?>
        <?php if ($result['result'] === 'ready'): ?><p>Confirm the attendee before admitting.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= $eventId ?>"><input type="hidden" name="code" value="<?= e($code) ?>"><button class="button" name="action" value="admit">Confirm entry</button></form><?php endif; ?>
        <?php if ($result['result'] === 'early'): ?><p>Entry opens two hours before the event starts.</p><?php endif; ?>
        <?php if ($result['result'] === 'already'): ?><p>A second entry has not been recorded.</p><?php endif; ?>
        <a class="text-link" href="<?= e(url('admin/check-in.php?event_id=' . $eventId)) ?>">Scan next pass →</a>
    <?php else: ?><div class="result-icon result-idle">⌁</div><h2>Ready to scan</h2><p>Attendee details will appear here.</p><?php endif; ?>
    </div>
</section>
<script src="<?= e(url('assets/vendor/html5-qrcode.min.js')) ?>"></script>
<?php render_footer(); ?>
