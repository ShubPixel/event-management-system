<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');
$search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$sort = $_GET['sort'] ?? 'newest';
$sortSql = match ($sort) {
    'name' => 'u.name ASC', 'uid' => 'u.id ASC',
    'college' => 'u.college ASC', 'email' => 'u.email ASC',
    'oldest' => 'u.created_at ASC', default => 'u.created_at DESC',
};
$params = [];
$where = '1=1';
if ($search !== '') {
    $where .= ' AND (u.name LIKE ? OR u.roll_number LIKE ? OR CONCAT("EMS-", LPAD(u.id,8,"0")) LIKE ? OR u.college LIKE ? OR u.email LIKE ?)';
    $params = array_fill(0, 5, '%' . $search . '%');
}
$count = db()->prepare("SELECT COUNT(*) FROM users u WHERE {$where}");
$count->execute($params);
$total = (int)$count->fetchColumn();
$page = max(1, min((int)ceil($total / 30), filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1));
$offset = ($page - 1) * 30;
$statement = db()->prepare("SELECT u.id, u.name, u.roll_number, u.college, u.email, u.phone, u.role, u.is_super_admin, u.photo_path, u.created_at, b.ban_start, b.ban_end,
        (SELECT COUNT(*) FROM event_registrations r WHERE r.user_id = u.id AND r.interest_status='registered') AS registration_count
    FROM users u LEFT JOIN user_bans b ON b.user_id=u.id WHERE {$where} ORDER BY {$sortSql}, u.id ASC LIMIT 30 OFFSET {$offset}");
$statement->execute($params);
$users = $statement->fetchAll();
$more = $offset + count($users) < $total;
$pageLink = fn(int $number) => '?' . http_build_query(['q'=>$search, 'sort'=>$sort, 'page'=>$number]);
$pageTitle = 'Manage users';
render_header($pageTitle ?? null);
?>
<section class="dashboard-head container"><div><span class="eyebrow">Admin / Users</span><h1>User management.</h1><p>Manage accounts and access.</p></div><a class="button" href="<?= e(url('admin/user-create.php')) ?>">+ Create account</a></section>
<section class="container section-tight">
    <form class="toolbar" method="get">
        <label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search name, roll number, UID, college or email" aria-label="Search accounts"></label>
        <label class="sort-box">Sort by<select name="sort" onchange="this.form.submit()">
            <?php foreach (['newest' => 'Newest', 'oldest' => 'Oldest', 'name' => 'Name', 'uid' => 'UID', 'college' => 'College', 'email' => 'Email'] as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></label><button class="button button-small" type="submit">Search</button>
    </form>
    <p><?= $search === '' ? 'Total users' : 'Matching users' ?>: <strong><?= $total ?></strong><?php if ($total > 30): ?> · Showing <?= $offset + 1 ?>–<?= $offset + count($users) ?><?php endif; ?></p>
    <div class="table-wrap"><table><thead><tr><th>Name / UID</th><th>College</th><th>Contact</th><th>Role</th><th>Event registrations</th><th>Joined</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($users as $account):
        $status = ban_status($account);
        $self = (int)$account['id'] === (int)user()['id'];
        $editable = $self || can_manage_account($account);
        $editUrl = url($self ? 'profile.php' : 'admin/user-edit.php?id=' . $account['id']);
    ?>
        <tr>
            <td>
                <div class="user-cell">
                    <?= avatar_html($account, 'user-thumb') ?>
                    <div><strong><?php if ($editable): ?><a href="<?= e($editUrl) ?>"><?= e($account['name']) ?></a><?php else: ?><?= e($account['name']) ?><?php endif; ?></strong><small><?= e($account['roll_number']) ?></small><small>UID: <?= e(account_uid((int)$account['id'])) ?></small></div>
                </div>
            </td>
            <td><?= e($account['college'] ?: 'Not added yet') ?></td>
            <td><?= e($account['email']) ?><small><?= e($account['phone'] ?: 'No phone added') ?></small></td>
            <td><span class="<?= e(status_class($account['role'])) ?>"><?= e(ACCOUNT_ROLES[account_role($account)]) ?></span>
                <?php if ($status === 'Banned'): ?><small class="link-danger">Banned until <?= date('d M Y H:i T', (int)$account['ban_end']) ?></small>
                <?php elseif ($status === 'Scheduled'): ?><small>Ban starts <?= date('d M Y H:i T', (int)$account['ban_start']) ?></small><?php endif; ?>
            </td>
            <td><?= (int)$account['registration_count'] ?></td>
            <td><?= date('d M Y', strtotime($account['created_at'])) ?></td>
            <td><div class="actions">
                <?php if ($editable): ?><a href="<?= e($editUrl) ?>">Edit</a><?php else: ?><small>Protected</small><?php endif; ?>
                <?php if ($editable && !$self): ?>
                    <?php $manage = url('admin/user-action.php?id=' . $account['id']); ?>
                    <?php if (is_super_admin()): ?><a href="<?= e($manage) ?>"><?= $status === 'Active' ? 'Ban' : ($status === 'Banned' ? 'Unban' : 'Manage ban') ?></a><?php endif; ?>
                    <a class="link-danger" href="<?= e($manage . '&delete=1#delete') ?>">Delete</a>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="7" class="table-empty">No accounts found.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($page > 1 || $more): ?>
    <nav class="form-actions" aria-label="User pages">
        <?php if ($page > 1): ?><a class="button button-ghost" href="<?= e($pageLink($page - 1)) ?>">Previous</a><?php endif; ?>
        Page <?= $page ?>
        <?php if ($more): ?><a class="button" href="<?= e($pageLink($page + 1)) ?>">Next</a><?php endif; ?>
    </nav>
    <?php endif; ?>
</section>
<?php render_footer(); ?>
