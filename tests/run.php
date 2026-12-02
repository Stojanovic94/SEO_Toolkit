<?php
// No network or testing framework required: php tests/run.php
require_once __DIR__ . '/../lib/analyzer.php';
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$passed = 0;
function check($condition, $message) {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $passed++;
    echo "PASS: $message\n";
}
function rejects($action, $message) {
    $rejected = false;
    try { $action(); } catch (RuntimeException $e) { $rejected = true; }
    check($rejected, $message);
}
function fixture($name) { return file_get_contents(__DIR__ . '/fixtures/' . $name . '.html'); }
$allowed = ['state' => 'checked', 'body' => "User-agent: *\nAllow: /\n"];
$healthy = parsePage(fixture('healthy'), 'https://example.com/garden', 200, [], $allowed);
check($healthy['indexability']['status'] === 'eligible', 'Missing robots meta does not fail eligibility');
check($healthy['seo_score'] === 100, 'Complete on-page fixture earns 100 without social tags');
check($healthy['social_score'] === 0, 'Social score is separate');
check($healthy['img_with_alt'] === 2, 'Decorative empty alt attribute is accepted');
check($healthy['internal_links'] === 1 && $healthy['external_links'] === 1, 'Protocol-relative links classified; mailto and fragments excluded');
check($healthy['nofollow_links'] === 1, 'Nofollow token is case insensitive');
check($healthy['structured_data'] && $healthy['json_ld_count'] === 1, 'Valid JSON-LD detected');
check(count($healthy['issues']) === 0, 'Healthy fixture has no detailed issues');
$bad = parsePage(fixture('problematic'), 'https://example.com/page', 200, [], $allowed);
check($bad['title'] === 'First title', 'Meta tag cannot overwrite document title');
check($bad['original_url'] === 'https://example.com/page', 'Meta tag cannot overwrite audit URL');
check(is_array($bad['image_details']), 'Computed fields cannot be overwritten by metadata');
check($bad['title_count'] === 2, 'Duplicate titles detected');
check(count($bad['meta_values']['description']) === 2, 'Duplicate descriptions retained as evidence');
check($bad['indexability']['noindex'], 'Most restrictive duplicate robots tag applies');
check($bad['seo_score'] <= 49, 'Blocked page cannot receive a good audit score');
check($bad['has_meta_refresh'], 'http-equiv refresh detected');
check(!$bad['has_canonical'], 'JavaScript canonical rejected');
check(!$bad['structured_data'] && $bad['invalid_json_ld'] === 1, 'Invalid JSON-LD does not earn structured-data points');
check($bad['word_count'] === 6, 'Unicode word count excludes script and style content');
check($bad['h1_contents'][0] === 'Café déjà vu', 'UTF-8 text preserved');
check(count(array_filter($bad['issues'], function ($issue) { return $issue['title'] === 'Image is missing an alt attribute'; })) === 1, 'Exact missing-alt image identified, decorative image excluded');
$headers = ['x-robots-tag' => ['otherbot: noindex', 'googlebot: noindex, nofollow']];
$blocked = parsePage(fixture('healthy'), 'https://example.com/garden', 200, $headers, $allowed);
check($blocked['indexability']['noindex'], 'Googlebot X-Robots-Tag noindex detected');
$other = parsePage(fixture('healthy'), 'https://example.com/garden', 200, ['x-robots-tag' => ['otherbot: noindex, nofollow']], $allowed);
check(!$other['indexability']['noindex'], 'Other bot header restrictions do not apply to Googlebot');
$scoped = parsePage(fixture('healthy'), 'https://example.com/garden', 200, ['x-robots-tag' => ['noindex, otherbot: follow']], $allowed);
check($scoped['indexability']['noindex'], 'Unscoped noindex remains effective before another bot scope');
$none = parsePage(str_replace('<head>', '<head><meta name="googlebot" content="none">', fixture('healthy')), 'https://example.com/garden', 200, [], $allowed);
check($none['indexability']['noindex'], 'Googlebot meta none blocks indexing');
$unknown = parsePage(fixture('healthy'), 'https://example.com/garden');
check($unknown['indexability']['status'] === 'unknown' && $unknown['indexability']['crawl_allowed'] === null, 'Unavailable robots check remains unknown');
$missing = parsePage(fixture('healthy'), 'https://example.com/garden', 200, [], ['state' => 'missing', 'body' => '']);
check($missing['indexability']['status'] === 'eligible', 'Missing robots.txt does not block crawling');
$error = parsePage(fixture('healthy'), 'https://example.com/garden', 404, [], $allowed);
check($error['indexability']['status'] === 'blocked', 'Non-200 final status highlighted');
$created = parsePage(fixture('healthy'), 'https://example.com/garden', 201, [], $allowed);
check($created['indexability']['status'] === 'eligible', 'Successful non-200 responses are not treated as errors');
$canonical = parsePage(fixture('healthy'), 'https://example.com/another', 200, [], $allowed);
check($canonical['indexability']['status'] === 'review', 'Canonical to another URL requires review');
$robotsBlocked = parsePage(fixture('healthy'), 'https://example.com/garden', 200, [], ['state' => 'checked', 'body' => "User-agent: *\nDisallow: /garden"]);
check($robotsBlocked['indexability']['status'] === 'blocked' && !$robotsBlocked['indexability']['noindex'], 'Crawl restriction distinguished from noindex');
check(!robotsRule("User-agent: *\nDisallow: /private", 'https://example.com/private/a')['allowed'], 'Robots prefix disallow');
check(robotsRule("User-agent: *\nDisallow: /private\nAllow: /private/public", 'https://example.com/private/public/a')['allowed'], 'Most specific robots rule wins');
check(robotsRule("User-agent: *\nDisallow: /a\nAllow: /a", 'https://example.com/a')['allowed'], 'Allow wins equal-length tie');
check(robotsRule("User-agent: *\nDisallow: /\nUser-agent: Googlebot\nAllow: /", 'https://example.com/a')['allowed'], 'Specific Googlebot group overrides wildcard');
check(!robotsRule("User-agent: Googlebot\nDisallow: /a\nUser-agent: Googlebot\nDisallow: /b", 'https://example.com/b')['allowed'], 'Equally specific groups merged');
check(!robotsRule("User-agent: *\nDisallow: /*.pdf$", 'https://example.com/doc.pdf')['allowed'], 'Robots wildcard and end anchor');
check(robotsRule("User-agent: *\nDisallow: /*.pdf$", 'https://example.com/doc.pdf?x=1')['allowed'], 'Robots end anchor includes query');
check(textLength('Café') === 4, 'Character lengths count Unicode characters, not bytes');
check(resolveURL('https://example.com/a/b?old=1', '../c') === 'https://example.com/c', 'Relative redirect resolved');
check(resolveURL('https://example.com/a?old=1', '?new=2') === 'https://example.com/a?new=2', 'Query-only redirect resolved');
check(resolveURL('https://example.com', 'child') === 'https://example.com/child', 'Relative URL resolved from bare origin');
check(resolveURL('https://example.com/a', '//other.example/path') === 'https://other.example/path', 'Protocol-relative redirect resolved');
check(normalizeURL(' example.com ') === 'https://example.com', 'Domain-only normalization');
foreach (['ftp://example.com/a', 'file:///etc/passwd', 'https://user:pass@example.com', 'https://example.com:444/', "https://example.com/\r\nHeader:x", 'https://example.com\\@127.0.0.1/'] as $url) {
    rejects(function () use ($url) { validateTargetURL($url); }, 'Unsafe URL rejected: ' . json_encode($url));
}
foreach (['127.0.0.1', '10.0.0.1', '172.16.1.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '198.18.0.1', '192.0.2.1', '224.0.0.1', '255.255.255.255', '::1', '::ffff:127.0.0.1'] as $ip) {
    check(!publicIPv4($ip), 'Non-public destination rejected: ' . $ip);
}
check(publicIPv4('8.8.8.8'), 'Public IPv4 accepted');
rejects(function () { resolvePublicTarget('example.com', function () { return ['8.8.8.8', '127.0.0.1']; }); }, 'Mixed public/private DNS answers rejected');
rejects(function () { resolvePublicTarget('localhost'); }, 'Local hostname rejected');
check(resolvePublicTarget('example.com', function () { return ['8.8.8.8']; }) === '8.8.8.8', 'Checked public address selected for pinning');
check(!safeHTTPURL('javascript:alert(1)') && !safeHTTPURL('https://user@example.com/'), 'Unsafe display links rejected');
$emptyCanonical = parsePage(str_replace('href="https://example.com/garden"', 'href=""', fixture('healthy')), 'https://example.com/garden', 200, [], $allowed);
check(!$emptyCanonical['has_canonical'] && $emptyCanonical['indexability']['status'] === 'review', 'Empty canonical declaration does not count as valid');
$headerCanonical = parsePage(str_replace('<link rel="canonical" href="https://example.com/garden">', '', fixture('healthy')), 'https://example.com/garden', 200, ['link' => ['<https://example.com/another>; rel="canonical"']], $allowed);
check($headerCanonical['indexability']['status'] === 'review', 'HTTP Link canonical participates in eligibility checks');
$social = parsePage(str_replace('</head>', '<meta property="og:title" content="Sharing"><meta property="og:description" content="Description"><meta property="og:image" content="/share.jpg"><meta name="twitter:card" content="summary_large_image"></head>', fixture('healthy')), 'https://example.com/garden', 200, [], $allowed);
check($social['seo_score'] === $healthy['seo_score'] && $social['social_score'] === 100, 'Social metadata changes only the social score');
$noImages = parsePage(preg_replace('/<img[^>]*>/', '', fixture('healthy')), 'https://example.com/garden', 200, [], $allowed);
check($noImages['seo_score'] === 100, 'Pages without images are not penalized');
$namedLink = parsePage(str_replace('</body>', '<a href="/named" aria-label="Named link"></a></body>', fixture('healthy')), 'https://example.com/garden', 200, [], $allowed);
check(count($namedLink['issues']) === 0, 'Aria-labelled links do not trigger missing-name findings');
$metaData = $bad;
$metaData['final_url'] = 'https://example.com/page';
$metaData['redirects'] = [];
$metaData['title'] = '<script>alert(1)</script>';
$metaData['description'] = '"></textarea><script>alert(2)</script>';
$metaData['og:image'] = 'javascript:alert(3)';
ob_start();
require __DIR__ . '/../templates/report.php';
$rendered = ob_get_clean();
check(strpos($rendered, '<script>alert(') === false && strpos($rendered, '&lt;script&gt;') !== false, 'Imported preview copy is escaped in the rendered report');
check(strpos($rendered, 'href="javascript:') === false && strpos($rendered, 'data-image-url="javascript:') === false, 'Unsupported image schemes are not rendered as actions');
check(strpos($rendered, 'Detailed findings') !== false && strpos($rendered, 'Indexing eligibility') !== false, 'Rendered report includes evidence and eligibility');
$calls = [];
$dns = function ($host) { return $host === 'internal.example' ? ['127.0.0.1'] : ['8.8.8.8']; };
$redirectTransport = function ($url, $target, $ip) use (&$calls) {
    $calls[] = [$url, $ip];
    return ['status' => 302, 'body' => '', 'headers' => ['location' => ['http://internal.example/']]];
};
rejects(function () use ($redirectTransport, $dns) { secureFetch('https://public.example/', null, 1000, 5, $redirectTransport, $dns); }, 'Redirect to a private DNS answer rejected before transport');
check(count($calls) === 1 && $calls[0][1] === '8.8.8.8', 'Only the public pinned address reaches the transport');
$calls = [];
$fileRedirect = function ($url, $target, $ip) use (&$calls) {
    $calls[] = $url;
    return ['status' => 302, 'body' => '', 'headers' => ['location' => ['file:///etc/passwd']]];
};
rejects(function () use ($fileRedirect, $dns) { secureFetch('https://public.example/', null, 1000, 5, $fileRedirect, $dns); }, 'Redirect cannot switch to a non-HTTP protocol');
check(count($calls) === 1, 'Unsupported redirect rejected before the next request');
$loop = function () { return ['status' => 302, 'body' => '', 'headers' => ['location' => ['/again']]]; };
rejects(function () use ($loop, $dns) { secureFetch('https://public.example/', null, 1000, 1, $loop, $dns); }, 'Redirect loop stopped at configured limit');
$finalTransport = function ($url) {
    return $url === 'https://public.example/' ? ['status' => 301, 'body' => '', 'headers' => ['location' => ['/final']]] : ['status' => 200, 'body' => '<html></html>', 'headers' => ['content-type' => ['text/html']]];
};
$followed = secureFetch('https://public.example/', null, 1000, 5, $finalTransport, $dns);
check($followed['url'] === 'https://public.example/final' && $followed['status'] === 200 && count($followed['redirects']) === 1, 'Final status and resolved redirect chain recorded');
rejects(function () use ($finalTransport, $dns) { secureFetch('https://public.example/', microtime(true) - 1, 1000, 5, $finalTransport, $dns); }, 'Expired overall deadline prevents transport');
echo "\n$passed checks passed.\n";
