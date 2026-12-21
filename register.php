<?php
require_once __DIR__ . '/includes/bootstrap.php';
guest_only();
$errors = [];
$account = account_input();
$interests = interest_input();
$next = (string)($_POST['next'] ?? $_GET['next'] ?? '');
if (!preg_match('/^event-detail\.php\?id=\d+$/', $next)) $next = '';

if (is_post()) {
    verify_csrf();
    $password = post_text('password');
    $confirm = post_text('confirm_password');
    $errors = account_errors($account);
    if (!valid_account_password($password)) $errors['password'] = 'Use a password of at least 8 characters, up to 72 bytes.';
    if ($password !== $confirm) $errors['confirm_password'] = 'Passwords do not match.';

    if (!$errors) {
        try {
            db()->beginTransaction();
            $statement = db()->prepare("INSERT INTO users (name, roll_number, college, email, password, role) VALUES (?, ?, ?, ?, ?, 'user')");
            $statement->execute([$account['name'], $account['roll_number'], $account['college'], $account['email'], password_hash($password, PASSWORD_DEFAULT)]);
            save_interests((int)db()->lastInsertId(), $interests);
            db()->commit();
            flash('success', 'Account created. Sign in with roll number ' . $account['roll_number'] . ' and your password.');
            redirect('login.php' . ($next ? '?next=' . rawurlencode($next) : ''));
        } catch (PDOException $exception) {
            if (db()->inTransaction()) db()->rollBack();
            $errors = account_save_errors($exception, $account);
        }
    }
}
if (is_post() && $errors) flash('error', 'Please correct the highlighted fields.');
$pageTitle = 'Create account';
render_header($pageTitle ?? null);
?>
<section class="auth-shell container">
    <div class="auth-copy"><span class="eyebrow">Event Management System</span><h1>Your next experience starts here.</h1><p>Choose your interests. Discover events. Make memories.</p><div class="mini-orbit"><i></i><b>E</b></div></div>
    <form class="form-card" method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="form-heading"><h2>Create your account</h2><p>Already a member? <a href="<?= e(url('login.php' . ($next ? '?next=' . rawurlencode($next) : ''))) ?>">Sign in</a></p></div>
        <?php if (google_ready()): ?>
            <a class="button button-ghost button-full" href="<?= e(url('google.php?role=user&next=' . rawurlencode($next))) ?>">Continue with Google</a>
        <?php endif; ?>
        <?php render_account_fields($account, $errors, $showPhone ?? false); ?>
        <?php render_interest_fields($interests ?? []); ?>
        <div class="form-row"><label>Password<input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required><small class="field-error"><?= e($errors['password'] ?? '') ?></small></label><label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="72" required><small class="field-error"><?= e($errors['confirm_password'] ?? '') ?></small></label></div>
        <button class="button button-full" type="submit">Create account</button>
    </form>
</section>
<?php render_footer(); ?>
