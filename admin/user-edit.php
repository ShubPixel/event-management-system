<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');


$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if ($id === (int)user()['id']) redirect('profile.php');
$statement = db()->prepare('SELECT id, name, roll_number, college, email, phone, role, is_super_admin, photo_path, created_at FROM users WHERE id = ?');
$statement->execute([$id]);
$account = $statement->fetch();
if (!$account) {
    flash('error', 'User not found.');
    redirect('admin/users.php');
}

if (!can_manage_account($account)) {
    flash('error', 'You cannot manage this account.');
    redirect('admin/users.php');
}
$role = account_role($account);
$errors = [];
if (is_post()) {
    verify_csrf();
    $account = array_merge($account, account_input($account));
    $role = post_text('role');

    $errors = account_errors($account, $id);
    if (!isset(assignable_roles()[$role])) {
        $errors['role'] = 'You cannot assign this role.';
    }

    if (!$errors) {
        try {
            db()->beginTransaction();
            lock_managed_account($id);
            db()->prepare('UPDATE users SET name = ?, roll_number = ?, college = ?, email = ?, phone = ?, role = ?, is_super_admin = ? WHERE id = ?')
                ->execute([
                    $account['name'],
                    $account['roll_number'],
                    $account['college'],
                    $account['email'],
                    $account['phone'] !== '' ? $account['phone'] : null,
                    $role === 'user' ? 'user' : 'admin',
                    (int)($role === 'super_admin'),
                    (int)$id,
                ]);
            update_photo($id);
            db()->commit();
            flash('success', 'Account updated.');
            redirect('admin/users.php');
        } catch (DomainException $exception) {
            if (db()->inTransaction()) db()->rollBack();
            flash('error', $exception->getMessage());
            redirect('admin/users.php');
        } catch (PDOException $exception) {
            if (db()->inTransaction()) db()->rollBack();
            $errors = account_save_errors($exception, $account, (int)$id);
        } catch (RuntimeException $exception) {
            if (db()->inTransaction()) db()->rollBack();
            $errors['profile_photo'] = $exception->getMessage();
        }
    }
    flash('error', 'Please correct the highlighted fields.');
}

$pageTitle = 'Edit account';
render_header($pageTitle);
?>
<section class="page-head container">
    <a class="back-link" href="<?= e(url('admin/users.php')) ?>">User management</a>
    <span class="eyebrow">Account record</span>
    <h1>Edit account.</h1>
    <p>Update the name, roll number, college, access and profile photo for this account.</p>
    <?php if (is_super_admin()): ?>
        <a class="text-link" href="<?= e(url('admin/user-action.php?id=' . $id)) ?>">Manage bans or permanently delete this account</a>
    <?php endif; ?>
</section>
<section class="container narrow section-tight">
    <form class="form-card" method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="edit-account-head">
            <?php render_photo_picker($account); ?>
            <div>
                <strong><?= e($account['name']) ?></strong>
                <small>UID: <?= e(account_uid((int)$account['id'])) ?></small>
                <small id="upload-name">JPG, PNG or WebP · max 2 MB</small>
                <?php if (avatar_token($account['photo_path'] ?? null)): ?>
                    <label class="remove-image"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>
                <?php endif; ?>
                <small class="field-error"><?= e($errors['profile_photo'] ?? '') ?></small>
            </div>
        </div>

        <script>
        document.querySelector('.photo-camera input').addEventListener('change', event => {
            const file = event.target.files[0];
            if (!file) return;
            document.getElementById('upload-name').textContent = file.name + ' · Save changes to apply';
            const remove = event.target.form.elements.remove_photo;
            if (remove) remove.checked = false;
        });
        </script>
        <?php render_account_fields($account, $errors, true); ?>

        <label>Role
            <select name="role">
                <?php foreach (assignable_roles() as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $role === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <small class="field-error"><?= e($errors['role'] ?? '') ?></small>
        </label>

        <div class="form-actions">
            <a class="button button-ghost" href="<?= e(url('admin/users.php')) ?>">Cancel</a>
            <button class="button" type="submit">Save changes</button>
        </div>
    </form>
</section>
<?php render_footer(); ?>
