<?php
/**
 * ONLINE GALLERY - Default Unconfigured Placeholder (v1.0.0)
 *
 * Free to use under the MIT License.
 * Credits: memorables, AK33Studios & BB's Editz (https://www.youtube.com/@bbseditz)
 */

if (!defined('OG_ROOT')) {
    define('OG_ROOT', dirname(__DIR__));
}

define('OG_INSTALLED', false);
define('OG_DB_HOST', '');
define('OG_DB_NAME', '');
define('OG_DB_USER', '');
define('OG_DB_PASS', '');
define('OG_DB_CHARSET', 'utf8mb4');
define('OG_APP_SECRET', '');
define('OG_STORAGE_PATH', OG_ROOT . '/private_storage');
define('OG_MAX_UPLOAD_MB', 8);
define('OG_ALLOWED_FORMATS', 'jpg,jpeg,png,webp,gif');
