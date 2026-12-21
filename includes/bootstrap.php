<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/moderation.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/views.php';

date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Kolkata');

// Refresh account details and permissions, including sessions from older versions.
refresh_session_user();

// Enforce completion on direct requests and existing sessions, including POST actions.
if (logged_in() && account_field_errors(user())
    && !in_array(basename($_SERVER['SCRIPT_FILENAME']), ['complete-profile.php', 'avatar.php', 'privacy.php', 'logout.php'], true)) {
    redirect('complete-profile.php');
}
