# PRM Image Detector

A WordPress plugin that scans your **whole site in one search** and shows which images are served from a host you choose (staging, test, Cloudways or any other environment) and **exactly which page, post or setting uses each image**.

![Version](https://img.shields.io/badge/version-1.1.0-3b44c8)
![WordPress](https://img.shields.io/badge/WordPress-5.8%2B-21759b?logo=wordpress&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-GPL--2.0--or--later-green)

**Author:** [PRABIN M](https://prabinm.ai.studio/)

## Why it exists

After a migration, images often keep pointing at a staging or test domain such as `abc123.cloudwaysapps.com`. They keep working until that environment is removed, and then they break. This plugin finds every one of them in a single scan and tells you where to fix each.

## Features

**Detection**
- **Host-mismatch auto-detection:** compares every image URL with this site's domain and reports anything hosted elsewhere, so you don't have to guess old staging URLs. Add your own CDNs to an allow-list (a host like `cloudfront.net` also covers its subdomains). Staging subdomains of your own domain are still reported.
- **Keyword mode:** search one or several comma-separated host keywords, matching the host name or the full URL, or list every image
- **Page-builder and custom-field parsing:** scans `post_content` plus serialized/JSON post meta, including Elementor, Beaver Builder, Divi, Bricks, WPBakery, SiteOrigin, Oxygen, Spectra, Kadence, Brizy and ACF
- **CSS and inline-style extraction:** `background-image: url(...)` in inline styles, `<style>` blocks, Gutenberg block attributes and the Customizer's Additional CSS, not just `<img>` tags
- **Everything else that holds an image:** `srcset`, `<picture>`, lazy-load attributes, featured images, excerpts, widgets, site logo, icon, header and background, reusable blocks and block templates
- **Optional deep scan:** loads each published page to catch theme, widget and plugin images

**Live checks**
- **HTTP status:** one click checks whether each image still returns `200 OK` or `404 Not Found` (HEAD request, with a small GET fallback for servers that refuse HEAD), and flags files that are not actually images
- **Local media match:** checks whether a file with the same name already exists in your Media Library, including resized variants such as `photo-300x200.jpg`, with a link to the attachment

**Results interface**
- **Side-by-side preview:** a thumbnail next to every URL, so you can tell a logo from a placeholder at a glance
- **Direct deep-links:** Edit, **Edit with Elementor / Beaver Builder / Divi / Bricks** and View buttons on every row
- **Group by image, domain or page,** with filter pills: All, Page builder / meta, Active external (200), Broken (404), Other errors and Has local copy
- **AJAX-batched scanning** with a live progress bar and a Stop button, so large sites never hit PHP time limits
- **Filter box, Copy URLs and CSV export** (the export respects your current filters)
- **Light and dark theme switch** (follows your system until you choose; remembered in your browser)

**Safety**
- Read-only: it never modifies content and stores nothing in the database
- Administrators only, nonce-protected AJAX, sanitized input, and results rendered with safe DOM methods
- Status checks use WordPress's safe HTTP API, which refuses localhost and private network addresses

## Installation

1. Download the plugin zip, or zip the `prm-image-detector` folder yourself.
2. In WordPress go to **Plugins > Add New > Upload Plugin**, choose the zip, and click **Install Now**.
3. Click **Activate**.
4. Open **Tools > PRM Image Detector**.

Or copy the `prm-image-detector` folder to `wp-content/plugins/` and activate it from the Plugins screen.

## Usage

1. Pick **What to find**:
   - **Auto-detect** (default): every image not hosted on this site. Optionally list your CDNs under *Allowed hosts*.
   - **Keyword:** only hosts containing words such as `cloudwaysapps.com` or `staging`.
2. Choose the content types to scan and any options.
3. Click **Start scan**. Progress updates live, and you can stop at any time.
4. Switch between **By image**, **By domain** and **By page**, and narrow results with the filter pills.
5. Click **Check status** to test every image for `200` / `404` and to look for a local copy in your Media Library. The status pills then show their counts.
6. Copy the URLs or export a CSV.

### Keyword examples

| Keyword | Matches hosts like |
| --- | --- |
| `cloudwaysapps.com` | `abc123.cloudwaysapps.com` |
| `staging` | `staging.example.com` |
| `dev, test` | `dev.example.com`, `test.example.net` |
| `cloudfront` | `d1234.cloudfront.net` |

Matching is partial and case-insensitive. In **Host name only** mode, the path is ignored. Switch to **Full URL** to match paths too.

## How it works

1. The browser asks the server for the number of items to scan and for site-wide settings (logo, icon, widgets, Customizer CSS).
2. It then requests batches of posts (25 per batch, or 5 with deep scan). Each batch extracts image URLs from the HTML structure and from any URL that ends in an image extension, resolves them to absolute URLs, and keeps those matching your keywords.
3. Results are merged in the browser into the by-image, by-domain and by-page views.
4. When you click **Check status**, the browser sends the unique image URLs five at a time to a separate endpoint, which requests each one and searches the Media Library for the same file name.

## Limitations

- Images inserted by JavaScript at runtime are only found if the deep scan's HTML contains them.
- The deep scan needs your site to be reachable from the server itself, and password-protected sites need credentials (see below).
- Only the first matching source for each image on a page is shown.
- Home page and archive templates are not scanned separately, unless they are real pages or posts.
- Auto-detect also lists legitimate third-party images (Gravatar, for example). Add those hosts to *Allowed hosts*.
- The local-media match compares file names, not file contents, so two different images with the same name will match.
- Status checks cannot reach `localhost` or private IP addresses unless you disable safe requests (see below).

## Developer hooks

```php
// Skip SSL verification for deep scans on a staging server with a self-signed certificate.
add_filter( 'prm_imgdet_sslverify', '__return_false' );

// Treat extra hosts as "this site" in auto-detect mode.
add_filter( 'prm_imgdet_own_hosts', function ( $hosts ) {
	$hosts[] = 'cdn.example.com';
	return $hosts;
} );

// Allow status checks against localhost / private-network image hosts.
add_filter( 'prm_imgdet_safe_requests', '__return_false' );

// Adjust the status-check request. These go to whatever host the image is on,
// so never add credentials without checking $url.
add_filter( 'prm_imgdet_check_args', function ( $args, $url ) {
	$args['timeout'] = 10;
	return $args;
}, 10, 2 );

// Add HTTP basic auth for a deep scan of a password-protected staging site.
// (Only applies to this site's own pages.)
add_filter( 'prm_imgdet_request_args', function ( $args, $url ) {
	$args['headers']['Authorization'] = 'Basic ' . base64_encode( 'user:password' );
	return $args;
}, 10, 2 );
```

## Project structure

```
prm-image-detector/
├── prm-image-detector.php            # Plugin header and bootstrap
├── includes/
│   ├── class-prm-imgdet-scanner.php  # Extraction, host-mismatch matching
│   ├── class-prm-imgdet-checker.php  # HTTP status and local media match
│   └── class-prm-imgdet-admin.php    # Admin screen and AJAX endpoints
├── assets/
│   ├── css/admin.css                 # Scoped light/dark styles
│   └── js/admin.js                   # Batch scan, status check, filters, export
├── readme.txt                        # WordPress.org readme
└── README.md
```

## License

GPL-2.0-or-later, as required for WordPress plugins. See <https://www.gnu.org/licenses/gpl-2.0.html>.

Built by [PRABIN M](https://prabinm.ai.studio/). This plugin is independent and is not affiliated with any hosting provider.
