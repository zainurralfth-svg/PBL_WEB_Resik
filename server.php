<?php

$publicPath = __DIR__ . '/public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if (str_starts_with($uri, '/uploads/')) {
    $uploadsPath = realpath($publicPath . '/uploads');
    $requestedFile = realpath($publicPath . $uri);

    if (
        $uploadsPath !== false
        && $requestedFile !== false
        && str_starts_with(
            strtolower($requestedFile),
            strtolower($uploadsPath . DIRECTORY_SEPARATOR)
        )
        && is_file($requestedFile)
    ) {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        if (preg_match('#^http://(?:localhost|127\.0\.0\.1)(?::\d+)?$#i', $origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            return true;
        }

        if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
            http_response_code(405);
            header('Allow: GET, HEAD, OPTIONS');
            return true;
        }

        header('Content-Type: ' . (mime_content_type($requestedFile) ?: 'application/octet-stream'));
        header('Content-Length: ' . filesize($requestedFile));

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            readfile($requestedFile);
        }

        return true;
    }
}

if ($uri !== '/' && file_exists($publicPath . $uri)) {
    return false;
}

require_once $publicPath . '/index.php';
