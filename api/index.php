<?php
require_once __DIR__ . '/../lib/analyzer.php';

function fetchMetaTags($url) {
    try {
        $url = normalizeURL($url);
        $response = secureFetch($url);
        $type = strtolower(explode(';', $response['headers']['content-type'][0] ?? '')[0]);
        if (!in_array($type, ['text/html', 'application/xhtml+xml'], true)) throw new RuntimeException('The URL must return an HTML page.');
        if ($response['body'] === '') throw new RuntimeException('The website returned an empty response.');
        $robots = fetchRobots($response['url']);
        $data = parsePage($response['body'], $response['url'], $response['status'], $response['headers'], $robots);
        $data['original_url'] = $url;
        $data['final_url'] = $response['url'];
        $data['redirects'] = $response['redirects'];
        return $data;
    } catch (Throwable $error) {
        return ['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The website could not be analyzed.'];
    }
}

// Process form submission
$metaData = [];
$url = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['url']) && is_string($_POST['url'])) {
    $url = trim($_POST['url']);
    if (!empty($url)) {
        $metaData = fetchMetaTags($url);
    }
}

// Helper functions for scoring display
function getScoringClass($score) {
    if ($score >= 80) return 'excellent';
    if ($score >= 60) return 'good';
    if ($score >= 40) return 'average';
    return 'poor';
}

function getScoringText($score) {
    if ($score >= 80) return '✓ Excellent SEO';
    if ($score >= 60) return '✓ Good SEO';
    if ($score >= 40) return '⚠ Average SEO';
    return '✗ Needs Improvement';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SEO Toolkit - Analyze Your Website</title>
    <meta name="description" content="Advanced SEO analysis tool for web developers. Extract and analyze meta tags, check SEO health score, and optimize your website for search engines.">
    <meta name="og:title" content="SEO Toolkit">
    <meta name="og:description" content="Complete SEO analysis tool with health scoring and recommendations">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/style.css">
</head>
<body>
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-brand">
                <i class="fas fa-chart-line"></i> SEO Toolkit
            </div>
            <button id="darkModeToggle" class="dark-mode-btn" title="Toggle Dark Mode">
                <i class="fas fa-moon"></i>
            </button>
        </div>
    </nav>

    <!-- SVG Gradient Definition -->
    <svg width="0" height="0">
        <defs>
            <linearGradient id="scoreGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" style="stop-color:#2563eb;stop-opacity:1" />
                <stop offset="100%" style="stop-color:#f59e0b;stop-opacity:1" />
            </linearGradient>
        </defs>
    </svg>

    <div class="container">
        <header class="main-header">
            <div class="header-content">
                <h1><i class="fas fa-search"></i>SEO Toolkit</h1>
                <p>Complete SEO analysis for web developers. Extract meta tags, check SEO score, and optimize your website.</p>
            </div>
        </header>
        
        <div class="search-section">
            <form id="metaForm" method="POST" class="search-form">
                <div class="input-wrapper">
                    <input type="text" name="url" id="url" aria-label="Website URL" autocomplete="url" inputmode="url" placeholder="Enter website URL (e.g., google.com or https://example.com)" 
                           value="<?php echo htmlspecialchars($url); ?>" required>
                    <button type="submit" class="search-btn">
                        <i class="fas fa-search"></i> Analyze
                    </button>
                </div>
                <div class="url-examples">
                    <small>Try: google.com, github.com, or any website - https:// is optional</small>
                </div>
            </form>
        </div>
        
        <?php if (!empty($metaData)): ?>
            <?php if (isset($metaData['error'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div>
                        <strong>Error:</strong>
                        <p><?php echo htmlspecialchars($metaData['error']); ?></p>
                    </div>
                </div>
            <?php else: ?>
                <div class="results-section">
                    <!-- URL Display -->
                    <div class="url-header">
                        <h2><i class="fas fa-link"></i> Analysis for: <span class="url-text"><?php echo htmlspecialchars($metaData['original_url'] ?? $url); ?></span></h2>
                        <div class="action-buttons">
                            <button onclick="exportJSON()" class="export-btn" title="Export as JSON">
                                <i class="fas fa-download"></i> JSON
                            </button>
                            <button onclick="copyURL()" class="export-btn" title="Copy URL">
                                <i class="fas fa-copy"></i> Copy
                            </button>
                        </div>
                    </div>

                    <?php require __DIR__ . '/../templates/report.php'; ?>

                    <!-- Recommendations Section -->
                    <?php if (!empty($metaData['recommendations']) && count($metaData['recommendations']) > 0): ?>
                    <div class="recommendations-section">
                        <div class="recommendations-header">
                            <h3><i class="fas fa-lightbulb"></i> SEO Recommendations</h3>
                            <p><?php echo count($metaData['recommendations']); ?> suggestions</p>
                        </div>
                        <div class="recommendations-list">
                            <?php foreach ($metaData['recommendations'] as $rec): ?>
                            <div class="recommendation-item priority-<?php echo $rec['priority']; ?>">
                                <div class="rec-header">
                                    <span class="rec-priority <?php echo $rec['priority']; ?>">
                                        <?php 
                                        $icons = ['critical' => 'fa-exclamation-circle', 'high' => 'fa-exclamation-triangle', 'medium' => 'fa-info-circle', 'low' => 'fa-lightbulb'];
                                        echo '<i class="fas ' . $icons[$rec['priority']] . '"></i>';
                                        ?>
                                    </span>
                                    <span class="rec-title"><?php echo htmlspecialchars($rec['title']); ?></span>
                                </div>
                                <p class="rec-message"><?php echo htmlspecialchars($rec['message']); ?></p>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- SEO Score Card -->
                    <div class="seo-score-card">
                        <div class="score-display">
                            <div class="score-circle">
                                <svg viewBox="0 0 100 100">
                                    <circle cx="50" cy="50" r="45" class="score-background"></circle>
                                    <circle cx="50" cy="50" r="45" class="score-progress" 
                                            style="--score: <?php echo $metaData['seo_score']; ?>%"></circle>
                                </svg>
                                <div class="score-number"><?php echo $metaData['seo_score']; ?>/100</div>
                            </div>
                            <div class="score-info">
                                <h3>Page Audit Score</h3><p class="audit-note">Heuristic checklist score, not a ranking prediction. Social sharing is scored separately.</p>
                                <p class="score-status <?php echo getScoringClass($metaData['seo_score']); ?>">
                                    <?php echo getScoringText($metaData['seo_score']); ?>
                                </p>
                                <div class="score-breakdown">
                                    <div class="breakdown-item">
                                        <span class="check-icon <?php echo !empty($metaData['title']) ? 'pass' : 'fail'; ?>">
                                            <i class="fas <?php echo !empty($metaData['title']) ? 'fa-check' : 'fa-times'; ?>"></i>
                                        </span>
                                        <label>Page Title</label>
                                    </div>
                                    <div class="breakdown-item">
                                        <span class="check-icon <?php echo !empty($metaData['description']) ? 'pass' : 'fail'; ?>">
                                            <i class="fas <?php echo !empty($metaData['description']) ? 'fa-check' : 'fa-times'; ?>"></i>
                                        </span>
                                        <label>Meta Description</label>
                                    </div>
                                    <div class="breakdown-item">
                                        <span class="check-icon <?php echo $metaData['has_viewport'] ? 'pass' : 'fail'; ?>">
                                            <i class="fas <?php echo $metaData['has_viewport'] ? 'fa-check' : 'fa-times'; ?>"></i>
                                        </span>
                                        <label>Mobile Viewport</label>
                                    </div>
                                    <div class="breakdown-item">
                                        <span class="check-icon <?php echo $metaData['structured_data'] ? 'pass' : 'fail'; ?>">
                                            <i class="fas <?php echo $metaData['structured_data'] ? 'fa-check' : 'fa-times'; ?>"></i>
                                        </span>
                                        <label>Structured Data</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabs Navigation -->
                    <div class="tabs-container">
                        <div class="tabs-nav">
                            <button class="tab-btn active" data-tab="overview">
                                <i class="fas fa-bars"></i> Overview
                            </button>
                            <button class="tab-btn" data-tab="meta">
                                <i class="fas fa-tag"></i> Meta Tags
                            </button>
                            <button class="tab-btn" data-tab="content">
                                <i class="fas fa-file-alt"></i> Content
                            </button>
                            <button class="tab-btn" data-tab="technical">
                                <i class="fas fa-cogs"></i> Technical
                            </button>
                            <button class="tab-btn" data-tab="raw">
                                <i class="fas fa-code"></i> Raw Data
                            </button>
                        </div>

                        <!-- Overview Tab -->
                        <div class="tab-content active" id="overview-tab">
                            <div class="results-grid">
                                <!-- Title Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-heading"></i> Page Title
                                    </div>
                                    <div class="card-body">
                                        <p class="value"><?php echo htmlspecialchars($metaData['title'] ?? 'Not found'); ?></p>
                                        <div class="meta-hint">
                                            <span class="length">Length: <?php echo strlen($metaData['title'] ?? ''); ?> characters</span>
                                            <?php $titleLen = strlen($metaData['title'] ?? ''); ?>
                                            <span class="status <?php echo ($titleLen >= 30 && $titleLen <= 60) ? 'optimal' : 'warning'; ?>">
                                                <?php echo ($titleLen >= 30 && $titleLen <= 60) ? '✓ Optimal' : ($titleLen > 60 ? '⚠ Too long' : '⚠ Too short'); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Description Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-align-left"></i> Meta Description
                                    </div>
                                    <div class="card-body">
                                        <p class="value"><?php echo htmlspecialchars($metaData['description'] ?? 'Not found'); ?></p>
                                        <div class="meta-hint">
                                            <span class="length">Length: <?php echo strlen($metaData['description'] ?? ''); ?> characters</span>
                                            <?php $descLen = strlen($metaData['description'] ?? ''); ?>
                                            <span class="status <?php echo ($descLen >= 120 && $descLen <= 160) ? 'optimal' : 'warning'; ?>">
                                                <?php echo ($descLen >= 120 && $descLen <= 160) ? '✓ Optimal' : ($descLen > 160 ? '⚠ Too long' : '⚠ Too short'); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Language Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-globe"></i> Language
                                    </div>
                                    <div class="card-body">
                                        <p class="value"><?php echo htmlspecialchars($metaData['og:locale'] ?? 'Not specified'); ?></p>
                                        <div class="meta-hint">
                                            <span class="status <?php echo $metaData['has_lang'] ? 'optimal' : 'warning'; ?>">
                                                <?php echo $metaData['has_lang'] ? '✓ Lang attribute found' : '⚠ Missing lang attribute'; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Canonical URL Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-anchor"></i> Canonical URL
                                    </div>
                                    <div class="card-body">
                                        <?php if ($metaData['has_canonical']): ?>
                                            <p class="value">
                                                <a href="<?php echo htmlspecialchars($metaData['link_canonical']); ?>" target="_blank" rel="noopener noreferrer" class="url-link">
                                                    <?php echo htmlspecialchars($metaData['link_canonical']); ?>
                                                </a>
                                            </p>
                                            <span class="status optimal">✓ Canonical URL found</span>
                                        <?php else: ?>
                                            <p class="value">Not found</p>
                                            <span class="status warning">⚠ Missing canonical URL</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Heading Structure Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-stream"></i> Heading Structure
                                    </div>
                                    <div class="card-body">
                                        <div class="heading-stats">
                                            <div class="stat">
                                                <span class="label">H1</span>
                                                <span class="count <?php echo $metaData['h1_count'] == 1 ? 'optimal' : 'warning'; ?>">
                                                    <?php echo $metaData['h1_count']; ?>
                                                </span>
                                            </div>
                                            <div class="stat">
                                                <span class="label">H2</span>
                                                <span class="count"><?php echo $metaData['h2_count']; ?></span>
                                            </div>
                                            <div class="stat">
                                                <span class="label">H3</span>
                                                <span class="count"><?php echo $metaData['h3_count']; ?></span>
                                            </div>
                                        </div>
                                        <div class="meta-hint" style="margin-top: 10px;">
                                            <span class="status <?php echo $metaData['h1_count'] == 1 ? 'optimal' : 'warning'; ?>">
                                                <?php echo $metaData['h1_count'] == 1 ? '✓ Correct structure' : '⚠ Optimize heading hierarchy'; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Links Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-link"></i> Link Analysis
                                    </div>
                                    <div class="card-body">
                                        <div class="link-stats">
                                            <div class="stat">
                                                <span class="label">Total</span>
                                                <span class="count"><?php echo $metaData['total_links']; ?></span>
                                            </div>
                                            <div class="stat">
                                                <span class="label">Internal</span>
                                                <span class="count internal"><?php echo $metaData['internal_links']; ?></span>
                                            </div>
                                            <div class="stat">
                                                <span class="label">External</span>
                                                <span class="count external"><?php echo $metaData['external_links']; ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Meta Tags Tab -->
                        <div class="tab-content" id="meta-tab">
                            <div class="results-grid">
                                <!-- Open Graph Card -->
                                <div class="info-card full-width">
                                    <div class="card-header">
                                        <i class="fab fa-facebook"></i> Open Graph Tags
                                    </div>
                                    <div class="card-body">
                                        <?php 
                                        $ogTags = [
                                            'og:title' => 'OG Title',
                                            'og:description' => 'OG Description',
                                            'og:image' => 'OG Image',
                                            'og:type' => 'OG Type',
                                            'og:url' => 'OG URL'
                                        ];
                                        ?>
                                        <div class="tags-list">
                                            <?php foreach ($ogTags as $tag => $label):
                                                $hasTag = isset($metaData[$tag]) && !empty($metaData[$tag]);
                                            ?>
                                                <div class="tag-item <?php echo $hasTag ? 'found' : 'missing'; ?>">
                                                    <span class="tag-name"><?php echo $label; ?>:</span>
                                                    <span class="tag-value">
                                                        <?php 
                                                        if ($hasTag) {
                                                            echo htmlspecialchars($metaData[$tag]);
                                                        } else {
                                                            echo '<em>Not found</em>';
                                                        }
                                                        ?>
                                                    </span>
                                                    <span class="tag-status <?php echo $hasTag ? 'pass' : 'fail'; ?>">
                                                        <i class="fas <?php echo $hasTag ? 'fa-check' : 'fa-times'; ?>"></i>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- Twitter Card -->
                                <div class="info-card full-width">
                                    <div class="card-header">
                                        <i class="fab fa-twitter"></i> Twitter Card
                                    </div>
                                    <div class="card-body">
                                        <?php 
                                        $twitterTags = [
                                            'twitter:card' => 'Card Type',
                                            'twitter:title' => 'Title',
                                            'twitter:description' => 'Description',
                                            'twitter:image' => 'Image'
                                        ];
                                        ?>
                                        <div class="tags-list">
                                            <?php foreach ($twitterTags as $tag => $label):
                                                $hasTag = isset($metaData[$tag]) && !empty($metaData[$tag]);
                                            ?>
                                                <div class="tag-item <?php echo $hasTag ? 'found' : 'missing'; ?>">
                                                    <span class="tag-name"><?php echo $label; ?>:</span>
                                                    <span class="tag-value">
                                                        <?php 
                                                        if ($hasTag) {
                                                            echo htmlspecialchars($metaData[$tag]);
                                                        } else {
                                                            echo '<em>Not found</em>';
                                                        }
                                                        ?>
                                                    </span>
                                                    <span class="tag-status <?php echo $hasTag ? 'pass' : 'fail'; ?>">
                                                        <i class="fas <?php echo $hasTag ? 'fa-check' : 'fa-times'; ?>"></i>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Content Tab -->
                        <div class="tab-content" id="content-tab">
                            <div class="results-grid">
                                <!-- Keywords Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-key"></i> Keywords
                                    </div>
                                    <div class="card-body">
                                        <p class="value">
                                            <?php 
                                            if (!empty($metaData['keywords'])) {
                                                echo htmlspecialchars($metaData['keywords']);
                                            } else {
                                                echo '<em>Not found</em>';
                                            }
                                            ?>
                                        </p>
                                    </div>
                                </div>

                                <!-- Images Card -->
                                <div class="info-card">
                                    <div class="card-header">
                                        <i class="fas fa-images"></i> Images
                                    </div>
                                    <div class="card-body">
                                        <div class="image-stats">
                                            <div class="stat">
                                                <span class="label">Total Images</span>
                                                <span class="count"><?php echo $metaData['img_count']; ?></span>
                                            </div>
                                            <div class="stat">
                                                <span class="label">With Alt Text</span>
                                                <span class="count optimal"><?php echo $metaData['img_with_alt']; ?></span>
                                            </div>
                                            <div class="stat">
                                                <span class="label">Without Alt</span>
                                                <span class="count warning"><?php echo $metaData['img_count'] - $metaData['img_with_alt']; ?></span>
                                            </div>
                                        </div>
                                        <?php $altPercentage = $metaData['img_count'] > 0 ? round(($metaData['img_with_alt'] / $metaData['img_count']) * 100) : 0; ?>
                                        <div class="meta-hint" style="margin-top: 15px;">
                                            <div class="progress-bar">
                                                <div class="progress-fill" style="width: <?php echo $altPercentage; ?>%;"></div>
                                            </div>
                                            <span class="status <?php echo $altPercentage >= 80 ? 'optimal' : 'warning'; ?>">
                                                <?php echo $altPercentage; ?>% images have alt text
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- H1 Contents Card -->
                                <?php if (!empty($metaData['h1_contents'])): ?>
                                <div class="info-card full-width">
                                    <div class="card-header">
                                        <i class="fas fa-heading"></i> H1 Contents
                                    </div>
                                    <div class="card-body">
                                        <ul class="content-list">
                                            <?php foreach ($metaData['h1_contents'] as $h1): ?>
                                                <li>
                                                    <i class="fas fa-circle"></i>
                                                    <?php echo htmlspecialchars($h1); ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Technical Tab -->
                        <div class="tab-content" id="technical-tab">
                            <div class="results-grid">
                                <!-- Technical Checks -->
                                <div class="info-card full-width">
                                    <div class="card-header">
                                        <i class="fas fa-check-circle"></i> Technical SEO Checks
                                    </div>
                                    <div class="card-body">
                                        <div class="checklist">
                                            <div class="check-item <?php echo $metaData['has_charset'] ? 'pass' : 'fail'; ?>">
                                                <span class="check-icon">
                                                    <i class="fas <?php echo $metaData['has_charset'] ? 'fa-check' : 'fa-times'; ?>"></i>
                                                </span>
                                                <label>Character Set Defined</label>
                                            </div>
                                            <div class="check-item <?php echo $metaData['has_viewport'] ? 'pass' : 'fail'; ?>">
                                                <span class="check-icon">
                                                    <i class="fas <?php echo $metaData['has_viewport'] ? 'fa-check' : 'fa-times'; ?>"></i>
                                                </span>
                                                <label>Mobile Viewport Meta Tag</label>
                                            </div>
                                            <div class="check-item <?php echo $metaData['has_lang'] ? 'pass' : 'fail'; ?>">
                                                <span class="check-icon">
                                                    <i class="fas <?php echo $metaData['has_lang'] ? 'fa-check' : 'fa-times'; ?>"></i>
                                                </span>
                                                <label>Language Attribute</label>
                                            </div>
                                            <div class="check-item <?php echo $metaData['has_canonical'] ? 'pass' : 'fail'; ?>">
                                                <span class="check-icon">
                                                    <i class="fas <?php echo $metaData['has_canonical'] ? 'fa-check' : 'fa-times'; ?>"></i>
                                                </span>
                                                <label>Canonical URL</label>
                                            </div>
                                            <div class="check-item <?php echo $metaData['indexability']['status'] === 'eligible' ? 'pass' : 'fail'; ?>">
                                                <span class="check-icon">
                                                    <i class="fas <?php echo $metaData['indexability']['status'] === 'eligible' ? 'fa-check' : 'fa-times'; ?>"></i>
                                                </span>
                                                <label>Indexing eligibility: <?php echo htmlspecialchars($metaData['indexability']['status']); ?></label>
                                            </div>
                                            <div class="check-item <?php echo $metaData['structured_data'] ? 'pass' : 'fail'; ?>">
                                                <span class="check-icon">
                                                    <i class="fas <?php echo $metaData['structured_data'] ? 'fa-check' : 'fa-times'; ?>"></i>
                                                </span>
                                                <label>Structured Data (JSON-LD)</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Additional Meta Tags -->
                                <div class="info-card full-width">
                                    <div class="card-header">
                                        <i class="fas fa-tag"></i> Additional Meta Tags
                                    </div>
                                    <div class="card-body">
                                        <div class="tags-list">
                                            <?php 
                                            $additionalTags = [
                                                'author' => 'Author',
                                                'robots' => 'Robots',
                                                'theme-color' => 'Theme Color',
                                                'apple-mobile-web-app-capable' => 'PWA Capable'
                                            ];
                                            foreach ($additionalTags as $tag => $label):
                                                $hasTag = isset($metaData[$tag]);
                                            ?>
                                                <div class="tag-item <?php echo $hasTag ? 'found' : 'missing'; ?>">
                                                    <span class="tag-name"><?php echo $label; ?>:</span>
                                                    <span class="tag-value">
                                                        <?php 
                                                        if ($hasTag) {
                                                            echo htmlspecialchars($metaData[$tag]);
                                                        } else {
                                                            echo '<em>Not found</em>';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Raw Data Tab -->
                        <div class="tab-content" id="raw-tab">
                            <div class="results-grid">
                                <div class="info-card full-width">
                                    <div class="card-header">
                                        <i class="fas fa-code"></i> Raw Meta Data (JSON)
                                        <button id="copyRaw" class="copy-btn" title="Copy to clipboard">
                                            <i class="far fa-copy"></i> Copy
                                        </button>
                                    </div>
                                    <div class="card-body">
                                        <pre id="rawMeta"><?php echo htmlspecialchars(json_encode($metaData, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE)); ?></pre>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <!-- Footer -->
        <footer class="footer">
            <div class="footer-content">
                <p><strong>SEO Toolkit</strong> &copy; <?php echo date('Y'); ?></p>
                <p class="footer-desc">Advanced SEO analysis tool designed for web developers and digital marketers</p>
            </div>
        </footer>
    </div>
    
    <div id="toast" role="status" aria-live="polite"></div>
    
    <script src="/script.js"></script>
</body>
</html>
