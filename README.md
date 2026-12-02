# SEO Toolkit

A PHP single-page website auditor for Vercel, with a vanilla JavaScript frontend.

## Features

- On-page checks for titles, descriptions, headings, canonical URLs, viewport metadata, images, links, and JSON-LD.
- Detailed findings with evidence and suggested fixes, including duplicate metadata and exact images missing alt attributes.
- Googlebot indexing eligibility using the final HTTP status, robots/googlebot meta tags, X-Robots-Tag headers, canonical declarations, and robots.txt.
- Editable, approximate search and Open Graph previews. Edits stay in the browser and do not change the audited website or exported results. Sharing images load only on request.
- Separate on-page and social completeness scores, JSON export, clipboard actions, dark mode, and keyboard-accessible tabs.

## Run locally

Use PHP 8.2+ with **DOM**, **libxml**, and **cURL** enabled. cURL needs a valid CA trust store; do not disable certificate verification to work around certificate errors. mbstring is optional.

```sh
php -S localhost:8000 tests/router.php
```

Open http://localhost:8000. The development router serves the application and CSS/JavaScript while keeping library, template, and test files private.

The app can run locally, but analysis targets must be public websites. Localhost, private/reserved addresses, IPv6-only destinations, embedded credentials, and nonstandard ports are intentionally rejected.

## Vercel

The existing `vercel.json` uses the community `vercel-php@0.9.0` runtime. It bundles `lib/**` and `templates/**` with `api/index.php`, serves frontend assets directly, and blocks public library, template, and test paths.

Keep the project root as the Vercel root directory. No frontend build is required. Verify DOM and cURL availability in a preview deployment before promoting changes; the runtime version has been retained rather than upgraded in this change.

## Scoring

The page audit is a heuristic checklist, not a Google ranking score. Raw weights: title 15, description 15, H1 structure 10, canonical 10, viewport 10, syntactically valid JSON-LD 10, image alt coverage 5, checked indexing eligibility 5. The total is normalized to 100; images are excluded when none are present. Detected indexing/crawling restrictions or an unsuccessful or empty final response cap the score at 49.

Exports include raw category points. Open Graph and Twitter category details are social checks, excluded from the page total. Social completeness separately measures Open Graph title, description, image, and Twitter card presence. Charset, language, and favicon are reported without bonus points.

## Indexing eligibility

| State | Meaning |
| --- | --- |
| Eligible | No blocking signals detected by the checks performed. |
| Blocked | An unsuccessful or empty HTTP response, applicable noindex/none directive, or robots.txt crawl restriction was detected. A crawl restriction alone does not guarantee removal from search. |
| Review | Canonical declarations point elsewhere, conflict, or are invalid. |
| Unknown | robots.txt could not be checked. Detected restrictions still take precedence. |

Missing robots meta tags allow indexing by default. Conflicting applicable directives are combined restrictively. robots.txt checks support Googlebot groups, wildcard fallback, merged groups, longest matching rules, Allow on ties, `*`, and `$`. HTTP 4xx robots responses except 429 are treated as no restrictions; unavailable/rate-limited responses remain unknown.

## Fetching safeguards

One page request captures headers and body. Each redirect is manually validated, resolved to public IPv4 addresses, and pinned through cURL while preserving hostname-based TLS verification. Proxy inheritance and automatic redirects are disabled. Only HTTP/HTTPS on standard ports are accepted.

Page requests have a 15-second shared transfer budget, up to five redirects, a 2 MiB decompressed body limit, and a 64 KiB per-hop header limit. The additional robots.txt request has a five-second budget and 500 KiB body limit. System DNS resolution may add latency.

## Tests

The test runners have no package dependencies and make no external requests.

```sh
php tests/run.php
node tests/script.test.cjs
node --check script.js
```

Optional live fetch verification (contacts example.com and httpbingo.org, requires cURL and a working CA trust store):

```sh
php tests/network-smoke.php
```

PHP tests cover extraction, conflicting directives, robots rules, canonicals, scoring, Unicode, imported-content escaping, and URL/IP validation. JavaScript tests use a small DOM harness for initialization, unavailable storage, loading state, keyboard tabs, preview edits, and explicit image loading. These do not replace visual browser testing.

## Structure

```text
api/index.php          Entry point and existing results template
lib/fetch.php          URL validation, public IP checks, pinned HTTP fetching
lib/analyzer.php       HTML extraction and scoring
lib/audit.php          Robots rules, indexing eligibility, detailed findings
templates/report.php  Evidence, findings, and preview interface
script.js             Browser interactions
style.css             Responsive light/dark styles
tests/                Fixtures, PHP/JavaScript suites, local router
vercel.json           Runtime, bundling, and routes
```

## Limitations

- Analyzes fetched HTML without executing JavaScript or inspecting rendered layout.
- Does not crawl websites, test link destinations, check actual Google indexing, or measure performance.
- JSON-LD checks validate JSON syntax/container shape, not schema correctness or rich result eligibility.
- Length ranges are display guidelines; word count does not measure content quality.
- Eligibility checks do not simulate every Google rule, detect soft 404s, or confirm Google's selected canonical. Verify actual indexing in Search Console.
- There is no shared audit storage or rate limiter. Use deployment-level access/rate controls for heavy public traffic.

MIT license; see [LICENSE](LICENSE).
