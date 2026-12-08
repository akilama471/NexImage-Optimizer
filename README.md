# NexImage Optimizer

**100% Free, Open-Source, Self-Hosted WordPress Image Optimization Plugin**

- **Version:** `1.0.0`
- **Requires PHP:** `8.2+`
- **Requires WordPress:** `6.2+`
- **License:** GPL-2.0-or-later
- **Contributors:** `akilama471`, `nextgenware`

---

## Purpose

**NexImage Optimizer** was created to provide everyone with the full power of premium/pro WordPress image optimization plugins **completely free and open-source**—with **no paid subscriptions, no CDN/cloud lock-in, and no external APIs**. All image optimization, WebP/AVIF conversion, backup, and delivery happen locally on your own WordPress server.

---

## Developer & Author Details

- **Developer:** H.G Akila Madhushanka
- **Portfolio:** [akilama471.github.io](https://akilama471.github.io)
- **Email:** developer.akila5@gmail.com
- **Organization:** [NextGenware](https://www.nextgenware.lk)

---

## Key Features

- **Local WebP & AVIF Conversion:** Generates `.webp` and `.avif` variants when smaller than the source.
- **Imagick Primary + GD Fallback:** Runtime capability detection for Imagick, GD, WebP, and AVIF.
- **Lossy, Lossless & Smart Compression:** Configurable quality and resizing.
- **AJAX Dashboard & Bulk Queue:** Live status monitoring, `Scan Media`, `Process Batch`, `Process All`, `Process WooCommerce All`, and `Retry Failed`—all without page reloads.
- **Configurable WP-Cron:** Background queue processing (`Every 5 Minutes` to `Daily`).
- **Original Backup & Restore:** Atomic backup-before-replace, one-click restore, and double-confirmed bulk backup cleanup.
- **Native WordPress Delivery:** `<picture>` wrapper or `Accept` header rewrites preserving `srcset`, `sizes`, and native `loading="lazy"`.
- **Apache & Nginx Rewrite Rules:** Built-in `.htaccess` manager and Nginx config snippet.
- **Custom Folder Optimization & Orphan Cleanup:** Optimize theme/plugin folders and auto-clean `.webp`/`.avif`/backups on `delete_attachment`.
- **Optional Redis / Memcached Object Cache:** Auto-detects Redis/Memcached to eliminate frontend `file_exists()` disk I/O.
- **Upload Filename Shortener:** Automatically shortens overly long image filenames on upload (`wp_handle_upload_prefilter`) with zero broken links.
- **WooCommerce & Multisite Ready:** Auto-detects WooCommerce and supports site-specific settings/backups.

---

## Plugin File Structure

```text
neximage-optimizer/
├── neximage-optimizer.php              # Plugin bootstrap, PHP 8.2+ guard, autoloader, action links
├── uninstall.php                       # Clean uninstall (drops queue table, options, optional backups)
├── readme.txt                          # WordPress.org Plugin Directory readme
├── README.md                           # GitHub repository documentation
├── languages/
│   └── index.php                       # Text domain directory
└── includes/
    ├── Plugin.php                      # Core coordinator, hooks, WP-Cron schedules, social links
    ├── Admin/
    │   ├── SettingsPage.php            # Tabbed AJAX Dashboard (Bulk, Configuration, About)
    │   └── MediaLibraryIntegration.php # Media Library column & per-image override fields
    ├── Delivery/
    │   ├── DeliveryManager.php         # <picture> / Accept header delivery + Redis/Memcached cache
    │   └── RewriteRulesService.php     # Apache (.htaccess) & Nginx rewrite rules generator
    ├── Engines/
    │   ├── EngineInterface.php         # Image engine contract
    │   ├── ImagickEngine.php           # Primary Imagick engine (EXIF, animated GIF, WebP/AVIF)
    │   └── GdEngine.php                # Fallback GD engine (EXIF orient, WebP/AVIF)
    ├── Queue/
    │   ├── QueueRepository.php         # Custom DB queue table & live job status queries
    │   └── QueueWorker.php             # Batch processor & Media/WooCommerce scanner
    └── Services/
        ├── BackupService.php           # Atomic backup, restore, and bulk cleanup
        ├── CapabilityService.php       # Imagick/GD, Redis/Memcached, WooCommerce & conflict detection
        ├── CleanupService.php          # delete_attachment & orphaned WebP/AVIF cleanup
        ├── CustomFolderService.php     # Non-Media-Library folder optimizer
        ├── FilenameShortenerService.php # Upload filename shortener (wp_handle_upload_prefilter)
        ├── OptimizerService.php        # Optimization orchestrator & cache invalidation
        ├── Settings.php                # Plugin settings & defaults
        └── StatsService.php            # Per-image & global storage savings analytics
```
