<?php
// Legacy entry point kept for old bookmarks; the current editor lives in admin/.
require_once __DIR__ . '/includes/bootstrap.php';
require_login('admin');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
redirect('admin/event-form.php' . ($id ? '?id=' . $id : ''));
