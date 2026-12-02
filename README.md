# SEO Toolkit

**Understand a page's SEO signals, investigate issues, and preview better search and social copy.**

SEO Toolkit is a lightweight website auditing application built with PHP, vanilla JavaScript, and CSS. Enter a public URL to inspect its server-delivered HTML, review indexing signals, and receive practical recommendations with supporting evidence.

Designed for developers, site owners, and digital marketers, it supports local development and deployment on Vercel without a frontend build step.

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-Vanilla-F7DF1E?logo=javascript&logoColor=black)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

## Contents

- [Features](#features)
- [Getting started](#getting-started)
- [Usage](#usage)
- [Deploying to Vercel](#deploying-to-vercel)
- [Understanding the results](#understanding-the-results)
- [Request safeguards](#request-safeguards)
- [Testing](#testing)
- [Project structure](#project-structure)
- [Limitations](#limitations)
- [Contributing](#contributing)
- [License](#license)

## Features

| Capability | What you can inspect |
| --- | --- |
| On-page analysis | Titles, meta descriptions, heading structure, canonical URLs, and viewport metadata. |
| Indexing eligibility | Final HTTP status, applicable robots directives, `X-Robots-Tag` headers, canonical declarations, and Googlebot rules in `robots.txt`. |
| Detailed findings | Specific evidence and suggested fixes for duplicate metadata, missing image alt attributes, invalid JSON-LD, and other detected issues. |
| Content and markup | Word count, image attributes, internal/external link classification, link naming, and JSON-LD syntax. |
| Search and social previews | Editable title and description previews, plus optional loading of the declared Open Graph image. |
| Separate scores | An on-page audit score and an independent social sharing completeness score. |
| Reports and interface | JSON export, clipboard actions, responsive layouts, dark mode, and keyboard-accessible tabs. |

## Getting started

### Requirements

- **PHP 8.2 or later** with the DOM, libxml, and cURL extensions enabled.
- A valid CA trust store for HTTPS requests through cURL.
- A modern web browser.
- **Node.js** if you want to run the JavaScript tests; it is not required to serve the application.

The PHP mbstring extension is optional. The application uses a fallback for Unicode character counting when it is unavailable.

### Local development

Clone or download this repository, open a terminal in the project directory, and start the development server:

```sh
php -S localhost:8000 tests/router.php
```

Open [http://localhost:8000](http://localhost:8000) in your browser.

The development router serves the application and its frontend assets while restricting access to library, template, and test files.

## Usage

1. Enter a public website URL, such as `example.com` or `https://example.com/article`.
2. Select **Analyze** to retrieve the page and check its `robots.txt` rules.
3. Review the indexing summary, expand detailed findings, and explore the report tabs.
4. Try alternative titles and descriptions in the search and social previews.
5. Export the original audit as JSON or copy its data for further review.

Preview edits stay in your browser. They do not modify the audited website or the exported audit. Sharing images load only when requested, which contacts the declared image host.

The application can run on localhost, but audit targets must be public HTTP or HTTPS websites on their standard ports. Local/private destinations and IPv6-only targets are not supported.

## Deploying to Vercel

The repository includes a `vercel.json` configuration for the community `vercel-php@0.9.0` runtime.

1. Push the project to your GitHub repository.
2. Import the repository into Vercel.
3. Use the project root as the root directory and the **Other** framework preset. No frontend build command is required.
4. Deploy and verify an audit in the preview environment before promoting it to production.

The configuration bundles the PHP libraries and report template with `api/index.php`, serves CSS and JavaScript directly, and blocks public access to library, template, and test paths.

Ensure the deployed runtime provides DOM and cURL with a working CA trust store. If HTTPS requests fail because of certificate configuration, configure the trust store rather than disabling TLS verification.

## Understanding the results

### Page audit score

The page audit score summarizes a weighted checklist on a scale of 0 to 100. It is a diagnostic aid, not a prediction of search rankings.

| Category | Raw weight |
| --- | ---: |
| Page title | 15 |
| Meta description | 15 |
| H1 structure | 10 |
| Canonical URL | 10 |
| Viewport metadata | 10 |
| Syntactically valid JSON-LD | 10 |
| Image alt coverage | 5 |
| Checked indexing eligibility | 5 |

Raw points are normalized to 100. The image category is excluded when the page has no images. Detected indexing or crawling restrictions, unsuccessful HTTP responses, and HTTP 204 responses cap the score at 49.

Open Graph and Twitter Card metadata contribute to a **separate social sharing score**. Charset, language, and favicon checks are reported without bonus points. JSON exports include the raw category breakdown, including social categories that are excluded from the page score.

### Indexing eligibility

| State | Interpretation |
| --- | --- |
| **Eligible** | No blocking signals were detected by the checks performed. This does not confirm that the page is indexed. |
| **Blocked** | An applicable `noindex`/`none` directive, a robots.txt crawl restriction, or an unsuccessful/HTTP 204 response was detected. |
| **Review** | Canonical declarations point elsewhere, conflict, or are invalid. |
| **Unknown** | The robots.txt check could not be completed. Any independently detected restrictions still take precedence. |

A missing robots meta tag does not block indexing. Conflicting applicable directives are combined restrictively. A robots.txt crawl restriction alone does not guarantee that a URL will be removed from search results.

The robots.txt evaluator supports Googlebot-specific groups, wildcard fallback, merged groups, longest matching rules, `Allow` on ties, `*`, and `$`. HTTP 4xx robots responses other than 429 are treated as no restrictions; unavailable or rate-limited responses remain unknown.

### Previews and recommendations

Search and social previews approximate how the extracted copy might appear. Platforms can rewrite text or display it differently. Title and description length ranges are display guidelines, and word count is informational rather than a measure of content quality.

## Request safeguards

Outbound fetching includes the following controls:

- HTTP and HTTPS only, using ports 80 and 443 respectively.
- Rejection of embedded credentials and private or reserved destination addresses.
- Public IPv4 resolution and address pinning for each request and redirect.
- Hostname-based TLS certificate verification.
- Manual redirect validation with automatic redirects and inherited proxies disabled.
- Limits on transfer time, decompressed response size, and header size.

| Limit | Page request | robots.txt request |
| --- | --- | --- |
| Shared transfer budget | 15 seconds | 5 seconds |
| Maximum redirects | 5 | 5 |
| Decompressed body limit | 2 MiB | 500 KiB |
| Header limit per hop | 64 KiB | 64 KiB |

System DNS resolution can add latency beyond the transfer budget. Public deployments with substantial traffic should also use deployment-level access or rate controls; the application does not include a shared rate limiter.

## Testing

The PHP and JavaScript suites require no additional package dependencies and run without external network requests:

```sh
php tests/run.php
node tests/script.test.cjs
node --check script.js
```

- **PHP:** extraction, conflicting directives, robots rules, canonical declarations, scoring, Unicode, output escaping, URL/IP validation, and redirect handling.
- **JavaScript:** initialization, unavailable browser storage, loading state, keyboard tabs, editable previews, and explicit image loading through a small DOM test harness.

Optional live request checks contact `example.com` and `httpbingo.org` and require cURL with a working CA trust store:

```sh
php tests/network-smoke.php
```

The live checks cover HTTPS fetching, response size enforcement, private-address rejection, and public redirects. PHP warnings and deprecations fail these checks. Automated checks should be complemented by visual browser testing and a Vercel preview deployment.

## Project structure

```text
.
|-- api/
|   `-- index.php          Application entry point and main results template
|-- lib/
|   |-- analyzer.php      HTML extraction and scoring
|   |-- audit.php         Indexing eligibility, robots rules, and findings
|   `-- fetch.php         URL validation and pinned HTTP fetching
|-- templates/
|   `-- report.php        Evidence, findings, and preview interface
|-- tests/
|   |-- fixtures/         HTML fixtures for parser and scoring tests
|   |-- network-smoke.php Optional live request checks
|   |-- router.php        Local development router
|   |-- run.php           PHP test runner
|   `-- script.test.cjs   JavaScript behavior tests
|-- script.js             Browser interactions
|-- style.css             Responsive light and dark themes
|-- vercel.json           Runtime, file bundling, and routing
`-- LICENSE               MIT license
```

## Limitations

- Analysis uses server-delivered HTML. JavaScript is not executed, and rendered layout is not inspected.
- Audits cover one page at a time. The tool does not crawl entire websites or check link destination availability.
- JSON-LD checks validate JSON syntax and container shape, not schema correctness or rich result eligibility.
- Indexing checks do not reproduce every Google rule, detect soft 404s, or confirm Google's selected canonical. Verify actual indexing in Search Console.
- The tool does not measure page performance or Core Web Vitals.
- Audit history and shared report storage are not included. Download the JSON export to retain an audit.

## Contributing

Bug reports, documentation improvements, and focused pull requests are welcome.

For bug reports, include the behavior you expected, the behavior you observed, and steps to reproduce it. Include your PHP version and deployment environment where relevant, and remove sensitive information from shared reports.

For code changes, describe the problem being addressed, add or update tests when behavior changes, and run the relevant checks before submitting a pull request.

## License

Released under the [MIT License](LICENSE). Copyright (c) 2026 Stojanovic94.
