<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/password-reset.php';

// admin-forgot-password.php sets this before including the shared page.
$resetRole = (isset($resetRole) && $resetRole === 'admin') ? 'admin' : 'user';
$config = password_reset_config($resetRole);
guest_only();
header('Cache-Control: no-store');

$state = password_reset_state();
if ($state && ($state['portal'] ?? $state['role'] ?? '') !== $resetRole) {
    password_reset_clear();
    $state = null;
}

if (isset($_GET['restart'])) {
    password_reset_clear();
    $state = null;
}

$errors = [];
$identifier = trim(post_text('identifier'));

if (is_post()) {
    verify_csrf();
    $action = post_text('action');

    if ($action === 'request') {
        // A fresh request always starts a new session, never reuses an older code.
        password_reset_clear();
        $state = null;

        if ($identifier === '') {
            $errors['identifier'] = 'Enter your roll number or email address.';
        } else {
            $error = password_reset_request($identifier, $resetRole);
            if (!$error) redirect($config['page'] . '?step=otp');
            $errors['identifier'] = $error;
        }
    } elseif ($action === 'resend' && ($state['stage'] ?? '') === 'otp') {
        $wait = PASSWORD_RESET_RESEND_SECONDS - (time() - $state['last_sent_at']);
        $error = $wait > 0 ? "Wait $wait seconds before resending." : password_reset_request($state['identifier'], $resetRole);
        flash($error ? 'error' : 'success', $error ?: 'Check your registered inbox for the latest code.');
        redirect($config['page'] . '?step=otp');
    } elseif ($action === 'verify' && ($state['stage'] ?? '') === 'otp') {
        $verified = password_reset_verify_code($state, password_reset_otp_input());
        if ($verified) {
            session_regenerate_id(true);
            $_SESSION['password_reset']['stage'] = 'password';
            $_SESSION['password_reset']['verified_at'] = time();
        } else {
            $errors['otp'] = 'Invalid or expired code. After five incorrect attempts, request a new code.';
        }
        if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') {
            header('Content-Type: application/json');
            echo json_encode(['verified' => $verified, 'error' => $errors['otp'] ?? null]);
            exit;
        }
        if ($verified) redirect($config['page'] . '?step=password');
    } elseif ($action === 'reset') {
        if (!$state || ($state['stage'] ?? '') !== 'password') {
            flash('error', 'Verify your identity before choosing a new password.');
            redirect($config['page']);
        }
        $password = post_text('password');
        $confirm = post_text('confirm_password');
        if (!valid_account_password($password)) {
            $errors['password'] = 'Use a password of at least 8 characters, up to 72 bytes.';
        }
        if ($password !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }
        if (!$errors) {
            if (!reset_verified_password($state, $password)) {
                password_reset_clear();
                flash('error', 'The account could not be updated. Please try again.');
                redirect($config['page']);
            }
            password_reset_clear();
            session_regenerate_id(true);
            flash('success', 'Password reset complete. Sign in with your new password.');
            redirect(password_reset_config($state['role'])['login']);
        }
    } elseif ($action === 'cancel') {
        password_reset_clear();
        redirect($config['page']);
    }
}

$state = password_reset_state();
$step = $state['stage'] ?? 'request';
if ($step === 'password' && empty($state['verified_at'])) {
    $step = 'otp';
}

$stepNumber = $step === 'request' ? 1 : ($step === 'otp' ? 2 : 3);
$expiresAt = (int)($state['expires_at'] ?? (time() + PASSWORD_RESET_CODE_TTL));
$resendIn = $state ? max(0, PASSWORD_RESET_RESEND_SECONDS - (time() - (int)$state['last_sent_at'])) : 0;

$pageTitle = $resetRole === 'admin' ? 'Admin password reset' : 'Reset password';
render_header($pageTitle);
?>
<section class="auth-shell container reset-shell">
    <div class="auth-copy">
        <span class="eyebrow"><?= e($config['eyebrow']) ?></span>
        <h1><?= e($config['heading']) ?></h1>
        <p><?= e($config['copy']) ?></p>
        <div class="mini-orbit"><i></i><b><?= e($config['letter']) ?></b></div>
        <ul class="reset-assurance">
            <li>Codes expire after 10 minutes</li>
            <li>Your password is never included in email</li>
            <li>One code works for one reset</li>
        </ul>
    </div>
    <div class="form-card reset-card">
        <ol class="reset-progress" aria-label="Password reset progress">
            <li class="<?= $stepNumber === 1 ? 'active' : 'done' ?>" <?= $stepNumber === 1 ? 'aria-current="step"' : '' ?>><span>1</span>Account</li>
            <li class="<?= $stepNumber === 2 ? 'active' : ($stepNumber > 2 ? 'done' : '') ?>" <?= $stepNumber === 2 ? 'aria-current="step"' : '' ?>><span>2</span>Code</li>
            <li class="<?= $stepNumber === 3 ? 'active' : '' ?>" <?= $stepNumber === 3 ? 'aria-current="step"' : '' ?>><span>3</span>New password</li>
        </ol>

        <?php if ($step === 'request'): ?>
            <div class="form-heading">
                <h2>Reset your password</h2>
                <p>Enter your registered email or roll number. This works for both attendees and administrators.</p>
            </div>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request">
                <label><?= e($config['account_label']) ?>
                    <input type="text" name="identifier" value="<?= e($identifier) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="190" placeholder="<?= e($config['account_placeholder']) ?>" required autofocus>
                    <small class="field-error"><?= e($errors['identifier'] ?? '') ?></small>
                </label>
                <button class="button button-full" type="submit">Send one-time code</button>
                <a class="form-alt-link" href="<?= e(url($config['login'])) ?>">← <?= e($config['login_label']) ?></a>
            </form>

        <?php elseif ($step === 'otp'): ?>
            <div class="form-heading">
                <h2>Enter your code</h2>
                <p>If the account matches, check your registered inbox for a six-digit code. If nothing arrives, check the spelling or try your roll number.</p>
            </div>
            <form class="otp-form" method="post" data-otp-form data-expires-at="<?= $expiresAt ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <?php render_email_otp($state['identifier'], 'otp', $errors['otp'] ?? ''); ?>
                <p class="otp-hint">The code expires in <span data-otp-timer>10:00</span>. Check your spam folder if it hasn't arrived.</p>
                <button class="button button-full" type="submit" data-otp-submit>
                    <span>Verify code</span><span class="button-spinner" aria-hidden="true"></span>
                </button>
            </form>
            <div class="otp-actions">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resend">
                    <button class="link-button" type="submit" data-resend-button data-resend-at="<?= time() + $resendIn ?>">Resend code</button>
                </form>
                <a href="<?= e(url($config['page'] . '?restart=1')) ?>">Use a different account</a>
            </div>

        <?php else: ?>
            <div class="reset-confirmed" role="status">
                <span class="success-orbit" aria-hidden="true">
                    <svg viewBox="0 0 52 52" focusable="false">
                        <circle cx="26" cy="26" r="22"></circle>
                        <path d="m15 27 7 7 15-16"></path>
                    </svg>
                </span>
                <div>
                    <strong>Identity confirmed</strong>
                    <p>Choose a new password for your <?= $state['role'] === 'admin' ? 'admin ' : '' ?>account.</p>
                </div>
            </div>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset">
                <label>New password
                    <div class="password-field">
                        <input id="reset-password" type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required autofocus data-strength-input>
                        <button type="button" data-toggle-password="reset-password">Show</button>
                    </div>
                    <small class="field-error"><?= e($errors['password'] ?? '') ?></small>
                </label>
                <div class="password-strength" data-strength data-score="0">
                    <span class="strength-track"><i></i></span>
                    <span class="strength-label">Use 8+ characters</span>
                </div>
                <label>Confirm new password
                    <div class="password-field">
                        <input id="reset-password-confirm" type="password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="72" required>
                        <button type="button" data-toggle-password="reset-password-confirm">Show</button>
                    </div>
                    <small class="field-error"><?= e($errors['confirm_password'] ?? '') ?></small>
                </label>
                <button class="button button-full" type="submit">Update password</button>
                <a class="form-alt-link" href="<?= e(url($config['login'])) ?>">← <?= e($config['login_label']) ?></a>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php render_footer(); ?>
