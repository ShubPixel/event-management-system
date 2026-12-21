<?php
// Legacy entry point kept for old bookmarks; deletion is handled by the admin console.
require_once __DIR__ . '/includes/bootstrap.php';
require_login('admin');
redirect('admin/events.php');
