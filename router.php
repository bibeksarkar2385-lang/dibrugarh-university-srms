<?php

declare(strict_types=1);

/**
 * SRMS development router for the PHP built-in server:
 *
 *     php -S 127.0.0.1:8000 router.php
 *
 * Deny-by-default:
 *   - /api/*  : only *.php files that really live inside backend/api/
 *   - /*      : only whitelisted static file types that really live inside SRMS/
 *   - anything else (backend/, database/, docs/, frontend/, .env, *.sql,
 *     *.backup, dotfiles, "../" tricks) gets a plain 404.
 *
 * This router is for local development only. In production, point the web
 * server document root at SRMS/ and expose backend/api/ only; keep backend/.env
 * outside the document root.
 */

const SRMS_ROUTER_ROOT = __DIR__;

/** Static file types that may be served from SRMS/. Everything else is denied. */
const SRMS_STATIC_TYPES = [
    'html'  => 'text/html; charset=utf-8',
    'css'   => 'text/css; charset=utf-8',
    'js'    => 'application/javascript; charset=utf-8',
    'json'  => 'application/json; charset=utf-8',
    'png'   => 'image/png',
    'jpg'   => 'image/jpeg',
    'jpeg'  => 'image/jpeg',
    'gif'   => 'image/gif',
    'webp'  => 'image/webp',
    'svg'   => 'image/svg+xml',
    'ico'   => 'image/x-icon',
    'pdf'   => 'application/pdf',
    'woff2' => 'font/woff2',
    'woff'  => 'font/woff',
    'ttf'   => 'font/ttf',
];

function srmsRouterNotFound(bool $json): bool
{
    http_response_code(404);
    header('X-Content-Type-Options: nosniff');

    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'API route not found.']);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<h1>404 Not Found</h1>';
    }

    return true;
}

/**
 * Returns the decoded request path, or null if it is unsafe.
 * Unsafe: NUL bytes, backslashes, "." / ".." segments, dotfile segments.
 */
function srmsRouterSafePath(?string $rawPath): ?string
{
    if ($rawPath === null || $rawPath === '' || $rawPath[0] !== '/') {
        return null;
    }

    $decoded = rawurldecode($rawPath);

    if (str_contains($decoded, "\0") || str_contains($decoded, '\\')) {
        return null;
    }

    foreach (explode('/', $decoded) as $segment) {
        if ($segment === '') {
            continue;
        }
        if ($segment[0] === '.') {
            return null; // "..", ".", ".env", ".git", ".DS_Store"
        }
    }

    return $decoded;
}

/** Resolve $relative under $baseDir; null unless the real path stays inside it. */
function srmsRouterResolveInside(string $baseDir, string $relative): ?string
{
    $base = realpath($baseDir);
    if ($base === false) {
        return null;
    }

    $path = realpath($base . DIRECTORY_SEPARATOR . ltrim($relative, '/'));
    if ($path === false || !is_file($path)) {
        return null;
    }

    if (!str_starts_with($path, $base . DIRECTORY_SEPARATOR)) {
        return null;
    }

    return $path;
}

$uri = srmsRouterSafePath(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: null);

if ($uri === null) {
    return srmsRouterNotFound(false);
}

// 1. API routes: only *.php files inside backend/api/
if ($uri === '/api' || str_starts_with($uri, '/api/')) {
    $sub = trim(substr($uri, 4), '/');
    $apiFile = null;

    if ($sub !== '') {
        foreach ([$sub, $sub . '.php', $sub . '/index.php'] as $candidate) {
            $resolved = srmsRouterResolveInside(SRMS_ROUTER_ROOT . '/backend/api', $candidate);
            if ($resolved !== null && strtolower(pathinfo($resolved, PATHINFO_EXTENSION)) === 'php') {
                $apiFile = $resolved;
                break;
            }
        }
    }

    if ($apiFile === null) {
        return srmsRouterNotFound(true);
    }

    require $apiFile; // top-level scope, same as before
    return true;
}

// 2. React SPA: only built files inside its dedicated static directory.
if ($uri === '/react-app' || str_starts_with($uri, '/react-app/')) {
    $reactPath = ltrim(substr($uri, strlen('/react-app')), '/');
    $isReactRoute = $reactPath === ''
        || str_ends_with($uri, '/')
        || !str_contains(basename($reactPath), '.');
    $reactRelative = $reactPath === '' || str_ends_with($uri, '/')
        ? 'index.html'
        : $reactPath;
    $reactRoot = SRMS_ROUTER_ROOT . '/SRMS/react-app';
    $staticFile = srmsRouterResolveInside($reactRoot, $reactRelative);

    if ($staticFile === null && $isReactRoute) {
        $staticFile = srmsRouterResolveInside($reactRoot, 'index.html');
    }

    if ($staticFile === null) {
        return srmsRouterNotFound(false);
    }

    $extension = strtolower(pathinfo($staticFile, PATHINFO_EXTENSION));
    if (!isset(SRMS_STATIC_TYPES[$extension])) {
        return srmsRouterNotFound(false);
    }

    header('Content-Type: ' . SRMS_STATIC_TYPES[$extension]);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string) filesize($staticFile));
    readfile($staticFile);
    return true;
}

// 2. Static frontend: only whitelisted file types inside SRMS/
$relative = ($uri === '/') ? '/index.html' : $uri;
$staticFile = srmsRouterResolveInside(SRMS_ROUTER_ROOT . '/SRMS', $relative);

if ($staticFile === null) {
    return srmsRouterNotFound(false);
}

$extension = strtolower(pathinfo($staticFile, PATHINFO_EXTENSION));

if (!isset(SRMS_STATIC_TYPES[$extension])) {
    return srmsRouterNotFound(false);
}

header('Content-Type: ' . SRMS_STATIC_TYPES[$extension]);
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . (string) filesize($staticFile));
readfile($staticFile);

return true;
