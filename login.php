<?php
require_once __DIR__ . '/includes/bootstrap.php';
guest_only();
$identifier = trim(post_text('identifier'));
$next = (string)($_POST['next'] ?? $_GET['next'] ?? '');
if (!preg_match('/^event-detail\.php\?id=\d+$/', $next)) $next = '';
if (is_post()) {
    verify_csrf();
    $account = account_lookup($identifier, 'user');
    if ($account && password_verify(post_text('password'), $account['password'])) {
        sign_in($account, $next);
    }
    $error = 'Incorrect email, roll number or password.';
    flash('error', $error);
}
$pageTitle = 'User login';
render_header($pageTitle ?? null);
?>
<section class="auth-shell auth-shell-compact container">
    <div class="auth-copy"><span class="eyebrow">Welcome back</span><h1>Good events are waiting.</h1><p>Sign in with your roll number or email and your password to register for events and manage your interests.</p><div class="mini-orbit"><i></i><b>U</b></div></div>
    <form class="form-card" method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="form-heading"><h2>User login</h2><p>Need an account? <a href="<?= e(url('register.php' . ($next ? '?next=' . rawurlencode($next) : ''))) ?>">Register</a></p></div>
        <?php if (google_ready()): ?>
            <a class="button button-ghost button-full" href="<?= e(url('google.php?role=user&next=' . rawurlencode($next))) ?>">Sign in with Google</a>
            <p>First visit? Google sign-in creates an attendee account.</p>
        <?php endif; ?>
        <label>Roll number or email<input type="text" name="identifier" value="<?= e($identifier) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="190" placeholder="Enter your roll number or email" required></label>
        <label>Password<div class="password-field"><input id="user-password" type="password" name="password" autocomplete="current-password" required><button type="button" data-toggle-password="user-password">Show</button></div></label>
        <div class="form-links"><a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a></div>
        <button class="button button-full" type="submit">Sign in to dashboard</button>
        <a class="form-alt-link" href="<?= e(url('admin-login.php')) ?>">Administrator? Use admin login →</a>
    </form>
</section>
<?php render_footer(); ?>
