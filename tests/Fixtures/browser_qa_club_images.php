<?php

// Mirror the public storage link for synthetic club, team and sponsor profile images only.
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'browser-qa'
    || ! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
    || ! preg_match('#\A/storage/((?:clubs|teams|sponsors)/[1-9][0-9]*/profile/[a-zA-Z0-9_-]+\.(?:png|webp|jpe?g))\z#', $uri ?? '', $match)) {
    return;
}

$project = dirname(__DIR__, 2);
$expected = array_map(fn ($dir) => $project.DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition']);
$isolated = realpath($state);
$file = $isolated.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, 'storage/app/public/'.$match[1]);
if (! in_array($isolated, $expected, true) || realpath(getenv('AIRMIUS_BROWSER_QA_DIR')) !== $isolated
    || realpath($file) !== $file || ! is_file($file)) {
    http_response_code(404);
    exit;
}

$mimeType = mime_content_type($file);
if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(415);
    exit;
}
header('Content-Type: '.$mimeType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    readfile($file);
}
exit;
