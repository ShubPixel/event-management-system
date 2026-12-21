<?php
// Legacy entry point kept for old bookmarks; the admin console owns this view.
require_once __DIR__ . '/includes/bootstrap.php';
require_login('admin');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
redirect('admin/registrations.php' . ($id ? '?event_id=' . $id : ''));
