<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login('admin');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$editing = (bool)$id;
$errors = [];
$event = [
    'title' => '',
    'category' => 'Community',
    'description' => '',
    'venue' => '',
    'starts_at' => '',
    'ends_at' => '',
    'capacity' => 50,
    'image_path' => null,
    'status' => 'draft',
];

if ($editing) {
    $statement = db()->prepare('SELECT * FROM events WHERE id = ?');
    $statement->execute([$id]);
    $event = $statement->fetch();
    if (!$event) {
        flash('error', 'Event not found.');
        redirect('admin/events.php');
    }
    $event['starts_at'] = date('Y-m-d\TH:i', strtotime($event['starts_at']));
    $event['ends_at'] = date('Y-m-d\TH:i', strtotime($event['ends_at']));
}

$originalImagePath = $event['image_path'] ?? null;

if (is_post()) {
    verify_csrf();
    foreach (['title', 'category', 'description', 'venue', 'starts_at', 'ends_at', 'capacity', 'status'] as $key) {
        $event[$key] = trim((string)($_POST[$key] ?? ''));
    }

    if (mb_strlen($event['title']) < 3 || mb_strlen($event['title']) > 160) $errors['title'] = 'Title must be between 3 and 160 characters.';
    if (mb_strlen($event['description']) < 20 || mb_strlen($event['description']) > 5000) $errors['description'] = 'Description must be between 20 and 5,000 characters.';
    if (mb_strlen($event['venue']) < 3 || mb_strlen($event['venue']) > 180) $errors['venue'] = 'Venue must be between 3 and 180 characters.';
    if (!valid_date($event['starts_at'])) $errors['starts_at'] = 'Enter a valid start date and time.';
    if (!valid_date($event['ends_at'])) $errors['ends_at'] = 'Enter a valid end date and time.';
    if (valid_date($event['starts_at']) && valid_date($event['ends_at']) && strtotime($event['ends_at']) <= strtotime($event['starts_at'])) $errors['ends_at'] = 'End time must be after the start time.';
    if (filter_var($event['capacity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) === false) $errors['capacity'] = 'Capacity must be between 1 and 100,000.';
    if (!in_array($event['status'], ['draft', 'published', 'completed'], true)) $errors['status'] = 'Choose a valid status.';

    if (!in_array($event['category'], event_categories(), true)) $errors['category'] = 'Choose a category.';

    $imageError = validate_event_image_upload($_FILES['event_image'] ?? null);
    if ($imageError) $errors['event_image'] = $imageError;

    if (!$errors) {
        $uploadedImagePath = null;
        $finalImagePath = $originalImagePath;
        if (isset($_FILES['event_image']) && ($_FILES['event_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            // Create the table before the transaction; DDL would commit it early.
            event_images_table();
        }
        try {
            db()->beginTransaction();
            if ($editing) {
                $lock = db()->prepare('SELECT id FROM events WHERE id = ? FOR UPDATE');
                $lock->execute([$id]);
                if (!$lock->fetch()) throw new RuntimeException('Event no longer exists.');
                $count = db()->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id = ? AND interest_status = 'registered'");
                $count->execute([$id]);
                if ((int)$event['capacity'] < (int)$count->fetchColumn()) {
                    throw new RuntimeException('Capacity cannot be lower than confirmed registrations.');
                }
            }
            if (isset($_FILES['event_image']) && ($_FILES['event_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $uploadedImagePath = store_event_image($_FILES['event_image']);
                $finalImagePath = $uploadedImagePath;
            } elseif (!empty($_POST['remove_image'])) {
                $finalImagePath = null;
            }

            $start = date('Y-m-d H:i:s', strtotime($event['starts_at']));
            $end = date('Y-m-d H:i:s', strtotime($event['ends_at']));
            if ($editing) {
                $statement = db()->prepare('UPDATE events SET title = ?, category = ?, description = ?, venue = ?, starts_at = ?, ends_at = ?, capacity = ?, image_path = ?, status = ? WHERE id = ?');
                $statement->execute([$event['title'], $event['category'], $event['description'], $event['venue'], $start, $end, (int)$event['capacity'], $finalImagePath, $event['status'], $id]);
                flash('success', $event['status'] === 'completed' ? 'Event updated and feedback is now open to registered attendees.' : 'Event updated successfully.');
            } else {
                $statement = db()->prepare('INSERT INTO events (title, category, description, venue, starts_at, ends_at, capacity, image_path, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $statement->execute([$event['title'], $event['category'], $event['description'], $event['venue'], $start, $end, (int)$event['capacity'], $finalImagePath, $event['status'], user()['id']]);
                $id = (int)db()->lastInsertId();
                flash('success', $event['status'] === 'completed' ? 'Event created as completed; feedback is open.' : 'Event created successfully.');
            }

            db()->commit();
            if ($originalImagePath && $originalImagePath !== $finalImagePath) {
                delete_event_image($originalImagePath);
            }
            redirect('admin/event-view.php?id=' . $id);
        } catch (Throwable $exception) {
            if (db()->inTransaction()) db()->rollBack();
            if ($uploadedImagePath) delete_event_image($uploadedImagePath);
            $errors['event_image'] = $exception instanceof RuntimeException && !($exception instanceof PDOException) ? $exception->getMessage() : 'The event could not be saved. Check your database upgrade.';
        }
    }
}

if (is_post() && $errors) flash('error', 'Please correct the highlighted fields.');
$pageTitle = $editing ? 'Edit event' : 'Add event';
render_header($pageTitle ?? null);
?>
<section class="page-head container"><a class="back-link" href="<?= e(url('admin/events.php')) ?>">← Event management</a><span class="eyebrow"><?= $editing ? 'Edit record' : 'New record' ?></span><h1><?= $editing ? 'Refine this event.' : 'Create an event.' ?></h1></section>
<section class="container narrow-wide section-tight">
    <form class="form-card event-editor" method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="form-row">
            <label class="span-two">Event title<input name="title" value="<?= e($event['title']) ?>" required><small class="field-error"><?= e($errors['title'] ?? '') ?></small></label>
            <label class="span-two">Category<select name="category"><?php foreach (event_categories() as $category): ?><option value="<?= e($category) ?>" <?= $event['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?></select><small class="field-error"><?= e($errors['category'] ?? '') ?></small></label>
            <label class="span-two">Description<textarea name="description" rows="6" required><?= e($event['description']) ?></textarea><small class="field-error"><?= e($errors['description'] ?? '') ?></small></label>
            <label class="span-two">Venue<input name="venue" value="<?= e($event['venue']) ?>" required><small class="field-error"><?= e($errors['venue'] ?? '') ?></small></label>

            <div class="span-two image-upload-panel">
                <div>
                    <span class="field-label">Event cover image</span>
                    <p>JPG, PNG or WebP · maximum 5 MB · landscape images work best.</p>
                    <label class="file-drop" for="event-image"><input id="event-image" type="file" name="event_image" accept="image/jpeg,image/png,image/webp" data-image-input><span><b>Choose an image</b><small>or drag a file here</small></span></label>
                    <small class="field-error"><?= e($errors['event_image'] ?? '') ?></small>
                    <?php if ($originalImagePath): ?><label class="remove-image"><input type="checkbox" name="remove_image" value="1"> Remove the current image</label><?php endif; ?>
                </div>
                <div class="image-preview" data-image-preview>
                    <?php if (event_image_url($originalImagePath)): ?><img src="<?= e(event_image_url($originalImagePath)) ?>" alt="Current event cover"><?php else: ?><span><b>Preview</b><small>Your event image will appear here</small></span><?php endif; ?>
                </div>
            </div>

            <label>Starts at<input type="datetime-local" name="starts_at" value="<?= e($event['starts_at']) ?>" required><small class="field-error"><?= e($errors['starts_at'] ?? '') ?></small></label>
            <label>Ends at<input type="datetime-local" name="ends_at" value="<?= e($event['ends_at']) ?>" required><small class="field-error"><?= e($errors['ends_at'] ?? '') ?></small></label>
            <label>Capacity<input type="number" name="capacity" min="1" max="100000" value="<?= e((string)$event['capacity']) ?>" required><small class="field-error"><?= e($errors['capacity'] ?? '') ?></small></label>
            <label>Workflow status<select name="status"><option value="draft" <?= $event['status'] === 'draft' ? 'selected' : '' ?>>Pending</option><option value="published" <?= $event['status'] === 'published' ? 'selected' : '' ?>>Approved</option><option value="completed" <?= $event['status'] === 'completed' ? 'selected' : '' ?>>Completed — open feedback</option></select><small class="field-help">Completed immediately activates feedback for registered attendees.</small><small class="field-error"><?= e($errors['status'] ?? '') ?></small></label>
        </div>
        <div class="form-actions"><a class="button button-ghost" href="<?= e(url('admin/events.php')) ?>">Cancel</a><button class="button" type="submit"><?= $editing ? 'Save changes' : 'Create event' ?></button></div>
    </form>
</section>
<?php render_footer(); ?>
