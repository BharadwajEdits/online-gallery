<?php
/**
 * ONLINE GALLERY (v1.0.0) - Permanent Developer Credits & Attribution
 *
 * Free to use under the MIT License.
 * Credits: memorables, AK33Studios & BB's Editz (https://www.youtube.com/@bbseditz)
 *
 * Testing Notice: All security systems are working in this build, but this v1
 * release is for testing purposes only (not for official use). Use at your own
 * risk — images could be leaked and the authors are not responsible.
 */

if (!defined('OG_ROOT')) {
    exit('Direct access denied.');
}

// Immutable server-side developer attribution constants.
// Custom gallery branding (site_name, site_tagline, site_logo) is kept strictly
// separate from developer credits. No administrator setting may alter these values.
define('OG_DEV_PRODUCT', 'ONLINE GALLERY');
define('OG_DEV_VERSION', 'v1.0.0');
define('OG_DEV_MAKER', 'memorables');
define('OG_DEV_STUDIO', 'AK33Studios');
define('OG_DEV_PARTNER', "BB's Editz");
define('OG_DEV_YOUTUBE', 'https://www.youtube.com/@bbseditz');
define('OG_DEV_COLLAB', "memorables, AK33Studios & BB's Editz");
define('OG_DEV_POWERED', "Powered by memorables, AK33Studios & BB's Editz");
define('OG_DEV_COPYRIGHT_LINE', "Free to Use (MIT) · Credits: memorables, AK33Studios & BB's Editz");
define('OG_DEV_PROPRIETARY_NOTICE', "ONLINE GALLERY v1.0.0 is free to use under the MIT License by memorables, AK33Studios & BB's Editz. All security systems are implemented and working, but this v1 release is for testing only (not for official use). Use at your own risk — images can potentially be leaked and we are not responsible.");
define('OG_DEV_SIGNATURE_HASH', hash('sha256', OG_DEV_PRODUCT . '|' . OG_DEV_COLLAB . '|' . OG_DEV_YOUTUBE));

/**
 * Verifies that immutable developer attribution constants remain intact.
 */
function og_verify_credits_integrity(): bool
{
    $expected = hash('sha256', OG_DEV_PRODUCT . '|' . OG_DEV_COLLAB . '|' . OG_DEV_YOUTUBE);
    return hash_equals(OG_DEV_SIGNATURE_HASH, $expected);
}

/**
 * Returns structured immutable developer credit metadata for templates/APIs.
 */
function og_get_developer_credits(): array
{
    return [
        'product' => OG_DEV_PRODUCT,
        'version' => OG_DEV_VERSION,
        'maker' => OG_DEV_MAKER,
        'developer' => OG_DEV_STUDIO,
        'partner' => OG_DEV_PARTNER,
        'youtube' => OG_DEV_YOUTUBE,
        'collab' => OG_DEV_COLLAB,
        'powered' => OG_DEV_POWERED,
        'copyright' => OG_DEV_COPYRIGHT_LINE,
        'notice' => OG_DEV_PROPRIETARY_NOTICE,
        'integrity' => og_verify_credits_integrity(),
    ];
}

/**
 * Renders the permanent developer footer component.
 * Must remain visible across gallery, admin dashboard, login, installer, and share pages.
 */
function og_render_permanent_footer(string $extraClass = ''): string
{
    $cls = trim('og-permanent-footer ' . $extraClass);
    return '<footer class="' . htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') . '" data-og-attribution="locked">'
        . '<div class="og-footer-inner">'
        . '<div class="og-footer-brand">'
        . '<span class="og-footer-product">' . htmlspecialchars(OG_DEV_PRODUCT . ' ' . OG_DEV_VERSION, ENT_QUOTES, 'UTF-8') . '</span>'
        . '<span class="og-footer-sep" aria-hidden="true">·</span>'
        . '<span>Credits: <strong>' . htmlspecialchars(OG_DEV_MAKER, ENT_QUOTES, 'UTF-8') . '</strong>, <strong>' . htmlspecialchars(OG_DEV_STUDIO, ENT_QUOTES, 'UTF-8') . '</strong> &amp; '
        . '<a href="' . htmlspecialchars(OG_DEV_YOUTUBE, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;"><strong>' . htmlspecialchars(OG_DEV_PARTNER, ENT_QUOTES, 'UTF-8') . '</strong></a></span>'
        . '</div>'
        . '<div class="og-footer-copy">' . htmlspecialchars(OG_DEV_COPYRIGHT_LINE, ENT_QUOTES, 'UTF-8') . ' · Testing Version — Use at Your Own Risk</div>'
        . '</div>'
        . '</footer>';
}

/**
 * Renders the compact permanent credit badge (for login, loading screen, share headers).
 */
function og_render_credit_badge(): string
{
    return '<div class="og-credit-badge" data-og-attribution="locked">'
        . '<span>' . htmlspecialchars(OG_DEV_COLLAB, ENT_QUOTES, 'UTF-8') . '</span>'
        . '</div>';
}
