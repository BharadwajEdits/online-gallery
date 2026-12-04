<?php
/**
 * ONLINE GALLERY - Administrator Dashboard Entry Point
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/auth.php';
require_once OG_ROOT . '/includes/shell.php';

og_render_app_page('dashboard');
