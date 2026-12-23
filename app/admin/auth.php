<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/env.php';

load_env_file(project_path('.env'));

function admin_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('babia_admin');
    // Le serveur de prévisualisation local utilise HTTP. Le site hébergé impose HTTPS.
    $local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    if (!session_start([
        'use_strict_mode' => true,
        'use_only_cookies' => true,
        'use_trans_sid' => false,
        'cookie_secure' => !$local,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_lifetime' => 0,
    ])) {
        http_response_code(503);
        exit('Connexion momentanément indisponible.');
    }
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
}

function admin_credentials_configured(): bool
{
    return (string) env_value('ADMIN_USERNAME', '') !== ''
        && (string) env_value('ADMIN_PASSWORD_HASH', '') !== '';
}

function admin_is_authenticated(): bool
{
    admin_session_start();

    if (($_SESSION['admin_authenticated'] ?? false) !== true) {
        return false;
    }

    $now = time();
    if ($now - (int) ($_SESSION['admin_activity'] ?? 0) >= 30 * 60
        || $now - (int) ($_SESSION['admin_started'] ?? 0) >= 8 * 3600
        || !admin_credentials_configured()
        || !account_session_valid()) {
        $_SESSION = [];
        session_regenerate_id(true);
        return false;
    }

    $_SESSION['admin_activity'] = $now;
    return true;
}

function admin_attempt_login(string $username, string $password): bool
{
    if (!admin_credentials_configured()) {
        return false;
    }

    $expectedUser = (string) env_value('ADMIN_USERNAME', '');
    $expectedHash = (string) env_value('ADMIN_PASSWORD_HASH', '');

    $account = null;
    if (!hash_equals($expectedUser, $username)) {
        try {
            $account = team_account($username);
        } catch (Throwable) {
            return false;
        }
        if (!$account) return false;
        $expectedHash = $account['password_hash'];
    }

    if (!password_verify($password, $expectedHash)) {
        return false;
    }

    admin_session_start();
    if (!session_regenerate_id(true)) {
        return false;
    }
    $_SESSION = [];
    $_SESSION['admin_started'] = $_SESSION['admin_activity'] = time();
    $_SESSION['admin_authenticated'] = true;
    $_SESSION['admin_username'] = $username;
    $_SESSION['account_id'] = (int) ($account['id'] ?? 0);
    $_SESSION['account_revision'] = (int) ($account['revision'] ?? 0);
    $_SESSION['account_role'] = $account['role'] ?? 'owner';

    return true;
}

function admin_logout(): void
{
    admin_session_start();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        unset($params['lifetime']);
        setcookie(session_name(), '', ['expires' => time() - 42000] + $params);
    }

    session_destroy();
}

function admin_require_auth(): void
{
    if (admin_is_authenticated()) {
        return;
    }

    header('Location: login.php');
    exit;
}

function admin_csrf_token(): string
{
    admin_session_start();

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function admin_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(admin_csrf_token()) . '">';
}

function admin_verify_csrf(): bool
{
    admin_session_start();

    $expected = $_SESSION['csrf_token'] ?? '';
    $actual = $_POST['csrf_token'] ?? '';

    return is_string($expected)
        && is_string($actual)
        && $expected !== ''
        && hash_equals($expected, $actual);
}

function admin_require_valid_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit('Méthode non autorisée.');
    }
    if (!admin_verify_csrf()) {
        http_response_code(403);
        exit('Session expirée. Rechargez la page avant de réessayer.');
    }
}

function admin_database_error(): string
{
    error_log('Babia administration: opération indisponible.');
    return 'Opération momentanément indisponible. Réessayez ou prévenez le responsable du site.';
}

function is_site_owner(): bool
{
    return ($_SESSION['account_role'] ?? '') === 'owner';
}

function can_manage_contacts(): bool
{
    return is_site_owner() || ($_SESSION['account_role'] ?? '') === 'manager';
}

function team_account(string $username): ?array
{
    require_once dirname(__DIR__) . '/database.php';
    $stmt = db()->prepare('SELECT * FROM team_accounts WHERE username=? AND active=1');
    $stmt->execute([$username]);
    return $stmt->fetch() ?: null;
}

function account_session_valid(): bool
{
    $user = (string) ($_SESSION['admin_username'] ?? '');
    if (is_site_owner()) return hash_equals((string) env_value('ADMIN_USERNAME'), $user);
    try {
        $row = team_account($user);
        return $row && (int)$row['id'] === ($_SESSION['account_id'] ?? 0)
            && (int)$row['revision'] === ($_SESSION['account_revision'] ?? 0)
            && $row['role'] === ($_SESSION['account_role'] ?? '');
    } catch (Throwable) {
        return false;
    }
}
