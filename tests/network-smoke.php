<?php
// Optional real-network checks: php tests/network-smoke.php
require_once __DIR__ . '/../lib/fetch.php';
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$response = secureFetch('https://example.com/');
if ($response['status'] !== 200 || strpos(strtolower($response['body']), '<html') === false) {
    throw new RuntimeException('Public HTTPS fetch failed.');
}
echo "PASS: Public HTTPS fetch with verified certificate and pinned address\n";
try {
    secureFetch('https://example.com/', null, 10);
    throw new LogicException('Body limit was not enforced.');
} catch (RuntimeException $error) {
    if (strpos($error->getMessage(), 'size limit') === false) throw $error;
    echo "PASS: Response body limit enforced\n";
}
foreach (['http://127.0.0.1/', 'http://169.254.169.254/', 'http://[::1]/'] as $url) {
    try {
        secureFetch($url);
        throw new LogicException('Non-public target was not blocked.');
    } catch (RuntimeException $error) {
        if (strpos($error->getMessage(), 'destinations are not supported') === false) throw $error;
        echo "PASS: Request blocked before connecting: $url\n";
    }
}
$redirectEndpoint = 'https://httpbingo.org/redirect-to?url=';
$redirected = secureFetch($redirectEndpoint . rawurlencode('https://example.com/'));
if ($redirected['status'] !== 200 || count($redirected['redirects']) !== 1 || $redirected['url'] !== 'https://example.com/') {
    throw new RuntimeException('Public redirect chain was not captured.');
}
echo "PASS: Public redirect revalidated and final response recorded\n";
