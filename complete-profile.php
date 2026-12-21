<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
header('Cache-Control: no-store');

$current = user();
$missing = account_field_errors($current);
if (!$missing) redirect('dashboard.php');

$uid = (int)$current['id'];
$defaults = $current;
if (temporary_roll_number($current['roll_number'])) {
    $defaults['roll_number'] = '';
    $defaults['name'] = $_SESSION['profile_name'] ?? $current['name'];
}
$account = account_input($defaults);
$lockEmail = !isset($missing['email']);
if ($lockEmail) $account['email'] = $current['email'];
$errors = [];

if (is_post()) {
    verify_csrf();
    $errors = account_errors($account, $uid);
    if (!$errors) {
        try {
            $save = db()->prepare('UPDATE users SET name=?, roll_number=?, college=?, email=?, phone=?
                WHERE id=? AND email=? AND roll_number=?');
            $save->execute([$account['name'], $account['roll_number'], $account['college'], $account['email'],
                $account['phone'] === '' ? null : $account['phone'], $uid, $current['email'], $current['roll_number']]);
            refresh_session_user();
            require_login();
            if (!account_field_errors(user())) {
                $destination = account_destination(user(), $_SESSION['profile_next'] ?? '');
                unset($_SESSION['profile_next'], $_SESSION['profile_name']);
                session_regenerate_id(true);
                flash('success', 'Profile complete. Welcome, ' . user()['name'] . '!');
                redirect($destination);
            }
            $errors['system'] = 'Your account details changed. Refresh this page and try again.';
        } catch (PDOException $error) {
            $errors = (int)($error->errorInfo[1] ?? 0) === 1062
                ? account_save_errors($error, $account, $uid)
                : ['system' => 'Could not save your profile. Please try again.'];
        }
    }
}
render_header('Complete your profile');
?>
<section class="auth-shell auth-shell-compact container">
    <div class="auth-copy">
        <span class="eyebrow">Account setup</span>
        <h1>Complete your profile.</h1>
        <p>Check your details and fill in the missing fields to continue. Your roll number and college help organisers identify you at check-in.</p>
    </div>
    <form class="form-card" method="post">
        <?= csrf_field() ?>
        <div class="dashboard-identity">
            <?= avatar_html($current) ?>
            <div class="form-heading"><h2>Your details</h2><p>Only your phone number is optional.</p></div>
        </div>
        <?php if ($errors): ?><p role="alert" class="field-error"><?= e($errors['system'] ?? 'Please correct the highlighted fields.') ?></p><?php endif; ?>
        <?php render_account_fields($account, $errors, true, $lockEmail); ?>
        <button class="button button-full" type="submit">Save and continue</button>
    </form>
</section>
<?php render_footer(); ?>
