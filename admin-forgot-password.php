<?php
// Admin recovery uses the same verified OTP flow, scoped to administrator accounts.
$resetRole = 'admin';
require __DIR__ . '/forgot-password.php';
