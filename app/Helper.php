<?php

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use enshrined\svgSanitize\Sanitizer;

/**
 * @param $bytes
 * @param bool $is_drive_size
 * @param string $beforeunit
 * @param string $afterunit
 * @return string
 */
function format_bytes($bytes, bool $is_drive_size = true, string $beforeunit = '', string $afterunit = ''): string
{
    $btype = ($is_drive_size === true) ? 1000 : 1024;
    $labels = ['B', 'KB', 'MB', 'GB', 'TB'];
    // use 1000 rather than 1024 to simulate HD size not real size
    for ($x = 0; $bytes >= $btype && $x < (count($labels) - 1); $bytes /= $btype, $x++) ;
    if ($labels[$x] == 'TB') {
        return round($bytes, 3) . $beforeunit . $labels[$x] . $afterunit;
    } elseif ($labels[$x] == 'GB') {
        return round($bytes, 2) . $beforeunit . $labels[$x] . $afterunit;
    } elseif ($labels[$x] == 'MB') {
        return round($bytes, 2) . $beforeunit . $labels[$x] . $afterunit;
    } else {
        return round($bytes, 0) . $beforeunit . $labels[$x] . $afterunit;
    }
}

function parse_size($size) {
    $unit = strtolower(substr($size, -1));
    $bytes = (int)$size;
    switch($unit) {
        case 'g': $bytes *= 1024 * 1024 * 1024; break;
        case 'm': $bytes *= 1024 * 1024; break;
        case 'k': $bytes *= 1024; break;
    }
    return $bytes;
}

/**
 * @param $title
 * @param string $separator
 * @param string $language
 * @return string
 */
function str_slug($title, string $separator = '-', string $language = 'en'): string
{
    return Str::slug($title, $separator, $language);
}

if (!function_exists('str_is')) {
    /**
     * Determine if a given string matches a given pattern.
     *
     * @param string|array $pattern
     * @param string $value
     * @return bool
     *
     * @deprecated Str::is() should be used directly instead. Will be removed in Laravel 6.0.
     */
    function str_is($pattern, string $value): bool
    {
        return Str::is($pattern, $value);
    }
}

/**
 * @param $hex
 * @return float|int
 */
function get_brightness($hex)
{
    // returns brightness value from 0 to 255
    // strip off any leading #
    // $hex = str_replace('#', '', $hex);
    $hex = preg_replace("/[^0-9A-Fa-f]/", '', $hex);
    // Three digits, or four when the last one is the transparency
    if (strlen($hex) == 3 || strlen($hex) == 4) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }

    $c_r = hexdec(substr($hex, 0, 2));
    $c_g = hexdec(substr($hex, 2, 2));
    $c_b = hexdec(substr($hex, 4, 2));

    return (($c_r * 299) + ($c_g * 587) + ($c_b * 114)) / 1000;
}

/**
 * @param $hex
 * @return string
 */
function title_color($hex): string
{
    if (get_brightness($hex) > 130) {
        return ' black';
    } else {
        return ' white';
    }
}

/**
 * The "Link opens in" setting as the target attribute of a link or form
 *
 * @return string
 */
function getLinkTargetAttribute(): string
{
    $target = \App\Setting::fetch('window_target');

    if ($target === 'current') {
        return '';
    } else {
        return ' target="' . e($target) . '"';
    }
}

/**
 * @param $name
 * @return array|string|string[]|null
 */
function className($name)
{
    return preg_replace('/[^\p{L}\p{N}]/u', '', $name);
}

/**
 * Whether following a link to this address would run it as script. Any other
 * scheme is fine, as tiles also open things like ssh:, steam: and tel: links.
 *
 * Browsers skip line breaks and tabs in an address, and control characters and
 * spaces before it, so those are left out before looking at the scheme.
 */
function isScriptUrl(string $url): bool
{
    return preg_match('/^(javascript|vbscript|data):/i', preg_replace('/[\x00-\x20]+/', '', $url)) === 1;
}

/**
 * An SVG without scripts, other active content or references to other sites.
 * Gradients, reused shapes and embedded images stay.
 *
 * @return string|null null when it is not a well-formed SVG
 */
function sanitizeSvg(string $svg): ?string
{
    $sanitizer = new Sanitizer();
    $sanitizer->removeRemoteReferences(true);
    $sanitized = $sanitizer->sanitize($svg);

    // false for a file that cannot be parsed, '' for an empty one
    if (! $sanitized || stripos($sanitized, '<script') !== false) {
        return null;
    }

    return $sanitized;
}

/**
 * Whether a file is an image that may be stored with this extension. An SVG only
 * counts with its own one, as that is what decides whether it gets sanitized.
 *
 * @param string $file
 * @param string $extension
 * @return bool
 */
function isImage(string $file, string $extension): bool
{
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'bmp', 'gif', 'svg', 'webp', 'ico'];

    if (!in_array($extension, $allowedExtensions)) {
        return false;
    }

    $tempFileName = @tempnam("/tmp", "image-check-");

    try {
        $handle = fopen($tempFileName, "w");

        fwrite($handle, $file);
        fclose($handle);

        if ($extension === 'svg') {
            file_put_contents($tempFileName, sanitizeSvg($file) ?? '');

            return 'image/svg+xml' === mime_content_type($tempFileName);
        }

        $size = @getimagesize($tempFileName);
        return is_array($size) && str_starts_with($size['mime'], 'image') && $size['mime'] !== 'image/svg+xml';
    } finally {
        @unlink($tempFileName);
    }
}

/**
 * The roles the proxy forwarded with the request in the AUTH_ROLES_HEADER
 * header, split on AUTH_ROLES_DELIMITER (a comma when that is blank). Entries
 * are trimmed so "media, admin" holds "admin", and blank ones are dropped: a
 * request without the header holds no roles, never the empty-string role.
 *
 * @return list<string>
 */
function requestRoles(Request $request): array
{
    $delimiter = (string) config('app.auth_roles_delimiter');
    // A null name would make header() return every header as an array.
    $header = (string) $request->header((string) config('app.auth_roles_header'), '');
    $roles = array_map('trim', explode($delimiter === '' ? ',' : $delimiter, $header));

    return array_values(array_filter($roles, fn (string $role) => $role !== ''));
}

/**
 * Whether the visitor gets the admin controls (reordering, pinning,
 * settings). Always true unless roles mode is on, where it needs the admin
 * role among requestRoles(). A request without the header holds no roles,
 * which fails closed, and so does an unset or blank AUTH_ROLES_ADMIN.
 */
function adminControlsEnabled(?Request $request = null): bool
{
    if (! config('app.auth_roles_enable')) {
        return true;
    }

    $admin = trim((string) config('app.auth_roles_admin'));
    if ($admin === '') {
        return false;
    }

    return in_array($admin, requestRoles($request ?? request()), true);
}

/**
 * Whether the visitor uses HTTPS, by what a reverse proxy says, and the links
 * on the page are http:// all the same.
 *
 * Links follow the header of a trusted proxy, HTTPS to Heimdall itself and
 * FORCE_HTTPS, so any of these makes it false. Anyone can send the header. It
 * must decide no more than whether its sender is told about this.
 */
function linksLoseHttps(Request $request): bool
{
    $scheme = trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto'))[0]);

    return strtolower($scheme) === 'https' && str_starts_with(url(''), 'http://');
}

/**
 * An address saved as Heimdall saw the request, as links have it.
 *
 * FORCE_HTTPS counts for links only, so behind a proxy that is not trusted the
 * saved address is still http://. One that is not on the host and port of this
 * request stays as it is: there may be no HTTPS there.
 */
function addressForLinks(string $address, Request $request): string
{
    $root = $request->root();

    if ($request->isSecure() || ! str_starts_with(url(''), 'https://')
        || ! preg_match('~^'.preg_quote($root, '~').'(?=[/?#]|$)~D', $address)) {
        return $address;
    }

    return url('').substr($address, strlen($root));
}
