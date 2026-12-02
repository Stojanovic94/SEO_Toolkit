<?php
// Outbound requests are intentionally limited to public HTTP(S) on standard ports.
function normalizeURL($url) {
    $url = trim($url);
    if ($url !== '' && !preg_match('~^[a-z][a-z0-9+.-]*://~i', $url)) {
        $url = 'https://' . $url;
    }
    return $url;
}

function validateTargetURL($url) {
    if (strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
        throw new RuntimeException('The URL contains unsupported characters or is too long.');
    }
    $parts = parse_url($url);
    if (!$parts || !filter_var($url, FILTER_VALIDATE_URL) ||
        !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) ||
        isset($parts['user']) || isset($parts['pass'])) {
        throw new RuntimeException('Enter a public HTTP or HTTPS URL without credentials.');
    }
    $scheme = strtolower($parts['scheme']);
    $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
    if ($port !== ($scheme === 'https' ? 443 : 80)) {
        throw new RuntimeException('Only standard HTTP (80) and HTTPS (443) ports are supported.');
    }
    $parts['host'] = strtolower($parts['host']);
    $parts['port'] = $port;
    return $parts;
}

function publicIPv4($ip) {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    // Additional special-use ranges not consistently rejected by older PHP builds.
    $n = (float) sprintf('%u', ip2long($ip));
    foreach ([['0.0.0.0', 8], ['100.64.0.0', 10], ['192.0.0.0', 24],
        ['192.0.2.0', 24], ['192.88.99.0', 24], ['198.18.0.0', 15],
        ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 3]] as $range) {
        $start = (float) sprintf('%u', ip2long($range[0]));
        if ($n >= $start && $n < $start + pow(2, 32 - $range[1])) return false;
    }
    return true;
}

function resolvePublicTarget($host, $resolver = null) {
    if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
        $addresses = [trim($host, '[]')];
    } else {
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || strpos($host, '.') === false) {
            throw new RuntimeException('Use a public website hostname. Local hosts are not supported.');
        }
        $addresses = $resolver ? $resolver($host) : gethostbynamel($host);
    }
    if (!$addresses) throw new RuntimeException('The website could not be resolved to a public IPv4 address.');
    foreach ($addresses as $ip) {
        if (!publicIPv4($ip)) throw new RuntimeException('Private, reserved, and IPv6-only destinations are not supported.');
    }
    return $addresses[0];
}

function resolveURL($base, $reference) {
    $reference = trim($reference);
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $reference)) return $reference;
    $b = parse_url($base);
    if (!$b || empty($b['host'])) return '';
    if (substr($reference, 0, 2) === '//') return $b['scheme'] . ':' . $reference;
    $origin = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
    $r = parse_url($reference);
    if ($r === false) return '';
    $path = $r['path'] ?? '';
    if ($path === '') {
        $path = $b['path'] ?? '/';
        $query = isset($r['query']) ? '?' . $r['query'] : (isset($b['query']) ? '?' . $b['query'] : '');
    } else {
        if ($path[0] !== '/') $path = preg_replace('~/[^/]*$~', '/', ($b['path'] ?? '') ?: '/') . $path;
        $query = isset($r['query']) ? '?' . $r['query'] : '';
    }
    $segments = [];
    foreach (explode('/', $path) as $segment) {
        if ($segment === '..') array_pop($segments);
        elseif ($segment !== '.') $segments[] = $segment;
    }
    $path = implode('/', $segments);
    if ($path === '' || $path[0] !== '/') $path = '/' . $path;
    if (preg_match('~/(?:\.|\.\.)$~', $r['path'] ?? '') && substr($path, -1) !== '/') $path .= '/';
    return $origin . $path . $query . (isset($r['fragment']) ? '#' . $r['fragment'] : '');
}

function safeHTTPURL($url) {
    return is_string($url) && !preg_match('/[\x00-\x20\x7f\\\\]/', $url) &&
        filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true) &&
        parse_url($url, PHP_URL_USER) === null && parse_url($url, PHP_URL_PASS) === null;
}

function secureFetch($url, $deadline = null, $maxBytes = 2097152, $maxRedirects = 5, $transport = null, $resolver = null) {
    if ($transport === null && !extension_loaded('curl')) throw new RuntimeException('The server needs the PHP cURL extension to analyze websites.');
    $deadline = $deadline ?? microtime(true) + 15;
    $chain = [];
    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
        $url = preg_replace('/#.*$/s', '', $url);
        $target = validateTargetURL($url);
        $ip = resolvePublicTarget($target['host'], $resolver);
        $remaining = (int) (($deadline - microtime(true)) * 1000);
        if ($remaining <= 0) throw new RuntimeException('The analysis request timed out.');
        $response = $transport ? $transport($url, $target, $ip, $remaining, $maxBytes) : performPinnedRequest($url, $target, $ip, $remaining, $maxBytes);
        $headers = $response['headers']; $body = $response['body']; $status = $response['status'];
        if (in_array($status, [301, 302, 303, 307, 308], true) && isset($headers['location'][0])) {
            if ($hop === $maxRedirects) throw new RuntimeException('The website exceeded the redirect limit.');
            $next = resolveURL($url, $headers['location'][0]);
            $chain[] = ['url' => $url, 'status' => $status, 'destination' => $next];
            $url = $next;
            continue;
        }
        return ['url' => $url, 'status' => $status, 'headers' => $headers, 'body' => $body, 'redirects' => $chain];
    }
    throw new RuntimeException('The website exceeded the redirect limit.');
}

// The transport seam keeps redirect security tests deterministic and offline.
function performPinnedRequest($url, $target, $ip, $remaining, $maxBytes) {
    $headers = []; $body = ''; $headerBytes = 0; $tooLarge = false;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROXY => '',
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        // Pin the checked address; the original hostname still controls SNI and TLS verification.
        CURLOPT_RESOLVE => [$target['host'] . ':' . $target['port'] . ':' . $ip],
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT_MS => min(4000, $remaining), CURLOPT_TIMEOUT_MS => $remaining,
        CURLOPT_USERAGENT => 'SEOToolkit/1.1 (single-page audit)',
        CURLOPT_ENCODING => '',
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers, &$headerBytes, &$tooLarge) {
            $headerBytes += strlen($line);
            if ($headerBytes > 65536) { $tooLarge = true; return 0; }
            if (preg_match('~^HTTP/~', $line)) $headers = [];
            elseif (strpos($line, ':') !== false) {
                list($name, $value) = explode(':', $line, 2);
                $headers[strtolower(trim($name))][] = trim($value);
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$tooLarge, $maxBytes) {
            if (strlen($body) + strlen($chunk) > $maxBytes) { $tooLarge = true; return 0; }
            $body .= $chunk;
            return strlen($chunk);
        }
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($tooLarge) throw new RuntimeException('The response exceeded the analysis size limit.');
    if ($ok === false) throw new RuntimeException('Could not securely retrieve the website. Check its TLS certificate and availability.');
    return ['status' => $status, 'headers' => $headers, 'body' => $body];
}
