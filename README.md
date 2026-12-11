=== PRM Image Detector ===
Contributors: prabinm
Tags: images, staging, migration, audit, media
Requires at least: 5.8
Tested up to: 7.1.5
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Scan your whole site in one search and see which images are served from a staging, test or other environment host, and which page or post uses each one.

== Description ==

After a migration, images often keep pointing at a staging or test domain (for example a Cloudways *.cloudwaysapps.com URL). PRM Image Detector finds them all in one scan and tells you exactly which page, post or setting uses each image.

**Detection**

* Host-mismatch auto-detection: reports every image not hosted on your site's domain, with an allow-list for your CDNs
* Keyword mode for specific hosts such as staging or cloudwaysapps.com
* Page-builder and custom-field parsing (Elementor, Beaver Builder, Divi, Bricks, WPBakery, ACF and more)
* CSS extraction: inline styles, style blocks, block attributes and Customizer Additional CSS
* Also checks srcset, lazy-load attributes, featured images, excerpts, widgets, site logo, icon, header and background
* Optional deep scan of rendered pages

**Live checks**

* HTTP status check: 200 OK versus 404 Not Found
* Local media match: finds the same file name in your Media Library

**Results**

* Thumbnail preview next to every URL
* Edit, Edit with builder and View links on each row
* Group by image, domain or page, with filter pills for Broken (404), Active external (200) and Page builder meta
* AJAX-batched scanning with a live progress bar, so large sites never time out
* Copy URLs and CSV export, plus a light/dark theme switch
* Read-only: it never changes your content

Find it under **Tools > PRM Image Detector** (administrators only).

== Installation ==

1. Upload the `prm-image-detector` folder to `/wp-content/plugins/`, or upload the zip via Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to Tools > PRM Image Detector.

== Frequently Asked Questions ==

= Does it change my site? =
No. It only reads content and shows results. It stores no data in your database.

= What is auto-detect? =
It lists every image whose host is not your own site (or an allowed CDN), so you do not need to know the old staging address in advance. Subdomains such as staging.example.com are still reported.

= What does "Host contains" match? =
A partial, case-insensitive match against the image URL's host name, for example `staging` matches `staging.example.com`. Choose "Full URL" to match the path too.

= The deep scan reports HTTP 401 errors. =
Your staging site is probably password-protected. Use the `prm_imgdet_request_args` filter to add authentication headers.

= Why can't the status check reach my localhost images? =
Status checks use WordPress's safe HTTP API, which blocks localhost and private addresses. Return false from the `prm_imgdet_safe_requests` filter to allow them.

== Changelog ==

= 1.1.0 =
* New: host-mismatch auto-detection with an allowed-hosts list
* New: live HTTP status check and local Media Library match
* New: By domain view and filter pills (Broken, Active external, Page builder meta, Has local copy)
* New: Edit with Elementor / Beaver Builder / Divi / Bricks links
* New: Customizer Additional CSS and block-template scanning, more page-builder meta keys
* CSV export now includes status, local copy and builder links

= 1.0.0 =
* First release.
