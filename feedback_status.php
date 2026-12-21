<?php

require_once __DIR__ . '/includes/bootstrap.php';

header(
    'Content-Type: application/json; charset=utf-8'
);

header(
    'Cache-Control: no-store, max-age=0'
);


if (
    !logged_in() ||
    user()['role'] !== 'user'
) {

    echo json_encode([
        'feedback_url' => null
    ], JSON_UNESCAPED_SLASHES);

    exit;
}


$statement = db()->prepare("
    SELECT e.id,
           e.title,
           e.starts_at,
           e.ends_at
    FROM event_registrations r
    JOIN events e
      ON e.id = r.event_id
    LEFT JOIN feedback f
      ON f.event_id = e.id
     AND f.user_id = r.user_id
    WHERE r.user_id = ?
      AND r.interest_status = 'registered'
      AND f.id IS NULL
    ORDER BY e.ends_at DESC
");

$statement->execute([
    user()['id']
]);


$feedbackUrl = null;


foreach ($statement->fetchAll() as $event) {

    if (
        event_live_state($event) === 'completed'
    ) {

        $feedbackUrl = url(
            'feedback.php?event_id=' .
            $event['id'] .
            '&completed=1'
        );

        break;
    }
}


echo json_encode([
    'feedback_url' => $feedbackUrl
], JSON_UNESCAPED_SLASHES);