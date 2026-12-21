<?php
// Legacy entry point kept for old bookmarks; the current editor lives in admin/.
require_once __DIR__ . '/includes/bootstrap.php';
require_login('admin');
redirect('admin/event-form.php');
