=== NexImage Optimizer ===
Contributors: akilama471, nextgenware
Tags: image optimization, webp, avif, compression, media library
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

100% free, self-hosted WordPress image optimization plugin. Locally optimizes Media Library images to WebP and AVIF with backup, restore, and bulk queue processing.

== Description ==

**NexImage Optimizer** by [NextGenware](https://www.nextgenware.lk) (developed by [H.G Akila Madhushanka](https://akilama471.github.io)) is a 100% free, open-source, self-hosted WordPress image optimization plugin.

**Why This Plugin Exists:** Built to give everyone the full power of premium/pro image optimization plugins completely free and open-source—with no paid subscriptions, no CDN/cloud lock-in, and no external APIs. All image processing happens directly on your own WordPress server.

= Developer & Author Details =

* **Developer:** H.G Akila Madhushanka
* **Portfolio:** https://akilama471.github.io
* **Email:** developer.akila5@gmail.com
* **Organization:** NextGenware (https://www.nextgenware.lk)

= Key Features =

* **Local WebP & AVIF Conversion:** Generates `.webp` and `.avif` variants alongside your images when smaller than the original.
* **Imagick Primary + GD Fallback:** Automatically uses Imagick when available and falls back to PHP GD with runtime capability detection.
* **Lossy, Lossless & Smart Compression:** Choose the right balance of quality and file size.
* **Auto-Optimize & Bulk Queue:** Automatically optimizes new uploads and processes existing Media Library items in small, timeout-safe AJAX or WP-Cron batches.
* **Original Backup & One-Click Restore:** Safely backs up original images before optimization and lets you restore them anytime.
* **Metadata Removal:** Strips unnecessary EXIF metadata while preserving image orientation.
* **Animated GIF & PNG Support:** Preserves animated GIFs and optimizes PNGs with alpha transparency.
* **Native WordPress Delivery:** Serves AVIF/WebP via `<picture>` tags or `Accept` header rewrites while preserving `srcset`, `sizes`, and native `loading="lazy"`.
* **WooCommerce & Multisite Ready:** Uses standard WordPress attachment APIs and supports site-specific settings and backups.
* **Upload Filename Shortener:** Automatically shortens overly long image filenames on upload before saving to prevent URL/path issues with zero broken links.
* **Conflict Detection:** Warns if other image optimization plugins are active.

== Installation ==

1. Upload the `neximage-optimizer` folder to `/wp-content/plugins/`, or install the plugin through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **Nextgenware → NexImage Optimizer** in your WordPress admin sidebar to configure settings and run bulk optimization.

== Frequently Asked Questions ==

= Does this plugin require an API key or external cloud service? =

No. NexImage Optimizer is 100% free and processes all images locally on your WordPress server using PHP Imagick or GD.

= What happens if a browser does not support AVIF or WebP? =

The plugin automatically falls back to serving the original JPEG/PNG/GIF image.

= Can I restore my original images? =

Yes. When backups are enabled, you can restore any image from the Media Library **NexImage** column.

== Screenshots ==

1. Bulk Optimization & Live Queue Status dashboard.
2. Configuration tab with compression, WebP/AVIF, delivery, and schedule settings.

== Changelog ==

= 1.0.0 =
* Initial release.
* Imagick primary engine with GD fallback and runtime WebP/AVIF capability detection.
* AJAX bulk queue processing, live status monitoring, and configurable WP-Cron scheduling.
* Atomic original image backup, restore, and double-confirmed bulk backup cleanup.
* Native `<picture>` and `Accept` header delivery preserving `srcset` and `loading="lazy"`.
