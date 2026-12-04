<?php
/**
 * ONLINE GALLERY - Programmatic Schema Installer & Verifier
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

if (!defined('OG_ROOT')) {
    exit('Direct access denied.');
}

/**
 * Returns required application table names.
 */
function og_required_tables(): array
{
    return [
        'users',
        'settings',
        'login_attempts',
        'topics',
        'albums',
        'photos',
        'album_photos',
        'tags',
        'photo_tags',
        'collections',
        'collection_photos',
        'share_links',
        'activity_logs',
    ];
}

/**
 * Installs all database tables, indexes, default topics, and default settings via PDO.
 */
function og_install_schema(PDO $pdo): array
{
    $sqlFile = OG_ROOT . '/database/install.sql';
    if (!is_file($sqlFile)) {
        throw new RuntimeException('Schema file database/install.sql is missing.');
    }

    $rawSql = file_get_contents($sqlFile);
    if ($rawSql === false) {
        throw new RuntimeException('Unable to read database/install.sql.');
    }

    // Strip SQL line comments safely and execute statements individually
    $lines = preg_split('/\R/', $rawSql);
    $cleanLines = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $cleanSql = implode("\n", $cleanLines);
    $statements = preg_split('/;\s*(?:\r?\n|$)/', $cleanSql);

    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }
        $pdo->exec($stmt);
    }

    // Verify all required tables exist
    $existing = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $existingLower = array_map('strtolower', $existing);
    $missing = [];
    foreach (og_required_tables() as $tbl) {
        if (!in_array(strtolower($tbl), $existingLower, true)) {
            $missing[] = $tbl;
        }
    }

    return [
        'verified' => empty($missing),
        'tables' => og_required_tables(),
        'missing' => $missing,
    ];
}
