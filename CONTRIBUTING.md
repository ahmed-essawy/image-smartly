# Contributing to Image Smartly

Thank you for your interest in contributing to Image Smartly! This document provides guidelines and instructions for contributing.

## Code of Conduct

By participating in this project, you agree to abide by our [Code of Conduct](CODE_OF_CONDUCT.md).

## How to Contribute

### Reporting Bugs

- Use the [Bug Report](https://github.com/ahmed-essawy/image-smartly/issues/new?template=bug-report.yml) issue template.
- Search existing issues first to avoid duplicates.
- Include your WordPress version, PHP version, and editor type (Gutenberg/Classic).

### Suggesting Features

- Use the [Feature Request](https://github.com/ahmed-essawy/image-smartly/issues/new?template=feature-request.yml) issue template.
- Explain the use case, not just the desired solution.

### Submitting Pull Requests

1. Fork the repository and create your branch from `develop`.
2. Make your changes following the coding standards below.
3. Test your changes in both Gutenberg and Classic Editor.
4. Submit a pull request to the `develop` branch.

## Development Setup

```bash
# Clone the repository
git clone https://github.com/ahmed-essawy/image-smartly.git
cd image-smartly

# Lint PHP files
find image-smartly/ -name "*.php" -exec php -l {} \;

# Run PHPCS (optional, requires Composer)
composer install
composer phpcs
```

## Coding Standards

### PHP

- Follow the [WordPress PHP Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/).
- Use `declare(strict_types=1)` in every PHP file.
- Use **tabs** for indentation (not spaces).
- Use Yoda conditions: `if ( 'value' === $var )`.
- Use spaces inside parentheses: `if ( $x )`, `array( 'key' => 'val' )`.
- Use named functions for hooks — no anonymous closures.
- Use strict comparisons (`===`, `!==`) everywhere.
- Add PHPDoc blocks to all functions.

### Security (Non-Negotiable)

- `if ( ! defined( 'ABSPATH' ) ) { exit; }` at the top of every PHP file.
- `check_admin_referer()` on every form handler.
- `current_user_can()` on every privileged action.
- Sanitize all input: `sanitize_text_field()`, `esc_url_raw()`, `absint()`.
- Escape all output: `esc_html()`, `esc_attr()`, `esc_url()`.

### JavaScript

- Use `var` (not `let`/`const`) for broadest compatibility.
- Wrap code in an IIFE: `(function() { 'use strict'; ... })();`
- Use `window.confirm()` / `window.alert()` instead of bare globals.
- No jQuery dependency for admin JS (jQuery OK for Backbone media modal).

### CSS

- Prefix all custom classes with `ism-`.
- Use WordPress admin classes where appropriate (`widefat`, `button`, `notice`).
- Support responsive breakpoints: 782px and 480px.

### Internationalization

- Wrap all user-facing strings in `__()`, `_e()`, `esc_html__()`, etc.
- Text domain: `image-smartly`.

## File Organization

- Core engine classes go in `image-smartly/includes/`.
- Admin UI classes go in `image-smartly/admin/`.
- View templates go in `image-smartly/admin/views/`.
- All assets in `image-smartly/assets/`.
- Each directory has an `index.php` guard file.

## Questions?

Feel free to open a [Discussion](https://github.com/ahmed-essawy/image-smartly/discussions) or reach out via the [WordPress.org support forum](https://wordpress.org/support/plugin/image-smartly/).
