# Changelog

All notable changes to Image Smartly will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2025-07-15

### Added

- **External URL as featured image**: Use any external image URL as a post's featured image without downloading. Full `has_post_thumbnail()` and `the_post_thumbnail()` compatibility.
- **One-click self-host**: Download external featured images to the local media library with a single click.
- **Content image self-hosting**: Batch download and replace all external images in post content.
- **Bulk self-host**: Process multiple posts at once or self-host all images from a specific domain.
- **Clipboard paste upload**: Paste images directly from clipboard (Ctrl+V) as featured image or into the media modal.
- **Media modal extensions**: Two new tabs — "From URL" (download from external URL) and "Paste Image" (clipboard paste).
- **Content images toolbar**: Classic Editor toolbar showing external image count with self-host and dry-run scan buttons.
- **Gutenberg sidebar panel**: PluginDocumentSettingPanel with external URL input, self-host, paste zone, and content image scanning.
- **Auto SEO metadata**: Automatically sets alt text, caption, and description from post context on upload.
- **Smart filename generation**: Generates clean filenames from post slugs instead of random hashes.
- **Duplicate detection**: Skips images already downloaded by checking `_ism_source_url` attachment meta.
- **Media library enhancements**: Replace button, SEO score indicator, and source URL field in attachment details.
- **Unused media finder**: Identifies attachments not referenced in any post content or as featured images.
- **Broken media finder**: Detects attachments whose physical files are missing from disk.
- **External image report**: Full-site scan with domain-grouped results and one-click bulk self-host per domain.
- **Upload operation log**: Logs every upload with source URL, attachment ID, user, and timestamp (max 200 entries).
- **Publish notification**: Admin notice when publishing posts with external images, with quick self-host link.
- **Post list column**: External image count badge in the posts list table.
- **20-step security validation**: SSRF protection, MIME verification, PHP injection scanning, SVG blocking, double extension detection.
- **REST API**: `image-smartly/v1` namespace with scan, self-host, clipboard, settings, and report endpoints.
- **AJAX endpoints**: 13 handlers for all admin operations with nonce verification and capability checks.
- **Developer filters**: `ism_before_download`, `ism_after_upload`, `ism_metadata`, `ism_filename` hooks.
- **Configurable settings**: Post types, auto-metadata toggles, max file size, default format, CDN whitelist.
