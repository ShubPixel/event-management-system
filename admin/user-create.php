<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
$account = account_input();
$role = post_text('role', 'user');
$errors = [];
if (is_post()) {
    verify_csrf();
    $errors = account_errors($account);
    if (!isset(assignable_roles()[$role])) $errors['role'] = 'You cannot assign this role.';
    $password = post_text('password');
    if (!valid_account_password($password)) $errors['password'] = 'Use a password of at least 8 characters, up to 72 bytes.';
    if ($password !== post_text('confirm_password')) $errors['confirm_password'] = 'Passwords do not match.';
    if (!$errors) {
        try {
            $statement = db()->prepare('INSERT INTO users (name, roll_number, college, email, password, role, is_super_admin)
                SELECT ?, ?, ?, ?, ?, ?, ? FROM users WHERE id=? AND role=? AND is_super_admin=?');
            $statement->execute([$account['name'], $account['roll_number'], $account['college'], $account['email'],
                password_hash($password, PASSWORD_DEFAULT), $role === 'user' ? 'user' : 'admin', (int)($role === 'super_admin'),
                user()['id'], 'admin', (int)is_super_admin()]);
            if (!$statement->rowCount()) {
                flash('error', 'Your access changed. Please sign in again.');
                redirect('admin/users.php');
            }
            flash('success', ACCOUNT_ROLES[$role] . ' account created.');
            redirect('admin/users.php');
        } catch (PDOException $exception) {
            $errors = account_save_errors($exception, $account);
        }
    }
    flash('error', 'Please correct the highlighted fields.');
}
$pageTitle = 'Create account';
render_header($pageTitle ?? null);
?>
<section class="page-head container"><a class="back-link" href="<?= e(url('admin/users.php')) ?>">← User management</a><span class="eyebrow">Admin / Accounts</span><h1>Create an account.</h1><p>Enter the account holder’s roll number and college details.</p></section>
<section class="container narrow section-tight">
    <form class="form-card" method="post" novalidate>
        <?= csrf_field() ?>
        <label>Account role<select name="role">
            <?php foreach (assignable_roles() as $value => $label): ?>
                <option value="<?= $value ?>" <?= $role === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select><small class="field-error"><?= e($errors['role'] ?? '') ?></small></label>
        <?php render_account_fields($account, $errors, $showPhone ?? false); ?>
        <div class="form-row"><label>Password<input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required><small class="field-error"><?= e($errors['password'] ?? '') ?></small></label><label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="72" required><small class="field-error"><?= e($errors['confirm_password'] ?? '') ?></small></label></div>
        <div class="form-actions"><a class="button button-ghost" href="<?= e(url('admin/users.php')) ?>">Cancel</a><button class="button" type="submit">Create account</button></div>
    </form>
</section>
<?php render_footer(); ?>
