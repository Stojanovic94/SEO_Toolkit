<?php
// All imported text is escaped. Preview image URLs are never loaded automatically.
function reportEscape($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$audit = $metaData['indexability'];
$previewTitle = $metaData['title'] ?? '';
$previewDescription = $metaData['description'] ?? '';
$socialTitle = $metaData['og:title'] ?? $previewTitle;
$socialDescription = $metaData['og:description'] ?? $previewDescription;
$socialImage = resolveURL($metaData['final_url'], $metaData['og:image'] ?? '');
?>
<section class="info-card audit-summary" aria-labelledby="audit-heading">
    <div class="card-header" id="audit-heading">Indexing eligibility: <?= reportEscape(ucfirst($audit['status'])) ?></div>
    <div class="card-body">
        <p><strong>Final response:</strong> HTTP <?= (int) $metaData['http_status'] ?> · <?= reportEscape($metaData['final_url']) ?></p>
        <ul><?php foreach ($audit['reasons'] as $reason): ?><li><?= reportEscape($reason) ?></li><?php endforeach; ?></ul>
        <p class="audit-note">Checks use fetched HTML and Googlebot directives. JavaScript is not rendered. Eligibility does not confirm indexing or ranking; verify indexing in Search Console. Canonical declarations are hints.</p>
        <details><summary>Response and robots evidence</summary>
            <p>robots.txt: <?= reportEscape($audit['robots_state']) ?>. <?= reportEscape($audit['robots_rule']) ?></p>
            <p>Applicable directives: <?= reportEscape(implode(' | ', $audit['directives']) ?: 'None (indexing is allowed by default)') ?></p>
            <?php foreach ($metaData['redirects'] as $redirect): ?>
                <p><?= reportEscape($redirect['url']) ?> → HTTP <?= (int) $redirect['status'] ?> → <?= reportEscape($redirect['destination']) ?></p>
            <?php endforeach; ?>
        </details>
    </div>
</section>

<section class="info-card audit-summary" aria-labelledby="findings-heading">
    <div class="card-header" id="findings-heading">Detailed findings (<?= count($metaData['issues']) ?>)</div>
    <div class="card-body">
        <p>Evidence from this page, with specific next steps. Links are inspected for markup and naming; destination availability is not checked.</p>
        <?php if (!$metaData['issues']): ?><p>No additional detailed findings. Review the recommendations below.</p><?php endif; ?>
        <div class="findings-list">
        <?php foreach ($metaData['issues'] as $issue): ?>
            <details class="finding priority-<?= reportEscape($issue['priority']) ?>">
                <summary><?= reportEscape(ucfirst($issue['priority']) . ' · ' . $issue['category'] . ' · ' . $issue['title']) ?></summary>
                <p><strong>Evidence:</strong> <code><?= reportEscape($issue['evidence']) ?></code></p>
                <p><strong>Suggested fix:</strong> <?= reportEscape($issue['fix']) ?></p>
            </details>
        <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="info-card audit-summary" aria-labelledby="previews-heading">
    <div class="card-header" id="previews-heading">Search and social previews</div>
    <div class="card-body">
        <p>Approximate previews. Search engines and social platforms may rewrite or display content differently. Edits let you try copy locally; they do not change the website or exported audit.</p>
        <p><strong>Social sharing completeness: <?= (int) $metaData['social_score'] ?>/100.</strong> Scored separately from the page audit.</p>
        <div class="preview-grid">
            <div>
                <label for="previewTitle">Search title</label>
                <input id="previewTitle" class="preview-input" value="<?= reportEscape($previewTitle) ?>" maxlength="500">
                <label for="previewDescription">Search description</label>
                <textarea id="previewDescription" class="preview-input" rows="3" maxlength="2000"><?= reportEscape($previewDescription) ?></textarea>
                <p id="previewCounts" class="audit-note" aria-live="polite"></p>
                <div class="search-preview">
                    <div class="preview-url"><?= reportEscape($metaData['final_url']) ?></div>
                    <div id="searchPreviewTitle" class="search-preview-title"><?= reportEscape($previewTitle ?: 'No title found') ?></div>
                    <p id="searchPreviewDescription"><?= reportEscape($previewDescription ?: 'No description found') ?></p>
                </div>
            </div>
            <div>
                <label for="socialTitle">Social title (Open Graph)</label>
                <input id="socialTitle" class="preview-input" value="<?= reportEscape($socialTitle) ?>" maxlength="500">
                <label for="socialDescription">Social description</label>
                <textarea id="socialDescription" class="preview-input" rows="3" maxlength="2000"><?= reportEscape($socialDescription) ?></textarea>
                <div class="social-preview">
                    <div class="social-image-placeholder" id="socialImagePlaceholder">Sharing image</div>
                    <img id="socialImagePreview" class="social-image-preview" alt="Declared Open Graph sharing image" referrerpolicy="no-referrer" hidden>
                    <div id="socialPreviewTitle" class="social-preview-title"><?= reportEscape($socialTitle ?: 'No social title found') ?></div>
                    <p id="socialPreviewDescription"><?= reportEscape($socialDescription ?: 'No social description found') ?></p>
                    <div class="preview-url"><?= reportEscape(parse_url($metaData['final_url'], PHP_URL_HOST)) ?></div>
                </div>
                <?php if (!empty($metaData['og:image']) && safeHTTPURL($socialImage)): ?>
                    <button type="button" id="loadSocialImage" class="export-btn" data-image-url="<?= reportEscape($socialImage) ?>">Load image preview</button>
                    <p>Declared image: <a href="<?= reportEscape($socialImage) ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">Open sharing image</a></p>
                <?php else: ?><p>No usable Open Graph image found.</p><?php endif; ?>
                <p class="audit-note">Loading the preview contacts the declared image host. You can also open the image separately.</p>
            </div>
        </div>
    </div>
</section>
