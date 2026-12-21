<?php
declare(strict_types=1);

// General helpers and session setup
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax',
        'cookie_secure' => $https, 'use_strict_mode' => true]);
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    $configured = getenv('APP_URL');
    if ($configured) {
        $base = rtrim($configured, '/');
    } else {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $base = str_contains($script, '/admin/') ? dirname(dirname($script)) : dirname($script);
        // dirname() returns a backslash on Windows; normalise before building URLs.
        $base = str_replace('\\', '/', $base);
        $base = ($base === '/' || $base === '.' || $base === '\\') ? '' : rtrim($base, '/');
    }
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function pull_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh the page, and try again.');
    }
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function valid_date(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    return $date && $date->format('Y-m-d\TH:i') === $value;
}

function status_label(string $status): string
{
    return match ($status) {
        'draft' => 'Pending',
        'published' => 'Approved',
        'pending' => 'Pending',
        'upcoming' => 'Upcoming',
        'ongoing' => 'Ongoing',
        'completed' => 'Completed',
        'interested' => 'Interested',
        'registered' => 'Registered',
        'cancelled' => 'Cancelled',
        default => ucfirst($status),
    };
}

function event_live_state(array $event): string
{
    if (($event['status'] ?? 'draft') === 'draft') {
        return 'pending';
    }

    if (($event['status'] ?? '') === 'completed') {
        return 'completed';
    }

    // Fail safely when a custom query does not include both schedule fields.
    if (empty($event['starts_at']) || empty($event['ends_at'])) {
        return 'upcoming';
    }

    $now = time();
    $startsAt = strtotime((string)$event['starts_at']);
    $endsAt = strtotime((string)$event['ends_at']);

    if ($now >= $endsAt) {
        return 'completed';
    }
    if ($now >= $startsAt && $now < $endsAt) {
        return 'ongoing';
    }
    return 'upcoming';
}

function event_iso(string $date): string
{
    return date(DATE_ATOM, strtotime($date));
}

function event_image_token(?string $path): ?string
{
    if (!$path || !preg_match('#^uploads/events/([a-f0-9]{32})\.(?:jpg|png|webp)$#', $path, $match)) {
        return null;
    }
    return $match[1];
}

function event_image_url(?string $path): ?string
{
    $token = event_image_token($path);
    if ($token === null) {
        return null;
    }
    // Images stored before the move to the database stay available from disk.
    if (is_file(dirname(__DIR__) . '/' . $path)) {
        return url($path);
    }
    return url('event-image.php?t=' . rawurlencode($path));
}

function validate_event_image_upload(?array $file): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return 'The image could not be uploaded. Try a smaller JPG, PNG or WebP file.';
    }
    if (($file['size'] ?? 0) < 1 || $file['size'] > 5 * 1024 * 1024) {
        return 'The event image must be smaller than 5 MB.';
    }
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return 'The uploaded image is invalid.';
    }
    if (!class_exists('finfo')) {
        return 'Image uploads require the PHP fileinfo extension to be enabled.';
    }

    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $dimensions = @getimagesize($file['tmp_name']);
    if (!in_array($mime, $allowed, true) || !$dimensions) {
        return 'Only genuine JPG, PNG and WebP images are allowed.';
    }
    if ($dimensions[0] > 12000 || $dimensions[1] > 12000) {
        return 'The image dimensions are too large.';
    }
    return null;
}

function event_images_table(): void
{
    static $ready = false;
    // DDL commits any open transaction, so never run it mid-transaction.
    if ($ready || db()->inTransaction()) {
        return;
    }
    db()->exec('CREATE TABLE IF NOT EXISTS event_images (
        id CHAR(32) NOT NULL PRIMARY KEY,
        mime VARCHAR(30) NOT NULL,
        content MEDIUMBLOB NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB');
    $ready = true;
}

function store_event_image(array $file): string
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$extension) {
        throw new RuntimeException('Unsupported event image type.');
    }

    $content = file_get_contents($file['tmp_name']);
    if ($content === false || $content === '') {
        throw new RuntimeException('The event image could not be read.');
    }

    event_images_table();
    $token = bin2hex(random_bytes(16));
    $statement = db()->prepare('INSERT INTO event_images (id, mime, content) VALUES (?, ?, ?)');
    $statement->bindValue(1, $token);
    $statement->bindValue(2, $mime);
    $statement->bindValue(3, $content, PDO::PARAM_LOB);
    $statement->execute();

    return 'uploads/events/' . $token . '.' . $extension;
}

function delete_event_image(?string $path): void
{
    $token = event_image_token($path);
    if ($token === null) {
        return;
    }
    // Remove a legacy file on disk when the same image was stored locally.
    $absolutePath = dirname(__DIR__) . '/' . $path;
    if (is_file($absolutePath)) {
        @unlink($absolutePath);
    }
    try {
        $statement = db()->prepare('DELETE FROM event_images WHERE id = ?');
        $statement->execute([$token]);
    } catch (PDOException $exception) {
        // Older databases without the table have nothing to clean up.
    }
}

// Profile photos are stored in MySQL so they survive redeploys on ephemeral hosts.
function avatar_token(?string $path): ?string
{
    if (!$path || !preg_match('#^avatars/([a-f0-9]{32})\.(?:jpg|png|webp)$#', $path, $match)) {
        return null;
    }
    return $match[1];
}

function avatar_url(?string $path): ?string
{
    $token = avatar_token($path);
    return $token === null ? null : url('avatar.php?t=' . $token);
}

function avatar_initials(string $name): string
{
    $name = trim($name);
    return mb_strtoupper(mb_substr($name === '' ? '?' : $name, 0, 1));
}

// Renders a round avatar: the uploaded photo when present, otherwise initials.
function avatar_html(?array $account, string $class = 'avatar'): string
{
    $account = $account ?? [];
    $name = (string)($account['name'] ?? '');
    $url = avatar_url($account['photo_path'] ?? null);
    if ($url !== null) {
        return '<span class="' . e($class) . '"><img src="' . e($url) . '" alt="" loading="lazy" decoding="async"></span>';
    }
    return '<span class="' . e($class) . '">' . e(avatar_initials($name)) . '</span>';
}

/**
 * Validate and store a profile photo for the given user.
 * Returns the stored photo path, or null when no file was submitted.
 *
 * @throws RuntimeException when the file is not a usable image.
 */
function save_user_photo(int $userId, array $file): ?string
{
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The photo could not be uploaded. Try a smaller JPG, PNG or WebP file.');
    }
    if (($file['size'] ?? 0) < 1 || $file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('The photo must be smaller than 2 MB.');
    }
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The uploaded photo is invalid.');
    }
    $content = file_get_contents($file['tmp_name']);
    if ($content === false) throw new RuntimeException('The photo could not be read.');
    return store_photo_bytes($userId, $content);
}

// Both uploads and Google imports use the same validation and database storage.
function store_photo_bytes(int $userId, string $content): string
{
    if ($content === '' || strlen($content) > 2 * 1024 * 1024) {
        throw new RuntimeException('Choose a non-empty photo up to 2 MB.');
    }
    if (!class_exists('finfo')) {
        throw new RuntimeException('Image uploads require the PHP fileinfo extension.');
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($content);
    $dimensions = @getimagesizefromstring($content);
    if (!isset($allowed[$mime]) || !$dimensions || $dimensions['mime'] !== $mime) {
        throw new RuntimeException('Only genuine JPG, PNG or WebP images are allowed.');
    }
    if ($dimensions[0] > 4000 || $dimensions[1] > 4000) {
        throw new RuntimeException('Photo dimensions must not exceed 4000x4000 pixels.');
    }

    $token = bin2hex(random_bytes(16));
    $pdo = db();
    $pdo->prepare('DELETE FROM user_photos WHERE user_id = ?')->execute([$userId]);
    $insert = $pdo->prepare('INSERT INTO user_photos (user_id, token, mime, content) VALUES (?, ?, ?, ?)');
    $insert->bindValue(1, $userId, PDO::PARAM_INT);
    $insert->bindValue(2, $token);
    $insert->bindValue(3, $mime);
    $insert->bindValue(4, $content, PDO::PARAM_LOB);
    $insert->execute();
    $path = 'avatars/' . $token . '.' . $allowed[$mime];
    $pdo->prepare('UPDATE users SET photo_path = ? WHERE id = ?')->execute([$path, $userId]);
    return $path;
}

// The caller owns the transaction for the complete account edit.
function update_photo(int $id): void
{
    if (!empty($_POST['remove_photo'])) {
        db()->prepare('DELETE FROM user_photos WHERE user_id = ?')->execute([$id]);
        // NULL means no choice yet; an empty path preserves an explicit removal.
        db()->prepare("UPDATE users SET photo_path = '' WHERE id = ?")->execute([$id]);
    } elseif (isset($_FILES['profile_photo'])) {
        save_user_photo($id, $_FILES['profile_photo']);
    }
}

function status_class(string $status): string
{
    return 'status status-' . preg_replace('/[^a-z-]/', '', strtolower($status));
}

function excerpt(string $text, int $length = 120): string
{
    return mb_strlen($text) <= $length ? $text : mb_substr($text, 0, $length - 1) . '…';
}

// Authentication and route permissions
function user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function logged_in(): bool
{
    return isset($_SESSION['user']);
}

function require_login(?string $role = null): void
{
    if (!logged_in()) {
        flash('error', 'Please sign in to continue.');
        redirect($role === 'admin' ? 'admin-login.php' : 'login.php');
    }

    if ($role !== null && user()['role'] !== $role) {
        flash('error', 'You do not have permission to view that page.');
        redirect('dashboard.php');
    }
}

function guest_only(): void
{
    if (logged_in()) {
        redirect('dashboard.php');
    }
}

function refresh_session_user(): void
{
    if (!logged_in()) {
        return;
    }
    $statement = db()->prepare('SELECT u.id, name, roll_number, college, email, phone, role, is_super_admin, password, photo_path, created_at,
        b.ban_start, b.ban_end FROM users u LEFT JOIN user_bans b ON b.user_id=u.id WHERE u.id = ?');
    $statement->execute([user()['id']]);
    $fresh = $statement->fetch();
    if ($fresh && ban_status($fresh) === 'Banned') {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('error', ban_notice($fresh));
        redirect($fresh['role'] === 'admin' ? 'admin-login.php' : 'login.php');
    }
    if ($fresh && hash_equals($_SESSION['auth_version'] ?? '', auth_version($fresh))) {
        unset($fresh['password']);
        $_SESSION['user'] = $fresh;
    } else {
        unset($_SESSION['user'], $_SESSION['feedback_prompted']);
    }
}

// Account input and validation
function post_text(string $key, string $default = ''): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : $default;
}

function normalize_roll_number(string $value): string
{
    // Keep leading zeroes and punctuation: a roll number is an identifier, not an integer.
    return strtoupper(trim($value));
}

function account_input(array $defaults = []): array
{
    return [
        'name' => trim(post_text('name', $defaults['name'] ?? '')),
        'roll_number' => normalize_roll_number(post_text('roll_number', $defaults['roll_number'] ?? '')),
        'college' => trim(post_text('college', $defaults['college'] ?? '')),
        'email' => strtolower(trim(post_text('email', $defaults['email'] ?? ''))),
        'phone' => trim(post_text('phone', $defaults['phone'] ?? '')),
    ];
}

function temporary_roll_number(string $roll): bool
{
    return preg_match('/\AG-[A-F0-9]{20}\z/i', $roll) === 1;
}

// Shared by registration, profile editing and the session gate. No database queries here.
function account_field_errors(array $account): array
{
    $errors = [];
    if (mb_strlen(trim($account['name'])) < 2 || mb_strlen($account['name']) > 100) {
        $errors['name'] = 'Name must be between 2 and 100 characters.';
    }
    if (temporary_roll_number($account['roll_number'])) {
        $errors['roll_number'] = 'Enter your own college roll number.';
    } elseif (!preg_match('/\A[A-Z0-9][A-Z0-9.\/_-]{0,49}\z/i', $account['roll_number'])) {
        $errors['roll_number'] = 'Use 1 to 50 letters or numbers; dots, slashes, hyphens and underscores are allowed. No spaces.';
    }
    if (mb_strlen(trim($account['college'])) < 2 || mb_strlen($account['college']) > 190) {
        $errors['college'] = 'Enter your college name using 2 to 190 characters.';
    }
    if (strlen($account['email']) > 190 || !filter_var($account['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address (up to 190 characters).';
    }
    if (($account['phone'] ?? '') !== '' && !preg_match('/\A[0-9+()\-\s]{7,30}\z/', $account['phone'])) {
        $errors['phone'] = 'Enter a valid phone number.';
    }
    return $errors;
}

function account_errors(array $account, ?int $excludeId = null): array
{
    return account_field_errors($account) ?: account_duplicate_errors($account, $excludeId);
}

function account_duplicate_errors(array $account, ?int $excludeId = null): array
{
    $errors = [];
    $statement = db()->prepare('SELECT roll_number = ? AS same_roll, email = ? AS same_email
        FROM users WHERE (roll_number = ? OR email = ?) AND id <> ?');
    $statement->execute([$account['roll_number'], $account['email'], $account['roll_number'], $account['email'], $excludeId ?? 0]);
    foreach ($statement as $match) {
        if ($match['same_roll']) $errors['roll_number'] = 'An account already uses this roll number.';
        if ($match['same_email']) $errors['email'] = 'An account already uses this email address.';
    }
    return $errors;
}

function account_save_errors(PDOException $exception, array $account, ?int $excludeId = null): array
{
    // The database also enforces uniqueness when two requests arrive together.
    if ((int)($exception->errorInfo[1] ?? 0) !== 1062) {
        throw $exception;
    }
    return account_duplicate_errors($account, $excludeId)
        ?: ['roll_number' => 'This roll number or email was just used. Please try another.'];
}

function valid_account_password(string $password): bool
{
    return mb_strlen($password) >= 8 && strlen($password) <= 72 && !str_contains($password, "\0");
}
