<?php
declare(strict_types=1);

// Both recovery pages verify ownership of the registered inbox.

const PASSWORD_RESET_CODE_TTL = 600;          // A code is valid for ten minutes.
const PASSWORD_RESET_MAX_ATTEMPTS = 5;        // Wrong guesses allowed per code.
const PASSWORD_RESET_RESEND_SECONDS = 45;     // Cooldown before another code.
const PASSWORD_RESET_MAX_REQUESTS = 5;        // Requests allowed per window.
const PASSWORD_RESET_REQUEST_WINDOW = 900;    // Fifteen-minute request window.
const PASSWORD_RESET_VERIFIED_TTL = 900;      // Time allowed to choose a password.

function password_reset_config(string $role): array
{
    if ($role === 'admin') {
        return [
            'role' => 'admin',
            'page' => 'admin-forgot-password.php',
            'login' => 'admin-login.php',
            'eyebrow' => 'Administrator recovery',
            'heading' => 'Restore admin access.',
            'copy' => 'Verify your admin identity with a one-time code, then set a new password for the operations console.',
            'letter' => 'A',
            'account_label' => 'Registered roll number or email',
            'account_placeholder' => 'Enter your roll number or email',
            'login_label' => 'Back to admin login',
        ];
    }

    return [
        'role' => 'user',
        'page' => 'forgot-password.php',
        'login' => 'login.php',
        'eyebrow' => 'Account recovery',
        'heading' => 'Forgot your password?',
        'copy' => 'No problem. Verify your account with a one-time code and choose a new password in a few moments.',
        'letter' => 'U',
        'account_label' => 'Roll number or email',
        'account_placeholder' => 'Enter your roll number or email',
        'login_label' => 'Back to user login',
    ];
}

function password_reset_state(): ?array
{
    $state = $_SESSION['password_reset'] ?? null;
    if (!is_array($state) || !isset($state['code_id']) || empty($state['role'])) {
        return null;
    }

    // The window for choosing a password starts after the code is verified.
    if (($state['stage'] ?? '') === 'password'
        && time() > (int)($state['verified_at'] ?? 0) + PASSWORD_RESET_VERIFIED_TTL) {
        password_reset_clear();
        return null;
    }

    return $state;
}

function password_reset_clear(): void
{
    unset($_SESSION['password_reset']);
}

function password_reset_rate_limited(): bool
{
    $now = time();
    $requests = $_SESSION['password_reset_requests'] ?? [];
    $requests = array_values(array_filter(
        is_array($requests) ? $requests : [],
        static fn ($time): bool => is_int($time) && $time > $now - PASSWORD_RESET_REQUEST_WINDOW
    ));
    $_SESSION['password_reset_requests'] = $requests;
    return count($requests) >= PASSWORD_RESET_MAX_REQUESTS;
}

function password_reset_note_request(): void
{
    $_SESSION['password_reset_requests'][] = time();
}

function reset_mail_ready(): bool
{
    return filter_var(getenv('MAIL_FROM'), FILTER_VALIDATE_EMAIL)
        && (getenv('BREVO_API_KEY') || (getenv('MAIL_ENABLED') === '1' && getenv('SMTP_HOST')));
}

function send_reset_email(string $email, string $code, ?string $newEmail = null): bool
{
    $subject = 'Your Event Management System verification code';
    $message = "Your password reset code is: $code\n\nIt expires in 10 minutes. Never share this code. "
        . "If you didn't request a password reset, ignore this email.";
    if ($newEmail !== null) {
        $message = "Your code to change your Event Management System email to $newEmail is: $code\n\n"
            . "It expires in 10 minutes. Never share this code. If you didn't request this change, ignore this email.";
    }
    try {
        if (getenv('BREVO_API_KEY')) {
            $result = provider_request('https://api.brevo.com/v3/smtp/email', [
                'Content-Type: application/json', 'api-key: ' . getenv('BREVO_API_KEY')
            ], json_encode([
                'sender' => ['email' => getenv('MAIL_FROM'), 'name' => 'Event Management System'],
                'to' => [['email' => $email]], 'subject' => $subject, 'textContent' => $message,
            ], JSON_THROW_ON_ERROR));
            if (empty($result['messageId'])) {
                error_log('OTP delivery: no message ID returned by Brevo.');
                return false;
            }
            return true;
        }
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = getenv('SMTP_HOST');
        $mail->Port = (int)(getenv('SMTP_PORT') ?: 587);
        $mail->SMTPAuth = (bool)getenv('SMTP_USER');
        $mail->Username = getenv('SMTP_USER') ?: '';
        $mail->Password = getenv('SMTP_PASS') ?: '';
        $mail->SMTPSecure = getenv('SMTP_SECURE') ?: 'tls';
        $mail->Timeout = 10;
        $mail->setFrom(getenv('MAIL_FROM'), 'Event Management System');
        $mail->addAddress($email);
        $mail->Subject = $subject;
        $mail->Body = $message;
        return $mail->send();
    } catch (Throwable $exception) {
        error_log('OTP delivery failed: ' . get_class($exception));
        return false;
    }
}

function password_reset_request(string $identifier, string $role, ?string $newEmail = null): ?string
{
    if (!reset_mail_ready()) return 'Email recovery is temporarily unavailable. Contact your administrator.';
    if (password_reset_rate_limited()) return 'Too many requests. Try again in 15 minutes.';
    password_reset_note_request();
    // The entry page is not proof of role. Keep profile changes scoped to the signed-in role.
    $account = account_lookup($identifier, $newEmail === null ? null : $role);
    if (!$account) error_log('OTP request: no matching account; no email sent.');
    $pdo = db();
    $id = (int)($account['id'] ?? 0);
    $codeId = 0;
    $code = sprintf('%06d', random_int(0, 999999));
    $hash = password_hash($code, PASSWORD_DEFAULT);
    if ($account) {
        // Serialize requests across browsers; release the lock before network I/O.
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $lock->fetchColumn();
            $recent = $pdo->prepare('SELECT COUNT(*) AS total, TIMESTAMPDIFF(SECOND,MAX(created_at),NOW()) AS age
                FROM password_reset_codes WHERE user_id=? AND created_at > NOW() - INTERVAL 15 MINUTE');
            $recent->execute([$id]);
            $limits = $recent->fetch();
            if ($limits['total'] >= PASSWORD_RESET_MAX_REQUESTS ||
                ($limits['total'] && $limits['age'] < PASSWORD_RESET_RESEND_SECONDS)) {
                $pdo->rollBack();
                return 'Please wait before requesting another code. Limit: five per 15 minutes.';
            }
            $pdo->prepare('DELETE FROM password_reset_codes WHERE user_id=? AND created_at < NOW() - INTERVAL 1 DAY')->execute([$id]);
            $pdo->prepare('UPDATE password_reset_codes SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$id]);
            $pdo->prepare('INSERT INTO password_reset_codes (user_id,otp_hash,expires_at) VALUES (?,?,NOW() + INTERVAL 10 MINUTE)')
                ->execute([$id,$hash]);
            $codeId = (int)$pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return 'Could not start recovery. Please try again.';
        }
        if (!send_reset_email($account['email'], $code, $newEmail)) {
            $pdo->prepare('UPDATE password_reset_codes SET used_at=NOW() WHERE id=?')->execute([$codeId]);
            return 'Email could not be sent. Please try again later.';
        }
    }
    $_SESSION[$newEmail === null ? 'password_reset' : 'email_change'] = [
        'new_email' => $newEmail,
        'portal' => $role, 'role' => $account['role'] ?? $role,
        'user_id' => $id, 'code_id' => $codeId, 'identifier' => $identifier,
        'email' => $account['email'] ?? '', 'version' => $account ? auth_version($account) : '',
        'stage' => 'otp', 'expires_at' => time()+PASSWORD_RESET_CODE_TTL, 'last_sent_at' => time(),
    ];
    return null;
}

function password_reset_verify_code(array $state, string $code): bool
{
    if (!$state['code_id'] || !preg_match('/\A[0-9]{6}\z/', $code)) return false;
    $params = [$state['code_id'], $state['user_id'], PASSWORD_RESET_MAX_ATTEMPTS];
    $where = 'id=? AND user_id=? AND attempts < ? AND used_at IS NULL AND expires_at > NOW()';
    $stmt = db()->prepare("SELECT otp_hash FROM password_reset_codes WHERE $where");
    $stmt->execute($params);
    $hash = $stmt->fetchColumn();
    if (!$hash) return false;
    $valid = password_verify($code, $hash);
    $set = $valid ? 'used_at=NOW()' : 'attempts=attempts+1';
    $consume = db()->prepare("UPDATE password_reset_codes SET $set WHERE $where");
    $consume->execute($params);
    return $valid && $consume->rowCount() === 1;
}

function reset_verified_password(array $state, string $password): bool
{
    $account = account_lookup($state['email'], $state['role']);
    if (!$account || (int)$account['id'] !== $state['user_id'] ||
        !hash_equals($state['version'], auth_version($account))) return false;
    $stmt = db()->prepare('UPDATE users SET password=? WHERE id=? AND email=? AND role=? AND password=?');
    $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $state['user_id'], $state['email'],
        $state['role'], $account['password']]);
    if ($stmt->rowCount() !== 1) return false;
    clear_login_limit((int)$account['id']);
    return true;
}

function render_email_otp(string $email, string $name, string $error = ''): void
{
    // Public recovery must not disclose account details from a roll number.
    $masked = '••••@••••.•••';
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        [$local, $domain] = explode('@', $email, 2);
        $masked = substr($local, 0, min(2, strlen($local) - 1)) . '••••@' . $domain;
    }
    ?>
    <div class="otp-entry">
        <div class="otp-recipient">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="4"/><path d="m3 6 9 7 9-7"/></svg>
            <bdi><?= e($masked) ?></bdi>
        </div>
        <div class="otp-inputs">
            <input type="text" name="<?= e($name) ?>" inputmode="numeric" autocomplete="one-time-code"
                   pattern="[0-9]{6}" maxlength="6" aria-label="Six-digit email code" aria-describedby="otp-error"
                   <?= $name === 'otp' ? 'required autofocus' : '' ?>>
        </div>
        <div id="otp-error" class="field-error" role="alert"><?= e($error) ?></div>
    </div>
    <?php
}

function password_reset_otp_input(): string
{
    $single = post_text('otp');
    if ($single !== '') {
        return $single;
    }

    $code = '';
    for ($index = 1; $index <= 6; $index++) {
        $code .= preg_replace('/\D/', '', post_text('otp' . $index)) ?? '';
    }
    return $code;
}
