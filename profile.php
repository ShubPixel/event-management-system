<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
require_once __DIR__ . '/includes/password-reset.php';
header('Cache-Control: no-store');
$async = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
$uid = (int)user()['id'];
$notice = '';
$photoMessage = '';
$photoError = '';
$pendingEmail = false;
$emailVerified = false;
$account = account_input(user());
$errors = [];
$passwordErrors = [];

if (is_post()) {
    verify_csrf();
    $action = post_text('action');

    if ($action === 'password') {
        $currentPassword = post_text('current_password');
        $newPassword = post_text('new_password');
        $confirmPassword = post_text('confirm_password');

        $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->execute([(int)user()['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($currentPassword, (string)$row['password'])) {
            $passwordErrors['current_password'] = 'Your current password is incorrect.';
        } elseif ($newPassword !== $confirmPassword) {
            $passwordErrors['confirm_password'] = 'The new passwords do not match.';
        } elseif (!valid_account_password($newPassword)) {
            $passwordErrors['new_password'] = 'Use a password of at least 8 characters, up to 72 bytes.';
        }

        if (!$passwordErrors) {
            try {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $change = db()->prepare('UPDATE users SET password = ? WHERE id = ? AND password = ?');
                $change->execute([$hash, (int)user()['id'], $row['password']]);
                if (!$change->rowCount()) redirect('profile.php');
                session_regenerate_id(true);
                $_SESSION['auth_version'] = auth_version(user() + ['password' => $hash]);
                refresh_session_user();
                flash('success', 'Your password has been updated.');
                redirect('profile.php');
            } catch (PDOException $exception) {
                $passwordErrors['system'] = 'Could not update the password. Please try again.';
            }
        }
    } elseif ($action === 'photo') {
        try {
            db()->beginTransaction();
            if (!empty($_POST['remove_photo'])) {
                update_photo($uid);
                $photoMessage = 'Photo removed.';
            } elseif (save_user_photo($uid, $_FILES['profile_photo'] ?? [])) {
                $photoMessage = 'Photo updated.';
            } else {
                throw new RuntimeException('Choose a photo first.');
            }
            db()->commit();
            refresh_session_user();
        } catch (RuntimeException $exception) {
            if (db()->inTransaction()) db()->rollBack();
            $photoError = $exception instanceof PDOException ? 'Could not save your photo. Please try again.' : $exception->getMessage();
        }
    } elseif ($action === 'profile') {
        $errors = account_errors($account, $uid);
        if (!$errors && $account['email'] !== strtolower(user()['email'])) {
            $state = $_SESSION['email_change'] ?? null;
            $pendingEmail = $state && $state['user_id'] === $uid && $state['email'] === user()['email']
                && $state['new_email'] === $account['email'] && $state['expires_at'] > time()
                && hash_equals($state['version'], $_SESSION['auth_version']);
            if (!$pendingEmail || isset($_POST['resend'])) {
                $problem = password_reset_request(user()['email'], user()['role'], $account['email']);
                if ($problem) {
                    $errors['email'] = $problem;
                } else {
                    $pendingEmail = true;
                    $notice = 'Check your current inbox. Enter the code below to save your changes.';
                }
            } elseif (!password_reset_verify_code($state, trim(post_text('email_code')))) {
                $errors['email_code'] = 'Invalid or expired code. Try again or request a new code.';
            } else {
                unset($_SESSION['email_change']);
                $pendingEmail = false;
                $emailVerified = true;
            }
        }
        if (!$errors && !$pendingEmail) {
            try {
                $save = db()->prepare('UPDATE users SET name=?, roll_number=?, college=?, email=?, phone=? WHERE id=? AND email=?');
                $save->execute([$account['name'], $account['roll_number'], $account['college'], $account['email'],
                    $account['phone'] !== '' ? $account['phone'] : null, $uid, user()['email']]);
                refresh_session_user();
                if (!$save->rowCount() && strtolower(user()['email']) !== $account['email']) {
                    $errors['email'] = 'Your account changed in another session. Reopen Profile to review it.';
                } else {
                    $notice = 'Profile updated.';
                    unset($_SESSION['email_change']);
                }
            } catch (PDOException $exception) {
                $errors = (int)($exception->errorInfo[1] ?? 0) === 1062
                    ? account_save_errors($exception, $account, $uid)
                    : ['system' => 'Could not save your profile. Please try again.'];
            }
        }
    }
    if (!$async && !$errors && !$pendingEmail && ($notice || $photoMessage)) {
        flash('success', $notice ?: $photoMessage);
        redirect('profile.php');
    }
}

$pageTitle = 'Your profile';
render_header($pageTitle);
?>
<section class="page-head container"><span class="eyebrow">Account</span><h1>Your profile.</h1><p>Manage your details, photo and password.</p></section>

<section class="profile-layout container section-tight">
    <aside class="profile-card">
        <form id="profile-photo" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="photo">
            <?php render_photo_picker(user()); ?>
            <noscript><button class="button button-small" type="submit">Save photo</button></noscript>
            <?php if (avatar_token(user()['photo_path'] ?? null)): ?>
                <button class="link-danger" type="submit" name="remove_photo" value="1">Remove photo</button>
            <?php endif; ?>
            <div class="save-result <?= $photoError ? 'field-error' : '' ?>" role="status"><?= e($photoError ?: $photoMessage) ?></div>
        </form>
        <h2><?= e(user()['name']) ?></h2>
        <p class="profile-roll">UID: <?= e(account_uid((int)user()['id'])) ?></p>
        <span class="<?= e(status_class(user()['role'])) ?>"><?= e(ACCOUNT_ROLES[account_role(user())]) ?></span>
        <dl>
            <div><dt>Roll number</dt><dd><?= e(user()['roll_number']) ?></dd></div>
            <div><dt>College</dt><dd><?= e(user()['college'] ?: 'Not added yet') ?></dd></div>
            <div><dt>Member since</dt><dd><?= date('F Y', strtotime((string)user()['created_at'])) ?></dd></div>
            <div><dt>Email</dt><dd><?= e(user()['email']) ?></dd></div>
        </dl>
        <a class="link-button" href="<?= e(url('logout.php')) ?>">Sign out</a>
    </aside>

    <div class="profile-forms">
        <form id="profile-details" class="form-card" method="post" novalidate <?= $emailVerified && !$errors ? 'data-email-verified' : '' ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <div class="form-heading"><h2>Profile details</h2><p>Sign in with your roll number or email. Changing your email requires a code sent to your current inbox.</p></div>
            <?php render_account_fields($account, $errors, true); ?>
            <?php if ($pendingEmail): ?>
                <?php render_email_otp(user()['email'], 'email_code', $errors['email_code'] ?? ''); ?>
            <?php endif; ?>
            <div class="save-result <?= $errors ? 'field-error' : '' ?>" role="status" tabindex="-1"><?= e($errors ? implode(' ', array_diff_key($errors, ['email_code'=>true])) : $notice) ?></div>
            <button class="button" type="submit" <?= $pendingEmail ? 'data-otp-submit' : '' ?>><?= $pendingEmail ? 'Verify and save' : 'Save profile' ?></button>
            <?php if ($pendingEmail): ?><button class="button button-ghost" name="resend" value="1">Resend code</button><?php endif; ?>
        </form>

        <form class="form-card" method="post" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="form-heading"><h2>Change password</h2><p>Enter your current password, then choose and confirm a new one.</p></div>

            <?php if (!empty($passwordErrors['system'])): ?><p class="field-error" role="alert"><?= e($passwordErrors['system']) ?></p><?php endif; ?>

            <label>Current password
                <div class="password-field">
                    <input id="current-password" type="password" name="current_password" autocomplete="current-password" required>
                    <button type="button" data-toggle-password="current-password">Show</button>
                </div>
                <small class="field-error"><?= e($passwordErrors['current_password'] ?? '') ?></small>
            </label>
            <div class="form-row">
                <label>New password
                    <div class="password-field">
                        <input id="new-password" type="password" name="new_password" autocomplete="new-password" minlength="8" maxlength="72" required>
                        <button type="button" data-toggle-password="new-password">Show</button>
                    </div>
                    <small class="field-error"><?= e($passwordErrors['new_password'] ?? '') ?></small>
                </label>
                <label>Confirm new password
                    <div class="password-field">
                        <input id="confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="72" required>
                        <button type="button" data-toggle-password="confirm-password">Show</button>
                    </div>
                    <small class="field-error"><?= e($passwordErrors['confirm_password'] ?? '') ?></small>
                </label>
            </div>

            <button class="button" type="submit">Update password</button>
        </form>
    </div>
</section>
<script src="<?= e(url('assets/js/profile.js?v=3-otp')) ?>" defer></script>
<?php render_footer(); ?>
