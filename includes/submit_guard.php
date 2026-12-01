<?php
declare(strict_types=1);

/**
 * Guards for POST /api/submit-comment only.
 * Comment reads and POST /api/webmention are not covered by these helpers.
 */

function default_submit_allowed_hosts(): array
{
    return ['alongtheray.com', 'www.alongtheray.com'];
}

/**
 * @param mixed $raw
 * @return list<string>
 */
function normalize_submit_allowed_hosts(mixed $raw): array
{
    if (!is_array($raw)) {
        return default_submit_allowed_hosts();
    }

    $hosts = [];
    foreach ($raw as $value) {
        if (!is_string($value) && !is_int($value)) {
            continue;
        }
        $host = strtolower(trim((string)$value));
        if ($host === '') {
            continue;
        }
        if (str_contains($host, '://')) {
            $parsed = parse_url($host, PHP_URL_HOST);
            $host = is_string($parsed) ? strtolower($parsed) : '';
        }
        $host = rtrim($host, '.');
        if ($host !== '' && str_contains($host, ':') && !str_starts_with($host, '[')) {
            $host = explode(':', $host, 2)[0];
        }
        if ($host !== '') {
            $hosts[] = $host;
        }
    }

    $hosts = array_values(array_unique($hosts));
    return $hosts === [] ? default_submit_allowed_hosts() : $hosts;
}

function submit_allowed_hosts(array $config): array
{
    return normalize_submit_allowed_hosts($config['submit_allowed_hosts'] ?? null);
}

function host_from_url(string $url): ?string
{
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return null;
    }
    return strtolower(rtrim($host, '.'));
}

/**
 * Prefer Origin. Use Referer only when Origin is absent.
 * A present but unusable Origin (including the literal "null") does not fall through to Referer.
 */
function host_from_origin_or_referer(?string $origin, ?string $referer): ?string
{
    $origin = trim((string)$origin);
    if ($origin !== '') {
        if (strcasecmp($origin, 'null') === 0) {
            return null;
        }
        return host_from_url($origin);
    }

    $referer = trim((string)$referer);
    if ($referer !== '') {
        return host_from_url($referer);
    }

    return null;
}

function is_allowed_submit_origin(array $config, ?string $origin = null, ?string $referer = null): bool
{
    if ($origin === null) {
        $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    }
    if ($referer === null) {
        $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
    }

    $host = host_from_origin_or_referer($origin, $referer);
    if ($host === null) {
        return false;
    }

    return in_array($host, submit_allowed_hosts($config), true);
}

/**
 * Last non-empty path segment, normalized the same way public/embed.js
 * derivePostSlugFromLocation() + normalizePostSlug() do.
 */
function slug_from_page_path(string $pagePath): string
{
    $parsed = parse_url($pagePath, PHP_URL_PATH);
    $pathname = is_string($parsed) && $parsed !== '' ? $parsed : $pagePath;

    $trimmed = trim($pathname, '/');
    if ($trimmed === '') {
        return 'home';
    }

    $parts = array_values(array_filter(explode('/', $trimmed), static fn(string $part): bool => $part !== ''));
    if ($parts === []) {
        return 'home';
    }

    $last = (string)end($parts);
    $withoutExtension = preg_replace('/\.[a-z0-9]{1,10}$/i', '', $last);
    if (!is_string($withoutExtension)) {
        $withoutExtension = $last;
    }
    if (strtolower($withoutExtension) === 'index') {
        return 'home';
    }

    $decoded = rawurldecode($withoutExtension);
    $normalized = strtolower($decoded);
    $normalized = preg_replace('/[^a-z0-9\-]+/', '-', $normalized) ?? '';
    $normalized = preg_replace('/-+/', '-', $normalized) ?? '';
    return trim($normalized, '-');
}

/**
 * @return string|null Error message when the submit should be rejected with HTTP 400; null if OK.
 */
function submit_page_path_error(string $pagePath, string $postSlug): ?string
{
    if (trim($pagePath) === '') {
        return 'page_path is required';
    }

    $derived = slug_from_page_path($pagePath);
    if ($derived === '' || $derived !== $postSlug) {
        return 'page_path does not match post_slug';
    }

    return null;
}
