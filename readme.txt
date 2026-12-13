=== Orphanix Media Cleanup ===
Contributors: limpu
Tags: media library, broken images, optimize images, images, media
Requires at least: 5.0
Tested up to: 7.2
Stable tag: 1.0.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Smart WordPress media library cleanup. Detect unused, orphaned & broken media safely with advanced live scanning.

== Description ==

Developed by [Atique Ullah](https://optivsoft.com).

== The Intelligent Way to Clean & Optimize Your WordPress Media Library ==

Orphanix Media Cleanup is a powerful WordPress media management plugin designed to detect unused files, identify broken media references, and safely reclaim valuable server space.

Orphanix checks stored references in WordPress and can scan the HTML returned by your public pages. Review the results before deleting anything, especially when pages use custom code, dynamic tags, or external media.

Whether you manage a blog, WooCommerce store, agency website, or a large media-heavy platform, Orphanix helps you maintain a clean, optimized, and reliable media library.

---

== Key Benefits ==

✔ Free up server storage by removing unused media  
✔ Prevent broken images and layout issues  
✔ Improve website performance and reliability  
✔ Review references found in public page HTML before deletion  
✔ Clean large media libraries safely and efficiently  

---

== Core Features ==

🔍 Media Library Scan
• Detect unused and orphaned media files  
• Check Media Library attachments against their files in uploads  
• Review results by usage, location, or missing alt text

🛠 Broken Media Detection
• Find missing image references in content  
• Check for missing originals and generated sizes  
• Identify broken URLs affecting layout or SEO  

🌐 Live Site Scan (Advanced)
• Scan actual frontend output  
• Find media URLs in the HTML returned by public pages  
• Verify usage across templates and builders  
• Block deletion from the report while its live scan is incomplete  

⚡ Deep Compatibility Detection
• Analyze post content and metadata  
• Check Gutenberg media blocks, nested galleries, block backgrounds and sidebar block widgets  
• Detect Elementor widget media, page backgrounds and Elementor 4 atomic image and video references  
• Scan custom fields (ACF supported)  
• Detect WooCommerce product image usage  
• Identify references in widgets and menus  

🛡 Safe Trash & Restore System
• Move scan results to Trash without changing the original files  
• Restore results before permanent deletion  
• Permanent deletion only after confirmation  

📊 Analytics & Reporting
• View scan summaries  
• Review file sizes in scan results  
• Review categorized results  
• Monitor cleanup history  

🚀 Performance Optimized
• Batches for live and broken scans  
• Progress tracking for media checks  

---

== Easy 3-Step Cleanup Process ==

1. Run Media Scan to check usage, or Broken Media Scan to find missing files and sizes.  
2. Open a completed Media Scan report and choose **Run Live Site Scan** to check public pages. Review the listed sources and verify anything marked **Not Used**.  
3. Move selected results to Trash. Restore any results you want to keep. Back up your files and database before confirming permanent deletion.

---

== Why Choose Orphanix Media Cleanup? ==

• Dual Scan Engine (Database + Live Verification)  
• Advanced builder compatibility detection  
• Safe trash workflow before permanent deletion  
• Designed for small blogs to large enterprise sites  
• Clean interface with real-time scan tracking  

Live Site Scan checks up to 500 public URLs. It reads server-rendered HTML and does not run JavaScript or inspect private pages.

---

== Perfect For ==

• Bloggers and content creators  
• WooCommerce store owners  
• Agencies managing multiple sites  
• Developers handling large media libraries  
• Portfolio and media-rich websites  

---

== Privacy ==

Orphanix Media Cleanup runs entirely on your server.

Optional HTTP validation requests the media URLs configured on your site. Live Site Scan requests public pages on your site.  
No tracking. No telemetry.  
Full control and privacy.

---

== Installation ==

1. Upload the `orphanix-media-cleanup` folder to `/wp-content/plugins/`
2. Activate the plugin via the WordPress Plugins menu
3. Navigate to **Orphanix** in your WordPress admin dashboard
4. Run your first scan and clean safely

---

== Frequently Asked Questions ==

= Is Orphanix Media Cleanup safe to use? =
Moving a result to Trash leaves the media file in place. Review the report and back up your uploads and database before confirming permanent deletion. Some themes and external references may not be detected.

= What is an orphaned media file? =
An orphaned media file exists in your uploads folder but is not used anywhere on your site.

= What is the difference between unused and broken media? =
Unused media is stored but not referenced. Broken media is referenced but the actual file is missing or inaccessible.

= Does it delete image thumbnails as well? =
Yes. All associated image sizes are removed when a media item is permanently deleted.

= How does Orphanix check Gutenberg blocks and sidebar widgets? =
Enable **Gutenberg Blocks** and **Widgets** in Orphanix Settings. Media Scan checks nested blocks, gallery IDs, media and cover blocks, background images, and block widgets. A page or category ID in a navigation link is not a media reference. Links to attachments can still count as usage.

= Does it detect Elementor page backgrounds and Atomic Widgets? =
With Elementor active and its integration enabled, Media Scan checks widget data, page settings and saved global styles. It recognizes image and video attachment IDs in Elementor 4 atomic properties. Page backgrounds can be detected even when the optional custom field check is off.

= Can I rely on Not Used to delete a file? =
Not Used means the enabled checks found no reference. Review custom widgets, dynamic tags, JavaScript-only content and external uses separately. Make a backup first. If a live scan is incomplete, rerun it before deleting from that report.

= Can I restore deleted files? =
You can restore a trashed result. Permanently deleted files require a backup.

= Does it slow down my website? =
Scans can add database and HTTP load. Run large scans outside peak hours.

= Is my data sent to external servers? =
Analysis runs locally. If you enable HTTP validation, your configured media host may receive requests for media URLs.

= Can it handle large media libraries? =
Live and broken scans work in batches. Regular and Deep Media Scan depend on the PHP memory and execution limits of your server.

= Does it support custom post types? =
Yes. Media references inside custom post types are detected.

= What happens if I uninstall the plugin? =
If delete-on-uninstall is enabled, plugin data will be removed. Media files are only deleted when you confirm deletion.

---

== Screenshots ==

1. Orphanix Media Cleanup Dashboard – Overview of the media management panel with quick access to orphan file scans and cleanup tools.

2. Media Scan Wizard – Step 1: Choose Scan Type for detecting unused media files, orphan attachments, or broken media references.

3. Media Scan Wizard – Step 2: Configure advanced scan settings including deep file usage detection and database analysis.

4. Media Scan Wizard – Step 4: Real-time scanning process with live progress indicators and background media analysis.

5. Media Scan Wizard – Step 5: Final scan results summary showing detected orphan files and unused media items.

6. Detailed Scan Results – Complete list of unused media files with usage references and safe deletion options.

7. Broken Media Scan Wizard – Step 1: Select scan type to detect broken image links and missing attachments in WordPress.

8. Broken Media Scan Wizard – Step 2: Configure broken media detection settings for accurate file validation.

9. Live Site Scan – Perform secure media usage analysis on production WordPress environments.

10. Analytics Dashboard – Scan summaries, file usage reports, media storage insights, and space savings visualization.

11. Orphanix Media Cleanup Settings – Configure scan behavior, safety options, and advanced cleanup controls.

---

== Changelog ==

= 1.0.2 =
* Detect Gutenberg media in sidebar block widgets, nested blocks and block backgrounds.
* Check the block type before treating navigation or other block IDs as attachment IDs.
* Detect Elementor page backgrounds, saved global styles and Elementor 4 atomic image and video IDs.
* Match whole filenames and registered image sizes so similarly named files do not count as the same attachment.
* Correct the source tables shown for widget and Elementor references in Media Scan reports.

= 1.0.1 =
* Tested with WordPress 7.2.
* Corrected media usage detection, broken file checks, report filters and analytics.
* Fixed scan cancellation, repeated live results and links in the scan wizard.
* Kept filtering separate from bulk actions and added confirmation and usage checks before permanent deletion.
* Improved keyboard access and small-screen layouts.

= 1.0.0 =
* Initial stable release
* Media Scan, Broken Media Scan, Live Site Scan
* Safe trash and restore workflow
* Builder compatibility detection
* Bulk actions and filtering system

== Upgrade Notice ==

= 1.0.2 =
Run a fresh Media Scan before cleanup. Older reports may miss block widgets, Elementor backgrounds or atomic media, or incorrectly match similar filenames.

= 1.0.1 =
Run a new scan before cleanup. Earlier reports can contain incorrect usage information. The update preserves existing reports.

= 1.0.0 =
Initial release with full scanning and safe cleanup system.
