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

- **Languages:** PHP, JavaScript, CSS
- **PHP Standard:** PSR-12, checked in CI (`composer cs`, automatic fixes with `composer cs:fix`)
- **Comments:** English
- **Testing:** PHPUnit 10.5

Some files are also loaded on older PHP versions and have to run with PHP 7.4: `plugin.php`, `config.php`, `class.MarkdownPlugin.php`, `markdown-body-fallback.php`, `src/Core/CorePatcher.php`, `src/File/AtomicFile.php`, `src/Storage/MarkdownSources.php` and the files in `i18n/de/`. CI checks this with `php -l` and `php tests/bin/check-old-php.php` on PHP 7.4.

## Architecture

The plugin extends osTicket at runtime (signals, output buffering) and changes no core file. Entries are stored as HTML, their Markdown source in a table of the plugin. `CorePatcher` is only used until the entries of versions up to 2.3.0 are migrated; until then, osTicket cannot show them without the format in `ThreadEntryBody::$types` (added by reflection) and the case in `include/class.thread.php`.

```
plugin.php                  # Plugin metadata
class.MarkdownPlugin.php    # Main plugin class
config.php                  # Configuration form
MarkdownDetector.php        # Markdown detection
markdown-body.php           # Shows entries that are not migrated yet
markdown-body-fallback.php  # Replacement for it if dependencies are missing
src/                        # Service classes (namespace MarkdownSupport\)
css/                        # Editor stylesheet
js/src/                     # Editor sources
js/markdown-editor.js       # Built editor bundle (committed)
i18n/                       # Translations
tests/                      # PHPUnit and JavaScript tests, see tests/README.md
```

### Key Design Decisions

- XSS protection via Parsedown SafeMode + Format::safe_html (2-layer security)
- Optional detection of Markdown syntax, for example in API-created tickets
- PJAX-compatible JavaScript for dynamic navigation

## Testing

```bash
# Run all PHP tests
composer test

# Run all PHP tests like the CI
composer test:ci

# Run a specific test file
vendor/bin/phpunit tests/Unit/MarkdownDetectorTest.php
```

`composer test:ci` exits with an error if the run is cut short, for example by `exit` in tested code; `composer test` does not.

`composer test:osticket` runs tests with the source code of a real osTicket and a database, see [tests/README.md](tests/README.md).

```bash
# JavaScript tests
npm ci
npm test

# Rebuild js/markdown-editor.js after changes in js/src/
npm run build
```

Commit the rebuilt `js/markdown-editor.js` together with the source change; CI fails if it is outdated.

## Changelog

Add your change to [CHANGELOG.md](./CHANGELOG.md) under `## [Unreleased]`.

## CI

GitHub Actions runs on pushes and pull requests to `main`.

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
3. Ensure `composer test:ci`, `composer cs` and, for editor changes, `npm test` pass
4. Open a PR with a clear description

## License

GPL-2.0-or-later, compatible with osTicket core.
