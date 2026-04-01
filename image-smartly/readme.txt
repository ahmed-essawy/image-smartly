=== Image Smartly ===
Contributors: ahm.elessawy
Donate link: https://www.paypal.com/paypalme/ahmessawy/10USD
Tags: external images, featured image, self-host, clipboard, media
Requires at least: 6.3
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-host external images, use external URLs as featured images, paste from clipboard, and batch process content images.

== Description ==

**Image Smartly** is a comprehensive image management plugin for WordPress. It helps you take control of external images in your content, self-host them for better performance and SEO, and streamline your media workflow — in both Gutenberg and Classic Editor.

= Key Features =

**A. External URL as Featured Image**

* Use any external image URL as a featured image without downloading
* External image preview in the editor sidebar
* One-click self-host to download and set as local featured image
* Replace existing featured image from URL
* `has_post_thumbnail()` compatibility — themes work seamlessly

**B. Self-Host External Images**

* Download and replace external images in post content with local copies
* Batch process all external images in a single post
* Bulk self-host across multiple posts at once
* Self-host all images from a specific domain
* Duplicate detection — skip images already downloaded
* 20-step security validation (SSRF protection, MIME check, injection scan)

**C. Clipboard Paste Upload**

* Paste images directly from clipboard (Ctrl+V) as featured image
* Paste zone in the featured image panel and Gutenberg sidebar
* Auto-generates SEO metadata (alt, caption, description) from post context

**D. Media Modal Extensions**

* "From URL" tab — enter an external URL to download and insert
* "Paste Image" tab — paste from clipboard directly in the media modal
* Works everywhere the media modal appears

**E. Content Images Toolbar**

* "Self-Host Images" toolbar above the Classic Editor
* Badge showing count of external images detected
* "Scan Only" dry-run mode — preview what would be downloaded
* Domain-grouped report of all external images

**F. Auto SEO Metadata**

* Auto-set alt text from post title on upload
* Auto-set caption from post title
* Auto-set description from post excerpt
* Smart filename generation from post slug
* SEO score indicator (green/yellow/red) per attachment

**G. Media Library Enhancements**

* Replace button — swap an attachment file from a new URL
* SEO score dot shown in attachment details
* Source URL field showing original download source
* Find unused media — attachments not referenced in any content
* Find broken media — attachments whose files are missing from disk

**H. External Image Report**

* Full-site scan for external images across all configured post types
* Results grouped by domain with image counts
* One-click "self-host all" per domain
* Total posts and total external images summary

**I. Upload Log**

* Logs every upload operation (source URL, attachment ID, user, timestamp)
* View recent 50 entries in the settings page
* Maximum 200 entries stored (auto-pruned)

**J. Publish Notification**

* Admin notice when publishing a post that still contains external images
* Quick "Self-Host All" link directly in the notice

= Works With =

* Gutenberg (Block Editor) — PluginDocumentSettingPanel sidebar
* Classic Editor — metabox panels and editor toolbar
* Any theme — `has_post_thumbnail()` and `the_post_thumbnail()` compatible
* Custom post types — configurable in settings

= Developer Friendly =

* Filters: `ism_before_download`, `ism_after_upload`, `ism_metadata`, `ism_filename`
* REST API: `image-smartly/v1` namespace with scan, upload, settings endpoints
* Clean OOP architecture, WordPress Coding Standards compliant

== Installation ==

1. Upload the `image-smartly` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to **Settings → Image Smartly** to configure
4. Select which post types to enable
5. Start using external URLs as featured images or self-host your content images

== Frequently Asked Questions ==

= Does this plugin modify my post content? =

Only when you explicitly click "Self-Host" — it downloads external images, uploads them to your media library, and updates the `<img>` src URLs in your content to point to the local copies.

= Is it safe to use external URLs as featured images? =

Yes. The plugin filters `post_thumbnail_html` and `get_post_metadata` so themes that use `has_post_thumbnail()` and `the_post_thumbnail()` will display the external image correctly.

= What security measures are in place? =

The plugin uses a 20-step validation pipeline including SSRF protection (blocks private IPs and internal hosts), MIME type verification via multiple methods (finfo, getimagesize), SVG rejection, PHP injection scanning, and double extension blocking.

= Does it work with Gutenberg? =

Yes. Image Smartly adds a dedicated sidebar panel in the Block Editor with external URL input, self-host button, clipboard paste zone, and content image scanning.

= Can I use it with custom post types? =

Yes. Go to Settings → Image Smartly and check the post types you want to enable.

= What image formats are supported? =

JPEG, PNG, GIF, and WebP. SVG files are blocked for security reasons.
== Changelog ==

= 1.0.0 =

**External URL as Featured Image**

* Use any external image URL as a featured image without downloading
* External image preview in the editor sidebar (Gutenberg + Classic Editor)
* One-click self-host to download and set as local featured image
* Replace existing featured image from URL
* Full `has_post_thumbnail()` and `the_post_thumbnail()` theme compatibility

**Self-Host External Images**

* Download and replace external images in post content with local copies
* Batch process all external images in a single post
* Bulk self-host across multiple posts from the settings page
* Self-host all images from a specific domain in one click
* Duplicate detection — skip images already downloaded
* URL deduplication — replaces all references across posts when self-hosting

**Clipboard Paste Upload**

* Paste images directly from clipboard (Ctrl+V) as featured image
* Paste zone in the Gutenberg sidebar and Classic Editor metabox
* Paste-to-upload on the Upload New Media page (works like drag-and-drop)
* Auto-generates SEO metadata (alt, caption, description) from post context

**Media Modal Extensions**

* "From URL" tab — enter an external URL to download and insert into the editor
* "Paste Image" tab — paste from clipboard directly in the media modal
* Works everywhere the WordPress media modal appears

**Content Images Toolbar (Classic Editor)**

* "Self-Host Images" toolbar button above the editor
* Badge showing count of external images detected in the post content
* "Scan Only" dry-run mode — preview what would be downloaded before committing
* Domain-grouped report of all external images found

**Auto SEO Metadata**

* Auto-set alt text from post title on upload
* Auto-set caption from post title
* Auto-set description from post excerpt
* Smart filename generation from post slug
* SEO score indicator (green/yellow/red) per attachment in media library

**Media Library Enhancements**

* Replace button — swap an attachment file from a new URL
* SEO score dot shown in attachment details sidebar
* Source URL field showing original download source
* Find duplicate images using content hash (MD5) — merge and replace references
* Find unused media — attachments not referenced in any content
* Find broken media — attachments whose files are missing from disk

**Bulk Processing (Settings Page)**

* External Images sub-tab — full-site scan grouped by domain with one-click self-host
* Duplicates sub-tab — find and merge duplicate images with Keep radio and Fix All batch
* Upload Log tab — logs every upload operation with source, post, and attachment links

**Developer Features**

* Filters: `ism_before_download`, `ism_after_upload`, `ism_metadata`, `ism_filename`
* REST API: `image-smartly/v1` namespace with scan, upload, and settings endpoints
* AJAX + REST dual endpoints for all operations
* 20-step security validation pipeline (SSRF, MIME, injection scan)
* WordPress Coding Standards compliant
* Configurable post types in settings

== Upgrade Notice ==

= 1.0.0 =
Initial release. Install and configure under Settings → Image Smartly.
