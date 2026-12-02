<?php
function fetchRobots($url) {
    $parts = parse_url($url);
    $robotsURL = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/robots.txt';
    try {
        $response = secureFetch($robotsURL, microtime(true) + 5, 512000);
        $status = $response['status'];
        if ($status >= 400 && $status < 500 && $status !== 429) {
            return ['state' => 'missing', 'url' => $robotsURL, 'body' => '', 'http_status' => $status];
        }
        if ($status < 200 || $status >= 300 || preg_match('~^\s*(?:<!doctype|<html)~i', $response['body'])) {
            return ['state' => 'unknown', 'url' => $robotsURL, 'body' => '', 'http_status' => $status];
        }
        return ['state' => 'checked', 'url' => $robotsURL, 'body' => $response['body'], 'http_status' => $status];
    } catch (RuntimeException $error) {
        return ['state' => 'unknown', 'url' => $robotsURL, 'body' => ''];
    }
}

// Evaluate Googlebot groups, merging equally specific groups and preferring Allow on ties.
function robotsRule($text, $url) {
    $groups = []; $agents = []; $rules = [];
    foreach (preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $text)) as $line) {
        $line = trim(explode('#', $line, 2)[0]);
        if (strpos($line, ':') === false) continue;
        list($key, $value) = explode(':', $line, 2);
        $key = strtolower(trim($key)); $value = trim($value);
        if ($key === 'user-agent') {
            if ($rules) { $groups[] = [$agents, $rules]; $agents = []; $rules = []; }
            $agents[] = strtolower($value);
        } elseif (in_array($key, ['allow', 'disallow'], true) && $agents) {
            $rules[] = [$key, $value];
        }
    }
    if ($agents) $groups[] = [$agents, $rules];
    $specific = false;
    foreach ($groups as $group) if (in_array('googlebot', $group[0], true)) $specific = true;
    $path = parse_url($url, PHP_URL_PATH) ?: '/';
    if (parse_url($url, PHP_URL_QUERY) !== null) $path .= '?' . parse_url($url, PHP_URL_QUERY);
    $bestLength = -1; $allowed = true; $matched = '';
    foreach ($groups as $group) {
        if (!in_array($specific ? 'googlebot' : '*', $group[0], true)) continue;
        foreach ($group[1] as $rule) {
            list($kind, $pattern) = $rule;
            if ($pattern === '' || $pattern[0] !== '/') continue;
            $end = substr($pattern, -1) === '$';
            $plain = $end ? substr($pattern, 0, -1) : $pattern;
            $regex = '~^' . str_replace('\*', '.*', preg_quote($plain, '~')) . ($end ? '$' : '') . '~';
            $length = strlen(str_replace('*', '', $plain));
            if (preg_match($regex, $path) && ($length > $bestLength || ($length === $bestLength && $kind === 'allow'))) {
                $allowed = $kind === 'allow'; $bestLength = $length; $matched = $kind . ': ' . $pattern;
            }
        }
    }
    return ['allowed' => $allowed, 'rule' => $matched];
}

function applicableHeaderDirectives($values) {
    $result = [];
    foreach ($values as $value) {
        $scope = '';
        foreach (explode(',', strtolower($value)) as $token) {
            $token = trim($token);
            // Directive values containing a colon (e.g. max-snippet) are not bot scopes.
            if (preg_match('/^([a-z][a-z0-9_-]*):\s*(.*)$/', $token, $m) &&
                !in_array($m[1], ['unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview'], true)) {
                $scope = $m[1]; $token = $m[2];
            }
            if ($scope === '' || $scope === 'googlebot') $result[] = $token;
        }
    }
    return $result;
}

function analyzeIndexability($data, $headers, $robots) {
    $directives = array_merge($data['meta_values']['robots'] ?? [], $data['meta_values']['googlebot'] ?? [],
        applicableHeaderDirectives($headers['x-robots-tag'] ?? []));
    $noindex = (bool) preg_match('/(?:^|[\s,])(?:noindex|none)(?:$|[\s,])/i', implode(',', $directives));
    $robots = $robots ?? ['state' => 'unknown', 'body' => ''];
    $rule = $robots['state'] === 'checked' ? robotsRule($robots['body'], $data['original_url']) : ['allowed' => true, 'rule' => ''];
    $reasons = [];
    $status = 'eligible';
    if ($data['http_status'] < 200 || $data['http_status'] >= 300 || $data['http_status'] === 204) { $status = 'blocked'; $reasons[] = 'HTTP ' . $data['http_status'] . ': review the page response.'; }
    if ($noindex) { $status = 'blocked'; $reasons[] = 'An applicable robots meta tag or X-Robots-Tag header contains noindex/none.'; }
    if (!$rule['allowed']) { $status = 'blocked'; $reasons[] = 'Googlebot crawling is blocked by robots.txt (' . $rule['rule'] . '). The URL may still appear in search results.'; }
    if ($robots['state'] === 'unknown') { if ($status !== 'blocked') $status = 'unknown'; $reasons[] = 'robots.txt could not be checked; crawl permission is unknown.'; }
    if (count($data['canonical_urls']) > 1) { if ($status === 'eligible') $status = 'review'; $reasons[] = 'Multiple canonical declarations require review.'; }
    if (count($data['canonical_urls']) === 1 && $data['canonical_urls'][0] === '') {
        if ($status === 'eligible') $status = 'review'; $reasons[] = 'The canonical declaration has an empty URL.';
    }
    if (!empty($data['link_canonical'])) {
        $canonical = preg_replace('/#.*$/', '', $data['link_canonical']);
        if (!safeHTTPURL($canonical)) { if ($status === 'eligible') $status = 'review'; $reasons[] = 'The canonical URL is invalid or uses an unsupported scheme.'; }
        elseif ($canonical !== preg_replace('/#.*$/', '', $data['original_url'])) { if ($status === 'eligible') $status = 'review'; $reasons[] = 'The canonical points to another URL: ' . $canonical; }
    }
    if (!$reasons) $reasons[] = 'No blocking directives detected in the fetched HTML, response headers, or checked robots.txt rules.';
    return ['status' => $status, 'noindex' => $noindex, 'reasons' => $reasons, 'directives' => $directives,
        'robots_state' => $robots['state'], 'robots_rule' => $rule['rule'], 'crawl_allowed' => $robots['state'] === 'unknown' ? null : $rule['allowed']];
}

function buildIssues($data) {
    $issues = [];
    $add = function ($category, $priority, $title, $evidence, $fix) use (&$issues) {
        $issues[] = compact('category', 'priority', 'title', 'evidence', 'fix');
    };
    if ($data['indexability']['status'] !== 'eligible') {
        $add('indexability', $data['indexability']['status'] === 'blocked' ? 'critical' : 'medium', 'Review indexing eligibility',
            implode(' ', $data['indexability']['reasons']), 'Review the detected restrictions and canonical target. Remove indexing restrictions only if this page is intended for search.');
    }
    foreach ($data['image_details'] as $image) {
        if (!$image['has_alt']) $add('accessibility', 'high', 'Image is missing an alt attribute', $image['src'],
            'Describe the image’s purpose with alt="…". Use alt="" when it is purely decorative.');
    }
    foreach (['title' => [30, 60], 'description' => [120, 160]] as $field => $range) {
        $value = $data[$field] ?? '';
        $length = textLength($value);
        if ($value === '') $add('on-page', 'high', 'Missing ' . $field, 'No nonempty ' . $field . ' found.', 'Add a unique, accurate ' . $field . ' that describes this page.');
        elseif ($length < $range[0] || $length > $range[1]) $add('on-page', 'medium', 'Review ' . $field . ' length', $length . ' characters: ' . $value,
            'Preview the copy below. ' . $range[0] . '-' . $range[1] . ' characters is a display guideline, not a ranking requirement.');
    }
    if ($data['title_count'] !== 1) $add('on-page', 'high', 'Title declaration count', $data['title_count'] . ' title elements found.', 'Use one descriptive title element in the document head.');
    foreach (['description', 'robots', 'googlebot', 'og:title', 'og:description', 'og:image', 'twitter:card'] as $name) {
        $values = $data['meta_values'][$name] ?? [];
        if (count($values) > 1) $add('on-page', 'medium', 'Duplicate ' . $name . ' tags', implode(' | ', $values), 'Consolidate duplicate tags and resolve conflicting values.');
    }
    foreach ($data['link_details'] as $link) {
        if ($link['text'] === '') $add('accessibility', 'medium', 'Link has no visible text', $link['url'], 'Check its accessible name; add meaningful text, an aria-label, or appropriate image alt text.');
    }
    if ($data['invalid_json_ld']) $add('technical', 'high', 'Invalid JSON-LD', $data['invalid_json_ld'] . ' invalid JSON-LD blocks.', 'Fix the JSON syntax and validate the schema separately with a structured data validator.');
    if ($data['has_meta_refresh']) $add('technical', 'medium', 'Meta refresh detected', 'A refresh http-equiv meta tag was found.', 'Use an HTTP redirect when a redirect is intended.');
    $priorities = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
    usort($issues, function ($a, $b) use ($priorities) { return $priorities[$a['priority']] <=> $priorities[$b['priority']]; });
    return $issues;
}
