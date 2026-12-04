<?php
/**
 * ONLINE GALLERY - Core Application Bootstrap
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

if (!defined('OG_ROOT')) {
    define('OG_ROOT', dirname(__DIR__));
}

$configFile = OG_ROOT . '/config/config.php';
if (is_file($configFile)) {
    require_once $configFile;
}

if (!defined('OG_INSTALLED')) {
    define('OG_INSTALLED', false);
}
if (!defined('OG_STORAGE_PATH')) {
    define('OG_STORAGE_PATH', OG_ROOT . '/private_storage');
}

require_once OG_ROOT . '/includes/credits.php';

/**
 * Computes the web base path dynamically so the app works at domain root or any subfolder.
 */
function og_base_path(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim((string) realpath($_SERVER['DOCUMENT_ROOT']), '/')) : '';
    $appRoot = str_replace('\\', '/', rtrim((string) realpath(OG_ROOT), '/'));

    if ($docRoot !== '' && $appRoot !== '' && str_starts_with(strtolower($appRoot), strtolower($docRoot))) {
        $rel = substr($appRoot, strlen($docRoot));
        $rel = '/' . trim($rel, '/');
        $cached = ($rel === '/') ? '' : $rel;
        return $cached;
    }

    // Fallback using SCRIPT_NAME relative depth
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptDir = dirname($scriptName);
    foreach (['/api', '/admin', '/install', '/share'] as $sub) {
        if (str_ends_with($scriptDir, $sub)) {
            $scriptDir = substr($scriptDir, 0, -strlen($sub));
            break;
        }
    }
    $scriptDir = '/' . trim($scriptDir, '/');
    $cached = ($scriptDir === '/') ? '' : $scriptDir;
    return $cached;
}

/**
 * Builds an absolute-path URL anchored to the app base path.
 */
function og_url(string $path = ''): string
{
    $base = og_base_path();
    $clean = '/' . ltrim($path, '/');
    if ($path === '' || $path === '/') {
        return $base === '' ? '/' : $base . '/';
    }
    return $base . $clean;
}

/**
 * Builds a full external URL including scheme and host.
 */
function og_full_url(string $path = ''): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . og_url($path);
}

/**
 * HTML-escapes strings safely for UTF-8 including apostrophes & quotes.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Checks whether installation is complete and locked.
 */
function og_is_installed(): bool
{
    return defined('OG_INSTALLED')
        && OG_INSTALLED === true
        && is_file(OG_ROOT . '/config/installed.lock');
}

/**
 * Sends standard security headers for HTML/JSON responses.
 */
function og_send_security_headers(bool $isJson = false): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-XSS-Protection: 1; mode=block');
    if ($isJson) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
}

/**
 * Starts a hardened PHP session.
 */
function og_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    $cookiePath = og_base_path() ?: '/';
    session_name('OG_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'domain' => '',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

/**
 * Builds a PDO MySQL DSN, supporting optional host:port notation.
 */
function og_build_mysql_dsn(string $host, string $dbName, string $charset = 'utf8mb4'): string
{
    $port = null;
    if (preg_match('/^([^:]+):(\d+)$/', trim($host), $m)) {
        $host = $m[1];
        $port = $m[2];
    }
    $dsn = sprintf('mysql:host=%s;', trim($host));
    if ($port !== null) {
        $dsn .= 'port=' . $port . ';';
    }
    return $dsn . sprintf('dbname=%s;charset=%s', $dbName, $charset);
}

/**
 * Returns a shared PDO MySQL connection.
 */
function og_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!og_is_installed()) {
        throw new RuntimeException('Application is not installed.');
    }

    $dsn = og_build_mysql_dsn(
        OG_DB_HOST,
        OG_DB_NAME,
        defined('OG_DB_CHARSET') ? OG_DB_CHARSET : 'utf8mb4'
    );

    $pdo = new PDO($dsn, OG_DB_USER, OG_DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

/**
 * Fetches all or subset of settings from DB.
 */
function og_get_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $defaults = [
        'site_name' => 'ONLINE GALLERY',
        'site_tagline' => 'Your memories. Your space. Your privacy.',
        'owner_name' => '',
        'site_description' => 'Private personal photo gallery',
        'site_logo' => '',
        'theme_mode' => 'dark',
        'max_upload_mb' => (string) (defined('OG_MAX_UPLOAD_MB') ? OG_MAX_UPLOAD_MB : 8),
        'allowed_formats' => defined('OG_ALLOWED_FORMATS') ? OG_ALLOWED_FORMATS : 'jpg,jpeg,png,webp,gif',
        'storage_quota_mb' => '4500',
        'ai_enabled' => '0',
        'ai_provider' => 'none',
        'ai_api_key' => '',
        'ai_model' => '',
        'ai_endpoint' => '',
        'session_timeout_minutes' => '120',
    ];

    if (!og_is_installed()) {
        $cache = $defaults;
        return $cache;
    }

    try {
        $stmt = og_db()->query('SELECT setting_key, setting_value FROM settings');
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
    } catch (Throwable $e) {
        // Fallback to defaults if DB temporarily unavailable
    }

    $cache = $defaults;
    return $cache;
}

/**
 * Returns personalized gallery branding combined with locked developer attribution.
 */
function og_get_branding(): array
{
    $settings = og_get_settings();
    $siteName = trim((string) ($settings['site_name'] ?? ''));
    if ($siteName === '') {
        $siteName = 'ONLINE GALLERY';
    }
    $logoFile = trim((string) ($settings['site_logo'] ?? ''));
    $logoUrl = $logoFile !== '' ? og_url('api/logo.php?v=' . rawurlencode(substr(md5($logoFile), 0, 8))) : '';

    return [
        'site_name' => $siteName,
        'site_tagline' => (string) ($settings['site_tagline'] ?? 'Your memories. Your space. Your privacy.'),
        'owner_name' => (string) ($settings['owner_name'] ?? ''),
        'site_description' => (string) ($settings['site_description'] ?? ''),
        'site_logo_url' => $logoUrl,
        'has_custom_logo' => $logoUrl !== '',
        'theme_mode' => ($settings['theme_mode'] ?? 'dark') === 'light' ? 'light' : 'dark',
        'credits' => og_get_developer_credits(),
    ];
}

/**
 * Outputs JSON response and exits.
 */
function og_json(array $payload, int $status = 200): never
{
    og_send_security_headers(true);
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

/**
 * Reads JSON request body safely.
 */
function og_json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Creates or retrieves current session CSRF token.
 */
function og_csrf_token(): string
{
    og_start_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifies CSRF token from header or POST body.
 */
function og_verify_csrf(?string $provided = null): bool
{
    og_start_session();
    $token = $provided
        ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)
        ?? ($_POST['csrf_token'] ?? null);

    if (!is_string($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Enforces CSRF for mutating API requests.
 */
function og_require_csrf(?array $jsonBody = null): void
{
    $provided = $jsonBody['csrf_token'] ?? null;
    if (!og_verify_csrf(is_string($provided) ? $provided : null)) {
        og_json(['ok' => false, 'error' => 'Invalid or expired security token. Please refresh and try again.'], 403);
    }
}

/**
 * Generates URL-safe slug from arbitrary text.
 */
function og_slugify(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : ('item-' . bin2hex(random_bytes(3)));
}

/**
 * Returns client IP address safely.
 */
function og_client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr((string) $ip, 0, 45);
}
