<?php
declare(strict_types=1);

function account_lookup(string $identifier, ?string $role): ?array
{
    $identifier = trim($identifier);
    if ($identifier === '' || strlen($identifier) > 190) return null;
    $email = str_contains($identifier, '@');
    $column = $email ? 'email' : 'roll_number';
    $params = [$email ? strtolower($identifier) : normalize_roll_number($identifier)];
    $sql = "SELECT u.id, name, roll_number, college, email, phone, password, role, is_super_admin, photo_path, created_at,
        b.ban_start, b.ban_end FROM users u LEFT JOIN user_bans b ON b.user_id=u.id WHERE u.{$column} = ?";
    if ($role !== null) {
        $sql .= ' AND role = ?';
        $params[] = $role;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

// Reserve each attempt atomically before checking the password. Both login
// identifiers share one budget, independent of cookies and server instances.
function password_login_account(string $identifier, string $role, string $password): ?array
{
    $account = account_lookup($identifier, $role);
    if (!$account || !reserve_login_attempt((int)$account['id'])) {
        // Do comparable bcrypt work for unknown or throttled accounts.
        password_verify($password, '$2y$10$/LJptxogFuPr0RS3CcJbJeyiATawHJzfuc3ctZ79EkXeKQRzH/18G');
        return null;
    }
    if (!password_verify($password, $account['password'])) return null;
    clear_login_limit((int)$account['id']);
    return $account;
}

function reserve_login_attempt(int $userId): bool
{
    $attempt = db()->prepare('INSERT INTO login_limits (user_id, attempts, window_start)
        VALUES (?, 1, UNIX_TIMESTAMP())
        ON DUPLICATE KEY UPDATE
            attempts = IF(window_start <= UNIX_TIMESTAMP() - 300, 1, LEAST(attempts + 1, 10)),
            window_start = IF(window_start <= UNIX_TIMESTAMP() - 300, UNIX_TIMESTAMP(), window_start)');
    $attempt->execute([$userId]);
    // With PDO's default affected-row semantics a saturated counter stays unchanged.
    return $attempt->rowCount() > 0;
}

function clear_login_limit(int $userId): void
{
    db()->prepare('DELETE FROM login_limits WHERE user_id = ?')->execute([$userId]);
}

// Called only with Google's server-side UserInfo response.
function google_account(array $info, bool $adminOnly): array
{
    $email = strtolower($info['email'] ?? '');
    if (empty($info['sub']) || ($info['email_verified'] ?? false) !== true
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190
        || (!str_ends_with($email, '@gmail.com') && empty($info['hd']))) {
        throw new DomainException('Choose a verified Gmail or Google Workspace account, or use your password.');
    }

    $account = account_lookup($email, null);
    if (!$account && !$adminOnly) {
        // Temporary roll number until the attendee enters their college details.
        $roll = 'G-' . strtoupper(bin2hex(random_bytes(10)));
        $name = mb_substr(trim((string)($info['name'] ?? '')), 0, 100);
        if (mb_strlen($name) < 2) $name = '';
        try {
            db()->prepare("INSERT INTO users (name, roll_number, college, email, password, role)
                VALUES (?, ?, '', ?, ?, 'user')")
                ->execute([$name, $roll, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
        } catch (PDOException $error) {
            // Another callback may have created the same account concurrently.
            if ((int)($error->errorInfo[1] ?? 0) !== 1062) throw $error;
        }
        $account = account_lookup($email, null);
    }
    if ($adminOnly && ($account['role'] ?? '') !== 'admin') {
        throw new DomainException('This Google account does not have admin access. Choose your admin email or use User login.');
    }
    if (!$account || strtolower($account['email']) !== $email) {
        throw new DomainException('We could not match your Google email exactly. Try your roll number and password.');
    }
    return $account;
}

function import_google_photo(array &$account, string $picture): void
{
    if ($account['photo_path'] !== null || strlen($picture) > 2048
        || !preg_match('~\Ahttps://lh[0-9]+\.googleusercontent\.com/[^\s\\\\]+\z~i', $picture)) {
        return;
    }
    // Fetch only public Google images, without forwarding credentials or following redirects.
    $context = stream_context_create(['http' => [
        'timeout' => 3, 'follow_location' => 0, 'header' => 'Accept: image/jpeg, image/png, image/webp',
    ]]);
    $pdo = db();
    try {
        $bytes = @file_get_contents($picture, false, $context, 0, 2 * 1024 * 1024 + 1);
        if (!$bytes || !preg_match('#^HTTP/\S+ 200\b#', $http_response_header[0] ?? '')) return;

        // A manual change made during the download always wins.
        $pdo->beginTransaction();
        $check = $pdo->prepare('SELECT id FROM users WHERE id=? AND email=? AND photo_path IS NULL FOR UPDATE');
        $check->execute([$account['id'], $account['email']]);
        if (!$check->fetchColumn()) {
            $pdo->rollBack();
            return;
        }
        $path = store_photo_bytes((int)$account['id'], $bytes);
        $pdo->commit();
        $account['photo_path'] = $path;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // An unavailable or invalid picture should never prevent authentication.
        error_log('Google profile photo could not be imported.');
    }
}

function auth_version(array $account): string
{
    return hash('sha256', $account['password'] . ':' . account_role($account));
}

function account_destination(array $account, string $next): string
{
    if ($account['role'] === 'admin') return 'admin/dashboard.php';
    return preg_match('/\Aevent-detail\.php\?id=\d+\z/', $next) ? $next : 'user-dashboard.php';
}

function sign_in(array $account, string $next, string $googleName = ''): never
{
    if (ban_status($account) === 'Banned') {
        flash('error', ban_notice($account));
        redirect($account['role'] === 'admin' ? 'admin-login.php' : 'login.php');
    }
    session_regenerate_id(true);
    $_SESSION = ['auth_version' => auth_version($account)];
    unset($account['password']);
    $_SESSION['user'] = $account;
    if (account_field_errors($account)) {
        $_SESSION['profile_next'] = account_destination($account, $next);
        // Older Google sign-ups used the email prefix as their temporary display name.
        if (temporary_roll_number($account['roll_number']) && trim($googleName) !== ''
            && in_array($account['name'], ['', 'Attendee', strstr($account['email'], '@', true)], true)) {
            $_SESSION['profile_name'] = mb_substr(trim($googleName), 0, 100);
        }
        redirect('complete-profile.php');
    }
    flash('success', 'Welcome back, ' . $account['name'] . '.');
    redirect(account_destination($account, $next));
}

function google_ready(): bool
{
    return getenv('GOOGLE_CLIENT_ID') && getenv('GOOGLE_CLIENT_SECRET') && getenv('APP_URL');
}

// Only call fixed HTTPS provider endpoints. Never follow redirects with credentials.
function provider_request(string $url, array $headers, ?string $body = null): array
{
    $context = stream_context_create(['http' => [
        'method' => $body === null ? 'GET' : 'POST',
        'header' => $headers, 'content' => $body ?? '',
        'timeout' => 10, 'follow_location' => 0, 'ignore_errors' => true,
    ]]);
    $response = @file_get_contents($url, false, $context);
    if (!$response || !preg_match('#^HTTP/\S+ 2\d\d\b#', $http_response_header[0] ?? '')) return [];
    $data = json_decode($response, true);
    return is_array($data) ? $data : [];
}
