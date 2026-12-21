<?php
require_once __DIR__ . '/includes/bootstrap.php';
guest_only();
$identifier = trim(post_text('identifier'));
if (is_post()) {
    verify_csrf();
    $account = account_lookup($identifier, 'admin');
    if ($account && password_verify(post_text('password'), $account['password'])) {
        sign_in($account, '');
    }
    $error = 'Incorrect email, roll number or password.';
    flash('error', $error);
}
$pageTitle = 'Admin login';
render_header($pageTitle ?? null);
?>
<section class="auth-shell auth-shell-compact container">
    <div class="auth-copy"><span class="eyebrow">Operations console</span><h1>Run every event with confidence.</h1><p>Sign in with your admin roll number or email and your password to manage schedules, registrations, users and feedback.</p><div class="mini-orbit"><i></i><b>A</b></div></div>
    <form class="form-card" method="post" novalidate>
        <?= csrf_field() ?>
        <div class="form-heading"><h2>Admin login</h2><p>Secure management access</p></div>
        <label>Admin roll number or email<input type="text" name="identifier" value="<?= e($identifier) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="190" placeholder="Enter your admin roll number or email" required></label>
        <label>Password<div class="password-field"><input id="admin-password" type="password" name="password" autocomplete="current-password" required><button type="button" data-toggle-password="admin-password">Show</button></div></label>
        <div class="form-links"><a href="<?= e(url('admin-forgot-password.php')) ?>">Forgot password?</a></div>
        <button class="button button-full" type="submit">Open admin panel</button>
        <a class="form-alt-link" href="<?= e(url('login.php')) ?>">Attendee? Use user login →</a>
        <?php if (google_ready()): ?>
            <a class="button button-ghost button-full" href="<?= e(url('google.php?role=admin&next=' . rawurlencode($next ?? ''))) ?>">Sign in with Google</a>
        <?php endif; ?>
    </form>
</section>
<?php render_footer(); ?>
