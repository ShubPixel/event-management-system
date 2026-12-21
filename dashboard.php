<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
redirect(user()['role'] === 'admin' ? 'admin/dashboard.php' : 'user-dashboard.php');
