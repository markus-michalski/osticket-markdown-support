# Contributing to Markdown Support Plugin

## Development Setup

```bash
git clone https://github.com/markus-michalski/osticket-markdown-support.git
cd osticket-markdown-support
composer install
```

## Requirements

- PHP 8.2–8.4
- osTicket 1.18.0–1.18.5 (for integration testing)
- Composer
- Node.js 22 (for changes to the editor)

## Code Style

- **Language:** PHP, JavaScript, CSS
- **PHP Standard:** PSR-12, checked in CI (`composer cs`, automatic fixes with `composer cs:fix`)
- **Comments:** English
- **Testing:** PHPUnit 10.5

## Architecture

Reflection-based plugin extension — no core modifications required:

```
plugin.php                      # Plugin metadata
class.MarkdownPlugin.php        # Main plugin class
config.php                      # Configuration form
assets/
  markdown-editor.js            # Editor with toolbar and shortcuts
  markdown-editor.css           # Styling (incl. dark mode)
views/                          # Template overrides
```

### Key Design Decisions

- XSS protection via Parsedown SafeMode + Format::safe_html (2-layer security)
- Auto-detection of Markdown syntax in API-created tickets
- PJAX-compatible JavaScript for dynamic navigation

## Testing

```bash
# Run all tests
./vendor/bin/phpunit

# Run specific test file
./vendor/bin/phpunit tests/Unit/SomeTest.php
```

`composer test:ci` runs all tests like the CI and exits with an error if the run is cut short, for example by `exit` in tested code; plain `phpunit` does not.

```bash
# JavaScript tests
npm ci
npm test

# Rebuild js/markdown-editor.js after changes in js/src/ and commit it; the CI fails if it is outdated
npm run build
```

## CI

GitHub Actions on push/PR to main.

## Commits

Use [Conventional Commits](https://www.conventionalcommits.org/):

```
feat: add new feature
fix: correct a bug
docs: update documentation
refactor: restructure code
test: add or modify tests
```

## Pull Requests

1. Create a feature branch from `main`
2. Make your changes
3. Ensure all tests pass
4. Open a PR with a clear description

## License

GPL-2.0, compatible with osTicket core.
