<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login('user');

$eventId = filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT) ?: 0;
$errors = [];
$selectedEvent = null;
$alreadySubmitted = false;

if ($eventId) {
    $statement = db()->prepare("
        SELECT e.id, e.status, e.title, e.category, e.venue, e.starts_at, e.ends_at,
       r.id AS registration_id,
               f.id AS feedback_id,
               f.rating AS existing_rating,
               f.message AS existing_message
        FROM events e
        JOIN event_registrations r
          ON r.event_id = e.id
         AND r.user_id = ?
         AND r.interest_status = 'registered'
        LEFT JOIN feedback f
          ON f.event_id = e.id
         AND f.user_id = r.user_id
        WHERE e.id = ?
        LIMIT 1
    ");

    $statement->execute([user()['id'], $eventId]);
    $selectedEvent = $statement->fetch();

    if (!$selectedEvent) {
        flash(
            'error',
            'Feedback is available only for events you registered for.'
        );

        redirect('feedback.php');
    }

    $alreadySubmitted = !empty($selectedEvent['feedback_id']);

    if (event_live_state($selectedEvent) !== 'completed') {
        flash(
            'error',
            'Feedback opens after the event is completed.'
        );

        redirect('event-detail.php?id=' . $eventId);
    }

    if (is_post()) {
        verify_csrf();

        $rating = filter_input(
            INPUT_POST,
            'rating',
            FILTER_VALIDATE_INT
        );

        $message = trim(post_text('message'));

        if ($alreadySubmitted) {
            $errors[] =
                'You have already submitted feedback for this event.';
        } elseif (!$rating || $rating < 1 || $rating > 5) {
            $errors[] =
                'Please select a rating from 1 to 5 stars.';
        }

        if (
            mb_strlen($message) < 5 ||
            mb_strlen($message) > 2000
        ) {
            $errors[] =
                'Your feedback should be between 5 and 2000 characters.';
        }

        if (!$errors) {
            $check = db()->prepare("
                SELECT id
                FROM feedback
                WHERE event_id = ?
                  AND user_id = ?
                LIMIT 1
            ");

            $check->execute([
                $eventId,
                user()['id']
            ]);

            if ($check->fetch()) {
                $errors[] =
                    'You have already submitted feedback for this event.';

                $alreadySubmitted = true;
            } else {
                db()->prepare("
                    INSERT INTO feedback
                    (user_id, event_id, rating, message)
                    VALUES (?, ?, ?, ?)
                ")->execute([
                    user()['id'],
                    $eventId,
                    $rating,
                    $message
                ]);

                flash(
                    'success',
                    'Thank you! Your feedback has been submitted.'
                );

                redirect('feedback.php');
            }
        }
    }
}


$pendingStatement = db()->prepare("
    SELECT e.id,
           e.status,
           e.title,
           e.category,
           e.venue,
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

$pendingStatement->execute([user()['id']]);

$pendingEvents = array_values(
    array_filter(
        $pendingStatement->fetchAll(),
        static fn(array $event): bool =>
            event_live_state($event) === 'completed'
    )
);

$pageTitle = $selectedEvent
    ? 'Event feedback'
    : 'Feedback';

render_header($pageTitle);
?>

<section class="feedback-hero container">

    <span class="eyebrow">
        YOUR EXPERIENCE MATTERS
    </span>

    <h1>
        <?= $selectedEvent
            ? 'How was the event?'
            : 'Share your feedback' ?>
    </h1>

    <p>
        <?= $selectedEvent
            ? 'A quick rating and a few words help us make future events better.'
            : 'Tell us what you thought about the events you attended.' ?>
    </p>

</section>


<?php if ($selectedEvent && !$alreadySubmitted): ?>

<section class="container section-tight feedback-form-layout">

    <aside>

        <span>
            <?= e($selectedEvent['category']) ?>
        </span>

        <h3>
            <?= e($selectedEvent['title']) ?>
        </h3>

        <p>
            <?= date(
                'D, j M Y',
                strtotime($selectedEvent['starts_at'])
            ) ?>

            <br>

            <?= e($selectedEvent['venue']) ?>
        </p>

    </aside>


    <div class="form-card">

        <div class="form-heading">

            <h2>
                Rate your experience
            </h2>

            <p>
                Your response is saved to this event
                and can be viewed by the event team.
            </p>

        </div>


        <?php if ($errors): ?>

            <div
                class="flash flash-error"
                role="alert"
            >
                <?= e(implode(' ', $errors)) ?>
            </div>

        <?php endif; ?>


        <form
            method="post"
            id="feedback-form"
        >

            <?= csrf_field() ?>


            <fieldset class="rating-field">

                <legend>
                    Overall rating
                </legend>


                <div
                    aria-label="Choose a rating from 1 to 5 stars"
                >

                    <?php for ($star = 5; $star >= 1; $star--): ?>

                        <input
                            type="radio"
                            id="rating-<?= $star ?>"
                            name="rating"
                            value="<?= $star ?>"
                            <?= isset($_POST['rating']) &&
                                (int)$_POST['rating'] === $star
                                ? 'checked'
                                : '' ?>
                            required
                        >

                        <label
                            for="rating-<?= $star ?>"
                            title="<?= $star ?> star<?= $star > 1 ? 's' : '' ?>"
                            aria-label="<?= $star ?> star<?= $star > 1 ? 's' : '' ?>"
                        >
                            ★
                        </label>

                    <?php endfor; ?>

                </div>


                <small
                    class="field-help"
                    id="rating-text"
                >
                    Select a star to rate the event.
                </small>

            </fieldset>


            <label for="feedback-message">

                Your feedback

                <textarea
                    id="feedback-message"
                    name="message"
                    rows="7"
                    maxlength="2000"
                    minlength="5"
                    placeholder="What did you enjoy? What could we improve?"
                    required
                ><?= e(post_text('message')) ?></textarea>

                <small class="field-help">
                    5–2000 characters.
                </small>

            </label>


            <div class="form-actions">

                <a
                    class="button button-ghost"
                    href="<?= e(url('my-events.php')) ?>"
                >
                    Back
                </a>

                <button
                    class="button"
                    type="submit"
                >
                    Submit feedback →
                </button>

            </div>

        </form>

    </div>

</section>


<?php elseif ($selectedEvent && $alreadySubmitted): ?>

<section class="container section-tight narrow">

    <div class="form-card">

        <div class="rating-summary">

            <strong>
                <?= (int)$selectedEvent['existing_rating'] ?>/5
            </strong>

            <span>
                <?= str_repeat(
                    '★',
                    (int)$selectedEvent['existing_rating']
                ) ?><span><?= str_repeat(
                    '★',
                    5 - (int)$selectedEvent['existing_rating']
                ) ?></span>
            </span>

        </div>


        <h2>
            Feedback already received
        </h2>

        <p>
            Thanks for sharing your experience at
            <?= e($selectedEvent['title']) ?>.
        </p>


        <blockquote>
            <?= nl2br(
                e($selectedEvent['existing_message'])
            ) ?>
        </blockquote>


        <a
            class="button button-small"
            href="<?= e(url('feedback.php')) ?>"
        >
            Back to feedback
        </a>

    </div>

</section>


<?php else: ?>

<section class="container section-tight">

    <?php if ($pendingEvents): ?>

        <div class="section-heading">

            <div>

                <h2>
                    Events waiting for your review
                </h2>

                <p>
                    These completed events still need your feedback.
                </p>

            </div>

        </div>


        <div class="dashboard-list">

            <?php foreach ($pendingEvents as $event): ?>

                <div class="dashboard-event">

                    <span class="event-date">

                        <?= date(
                            'd',
                            strtotime($event['starts_at'])
                        ) ?>

                        <small>
                            <?= strtoupper(
                                date(
                                    'M',
                                    strtotime($event['starts_at'])
                                )
                            ) ?>
                        </small>

                    </span>


                    <div>

                        <h3>
                            <?= e($event['title']) ?>
                        </h3>

                        <p>
                            <?= e($event['venue']) ?>
                            ·
                            <?= date(
                                'D, g:i A',
                                strtotime($event['starts_at'])
                            ) ?>
                        </p>

                    </div>


                    <a
                        class="button button-small"
                        href="<?= e(
                            url(
                                'feedback.php?event_id=' .
                                $event['id']
                            )
                        ) ?>"
                    >
                        Rate event
                    </a>

                </div>

            <?php endforeach; ?>

        </div>


    <?php else: ?>

        <div class="form-card narrow">

            <div class="feedback-signal">
                ★
            </div>

            <h2>
                You're all caught up
            </h2>

            <p>
                Once you attend a registered event and it is completed,
                you'll be able to leave a rating and feedback here.
            </p>

            <a
                class="button button-small"
                href="<?= e(url('events.php')) ?>"
            >
                Explore events →
            </a>

        </div>

    <?php endif; ?>

</section>

<?php endif; ?>


<?php render_footer(); ?>