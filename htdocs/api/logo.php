<?php
/**
 * ONLINE GALLERY - Protected Custom Branding Logo Delivery
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';

if (!og_is_installed()) {
    http_response_code(404);
    exit;
}

$settings = og_get_settings();
$logoFile = basename(trim((string) ($settings['site_logo'] ?? '')));
if ($logoFile === '' || !preg_match('/^logo_[a-f0-9]+\.(jpg|jpeg|png|webp)$/i', $logoFile)) {
    http_response_code(404);
    exit;
}

$baseDir = realpath(OG_STORAGE_PATH . '/branding');
if ($baseDir === false) {
    http_response_code(404);
    exit;
}
$target = $baseDir . DIRECTORY_SEPARATOR . $logoFile;
$real = realpath($target);
if ($real === false || !str_starts_with($real, $baseDir) || !is_file($real)) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
$mime = match ($ext) {
    'png' => 'image/png',
    'webp' => 'image/webp',
    default => 'image/jpeg',
};

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($real));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
readfile($real);
exit;
