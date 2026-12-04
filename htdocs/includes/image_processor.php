<?php
/**
 * ONLINE GALLERY - Secure Image Validation, EXIF/GPS Extraction & Thumbnail Engine
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

if (!defined('OG_ROOT')) {
    exit('Direct access denied.');
}

const OG_MIME_MAP = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
];

/**
 * Validates an uploaded image file strictly (extension, MIME, getimagesize, size).
 */
function og_validate_uploaded_image(string $tmpPath, string $originalName, int $fileSize, int $maxMb, array $allowedExts): array
{
    if (!is_file($tmpPath) || !is_readable($tmpPath)) {
        return ['ok' => false, 'error' => 'Uploaded temporary file is missing or unreadable.'];
    }

    $actualSize = filesize($tmpPath);
    if ($actualSize === false || $actualSize <= 0) {
        return ['ok' => false, 'error' => 'Uploaded file is empty.'];
    }

    $maxBytes = $maxMb * 1024 * 1024;
    if ($actualSize > $maxBytes || $fileSize > $maxBytes) {
        return ['ok' => false, 'error' => "File exceeds maximum allowed size of {$maxMb} MB."];
    }

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'jpeg') {
        $extNormalized = 'jpg';
    } else {
        $extNormalized = $ext;
    }

    if (!in_array($ext, $allowedExts, true) && !in_array($extNormalized, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'File extension is not permitted. Allowed: ' . implode(', ', $allowedExts)];
    }

    // Verify true MIME via fileinfo
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
            if (is_string($detected)) {
                $mime = $detected;
            }
        }
    }

    if ($mime === '' && function_exists('mime_content_type')) {
        $mime = (string) mime_content_type($tmpPath);
    }

    if (!isset(OG_MIME_MAP[$mime])) {
        return ['ok' => false, 'error' => 'Unsupported or unsafe file MIME type detected.'];
    }

    // Verify real image content and dimensions via getimagesize
    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
        return ['ok' => false, 'error' => 'File is not a valid raster image.'];
    }

    $typeToMime = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        IMAGETYPE_GIF => 'image/gif',
    ];
    if (!isset($typeToMime[$imgInfo[2]]) || $typeToMime[$imgInfo[2]] !== $mime) {
        return ['ok' => false, 'error' => 'Image header mismatch. Upload rejected for security.'];
    }

    return [
        'ok' => true,
        'mime' => $mime,
        'ext' => OG_MIME_MAP[$mime],
        'width' => (int) $imgInfo[0],
        'height' => (int) $imgInfo[1],
        'size' => (int) $actualSize,
        'sha256' => hash_file('sha256', $tmpPath),
    ];
}

/**
 * Converts EXIF GPS DMS array into decimal degrees. Returns null if invalid.
 */
function og_exif_gps_to_decimal(array $dms, string $ref): ?float
{
    if (count($dms) < 3) {
        return null;
    }
    $parts = [];
    foreach (array_slice($dms, 0, 3) as $coord) {
        if (is_string($coord) && str_contains($coord, '/')) {
            [$num, $den] = array_map('floatval', explode('/', $coord, 2));
            $parts[] = ($den != 0.0) ? ($num / $den) : 0.0;
        } else {
            $parts[] = (float) $coord;
        }
    }
    $decimal = $parts[0] + ($parts[1] / 60.0) + ($parts[2] / 3600.0);
    if (strtoupper($ref) === 'S' || strtoupper($ref) === 'W') {
        $decimal *= -1.0;
    }
    if (!is_finite($decimal) || abs($decimal) > 180.0) {
        return null;
    }
    return round($decimal, 7);
}

/**
 * Extracts sanitized EXIF metadata & GPS coordinates when present.
 * Never fabricates missing data.
 */
function og_extract_exif(string $filePath, string $mime): array
{
    $result = [
        'taken_at' => null,
        'camera_make' => null,
        'camera_model' => null,
        'gps_lat' => null,
        'gps_lng' => null,
        'orientation' => 1,
        'exif' => [],
    ];

    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return $result;
    }

    $raw = @exif_read_data($filePath, 'IFD0,EXIF,GPS', true);
    if (!is_array($raw)) {
        return $result;
    }

    $ifd0 = $raw['IFD0'] ?? [];
    $exif = $raw['EXIF'] ?? [];
    $gps = $raw['GPS'] ?? [];

    if (!empty($ifd0['Make'])) {
        $result['camera_make'] = substr(trim((string) $ifd0['Make']), 0, 120);
    }
    if (!empty($ifd0['Model'])) {
        $result['camera_model'] = substr(trim((string) $ifd0['Model']), 0, 120);
    }
    if (!empty($ifd0['Orientation'])) {
        $result['orientation'] = (int) $ifd0['Orientation'];
    }

    $dateRaw = $exif['DateTimeOriginal'] ?? ($ifd0['DateTime'] ?? null);
    if (is_string($dateRaw) && preg_match('/^(\d{4}):(\d{2}):(\d{2})\s+(\d{2}:\d{2}:\d{2})/', trim($dateRaw), $m)) {
        $result['taken_at'] = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}";
    }

    if (!empty($gps['GPSLatitude']) && !empty($gps['GPSLatitudeRef']) && !empty($gps['GPSLongitude']) && !empty($gps['GPSLongitudeRef'])) {
        $lat = og_exif_gps_to_decimal((array) $gps['GPSLatitude'], (string) $gps['GPSLatitudeRef']);
        $lng = og_exif_gps_to_decimal((array) $gps['GPSLongitude'], (string) $gps['GPSLongitudeRef']);
        if ($lat !== null && $lng !== null && abs($lat) <= 90.0) {
            $result['gps_lat'] = $lat;
            $result['gps_lng'] = $lng;
        }
    }

    $cleanExif = [];
    if ($result['camera_make']) {
        $cleanExif['camera_make'] = $result['camera_make'];
    }
    if ($result['camera_model']) {
        $cleanExif['camera_model'] = $result['camera_model'];
    }
    if (!empty($exif['ExposureTime'])) {
        $cleanExif['exposure_time'] = (string) $exif['ExposureTime'];
    }
    if (!empty($exif['FNumber'])) {
        $f = (string) $exif['FNumber'];
        if (str_contains($f, '/')) {
            [$n, $d] = array_map('floatval', explode('/', $f, 2));
            if ($d > 0) {
                $cleanExif['aperture'] = 'f/' . round($n / $d, 1);
            }
        } else {
            $cleanExif['aperture'] = 'f/' . $f;
        }
    }
    if (!empty($exif['ISOSpeedRatings'])) {
        $iso = is_array($exif['ISOSpeedRatings']) ? reset($exif['ISOSpeedRatings']) : $exif['ISOSpeedRatings'];
        $cleanExif['iso'] = (int) $iso;
    }
    if (!empty($exif['FocalLength'])) {
        $fl = (string) $exif['FocalLength'];
        if (str_contains($fl, '/')) {
            [$n, $d] = array_map('floatval', explode('/', $fl, 2));
            if ($d > 0) {
                $cleanExif['focal_length'] = round($n / $d, 1) . 'mm';
            }
        } else {
            $cleanExif['focal_length'] = $fl . 'mm';
        }
    }
    if (!empty($exif['LensModel'])) {
        $cleanExif['lens'] = substr(trim((string) $exif['LensModel']), 0, 120);
    }

    $result['exif'] = $cleanExif;
    return $result;
}

/**
 * Generates resized thumbnail and optimized preview using PHP GD.
 * Falls back cleanly to copying if GD is unavailable.
 */
function og_create_resized_derivative(string $srcPath, string $destPath, string $mime, int $maxDim, int $orientation = 1, int $quality = 84): bool
{
    if (!function_exists('imagecreatetruecolor')) {
        return @copy($srcPath, $destPath);
    }

    $img = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($srcPath),
        'image/png' => @imagecreatefrompng($srcPath),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
        'image/gif' => @imagecreatefromgif($srcPath),
        default => false,
    };

    if (!$img) {
        return @copy($srcPath, $destPath);
    }

    if ($mime === 'image/jpeg' && $orientation > 1 && function_exists('imagerotate')) {
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = @imagerotate($img, $angle, 0);
            if ($rotated) {
                imagedestroy($img);
                $img = $rotated;
            }
        }
    }

    $origW = imagesx($img);
    $origH = imagesy($img);
    if ($origW <= 0 || $origH <= 0) {
        imagedestroy($img);
        return false;
    }

    $scale = min(1.0, $maxDim / max($origW, $origH));
    $newW = max(1, (int) round($origW * $scale));
    $newH = max(1, (int) round($origH * $scale));

    $canvas = imagecreatetruecolor($newW, $newH);
    if ($mime === 'image/png' || $mime === 'image/webp' || $mime === 'image/gif') {
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $newW, $newH, $transparent);
    }

    imagecopyresampled($canvas, $img, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
    imagedestroy($img);

    $saved = match ($mime) {
        'image/jpeg' => imagejpeg($canvas, $destPath, $quality),
        'image/png' => imagepng($canvas, $destPath, 6),
        'image/webp' => function_exists('imagewebp') ? imagewebp($canvas, $destPath, $quality) : imagejpeg($canvas, $destPath, $quality),
        'image/gif' => imagegif($canvas, $destPath),
        default => false,
    };

    imagedestroy($canvas);
    return (bool) $saved;
}

/**
 * Ensures storage directories exist with safe permissions.
 */
function og_ensure_storage_dirs(): void
{
    $dirs = [
        OG_STORAGE_PATH,
        OG_STORAGE_PATH . '/originals',
        OG_STORAGE_PATH . '/thumbnails',
        OG_STORAGE_PATH . '/temp',
        OG_STORAGE_PATH . '/branding',
    ];
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }
}

/**
 * Resolves a stored filename safely inside a storage subdirectory (prevents path traversal).
 */
function og_safe_storage_file(string $subdir, string $filename): ?string
{
    if (!preg_match('/^[a-f0-9]{16,64}(?:_(?:thumb|preview))?\.(jpg|jpeg|png|webp|gif)$/i', $filename)) {
        return null;
    }
    $baseDir = realpath(OG_STORAGE_PATH . '/' . $subdir);
    if ($baseDir === false) {
        return null;
    }
    $candidate = $baseDir . DIRECTORY_SEPARATOR . basename($filename);
    if (!is_file($candidate)) {
        return null;
    }
    $real = realpath($candidate);
    if ($real === false || !str_starts_with($real, $baseDir)) {
        return null;
    }
    return $real;
}
