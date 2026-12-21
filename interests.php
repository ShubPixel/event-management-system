<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login('user');
$interests = is_post() ? interest_input() : selected_interests((int)user()['id']);
if (is_post()) {
    verify_csrf();
    db()->beginTransaction();
    try { save_interests((int)user()['id'], $interests); db()->commit(); }
    catch (Throwable $exception) { db()->rollBack(); throw $exception; }
    flash('success', 'Interests updated. Your recommendations are ready.');
    redirect('user-dashboard.php');
}
$pageTitle = 'Your interests';
render_header($pageTitle ?? null);
?>
<section class="page-head container"><span class="eyebrow">Personalise</span><h1>What interests you?</h1><p>Choose the topics you enjoy.</p></section>
<section class="container narrow section-tight"><form class="form-card" method="post"><?= csrf_field() ?><?php render_interest_fields($interests ?? []); ?><button class="button" type="submit">Save interests</button></form></section>
<?php render_footer(); ?>
