<?php
/**
 * ONLINE GALLERY - Setup Wizard API Endpoint
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/schema.php';
require_once OG_ROOT . '/includes/image_processor.php';

og_send_security_headers(true);

if (og_is_installed()) {
    og_json([
        'ok' => false,
        'locked' => true,
        'error' => 'Installer is locked. ONLINE GALLERY is already installed.',
    ], 403);
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($action === 'env_check') {
    $phpOk = PHP_VERSION_ID >= 80000;
    $pdoOk = extension_loaded('pdo') && extension_loaded('pdo_mysql');
    $gdOk = extension_loaded('gd');
    $exifOk = extension_loaded('exif');
    $fileinfoOk = extension_loaded('fileinfo');

    og_ensure_storage_dirs();

    $paths = [
        'config' => OG_ROOT . '/config',
        'private_storage' => OG_STORAGE_PATH,
        'originals' => OG_STORAGE_PATH . '/originals',
        'thumbnails' => OG_STORAGE_PATH . '/thumbnails',
        'temp' => OG_STORAGE_PATH . '/temp',
        'branding' => OG_STORAGE_PATH . '/branding',
    ];

    $dirStatus = [];
    $allWritable = true;
    foreach ($paths as $key => $path) {
        $exists = is_dir($path);
        $writable = $exists && is_writable($path);
        if (!$writable) {
            $allWritable = false;
        }
        $dirStatus[$key] = [
            'path' => str_replace('\\', '/', $path),
            'exists' => $exists,
            'writable' => $writable,
        ];
    }

    $uploadMax = ini_get('upload_max_filesize') ?: 'unknown';
    $postMax = ini_get('post_max_size') ?: 'unknown';
    $memoryLimit = ini_get('memory_limit') ?: 'unknown';

    og_json([
        'ok' => true,
        'checks' => [
            'php_version' => PHP_VERSION,
            'php_ok' => $phpOk,
            'pdo_mysql' => $pdoOk,
            'gd' => $gdOk,
            'exif' => $exifOk,
            'fileinfo' => $fileinfoOk,
            'directories' => $dirStatus,
            'all_writable' => $allWritable,
            'upload_max_filesize' => $uploadMax,
            'post_max_size' => $postMax,
            'memory_limit' => $memoryLimit,
            'can_proceed' => $phpOk && $pdoOk && $allWritable,
        ],
    ]);
}

if ($action === 'test_db') {
    $input = og_json_input();
    $host = trim((string) ($input['db_host'] ?? ''));
    $name = trim((string) ($input['db_name'] ?? ''));
    $user = trim((string) ($input['db_user'] ?? ''));
    $pass = (string) ($input['db_pass'] ?? '');

    if ($host === '' || $name === '' || $user === '') {
        og_json(['ok' => false, 'error' => 'Please enter database hostname, database name, and username.'], 422);
    }

    try {
        $dsn = og_build_mysql_dsn($host, $name, 'utf8mb4');
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 6,
        ]);
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        og_json([
            'ok' => true,
            'message' => 'MySQL connection succeeded.',
            'server_version' => $version,
        ]);
    } catch (Throwable $e) {
        og_json([
            'ok' => false,
            'error' => 'Database connection failed: ' . $e->getMessage(),
        ], 400);
    }
}

if ($action === 'check_storage_http') {
    og_ensure_storage_dirs();
    $probeName = 'probe_' . bin2hex(random_bytes(8)) . '.txt';
    $probeFile = OG_STORAGE_PATH . '/temp/' . $probeName;
    $token = 'OG_PROBE_' . bin2hex(random_bytes(6));
    file_put_contents($probeFile, $token);

    $probeUrl = og_full_url('private_storage/temp/' . $probeName);
    $status = 'unknown';
    $httpCode = 0;

    if (PHP_SAPI !== 'cli-server' && function_exists('curl_init')) {
        $ch = curl_init($probeUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 403 || $httpCode === 404) {
            $status = 'protected';
        } elseif ($httpCode === 200 && is_string($body) && str_contains($body, $token)) {
            $status = 'exposed';
        }
    }

    // Also return probe_url so browser client can verify directly if server loopback is restricted
    og_json([
        'ok' => true,
        'status' => $status,
        'http_code' => $httpCode,
        'probe_url' => $probeUrl,
        'probe_token' => $token,
        'probe_file' => $probeName,
    ]);
}

if ($action === 'cleanup_probe') {
    $input = og_json_input();
    $name = basename((string) ($input['probe_file'] ?? ''));
    if (preg_match('/^probe_[a-f0-9]+\.txt$/', $name)) {
        $target = OG_STORAGE_PATH . '/temp/' . $name;
        if (is_file($target)) {
            @unlink($target);
        }
    }
    og_json(['ok' => true]);
}

if ($action === 'install') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }

    $siteName = trim((string) ($_POST['site_name'] ?? ''));
    $siteTagline = trim((string) ($_POST['site_tagline'] ?? 'Your memories. Your space. Your privacy.'));
    $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
    $siteDesc = trim((string) ($_POST['site_description'] ?? ''));

    $dbHost = trim((string) ($_POST['db_host'] ?? ''));
    $dbName = trim((string) ($_POST['db_name'] ?? ''));
    $dbUser = trim((string) ($_POST['db_user'] ?? ''));
    $dbPass = (string) ($_POST['db_pass'] ?? '');

    $maxUploadMb = max(1, min(64, (int) ($_POST['max_upload_mb'] ?? 8)));
    $formatsRaw = $_POST['allowed_formats'] ?? 'jpg,jpeg,png,webp,gif';
    $allowedArr = array_values(array_intersect(
        ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        array_map('strtolower', array_map('trim', explode(',', (string) $formatsRaw)))
    ));
    if (empty($allowedArr)) {
        $allowedArr = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    }
    $allowedFormats = implode(',', $allowedArr);

    $adminUser = trim((string) ($_POST['admin_username'] ?? ''));
    $adminPass = (string) ($_POST['admin_password'] ?? '');
    $adminPassConfirm = (string) ($_POST['admin_password_confirm'] ?? '');
    $recoveryEmail = trim((string) ($_POST['recovery_email'] ?? ''));
    $ackCredits = ($_POST['ack_credits'] ?? '') === '1';

    if ($siteName === '' || mb_strlen($siteName) > 100) {
        og_json(['ok' => false, 'error' => 'Website / Gallery Name is required (1–100 characters).'], 422);
    }
    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        og_json(['ok' => false, 'error' => 'Database credentials are incomplete.'], 422);
    }
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $adminUser)) {
        og_json(['ok' => false, 'error' => 'Administrator username must be 3–50 characters (letters, numbers, _, ., -).'], 422);
    }
    if (strlen($adminPass) < 8) {
        og_json(['ok' => false, 'error' => 'Administrator password must be at least 8 characters.'], 422);
    }
    if ($adminPass !== $adminPassConfirm) {
        og_json(['ok' => false, 'error' => 'Passwords do not match.'], 422);
    }
    if ($recoveryEmail !== '' && !filter_var($recoveryEmail, FILTER_VALIDATE_EMAIL)) {
        og_json(['ok' => false, 'error' => 'Recovery email address is invalid.'], 422);
    }
    if (!$ackCredits) {
        og_json(['ok' => false, 'error' => 'Please acknowledge the proprietary license and permanent developer credits.'], 422);
    }

    og_ensure_storage_dirs();

    // Optional custom logo handling
    $logoFilename = '';
    if (!empty($_FILES['site_logo']) && ($_FILES['site_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $logoFile = $_FILES['site_logo'];
        if (($logoFile['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            og_json(['ok' => false, 'error' => 'Logo upload failed.'], 422);
        }
        $check = og_validate_uploaded_image(
            (string) $logoFile['tmp_name'],
            (string) $logoFile['name'],
            (int) $logoFile['size'],
            2,
            ['jpg', 'jpeg', 'png', 'webp']
        );
        if (!$check['ok']) {
            og_json(['ok' => false, 'error' => 'Logo validation failed: ' . $check['error']], 422);
        }
        $logoFilename = 'logo_' . bin2hex(random_bytes(8)) . '.' . $check['ext'];
        $logoDest = OG_STORAGE_PATH . '/branding/' . $logoFilename;
        if (!og_create_resized_derivative((string) $logoFile['tmp_name'], $logoDest, $check['mime'], 512, 1, 90)) {
            og_json(['ok' => false, 'error' => 'Failed to store custom logo image.'], 500);
        }
    }

    try {
        $dsn = og_build_mysql_dsn($dbHost, $dbName, 'utf8mb4');
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $schemaResult = og_install_schema($pdo);
        if (!$schemaResult['verified']) {
            og_json([
                'ok' => false,
                'error' => 'Some database tables could not be verified: ' . implode(', ', $schemaResult['missing']),
            ], 500);
        }

        // Save personalized branding & settings
        $settingsToSave = [
            'site_name' => $siteName,
            'site_tagline' => $siteTagline !== '' ? $siteTagline : 'Your memories. Your space. Your privacy.',
            'owner_name' => $ownerName,
            'site_description' => $siteDesc !== '' ? $siteDesc : ($siteName . ' — Private Personal Photo Gallery'),
            'site_logo' => $logoFilename,
            'max_upload_mb' => (string) $maxUploadMb,
            'allowed_formats' => $allowedFormats,
        ];

        $setStmt = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($settingsToSave as $k => $v) {
            $setStmt->execute([$k, $v]);
        }

        // Create or replace administrator account if users table is empty
        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($userCount === 0) {
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $uStmt = $pdo->prepare('INSERT INTO users (username, password_hash, recovery_email, role) VALUES (?, ?, ?, ?)');
            $uStmt->execute([$adminUser, $hash, $recoveryEmail !== '' ? $recoveryEmail : null, 'admin']);
        }

        $appSecret = bin2hex(random_bytes(32));

        $configExport = "<?php\n"
            . "/**\n"
            . " * ONLINE GALLERY - Generated Runtime Configuration\n"
            . " * Made by Memorable | Developed by AK33Studios\n"
            . " * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.\n"
            . " */\n\n"
            . "if (!defined('OG_ROOT')) {\n    define('OG_ROOT', dirname(__DIR__));\n}\n\n"
            . "define('OG_INSTALLED', true);\n"
            . "define('OG_DB_HOST', " . var_export($dbHost, true) . ");\n"
            . "define('OG_DB_NAME', " . var_export($dbName, true) . ");\n"
            . "define('OG_DB_USER', " . var_export($dbUser, true) . ");\n"
            . "define('OG_DB_PASS', " . var_export($dbPass, true) . ");\n"
            . "define('OG_DB_CHARSET', 'utf8mb4');\n"
            . "define('OG_APP_SECRET', " . var_export($appSecret, true) . ");\n"
            . "define('OG_STORAGE_PATH', OG_ROOT . '/private_storage');\n"
            . "define('OG_MAX_UPLOAD_MB', " . (int) $maxUploadMb . ");\n"
            . "define('OG_ALLOWED_FORMATS', " . var_export($allowedFormats, true) . ");\n";

        if (file_put_contents(OG_ROOT . '/config/config.php', $configExport, LOCK_EX) === false) {
            og_json(['ok' => false, 'error' => 'Failed to write config/config.php. Check folder permissions.'], 500);
        }

        $lockContent = json_encode([
            'installed_at' => gmdate('c'),
            'product' => OG_DEV_PRODUCT,
            'credits' => OG_DEV_COLLAB,
            'site_name' => $siteName,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if (file_put_contents(OG_ROOT . '/config/installed.lock', $lockContent, LOCK_EX) === false) {
            og_json(['ok' => false, 'error' => 'Failed to create installation lock file.'], 500);
        }

        $logStmt = $pdo->prepare('INSERT INTO activity_logs (event_type, actor, ip_address, target_type, details_json) VALUES (?, ?, ?, ?, ?)');
        $logStmt->execute([
            'system_installed',
            $adminUser,
            og_client_ip(),
            'system',
            json_encode(['site_name' => $siteName, 'tables_verified' => count($schemaResult['tables'])], JSON_UNESCAPED_UNICODE),
        ]);

        og_json([
            'ok' => true,
            'site_name' => $siteName,
            'gallery_url' => og_full_url('/'),
            'login_url' => og_full_url('/?login=1'),
            'tables_verified' => $schemaResult['tables'],
        ]);
    } catch (Throwable $e) {
        og_json([
            'ok' => false,
            'error' => 'Installation failed: ' . $e->getMessage(),
        ], 500);
    }
}

og_json(['ok' => false, 'error' => 'Unknown installer action.'], 400);
