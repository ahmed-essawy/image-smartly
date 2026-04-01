# Image Smartly — Project Instructions

## Plugin Identity

- **Name**: Image Smartly
- **Slug**: `image-smartly`
- **Prefix**: `ism_` (functions), `ISM_` (constants), `Ism_` (classes), `.ism-` (CSS)
- **Text Domain**: `image-smartly`
- **Version**: 1.0.0
- **Author**: Ahmed Essawy (minicad.io)
- **License**: GPL-2.0-or-later
- **Target**: WordPress.org plugin directory submission

## What It Does

External image management plugin. Self-host external images in post content, use external URLs as featured images, paste images from clipboard, batch process content images, scan for broken/unused media, auto-generate SEO metadata, and more — supporting both Gutenberg and Classic Editor.

## Architecture

```
image-smartly/                        ← Repo root
└── image-smartly/                    ← Plugin folder (WP installable)
    ├── image-smartly.php             ← Main bootstrap: constants, requires, hooks
    ├── readme.txt                    ← WP.org formatted readme
    ├── uninstall.php                 ← Cleanup: deletes options + post meta
    ├── index.php                     ← Silence is golden
    ├── includes/
    │   ├── class-ism-settings.php    ← Settings CRUD (wp_options: ism_settings)
    │   ├── class-ism-validator.php   ← URL & file security validation (SSRF, MIME, injection)
    │   ├── class-ism-uploader.php    ← Core upload engine (download, clipboard, sideload)
    │   ├── class-ism-meta.php        ← Post meta registration (_ism_external_thumbnail, etc.)
    │   ├── class-ism-scanner.php     ← Content scanner, report generator, unused/broken finder
    │   ├── class-ism-log.php         ← Upload operation logging (wp_options)
    │   ├── class-ism-rest.php        ← REST API endpoints (image-smartly/v1)
    │   └── index.php
    ├── admin/
    │   ├── class-ism-admin.php           ← Settings page, post column, notifications
    │   ├── class-ism-ajax.php            ← 13 AJAX handlers
    │   ├── class-ism-featured-image.php  ← Featured image panel (Classic + Gutenberg)
    │   ├── class-ism-content-images.php  ← Content toolbar (Classic Editor)
    │   ├── class-ism-media-modal.php     ← Media modal extensions (From URL, Paste)
    │   ├── class-ism-media-library.php   ← Media library (replace, SEO score, source URL)
    │   ├── views/
    │   │   ├── featured-image-panel.php
    │   │   ├── settings-page.php
    │   │   └── index.php
    │   └── index.php
    ├── assets/
    │   ├── ism-admin.js              ← Classic Editor + admin vanilla JS
    │   ├── ism-editor.js             ← Gutenberg: PluginDocumentSettingPanel
    │   ├── ism-media.js              ← Backbone.js media modal extensions
    │   ├── ism-admin.css             ← Admin styles
    │   └── index.php
    └── languages/
        └── index.php
```

## Storage (No Custom Tables)

| Key | Type | Purpose |
|-----|------|---------|
| `ism_settings` | wp_option | All plugin settings |
| `ism_upload_log` | wp_option | Upload operation log (max 200 entries) |
| `_ism_external_thumbnail` | post_meta | External URL used as featured image |
| `_ism_original_external_url` | post_meta | Original source URL before self-hosting |
| `_ism_source_url` | attachment_meta | Source URL of downloaded attachment (dedup) |

## Tech Decisions

- **PHP 7.4+** with `declare(strict_types=1)` in every file
- **No custom DB tables** — wp_options + post meta only
- **No jQuery** — Vanilla JS for admin, wp.element for Gutenberg, Backbone for media modal
- **OOP classes** prefixed `Ism_` — instantiated via static `register()` or boot functions
- **Dual API** — Both REST (`image-smartly/v1`) and AJAX (`wp_ajax_ism_*`)
- **Security** — 20-step URL/file validation pipeline (SSRF, MIME, injection scan)
- **DOMDocument** for content scanning (same pattern as Link Smartly's linker)

## Coding Standards

- WordPress Coding Standards enforced via PHPCS (`phpcs.xml.dist`)
- Tabs for indentation, Yoda conditions, PHPDoc on every function
- All strings wrapped in `__()` / `esc_html__()` with text domain `image-smartly`
- CSS classes prefixed with `ism-`
- JS uses `var` not `let/const`, `window.confirm()` not bare `confirm()`

## Key Filters & Actions

| Hook | Type | Purpose |
|------|------|---------|
| `ism_before_download` | filter | Modify URL before download |
| `ism_after_upload` | action | Fires after successful upload |
| `ism_after_clipboard_upload` | action | Fires after clipboard upload |
| `ism_metadata` | filter | Modify auto-generated alt/caption/description |
| `ism_filename` | filter | Modify generated filename |
