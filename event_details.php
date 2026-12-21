<?php
// Legacy entry point kept for old bookmarks and shared links.
require_once __DIR__ . '/includes/bootstrap.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
redirect($id ? 'event-detail.php?id=' . $id : 'events.php');
