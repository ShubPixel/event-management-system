<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
if (is_post()) verify_csrf();
$id = filter_input(is_post() ? INPUT_POST : INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id === (int)user()['id']) {
    flash('error', 'Choose an account other than your own.');
    redirect('admin/users.php');
}
$pdo = db();
$query = $pdo->prepare('SELECT u.id, u.name, u.email, u.role, u.is_super_admin, u.photo_path, b.ban_start, b.ban_end
    FROM users u LEFT JOIN user_bans b ON b.user_id=u.id WHERE u.id=?');
$query->execute([$id]);
$target = $query->fetch();
if (!$target) {
    flash('error', 'Account not found.');
    redirect('admin/users.php');
}
$status = ban_status($target);
$action = post_text('action');
if (!can_manage_account($target) || (is_post() && $action !== 'delete' && !is_super_admin())) {
    flash('error', 'You do not have permission to perform this action.');
    redirect('admin/users.php');
}
if (is_post()) {
    try {
        $pdo->beginTransaction();
        lock_managed_account($id);
        if ($action === 'delete') {
            if (post_text('confirm') !== 'DELETE') throw new DomainException('Type DELETE to confirm.');
            $pdo->prepare('DELETE FROM email_outbox WHERE registration_id IN
                (SELECT id FROM event_registrations WHERE user_id=?)')->execute([$id]);
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
            $message = 'Account permanently deleted.';
        } elseif ($action === 'unban') {
            $pdo->prepare('DELETE FROM user_bans WHERE user_id=?')->execute([$id]);
            $message = 'Ban removed.';
        } elseif ($action === 'ban') {
            [$start, $end] = ban_window(post_text('duration'), post_text('start'), post_text('end'));
            $pdo->prepare('INSERT INTO user_bans (user_id, ban_start, ban_end) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE ban_start=VALUES(ban_start), ban_end=VALUES(ban_end)')
                ->execute([$id, $start, $end]);
            $message = ($start > time() ? 'Ban scheduled' : 'Account banned') . ' until ' . date('d M Y, H:i:s T', $end) . '.';
        } else {
            throw new DomainException('Invalid action.');
        }
        $pdo->commit();
        flash('success', $message);
        redirect('admin/users.php');
    } catch (DomainException | PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = $error instanceof DomainException ? $error->getMessage() : 'Could not save this change. Please try again.';
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1451) {
            $message = 'This account owns events. Reassign those events before deleting it.';
        }
        flash('error', $message);
    }
}
$duration = post_text('duration', '1h');
render_header('Manage access');
?>
<section class="container narrow section">
    <a class="text-link" href="<?= e(url('admin/users.php')) ?>">← User management</a>
    <h1>Manage access</h1>
    <div class="edit-account-head">
        <?= avatar_html($target) ?>
        <div><strong><?= e($target['name']) ?></strong><small><?= e($target['email']) ?> · <?= e(account_uid($id)) ?></small></div>
    </div>
    <?php if (is_super_admin()): ?>
    <?php if ($status !== 'Active'): ?>
        <form method="post" class="form-card section-tight">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
            <h2><?= $status === 'Banned' ? 'Ban in effect' : 'Scheduled ban' ?></h2>
            <p><?= date('d M Y, H:i:s T', (int)$target['ban_start']) ?> – <?= date('d M Y, H:i:s T', (int)$target['ban_end']) ?></p>
            <input type="hidden" name="action" value="unban">
            <button class="button button-ghost" type="submit"><?= $status === 'Banned' ? 'Unban now' : 'Cancel scheduled ban' ?></button>
        </form>
    <?php endif; ?>
    <form method="post" class="form-card section-tight">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="ban">
        <h2>Temporary ban</h2>
        <p>Blocks sign-in, existing sessions and event check-in during the ban. Access returns automatically when it ends.</p>
        <label>Duration
            <select name="duration" id="duration">
                <?php foreach (BAN_DURATIONS + ['custom'=>'Custom date and time range'] as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $duration === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div id="ban-range">
            <p>Times in <?= e(date_default_timezone_get()) ?>. A past start time means the ban starts immediately.</p>
            <div class="form-row">
                <label>Starts<input type="datetime-local" name="start" value="<?= e(post_text('start', date('Y-m-d\TH:i'))) ?>"></label>
                <label>Ends<input type="datetime-local" name="end" value="<?= e(post_text('end', date('Y-m-d\TH:i', time()+3600))) ?>"></label>
            </div>
        </div>
        <?php if ($status !== 'Active'): ?><p>Saving replaces the current ban, including its start time.</p><?php endif; ?>
        <button class="button" type="submit"><?= $status === 'Active' ? 'Ban user' : 'Replace ban' ?></button>
    </form>
    <?php endif; ?>
    <details class="form-card section-tight" id="delete" <?= !is_super_admin() || $action === 'delete' || isset($_GET['delete']) ? 'open' : '' ?>>
        <summary class="link-danger">Permanently delete account</summary>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
            <input type="hidden" name="action" value="delete">
            <p>Deleting <?= e($target['email']) ?> removes their profile, photo, registrations, feedback and ban. This cannot be undone. They can create a new account later.</p>
            <label>Type DELETE to confirm<input name="confirm" required pattern="DELETE" autocomplete="off"></label>
            <button class="button button-danger" type="submit">Permanently delete user</button>
        </form>
    </details>
</section>
<?php if (is_super_admin()): ?>
<script>
const durationField = document.getElementById('duration');
const rangeFields = document.getElementById('ban-range');
function showBanRange() {
    rangeFields.hidden = durationField.value !== 'custom';
    rangeFields.querySelectorAll('input').forEach(input => input.required = !rangeFields.hidden);
}
durationField.addEventListener('change', showBanRange);
showBanRange();
</script>
<?php endif; ?>
<?php render_footer(); ?>
