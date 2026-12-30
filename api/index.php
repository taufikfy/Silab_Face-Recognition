<?php

declare(strict_types=1);

// Vercel PHP 8.4 front-controller for SILAB Face Recognition
$defaults = [
    'VERCEL'            => '1',
    'DB_SCHEMA'         => 'silab',
    'PGSSLMODE'         => 'require',
    'PGCONNECT_TIMEOUT' => '8',
];

foreach ($defaults as $key => $value) {
    $current = getenv($key);
    if ($current === false || $current === '') {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

// Mark HTTPS behind Vercel Edge TLS termination
if (
    (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    || getenv('VERCEL')
) {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = 443;
}

$rootDir = realpath(__DIR__ . '/..');
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$cleanPath = ltrim($uriPath, '/');

if ($cleanPath === '' || $cleanPath === 'index.php') {
    $targetRel = 'index.php';
} elseif (in_array($cleanPath, ['admin', 'admin/'], true)) {
    $targetRel = 'admin/dashboard.php';
} elseif (in_array($cleanPath, ['login', 'admin/login'], true)) {
    $targetRel = 'pages/login.php';
} elseif (in_array($cleanPath, ['register'], true)) {
    $targetRel = 'pages/register.php';
} else {
    $targetRel = $cleanPath;
}

// Whitelist only top-level, pages/, or admin/ PHP scripts
$allowedDirs = [
    $rootDir,
    realpath($rootDir . '/pages'),
    realpath($rootDir . '/admin'),
];

$candidate = realpath($rootDir . '/' . $targetRel);
$isAllowed = false;

if ($candidate !== false && is_file($candidate) && str_ends_with(strtolower($candidate), '.php')) {
    $parentDir = realpath(dirname($candidate));
    if ($parentDir !== false && in_array($parentDir, $allowedDirs, true)) {
        $isAllowed = true;
    }
}

if (! $isAllowed) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    exit;
}

$_SERVER['SCRIPT_FILENAME'] = $candidate;
$_SERVER['SCRIPT_NAME'] = '/' . ltrim(str_replace($rootDir, '', $candidate), '/');
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];

chdir(dirname($candidate));
require $candidate;
