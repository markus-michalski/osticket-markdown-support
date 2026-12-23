# Markdown Support Plugin - Test Suite

Tests für das osTicket Markdown Support Plugin. Die PHP-Tests laufen mit Mocks, eine osTicket-Installation ist nicht nötig.

## Voraussetzungen

- PHP 8.2–8.4
- Composer
- PHPUnit 10.5
- Node.js 22 (JavaScript-Tests)

## PHP-Tests

```bash
composer install

# Alle PHP-Tests
composer test

# Wie in der CI
composer test:ci

# Einzelne Suites
composer test:unit
composer test:security
composer test:integration
```

`composer test:ci` endet mit einem Fehler, wenn der Testlauf vorzeitig abbricht (z. B. durch `exit` im getesteten Code), `composer test` allein nicht. Deprecations, Warnungen und als riskant eingestufte Tests lassen den Lauf fehlschlagen (`phpunit.xml.dist`).

### Suites

| Suite | Verzeichnis | Inhalt |
|---|---|---|
| Unit | `tests/Unit/` (ohne `Security/`) | Rendering, Erkennung, Konfiguration, Serviceklassen, Übersetzungen, Grenzfälle |
| Security | `tests/Unit/Security/` | XSS-Schutz bei Rendering, API-Tickets, Bildern und fehlenden Abhängigkeiten |
| Integration | `tests/Integration/` | Plugin-Lebenszyklus, Bootstrap, fehlende Abhängigkeiten |

Der XSS-Schutz hat zwei Schichten: Parsedown im SafeMode und `Format::safe_html()`. Änderungen daran brauchen einen Test in `tests/Unit/Security/`.

## JavaScript-Tests

Die Tests des Editors liegen in `tests/js/`:

```bash
npm ci
npm test

# Nach Änderungen in js/src/: js/markdown-editor.js neu bauen und mit committen
npm run build
```

## Struktur

```
tests/
├── bin/           # Skripte für die CI
├── Integration/   # Plugin-Lebenszyklus, fehlende Abhängigkeiten
├── js/            # Tests des Editors (Node.js)
├── Mocks/         # Ersatz für die osTicket-Klassen
├── Support/       # Hilfsklassen für Tests
├── Unit/          # Unit-Tests, Security-Tests in Unit/Security/
└── bootstrap.php  # Test-Bootstrap
```

## Code Coverage

Benötigt eine Coverage-Erweiterung für PHP (Xdebug oder PCOV).

```bash
# HTML-Report im Verzeichnis coverage/
composer test:coverage

# Report im Terminal
composer test:coverage-text
```

## CI

GitHub Actions (`.github/workflows/ci.yml`) läuft bei Push und Pull Request auf `main`: `composer test:ci` mit PHP 8.2, 8.3 und 8.4, außerdem die JavaScript-Tests mit Node.js 22 und die Prüfung, ob `js/markdown-editor.js` aktuell ist. Weitere Jobs prüfen den Code-Stil (`composer cs`), die auf alten PHP-Versionen geladenen Dateien (`php -l` und `php tests/bin/check-old-php.php` mit PHP 7.4) und die Pflichtdateien des Pakets.

## Debugging

```bash
# Alle Hinweise anzeigen (Deprecations, Warnungen, ...)
vendor/bin/phpunit --display-all-issues

# Beim ersten Fehler stoppen
vendor/bin/phpunit --stop-on-failure

# Nur eine Testdatei
vendor/bin/phpunit tests/Unit/Security/XSSPreventionTest.php

# Nur eine Testmethode
vendor/bin/phpunit --filter testParsedownEscapesInlineScriptTags
```
