<?php
/**
 * ONLINE GALLERY - Optional External AI Image Detection Service
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

if (!defined('OG_ROOT')) {
    exit('Direct access denied.');
}

/**
 * Analyzes an image via an explicitly configured external Vision API.
 * Never pretends AI detection works without an explicit enabled setting & API key.
 */
function og_ai_analyze_photo(array $photo): array
{
    $settings = og_get_settings(true);
    $enabled = ($settings['ai_enabled'] ?? '0') === '1';
    $provider = (string) ($settings['ai_provider'] ?? 'none');
    $apiKey = trim((string) ($settings['ai_api_key'] ?? ''));

    if (!$enabled || $provider === 'none' || $apiKey === '') {
        return [
            'ok' => false,
            'configured' => false,
            'error' => 'External AI detection is disabled or not configured. Enable AI in AI Detection settings and provide an API key, or use manual tagging and categorization.',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'configured' => true,
            'error' => 'PHP cURL extension is required for external AI API requests.',
        ];
    }

    // Use thumbnail or preview to keep payload fast and within shared hosting limits
    $imgPath = og_safe_storage_file('thumbnails', (string) ($photo['preview_filename'] ?: $photo['thumbnail_filename']));
    if (!$imgPath) {
        $imgPath = og_safe_storage_file('originals', (string) $photo['stored_filename']);
    }
    if (!$imgPath) {
        return ['ok' => false, 'configured' => true, 'error' => 'Image file not found on disk.'];
    }

    $binary = file_get_contents($imgPath);
    if ($binary === false) {
        return ['ok' => false, 'configured' => true, 'error' => 'Unable to read image for analysis.'];
    }
    $b64 = base64_encode($binary);
    $mime = (string) $photo['mime_type'];

    $prompt = 'Analyze this private photograph and return ONLY strict JSON with keys: '
        . '"caption" (concise 1-sentence description), '
        . '"categories" (array chosen from: People, Animals, Cars, Buildings, Nature, Food, Documents, Screenshots, Landscapes, Objects, Indoor, Outdoor), '
        . '"objects" (array of specific detected objects/subjects, max 8), '
        . '"suggested_tags" (array of lowercase single/two-word tags, max 8), '
        . '"suggested_topic" (one of: Personal, Family, Friends, Travel, Events, Nature, Work, Screenshots, Other).';

    if ($provider === 'gemini') {
        $model = trim((string) ($settings['ai_model'] ?? '')) ?: 'gemini-2.5-flash';
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
        $payload = [
            'contents' => [[
                'parts' => [
                    ['text' => $prompt],
                    ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
                ],
            ]],
            'generationConfig' => ['responseMimeType' => 'application/json'],
        ];
        $res = og_http_post_json($url, $payload, []);
        if (!$res['ok']) {
            return $res;
        }
        $text = $res['data']['candidates'][0]['content']['parts'][0]['text'] ?? '';
        return og_parse_ai_json($text);
    }

    // OpenAI or OpenAI-compatible custom endpoint
    $endpoint = $provider === 'custom'
        ? trim((string) ($settings['ai_endpoint'] ?? ''))
        : 'https://api.openai.com/v1/chat/completions';
    if ($endpoint === '') {
        return ['ok' => false, 'configured' => true, 'error' => 'Custom AI endpoint URL is missing.'];
    }
    $model = trim((string) ($settings['ai_model'] ?? '')) ?: 'gpt-4o-mini';

    $payload = [
        'model' => $model,
        'response_format' => ['type' => 'json_object'],
        'messages' => [[
            'role' => 'user',
            'content' => [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$b64}"]],
            ],
        ]],
        'max_tokens' => 400,
    ];

    $res = og_http_post_json($endpoint, $payload, ['Authorization: Bearer ' . $apiKey]);
    if (!$res['ok']) {
        return $res;
    }
    $text = $res['data']['choices'][0]['message']['content'] ?? '';
    return og_parse_ai_json($text);
}

function og_http_post_json(string $url, array $payload, array $extraHeaders): array
{
    $ch = curl_init($url);
    $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'configured' => true, 'error' => 'AI API network error: ' . $err];
    }
    $decoded = json_decode($raw, true);
    if ($httpCode >= 400 || !is_array($decoded)) {
        $msg = is_array($decoded) ? ($decoded['error']['message'] ?? "HTTP {$httpCode}") : "HTTP {$httpCode}";
        return ['ok' => false, 'configured' => true, 'error' => 'AI provider error: ' . $msg];
    }
    return ['ok' => true, 'data' => $decoded];
}

function og_parse_ai_json(string $rawText): array
{
    $clean = trim($rawText);
    if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $clean, $m)) {
        $clean = $m[1];
    }
    $data = json_decode($clean, true);
    if (!is_array($data)) {
        return ['ok' => false, 'configured' => true, 'error' => 'AI provider returned an unexpected response format.'];
    }
    return [
        'ok' => true,
        'configured' => true,
        'result' => [
            'caption' => substr(trim((string) ($data['caption'] ?? '')), 0, 500),
            'categories' => array_values(array_filter(array_map('strval', (array) ($data['categories'] ?? [])))),
            'objects' => array_values(array_filter(array_map('strval', (array) ($data['objects'] ?? [])))),
            'suggested_tags' => array_values(array_filter(array_map(fn($t) => strtolower(trim((string) $t)), (array) ($data['suggested_tags'] ?? [])))),
            'suggested_topic' => trim((string) ($data['suggested_topic'] ?? 'Other')),
        ],
    ];
}
