<?php
require_once __DIR__ . '/fetch.php';
require_once __DIR__ . '/audit.php';

function textLength($text) {
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : preg_match_all('/./us', $text);
}

function parsePage($html, $url, $status = 200, $headers = [], $robots = null) {
    $doc = new DOMDocument();
    $previousErrors = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrors);
    
    $metaTags = [];
    $metaTags['original_url'] = $url;
    $metaTags['meta_tags'] = [];
    $metaTags['meta_values'] = [];
    $metaTags['has_meta_refresh'] = false;
    $metaTags['title_count'] = $doc->getElementsByTagName('title')->length;
    
    // Extract title
    $titleElement = $doc->getElementsByTagName('title')->item(0);
    $metaTags['title'] = $titleElement ? trim($titleElement->nodeValue) : '';
    
    // Extract all meta tags
    $metas = $doc->getElementsByTagName('meta');
    foreach ($metas as $meta) {
        $name = $meta->getAttribute('name') ?: $meta->getAttribute('property');
        if ($name) {
            $name = strtolower(trim($name));
            $metaTags['meta_tags'][$name] = $meta->getAttribute('content');
            $metaTags['meta_values'][$name][] = $meta->getAttribute('content');
            if (in_array($name, ['description', 'keywords', 'robots', 'googlebot', 'viewport', 'author', 'theme-color', 'apple-mobile-web-app-capable'], true) || strpos($name, 'og:') === 0 || strpos($name, 'twitter:') === 0) {
                $metaTags[$name] = $meta->getAttribute('content');
            }
        }
        if (strtolower($meta->getAttribute('http-equiv')) === 'refresh') $metaTags['has_meta_refresh'] = true;
    }
    
    $baseURL = $url;
    $baseElement = $doc->getElementsByTagName('base')->item(0);
    if ($baseElement && safeHTTPURL(resolveURL($url, $baseElement->getAttribute('href')))) $baseURL = resolveURL($url, $baseElement->getAttribute('href'));
    $metaTags['canonical_urls'] = [];
    foreach ($doc->getElementsByTagName('link') as $link) {
        $href = trim($link->getAttribute('href'));
        $rels = preg_split('/\s+/', strtolower(trim($link->getAttribute('rel'))));
        foreach ($rels as $rel) {
            if ($rel !== '') $metaTags['link_' . $rel] = $href === '' ? '' : resolveURL($baseURL, $href);
        }
        if (in_array('canonical', $rels, true)) $metaTags['canonical_urls'][] = $href === '' ? '' : resolveURL($baseURL, $href);
    }
    foreach ($headers['link'] ?? [] as $header) {
        if (preg_match_all('~<([^>]+)>\s*;\s*rel\s*=\s*["\']?canonical(?:["\']|\s|,|;|$)~i', $header, $matches)) {
            foreach ($matches[1] as $canonical) {
                $metaTags['link_canonical'] = resolveURL($url, $canonical);
                $metaTags['canonical_urls'][] = $metaTags['link_canonical'];
            }
        }
    }

    // Extract heading structure (H1-H6)
    $h1s = $doc->getElementsByTagName('h1');
    $h2s = $doc->getElementsByTagName('h2');
    $h3s = $doc->getElementsByTagName('h3');
    $h4s = $doc->getElementsByTagName('h4');
    $h5s = $doc->getElementsByTagName('h5');
    $h6s = $doc->getElementsByTagName('h6');
    
    $metaTags['h1_count'] = $h1s->length;
    $metaTags['h2_count'] = $h2s->length;
    $metaTags['h3_count'] = $h3s->length;
    $metaTags['h4_count'] = $h4s->length;
    $metaTags['h5_count'] = $h5s->length;
    $metaTags['h6_count'] = $h6s->length;
    
    $h1Contents = [];
    foreach ($h1s as $h1) {
        $h1Contents[] = trim($h1->nodeValue);
    }
    $metaTags['h1_contents'] = $h1Contents;
    
    // Extract image data
    $imgs = $doc->getElementsByTagName('img');
    $metaTags['img_count'] = $imgs->length;
    $metaTags['img_with_alt'] = 0;
    $metaTags['img_with_title'] = 0;
    $imageDetails = [];
    
    foreach ($imgs as $img) {
        $alt = $img->getAttribute('alt');
        $title = $img->getAttribute('title');
        if ($img->hasAttribute('alt')) {
            $metaTags['img_with_alt']++;
        }
        if (!empty($title)) {
            $metaTags['img_with_title']++;
        }
        $imageDetails[] = [
            'alt' => $alt,
            'title' => $title,
            'src' => resolveURL($baseURL, $img->getAttribute('src')),
            'has_alt' => $img->hasAttribute('alt')
        ];
    }
    $metaTags['image_details'] = $imageDetails;
    
    // Extract link analysis
    $allLinks = $doc->getElementsByTagName('a');
    $metaTags['internal_links'] = 0;
    $metaTags['external_links'] = 0;
    $metaTags['nofollow_links'] = 0;
    $metaTags['total_links'] = $allLinks->length;
    
    $metaTags['link_details'] = [];
    $urlHost = strtolower(parse_url($url, PHP_URL_HOST));
    foreach ($allLinks as $link) {
        $href = trim($link->getAttribute('href'));
        $resolved = resolveURL($baseURL, $href);
        $rel = preg_split('/\s+/', strtolower(trim($link->getAttribute('rel'))));
        if ($href !== '' && $href[0] !== '#' && safeHTTPURL($resolved)) {
            $kind = strtolower(parse_url($resolved, PHP_URL_HOST)) === $urlHost ? 'internal' : 'external';
            $metaTags[$kind . '_links']++;
            $name = trim($link->getAttribute('aria-label')) ?: trim($link->textContent);
            foreach ($link->getElementsByTagName('img') as $image) $name .= ' ' . $image->getAttribute('alt');
            foreach (preg_split('/\s+/', trim($link->getAttribute('aria-labelledby'))) as $id) {
                $label = $id !== '' ? $doc->getElementById($id) : null;
                if ($label) $name .= ' ' . $label->textContent;
            }
            $metaTags['link_details'][] = ['url' => $resolved, 'text' => trim($name), 'kind' => $kind];
        }
        if (in_array('nofollow', $rel, true)) $metaTags['nofollow_links']++;
    }

    $metaTags['json_ld_count'] = 0;
    $metaTags['invalid_json_ld'] = 0;
    foreach ($doc->getElementsByTagName('script') as $script) {
        if (strtolower(trim($script->getAttribute('type'))) === 'application/ld+json') {
            $decoded = json_decode($script->textContent);
            if (json_last_error() === JSON_ERROR_NONE && (is_object($decoded) || is_array($decoded)) && trim($script->textContent) !== '[]') $metaTags['json_ld_count']++;
            else $metaTags['invalid_json_ld']++;
        }
    }
    $metaTags['structured_data'] = $metaTags['json_ld_count'] > 0;
    $xpath = new DOMXPath($doc);
    foreach ($xpath->query('//script|//style|//noscript|//template') as $node) $node->parentNode->removeChild($node);
    $body = $doc->getElementsByTagName('body')->item(0);
    $textParts = [];
    if ($body) foreach ($xpath->query('.//text()', $body) as $node) $textParts[] = $node->nodeValue;
    $bodyText = implode(' ', $textParts);
    preg_match_all('/[\p{L}\p{N}]+(?:[\x{2019}\'-][\p{L}\p{N}]+)*/u', $bodyText, $words);
    $metaTags['word_count'] = count($words[0]);

    // Check for important meta tags
    $metaTags['has_viewport'] = isset($metaTags['viewport']);
    $metaTags['has_charset'] = (bool) preg_match('/<meta\b[^>]*(?:charset\s*=|http-equiv\s*=\s*[\"\']?content-type)/i', $html);
    $metaTags['has_lang'] = $doc->documentElement->getAttribute('lang') !== '';
    $metaTags['has_robots'] = isset($metaTags['robots']);
    $metaTags['has_canonical'] = !empty($metaTags['link_canonical']) && safeHTTPURL($metaTags['link_canonical']);
    $metaTags['has_og_tags'] = isset($metaTags['og:title']) && isset($metaTags['og:description']);
    $metaTags['has_twitter_card'] = isset($metaTags['twitter:card']);
    
    // Check for favicon
    $metaTags['has_favicon'] = isset($metaTags['link_icon']) || isset($metaTags['link_shortcut icon']);
    
    // Check mobile-friendly meta tags
    $metaTags['is_mobile_friendly'] = $metaTags['has_viewport'] && (!isset($metaTags['viewport']) || strpos($metaTags['viewport'], 'width=device-width') !== false);
    
    $metaTags['http_status'] = $status;
    $metaTags['indexability'] = analyzeIndexability($metaTags, $headers, $robots);
    $metaTags['issues'] = buildIssues($metaTags);

    // Calculate SEO Score and get recommendations
    $scoring = calculateSEOScore($metaTags);
    $metaTags['seo_score'] = $scoring['score'];
    $metaTags['social_score'] = (int) round(100 * (
        (!empty($metaTags['og:title']) ? 5 : 0) + (!empty($metaTags['og:description']) ? 5 : 0) +
        (!empty($metaTags['og:image']) ? 5 : 0) + (!empty($metaTags['twitter:card']) ? 5 : 0)) / 20);
    $metaTags['score_details'] = $scoring['details'];
    $metaTags['recommendations'] = $scoring['recommendations'];
    
    return $metaTags;
}

// Calculate SEO Score with detailed breakdown and recommendations
function calculateSEOScore($metaTags) {
    $score = 0;
    $details = [];
    $recommendations = [];
    
    // 1. Title optimization (15 points)
    if (!empty($metaTags['title'])) {
        $score += 10;
        $details['title'] = ['points' => 10, 'status' => 'present'];
        $titleLength = textLength($metaTags['title']);
        if ($titleLength >= 30 && $titleLength <= 60) {
            $score += 5;
            $details['title_length'] = ['points' => 5, 'status' => 'optimal'];
        } else {
            $details['title_length'] = ['points' => 0, 'status' => 'suboptimal'];
            $recommendations[] = [
                'type' => 'title',
                'title' => 'Title Length',
                'message' => 'Your title is ' . ($titleLength > 60 ? 'too long' : 'too short') . ' (' . $titleLength . ' chars). Keep it between 30-60 characters for optimal display in search results.',
                'priority' => 'high'
            ];
        }
    } else {
        $details['title'] = ['points' => 0, 'status' => 'missing'];
        $recommendations[] = [
            'type' => 'title',
            'title' => 'Missing Title',
            'message' => 'Add a unique, descriptive title tag (30-60 characters). This is one of the most important SEO elements.',
            'priority' => 'critical'
        ];
    }
    
    // 2. Meta description (15 points)
    if (!empty($metaTags['description'])) {
        $score += 10;
        $details['description'] = ['points' => 10, 'status' => 'present'];
        $descLength = textLength($metaTags['description']);
        if ($descLength >= 120 && $descLength <= 160) {
            $score += 5;
            $details['description_length'] = ['points' => 5, 'status' => 'optimal'];
        } else {
            $details['description_length'] = ['points' => 0, 'status' => 'suboptimal'];
            $recommendations[] = [
                'type' => 'description',
                'title' => 'Description Length',
                'message' => 'Your description is ' . ($descLength > 160 ? 'too long' : 'too short') . ' (' . $descLength . ' chars). Keep it between 120-160 characters.',
                'priority' => 'high'
            ];
        }
    } else {
        $details['description'] = ['points' => 0, 'status' => 'missing'];
        $recommendations[] = [
            'type' => 'description',
            'title' => 'Missing Meta Description',
            'message' => 'Add a compelling meta description (120-160 characters) that summarizes your page content.',
            'priority' => 'critical'
        ];
    }
    
    // 3. H1 tags (10 points)
    if ($metaTags['h1_count'] == 1) {
        $score += 10;
        $details['h1'] = ['points' => 10, 'status' => 'optimal'];
    } elseif ($metaTags['h1_count'] > 1) {
        $score += 5;
        $details['h1'] = ['points' => 5, 'status' => 'suboptimal'];
        $recommendations[] = [
            'type' => 'h1',
            'title' => 'Multiple H1 Tags',
            'message' => 'You have ' . $metaTags['h1_count'] . ' H1 tags. Use only one H1 per page for better semantic structure.',
            'priority' => 'medium'
        ];
    } else {
        $details['h1'] = ['points' => 0, 'status' => 'missing'];
        $recommendations[] = [
            'type' => 'h1',
            'title' => 'Missing H1 Tag',
            'message' => 'Add one H1 tag that describes the main topic of your page.',
            'priority' => 'critical'
        ];
    }
    
    // 4. Open Graph tags (15 points)
    $og_score = 0;
    if (!empty($metaTags['og:title'])) $og_score += 5;
    if (!empty($metaTags['og:description'])) $og_score += 5;
    if (!empty($metaTags['og:image'])) $og_score += 5;
    
    $score += $og_score;
    $details['og_tags'] = ['points' => $og_score, 'status' => $og_score == 15 ? 'complete' : ($og_score > 0 ? 'partial' : 'missing')];
    
    if ($og_score < 15) {
        $recommendations[] = [
            'type' => 'og_tags',
            'title' => 'Open Graph Tags',
            'message' => 'Complete your Open Graph tags (og:title, og:description, og:image) for better social media sharing with ' . ($og_score == 0 ? 'none' : ($og_score == 5 ? '1 tag' : '2 tags')) . ' found.',
            'priority' => 'medium'
        ];
    }
    
    // 5. Twitter Card (5 points)
    if (!empty($metaTags['twitter:card'])) {
        $score += 5;
        $details['twitter_card'] = ['points' => 5, 'status' => 'present'];
    } else {
        $details['twitter_card'] = ['points' => 0, 'status' => 'missing'];
        $recommendations[] = [
            'type' => 'twitter',
            'title' => 'Twitter Card Missing',
            'message' => 'Add Twitter Card meta tags for better sharing on Twitter/X.',
            'priority' => 'low'
        ];
    }
    
    // 6. Canonical URL (10 points)
    if ($metaTags['has_canonical']) {
        $score += 10;
        $details['canonical'] = ['points' => 10, 'status' => 'present'];
    } else {
        $details['canonical'] = ['points' => 0, 'status' => 'missing'];
        $recommendations[] = [
            'type' => 'canonical',
            'title' => 'Missing Canonical URL',
            'message' => 'Add a canonical URL to prevent duplicate content issues.',
            'priority' => 'medium'
        ];
    }
    
    // 7. Mobile viewport (10 points)
    if ($metaTags['has_viewport']) {
        $score += 10;
        $details['viewport'] = ['points' => 10, 'status' => 'present'];
    } else {
        $details['viewport'] = ['points' => 0, 'status' => 'missing'];
        $recommendations[] = [
            'type' => 'viewport',
            'title' => 'Missing Viewport Meta Tag',
            'message' => 'Add <meta name="viewport" content="width=device-width, initial-scale=1.0"> for mobile responsiveness.',
            'priority' => 'critical'
        ];
    }
    
    // 8. Structured data (10 points)
    if ($metaTags['structured_data']) {
        $score += 10;
        $details['structured_data'] = ['points' => 10, 'status' => 'present', 'count' => $metaTags['json_ld_count']];
    } else {
        $details['structured_data'] = ['points' => 0, 'status' => 'missing'];
        $recommendations[] = [
            'type' => 'structured_data',
            'title' => 'Add Structured Data',
            'message' => 'Implement JSON-LD structured data (schema.org) to help search engines better understand your content.',
            'priority' => 'medium'
        ];
    }
    
    // 9. Image optimization (5 points)
    if ($metaTags['img_count'] > 0) {
        $altPercentage = ($metaTags['img_with_alt'] / $metaTags['img_count']) * 100;
        if ($altPercentage >= 80) {
            $score += 5;
            $details['image_alt'] = ['points' => 5, 'status' => 'good', 'percentage' => $altPercentage];
        } else {
            $details['image_alt'] = ['points' => 0, 'status' => 'needs_work', 'percentage' => $altPercentage];
            $recommendations[] = [
                'type' => 'images',
                'title' => 'Image Alt Text',
                'message' => 'Only ' . round($altPercentage) . '% of your images have alt text. Add useful alt text to informative images; decorative images may use an empty alt attribute.',
                'priority' => 'high'
            ];
        }
    } else {
        $details['image_alt'] = ['points' => 0, 'status' => 'na'];
    }
    
    // Absence of a robots tag is valid. Reward checked eligibility, never tag presence.
    $eligible = $metaTags['indexability']['status'] === 'eligible';
    $score += $eligible ? 5 : 0;
    $details['indexability'] = ['points' => $eligible ? 5 : 0, 'status' => $metaTags['indexability']['status']];
    foreach ($metaTags['issues'] as $issue) {
        $recommendations[] = ['type' => $issue['category'], 'title' => $issue['title'], 'message' => $issue['fix'], 'priority' => $issue['priority']];
    }

    // Content analysis recommendations
    if ($metaTags['word_count'] < 300) {
        $recommendations[] = [
            'type' => 'content',
            'title' => 'Content Length',
            'message' => 'Your fetched HTML contains ' . $metaTags['word_count'] . ' words. Review whether it adequately answers visitor needs; there is no universal minimum word count.',
            'priority' => 'medium'
        ];
    }
    
    if ($metaTags['h2_count'] == 0) {
        $recommendations[] = [
            'type' => 'structure',
            'title' => 'Missing Subheadings',
            'message' => 'Add H2 and H3 tags to structure your content and improve readability.',
            'priority' => 'medium'
        ];
    }
    
    if ($metaTags['has_meta_refresh']) {
        $recommendations[] = [
            'type' => 'technical',
            'title' => 'Meta Refresh Detected',
            'message' => 'Avoid using meta refresh tags. Use redirects instead.',
            'priority' => 'low'
        ];
    }
    
    // One summary per suggestion; per-element evidence stays in detailed findings.
    $unique = [];
    foreach ($recommendations as $recommendation) $unique[$recommendation['title'] . '|' . $recommendation['message']] = $recommendation;
    $recommendations = array_values($unique);
    // Sort recommendations by priority
    usort($recommendations, function($a, $b) {
        $priority = ['critical' => 1, 'high' => 2, 'medium' => 3, 'low' => 4];
        return $priority[$a['priority']] - $priority[$b['priority']];
    });
    
    // Social metadata is scored separately from the on-page checklist.
    $score -= $og_score + (!empty($metaTags['twitter:card']) ? 5 : 0);
    $possible = $metaTags['img_count'] > 0 ? 80 : 75;
    $score = (int) round(100 * $score / $possible);
    if ($metaTags['indexability']['status'] === 'blocked') $score = min($score, 49);
    
    return [
        'score' => $score,
        'details' => $details,
        'recommendations' => $recommendations
    ];
}

