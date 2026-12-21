<?php
declare(strict_types=1);

// Interests and recommendations
function event_categories(): array
{
    return ['Technology', 'Design', 'Music', 'Sports', 'Business', 'Culture', 'Community'];
}

function selected_interests(int $userId): array
{
    $query = db()->prepare('SELECT category FROM user_interests WHERE user_id = ? ORDER BY category');
    $query->execute([$userId]);
    return $query->fetchAll(PDO::FETCH_COLUMN);
}

function interest_input(): array
{
    $input = $_POST['interests'] ?? [];
    return is_array($input) ? array_values(array_intersect(event_categories(), array_filter($input, 'is_string'))) : [];
}

// The caller wraps this in the same transaction as an account change.
function save_interests(int $userId, array $categories): void
{
    $delete = db()->prepare('DELETE FROM user_interests WHERE user_id = ?');
    $delete->execute([$userId]);
    $insert = db()->prepare('INSERT INTO user_interests (user_id, category) VALUES (?, ?)');
    foreach (array_intersect(event_categories(), $categories) as $category) {
        $insert->execute([$userId, $category]);
    }
}

function recommended_events(int $userId, int $limit = 3): array
{
    // Match explicit interests first; then popularity and nearest start time.
    // Aggregate registrations once, without multiplying counts by interests.
    $sql = "SELECT e.*, COALESCE(c.registered_count,0) AS registered_count,
        CASE WHEN i.user_id IS NULL THEN 0 ELSE 1 END AS interest_match
        FROM events e
        LEFT JOIN (SELECT event_id, COUNT(*) AS registered_count FROM event_registrations
            WHERE interest_status = 'registered' GROUP BY event_id) c ON c.event_id = e.id
        LEFT JOIN user_interests i ON i.user_id = ? AND i.category = e.category
        WHERE e.status = 'published' AND e.starts_at > ?
          AND COALESCE(c.registered_count,0) < e.capacity
          AND NOT EXISTS (SELECT 1 FROM event_registrations r WHERE r.event_id = e.id
              AND r.user_id = ? AND r.interest_status = 'registered')
        ORDER BY interest_match DESC, registered_count DESC, e.starts_at ASC, e.id ASC
        LIMIT " . max(1, min(12, $limit));
    $query = db()->prepare($sql);
    $query->execute([$userId, date('Y-m-d H:i:s'), $userId]);
    return $query->fetchAll();
}

// UIDs, QR passes and admission
function account_uid(int $id): string
{
    // Stable identity derived from the immutable account primary key, never a roll number.
    return 'EMS-' . str_pad((string)$id, 8, '0', STR_PAD_LEFT);
}

function pass_record(int $registrationId): ?array
{
    $query = db()->prepare("SELECT r.*, e.title, e.venue, e.starts_at, e.ends_at,
        e.status AS event_status, e.category, u.name, u.college
        FROM event_registrations r JOIN events e ON e.id = r.event_id
        JOIN users u ON u.id = r.user_id WHERE r.id = ?");
    $query->execute([$registrationId]);
    return $query->fetch() ?: null;
}

function ensure_event_pass(int $registrationId): void
{
    // Also issues a pass on first view for registrations made before v5.
    $query = db()->prepare("UPDATE event_registrations SET pass_token = ?, pass_code = ?
        WHERE id = ? AND interest_status = 'registered' AND pass_token IS NULL");
    $query->execute([bin2hex(random_bytes(32)), strtoupper(bin2hex(random_bytes(6))), $registrationId]);
}

function pass_qr_data(string $token): string
{
    $options = new \chillerlan\QRCode\QROptions([
        'outputType' => \chillerlan\QRCode\Output\QROutputInterface::MARKUP_SVG,
        'outputBase64' => true,
        'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
        'addQuietzone' => true,
        'quietzoneSize' => 4,
        'drawLightModules' => true,
    ]);
    return (new \chillerlan\QRCode\QRCode($options))->render('EMS1:' . $token);
}

function admission_state(array $pass): string
{
    if ($pass['interest_status'] !== 'registered') return 'Cancelled';
    if ($pass['event_status'] === 'draft') return 'Unavailable';
    if ($pass['checked_in_at']) return 'Checked in';
    if ($pass['event_status'] === 'completed' || time() >= strtotime($pass['ends_at'])) return 'Expired';
    return 'Valid pass';
}

function check_in_pass(int $eventId, string $input, int $adminId, bool $confirm): array
{
    $input = trim($input);
    if (preg_match('/\AEMS1:([a-f0-9]{64})\z/i', $input, $match)) {
        $column = 'pass_token';
        $value = strtolower($match[1]);
    } elseif (preg_match('/\A[A-F0-9]{12}\z/i', $input)) {
        $column = 'pass_code';
        $value = strtoupper($input);
    } else {
        throw new RuntimeException('Invalid pass. Scan the event QR or enter its 12-character code.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // All admission and registration writes lock the event before its registration.
        $eventQuery = $pdo->prepare('SELECT * FROM events WHERE id = ? FOR UPDATE');
        $eventQuery->execute([$eventId]);
        $event = $eventQuery->fetch();
        if (!$event) throw new RuntimeException('Choose a valid event.');
        $query = $pdo->prepare("SELECT r.*, u.name, u.college, b.ban_start, b.ban_end FROM event_registrations r
            JOIN users u ON u.id = r.user_id LEFT JOIN user_bans b ON b.user_id=u.id WHERE r.{$column} = ? FOR UPDATE");
        $query->execute([$value]);
        $pass = $query->fetch();
        if (!$pass || $pass['interest_status'] !== 'registered') throw new RuntimeException('This pass is invalid or has been cancelled.');
        if ((int)$pass['event_id'] !== $eventId) throw new RuntimeException('This pass belongs to a different event.');
        if (ban_status($pass) === 'Banned') throw new RuntimeException(ban_notice($pass));
        if ($event['status'] === 'draft') throw new RuntimeException('This event is not open for entry.');
        if ($pass['checked_in_at']) {
            $pass['result'] = 'already';
        } else {
            if (event_live_state($event) === 'completed') throw new RuntimeException('This event has ended. Entry is closed.');
            $entryOpen = time() >= strtotime($event['starts_at']) - 7200;
            if ($confirm && !$entryOpen) throw new RuntimeException('Entry opens two hours before the event starts.');
            $pass['result'] = $entryOpen ? 'ready' : 'early';
            if ($confirm) {
                $update = $pdo->prepare('UPDATE event_registrations SET checked_in_at = ?, checked_in_by = ? WHERE id = ? AND checked_in_at IS NULL');
                $pass['checked_in_at'] = date('Y-m-d H:i:s');
                $update->execute([$pass['checked_in_at'], $adminId, $pass['id']]);
                $pass['result'] = 'admitted';
            }
        }
        $pdo->commit();
        return $pass;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

// Optional confirmation email queue
function queue_registration_email(int $registrationId): void
{
    // Disabled by default. Only the configured CLI worker sends email.
    if (getenv('MAIL_ENABLED') !== '1') return;
    $statement = db()->prepare("SELECT r.pass_code, r.attendee_name, u.email, e.title,
        e.starts_at, e.venue FROM event_registrations r JOIN users u ON u.id=r.user_id
        JOIN events e ON e.id=r.event_id WHERE r.id=? AND r.interest_status='registered'");
    $statement->execute([$registrationId]);
    $record = $statement->fetch();
    if (!$record) return;
    $body = 'Hello ' . $record['attendee_name'] . ",\n\nYour place is confirmed for " . $record['title']
        . "\nWhen: " . $record['starts_at'] . "\nVenue: " . $record['venue']
        . "\n\nSign in and open My events to print your QR pass.\nEvent Management System";
    $insert = db()->prepare('INSERT IGNORE INTO email_outbox (registration_id, dedupe_key, recipient, subject, body) VALUES (?, ?, ?, ?, ?)');
    $insert->execute([$registrationId, 'registration:' . $record['pass_code'], $record['email'], 'Registration confirmed', $body]);
}

// Reports and CSV export
function report_events(int $eventId = 0): array
{
    $query = db()->prepare("SELECT e.*,
        COALESCE(r.registrations,0) registrations, COALESCE(r.attended,0) attended,
        COALESCE(f.responses,0) responses, f.average_rating
        FROM events e LEFT JOIN (
            SELECT event_id,COUNT(*) registrations,COUNT(checked_in_at) attended
            FROM event_registrations WHERE interest_status='registered' GROUP BY event_id
        ) r ON r.event_id=e.id LEFT JOIN (
            SELECT event_id,COUNT(*) responses,ROUND(AVG(rating),1) average_rating
            FROM feedback WHERE event_id IS NOT NULL GROUP BY event_id
        ) f ON f.event_id=e.id WHERE (? = 0 OR e.id=?) ORDER BY e.starts_at DESC");
    $query->execute([$eventId, $eventId]);
    return $query->fetchAll();
}

function csv_download(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: private, no-store');
    $stream = fopen('php://output', 'w');
    fwrite($stream, "\xEF\xBB\xBF");
    fputcsv($stream, $headers, ',', '"', '');
    foreach ($rows as $row) {
        $safe = array_map(static function ($value): string {
            $value = (string)($value ?? '');
            // Prevent spreadsheet formula execution from attendee/event text.
            return preg_match('/\A[\s]*[=+@-]/u', $value) || preg_match('/\A[\t\r\n]/', $value) ? "'" . $value : $value;
        }, $row);
        fputcsv($stream, $safe, ',', '"', '');
    }
    fclose($stream);
    exit;
}
