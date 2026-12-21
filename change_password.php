<?php
// Legacy entry point kept for old bookmarks; password changes live in Profile.
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
redirect('profile.php');
