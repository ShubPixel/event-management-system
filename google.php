<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
guest_only();
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
if (!google_ready()) {
    flash('error', 'Google sign-in is unavailable. Use your email or roll number.');
    redirect('login.php');
}
$callback = url('google.php');
if (!isset($_GET['state']) && !isset($_GET['code']) && !isset($_GET['error'])) {
    $state = bin2hex(random_bytes(32));
    $verifier = bin2hex(random_bytes(32));
    $role = ($_GET['role'] ?? '') === 'admin' ? 'admin' : 'user';
    $next = is_string($_GET['next'] ?? null) ? $_GET['next'] : '';
    $_SESSION['google'] = compact('state', 'verifier', 'role', 'next') + ['expires' => time()+600];
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => getenv('GOOGLE_CLIENT_ID'), 'redirect_uri' => $callback,
        'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $state, 'prompt' => 'select_account',
        'code_challenge_method' => 'S256',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
    ]));
    exit;
}
$flow = $_SESSION['google'] ?? null;
$message = 'This Google sign-in link expired. Start again in the same browser tab.';
if ($flow && $flow['expires'] > time() && is_string($_GET['state'] ?? null)
    && hash_equals($flow['state'], $_GET['state'])) {
    unset($_SESSION['google']);
    if (!is_string($_GET['code'] ?? null) || isset($_GET['error'])) {
        flash('error', 'Google sign-in was cancelled or denied. Please try again.');
        redirect($flow['role'] === 'admin' ? 'admin-login.php' : 'login.php');
    }
    $message = 'Google could not complete the sign-in exchange. Try again or contact the site administrator.';
    $token = provider_request('https://oauth2.googleapis.com/token',
        ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'client_id' => getenv('GOOGLE_CLIENT_ID'), 'client_secret' => getenv('GOOGLE_CLIENT_SECRET'),
            'redirect_uri' => $callback, 'grant_type' => 'authorization_code',
            'code' => $_GET['code'], 'code_verifier' => $flow['verifier'],
        ]));
    if (!empty($token['access_token'])) {
        $info = provider_request('https://openidconnect.googleapis.com/v1/userinfo',
            ['Authorization: Bearer ' . $token['access_token']]);
        $message = 'Google did not return account details. Please try again.';
        if ($info) {
            try {
                $account = google_account($info, $flow['role'] === 'admin');
                if (ban_status($account) !== 'Banned' && is_string($info['picture'] ?? null)) {
                    import_google_photo($account, $info['picture']);
                }
                sign_in($account, $flow['next'], (string)($info['name'] ?? ''));
            } catch (DomainException $error) {
                $message = $error->getMessage();
            } catch (PDOException $error) {
                error_log('Google account lookup failed: ' . $error->getCode());
                $message = 'We could not load your account right now. Please try again.';
            }
        }
    }
}
flash('error', $message);
redirect(($flow['role'] ?? '') === 'admin' ? 'admin-login.php' : 'login.php');
