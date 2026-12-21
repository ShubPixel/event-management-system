<?php
declare(strict_types=1);

// Optional local configuration. Real server environment variables take precedence.
// This parser accepts literal KEY=value lines; it never evaluates or expands values.
$envPath = __DIR__ . '/.env';
if (is_file($envPath) && is_readable($envPath)) {
    $allowed = ['APP_URL','APP_TIMEZONE','DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS','DB_SSL_CA',
        'MAIL_ENABLED','MAIL_FROM','SMTP_HOST','SMTP_PORT','SMTP_USER','SMTP_PASS','SMTP_SECURE',
        'BREVO_API_KEY','GOOGLE_CLIENT_ID','GOOGLE_CLIENT_SECRET'];
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if (!in_array($key, $allowed, true) || getenv($key) !== false) continue;
        $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"'))
            || ($value[0] === "'" && str_ends_with($value, "'")))) $value = substr($value, 1, -1);
        putenv($key . '=' . $value);
    }
}

// Some hosting platforms expose the public origin automatically; use it when APP_URL is not set.
if (!getenv('APP_URL') && getenv('RENDER_EXTERNAL_URL')) {
    putenv('APP_URL=' . getenv('RENDER_EXTERNAL_URL'));
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: 'event_management';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';
    $sslCa = getenv('DB_SSL_CA') ?: '';

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    // Managed MySQL providers that require TLS validate the CA bundle at DB_SSL_CA.
    if ($sslCa !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    }

    try {
        $pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $user,
            $pass,
            $options
        );
    } catch (PDOException $exception) {
        http_response_code(500);
        exit('Database connection failed. Check config.php / .env and the database installation.');
    }

    return $pdo;
}
