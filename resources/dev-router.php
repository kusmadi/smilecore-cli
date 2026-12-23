<?php

declare(strict_types=1);

/**
 * Router untuk `smile serve` (PHP built-in server).
 *
 * Server bawaan PHP tidak mengirim header cache untuk berkas statis, sehingga browser
 * memakai CSS/JS lama setelah diedit. Router ini menandai semua respons `no-store` dan
 * menyajikan berkas statis sendiri; permintaan lain diteruskan ke front controller.
 */

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
header_remove('X-Powered-By');

$root = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$file = $root === false ? false : realpath($root . rawurldecode($uri));

$relative = $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR)
    ? substr($file, strlen($root) + 1)
    : '';
$hidden = false;
foreach (explode('/', str_replace('\\', '/', $relative)) as $segment) {
    // Jangan sajikan dotfile (mis. .htaccess, .env), kecuali /.well-known.
    if ($segment !== '' && $segment[0] === '.' && $segment !== '.well-known') {
        $hidden = true;
        break;
    }
}

if ($file !== false && !$hidden && is_file($file) && str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
    /** @var array<string, string> $types */
    $types = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'map' => 'application/json; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'txt' => 'text/plain; charset=UTF-8',
        'xml' => 'application/xml; charset=UTF-8',
        'pdf' => 'application/pdf',
        'wasm' => 'application/wasm',
        'mp4' => 'video/mp4',
    ];

    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

    header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
    header('Content-Length: ' . (string) filesize($file));
    readfile($file);

    return true;
}

require $root . '/index.php';
