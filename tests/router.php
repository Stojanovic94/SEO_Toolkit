<?php
// Local development only: php -S localhost:8000 tests/router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (in_array($path, ['/style.css', '/script.js'], true)) return false;
if (in_array($path, ['/', '/api/index.php'], true)) {
    require __DIR__ . '/../api/index.php';
    return true;
}
http_response_code(404);
echo 'Not found';
