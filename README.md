# Image Smartly

Comprehensive external image management plugin for WordPress. Self-host external images, use external URLs as featured images, paste from clipboard, batch process content images, and manage your media library smarter — in both Gutenberg and Classic Editor.

[![PHP Lint](https://github.com/ahmed-essawy/image-smartly/actions/workflows/php-lint.yml/badge.svg)](https://github.com/ahmed-essawy/image-smartly/actions/workflows/php-lint.yml)
[![WPCS](https://github.com/ahmed-essawy/image-smartly/actions/workflows/wpcs.yml/badge.svg)](https://github.com/ahmed-essawy/image-smartly/actions/workflows/wpcs.yml)
[![WP Plugin Check](https://github.com/ahmed-essawy/image-smartly/actions/workflows/wp-plugin-check.yml/badge.svg)](https://github.com/ahmed-essawy/image-smartly/actions/workflows/wp-plugin-check.yml)

## Features

- **External URL as Featured Image** — Use any external image URL as a featured image without downloading. Full `has_post_thumbnail()` compatibility.
- **One-Click Self-Host** — Download external images to your local media library instantly.
- **Batch Content Processing** — Self-host all external images in a post's content with one click.
- **Clipboard Paste Upload** — Paste images from clipboard (Ctrl+V) as featured images or into the media modal.
- **Media Modal Extensions** — "From URL" and "Paste Image" tabs in the WordPress media modal.
- **Auto SEO Metadata** — Alt text, caption, and description auto-generated from post context.
- **Media Library Enhancements** — Replace images, SEO score indicator, unused/broken media detection.
- **External Image Report** — Full-site scan with domain-grouped results and bulk self-host.
- **Dry-Run Scanning** — Preview what would be downloaded before committing.
- **Upload Logging** — Complete audit trail of all upload operations.
- **Publish Notifications** — Alerts when publishing posts with external images.
- **20-Step Security Validation** — SSRF protection, MIME verification, PHP injection scanning.

## Requirements

- WordPress 6.3+
- PHP 7.4+

## Installation

### From WordPress.org

1. Go to **Plugins → Add New** in your WordPress admin.
2. Search for **Image Smartly**.
3. Click **Install Now**, then **Activate**.

### Manual

1. Download the latest release ZIP from [Releases](https://github.com/ahmed-essawy/image-smartly/releases).
2. Upload via **Plugins → Add New → Upload Plugin**.
3. Activate the plugin.

## Quick Start

1. Navigate to **Settings → Image Smartly**.
2. Select which post types to enable.
3. Configure auto-metadata and upload preferences.
4. Edit any post — use the featured image panel or content toolbar to manage external images.

## Developer Hooks

### Filters

| Hook | Purpose |
|------|---------|
| `ism_before_download` | Modify URL before download |
| `ism_after_upload` | Fires after successful upload |
| `ism_after_clipboard_upload` | Fires after clipboard upload |
| `ism_metadata` | Modify auto-generated alt/caption/description |
| `ism_filename` | Modify generated filename |

### REST API

Namespace: `image-smartly/v1`

| Endpoint | Method | Purpose |
|----------|--------|---------|
| `/scan/{post_id}` | GET | Scan post for external images |
| `/self-host` | POST | Self-host images in a post |
| `/upload-clipboard` | POST | Upload from clipboard data |
| `/set-external-thumbnail` | POST | Set external URL as featured image |
| `/report` | GET | Generate external image report |
| `/settings` | GET/POST | Read or update plugin settings |

## Development

```bash
# Install dev dependencies
composer install

# Run PHPCS
composer phpcs

# Auto-fix
composer phpcbf

# Lint PHP files
find image-smartly/ -name "*.php" -exec php -l {} \;
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for guidelines.

## Security

See [SECURITY.md](.github/SECURITY.md) for reporting vulnerabilities.

## License

GPL-2.0-or-later. See [LICENSE](https://www.gnu.org/licenses/gpl-2.0.html).
