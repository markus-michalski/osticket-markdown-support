# Changelog - markdown-support

All notable changes to this plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Nothing yet

### Changed
- Nothing yet

### Deprecated
- Nothing yet

### Removed
- Nothing yet

### Fixed
- Nothing yet

### Security
- Nothing yet

## [3.0.1] - 2026-12-24

### Changed
- Auto-convert skips texts that are sent without a format and saved as HTML if they contain HTML tags, for example from other plugins. Send the format `markdown` to convert them. Text messages from the API are still detected (#43)

### Fixed
- The plugin settings now show why **Auto-Convert Markdown Syntax** cannot be saved while **Enable Markdown Support** is off. Before, osTicket only reported that the instance could not be updated (#42)
- With HTML as default format and auto-convert on, replies and notes from the osTicket editor no longer show HTML tags as text if they contain Markdown characters (#43)

## [3.0.0] - 2026-12-24

### Added
- "Edit" and "Edit and Resend" show the Markdown source of an entry in the Markdown editor. So far, they showed it in a plain text field
- The Markdown source of deleted entries is removed by osTicket's cron job
- The client form for new tickets (`open.php`) offers the Markdown editor. Visitors who are not signed in have no preview, because it requires a login; if they switch from Markdown to HTML, their text is not rendered
- A security policy (`.github/SECURITY.md`) describes how to report a vulnerability privately

### Changed
- **Breaking:** Markdown entries are stored as HTML, and their Markdown source in the table `<prefix>markdown_source` of the plugin. The plugin no longer changes `include/class.thread.php`; other code that looks for entries with the format `markdown` no longer finds any, and the API Endpoints plugin returns these entries as HTML. Earlier versions of the plugin cannot reverse the migration, so back up the database before the update:
  - Existing Markdown entries are migrated during the first page views after the update, usually for about 2 seconds each. After that, the case that earlier versions added to `class.thread.php` is removed
  - Existing entries that are too long as HTML (more than 65,535 bytes) become text entries and show their Markdown source
  - Emoji and other characters that osTicket's database connection does not support are left out of the source and of the displayed text, as osTicket already does; this includes entities such as `&#128512;` in the displayed text
  - In image descriptions, link titles and other attributes, `"`, `<` and `>` are replaced by similar characters
- **Breaking:** when you delete the plugin, entries stay formatted; only their Markdown source is deleted. So far, they became text entries. Entries that are not migrated yet still become text entries
- **Breaking:** the plugin requires PHP 8.2 or newer (tested with 8.2, 8.3 and 8.4). On older versions it stays inactive, gives the reason in the PHP error log and in its configuration form, and existing Markdown entries show their source. Entries edited in this state become text entries
- With an installation from Git, `composer install --no-dev` is required after this update; until then the plugin stays inactive in the same way
- Parsedown is updated from 1.7.4 to 1.8.0, which no longer causes deprecation notices on PHP 8.4. Some Markdown, also in existing entries, is displayed differently:
  - `1)` starts a numbered list, like `1.`
  - Nested lists and further paragraphs of a list item have to be indented at least as far as the text of the item: 2 spaces below `- `, 3 below `1. `. With less, items with the same kind of marker become items of the outer list, which changes its numbering; otherwise the list ends there, and a numbered list continues as a new one
  - Quotes that are separated by a blank line and lists with different markers (`-`, `*`, `+`, `1.`) are no longer joined
  - A numbered list directly below a text line has to start with 1; tables need a blank line before them and as many columns in the separator line as in the header
  - Table cells beyond the number of header columns are left out; a text line directly below a table with one column becomes a table row
  - A list marker without text, such as a single `-`, starts an empty list; URLs in upper case (`HTTP://`) are no longer linked
  - Code blocks can contain shorter code fences
  - Entries with more than 20,000 formatting characters or elements, or more than 20,000 lines (nested lines count once per level), are shown as plain text, because they need too much memory
- In the client portal, only the message field gets the Markdown editor; other rich text fields are saved as HTML and keep osTicket's editor
- Markdown in rich text fields that are not part of a thread, such as custom ticket fields, is saved as formatted HTML, because osTicket has no Markdown format for them. With rich text disabled in osTicket, these fields keep osTicket's editor
- Embedded videos become links when switching from HTML to Markdown; so far they were removed
- CI fails when the PHPUnit run is cut short, for example by `exit` in tested code
- CI checks the PHP code style (PSR-12)
- CI checks the stored HTML and the database queries with the code of osTicket 1.18.0 and 1.18.5
- The README is limited to installation and updates; configuration, usage and troubleshooting are in the [documentation](https://faq.markus-michalski.net/en/osticket/markdown-support)
- CI uses GitHub Actions pinned to commit SHAs, and Dependabot keeps them up to date
- Markdown auto-detection needs a clearer signal, also in web forms: lists need at least two items of the same level (nested items and indented lines can be between them), a heading with a single `#` needs a blank line or the end of the text after it, and italic text, inline code, quotes or horizontal rules alone are no longer enough
- With auto-convert on, tickets created over the API are now converted, too; send the format `text` for machine-generated text that has to stay as it is
- Plain-text API messages with the format `html` stay text, and HTML API messages with the format `markdown` stay HTML; so far only the format of the stored entry was changed
- API messages over 65,535 bytes stay text

### Removed
- Code without a use, such as the class `TicketFormatHandler` and the interfaces in `src/Format/`; nothing changes for users

### Fixed
- A Markdown field is no longer removed together with its text when an HTML editor starts around it, also after switching from HTML to Markdown
- The heading button switches through all six levels, wherever the cursor is in the line
- The editor files of a new plugin version are loaded with the first request after the update
- An installation from Git without `composer install` no longer stops osTicket with a fatal error; the plugin stays inactive, gives the reason in the PHP error log and in its configuration form, and existing Markdown entries show their source. Entries edited in this state become text entries. The "Require Markdown Plugin" check of the API Endpoints plugin can still pass in this state, as it already does for a disabled plugin
- Editor assets are no longer appended to PDF print output or other output that is not an HTML document
- Markdown auto-detection works for tickets created over the JSON and XML API; with detection or an explicit `markdown` format, headings, quotes and blank lines are kept. JSON messages are stored as written, except for emoji and some symbols (such as `©`, `°` and `✓`), which osTicket removes. In XML messages, osTicket removes spaces and line breaks next to entities such as `&gt;` and `&amp;` before the plugin gets the text: put the message in a CDATA section. In XML requests over 4 KB, single spaces or line breaks can be lost even then, so use JSON for long messages
- The short format names of the API Endpoints plugin (`md`, `plain` and `txt`) are recognized for API messages
- Keyboard shortcuts work after switching from HTML to Markdown, and no longer act in HTML format
- Editors in one form can use different formats: the format is sent per field as `format[<field name>]` and stored with the matching thread entry. A single `format` value, as in API requests, still applies to the whole request
- Ticket messages, client replies, task descriptions and comments in dialogs keep their line breaks and structure in Markdown format. The forms for ticket messages and client replies show the full editor with image upload and, for signed-in users, a preview
- Rich text fields with existing content, such as an edited HTML entry, open in HTML format instead of showing their HTML tags. An edited HTML entry only becomes a Markdown entry if you switch to Markdown
- The format selection is always above the text and stays there after switching from HTML to Markdown
- Uploaded images are displayed in saved Markdown entries, also in existing ones, for agents and clients. An uploaded image is only displayed if it is attached to the entry; images from other websites are displayed as before
- Images that clients upload in the Markdown editor are kept when the ticket or reply is saved
- Selecting another help topic keeps the Markdown text of a new ticket
- With rich text disabled in osTicket, emails contain the Markdown text instead of HTML tags
- All texts of the editor are translated into the user's language, so far some were always English and others always German; the German translation is complete
- The German translation is also used with osTicket's language pack `de`; it was only found for the locale `de_DE`. If PHP uses APCu, restart PHP or clear its cache after the update, because osTicket keeps translations there
- The Plugin Update Checker plugin finds new versions of this plugin; so far the link in `plugin.php` pointed to a repository that does not exist. Versions up to 2.3.0 do not report this update, so install it manually

## [2.3.0] - 2026-12-23

### Changed
- The live preview uses osTicket's own `ajax.php` and requires a login; it is limited to 64 KB
- Markdown that is longer than 64 KB, nested too deeply, repeats long links too often or takes longer than a second to render is shown as plain text
- The plugin's `.htaccess` file allows access to the editor's CSS and JavaScript file only
- Changes to `class.thread.php` are written in one step if the web server has write access to `include/`
- The editor is only offered if osTicket can display Markdown entries

### Removed
- `api/markdown-preview.php`, the plugin's rules in `include/.htaccess` and the backup `class.thread.php.markdown-backup`; existing ones are deleted automatically if the web server has permission, otherwise see the upgrade notes in the README. If other plugins rely on the rules for CSS, JavaScript or images in `include/.htaccess`, add them again yourself

### Fixed
- Existing Markdown entries stay readable and keep their source when edited while the plugin is disabled
- Deleting the plugin removes its change from the installed version of `class.thread.php` and turns Markdown entries into text entries
- Escaped characters in Markdown entries are displayed as written
- Requests with unexpected field types no longer cause an error

## [2.2.2] - 2026-12-23

### Added
- JavaScript tests for the preview and the HTML to Markdown conversion

### Changed
- Canned responses are converted to Markdown with the browser's HTML parser; nested lists and formatting in lists and quotes are kept
- The preview only shows elements and attributes that Markdown can produce
- Switching between Markdown and HTML converts the content
- The preview shows a notice when the server cannot render it

### Removed
- Simplified client-side Markdown rendering for the preview
- Unused class `MarkdownSanitizer`

### Fixed
- Message, reply and internal note created in one request keep their own content
- Markdown source is restored per thread entry; expanded template variables are kept
- Edited Markdown entries keep their Markdown source
- Preview keeps link and image titles unchanged
- Drafts are shown as Markdown instead of HTML source in the Markdown editor
- The HTML editor shows the current content after switching the format
- An editor that starts with HTML can be switched to Markdown
- Plugin configuration can be read on PHP 7.4
- PHPUnit runs the complete test suite

## [2.2.1] - 2026-03-11

### Fixed
- show preview placeholder on initial empty textarea
- replace hardcoded German preview text with English

## [2.2.0] - 2026-03-06

### Added
- add compact mode for secondary textareas (#8)

### Changed
- Revert "chore: Release v2.2.0"
- split markdown-editor.js monolith into ES modules
- add esbuild infrastructure for module bundling

## [2.1.0] - 2026-03-05

### Added
- add canned response support for Markdown editor (#7)
- add image upload button to Markdown toolbar
- add image paste and drag-and-drop upload support for Markdown editor

### Changed
- corrected version in plugin.php

### Fixed
- convert Markdown to HTML for outbound emails while preserving Markdown in DB (#5)
- accept root-relative file.php URLs from upload response
- use file[] array notation for osTicket upload compatibility
- prevent osTicket "Unable to save draft" dialog on image upload errors

## [2.0.2] - 2025-12-17

### Changed
- add @disregard annotation and return type for IDE compatibility and removed wrongly added zip

## [2.0.1] - 2025-12-16

### Changed
- Fix repository URLs in README

## [2.0.0] - 2025-12-16

### Changed
- Revert "chore: Release v2.0.0"
- Add src/ directory to release includes
- Extract service classes from MarkdownPlugin

## [1.0.4] - 2025-11-15

### Changed
- Auto-sync from RTY-9618531788

### Fixed
- support format parameter from JSON API requests
- Suppress harmless Redactor cleanup warnings in production

## [1.0.3] - 2025-11-09

### Fixed
- Disable debug logging in production

## [1.0.2] - 2025-11-09

### Fixed
- Resolve CI test failures

## [1.0.1] - 2025-11-09

### Changed
- added zip files to .gitignore
- Reset to v1.0.0 after deleting v1.0.1 and v1.0.2
- Revert to v1.0.1 after deleting v1.0.2 release
- remove server-side debug logging functionality
- Revert version bump to 1.0.0 for automated release process

### Fixed
- Exclude dev dependencies from release ZIP
- Use Composer autoload instead of direct Parsedown.php require
- allow direct access to log-handler.php via htaccess
- Implement robust jQuery dependency loading with active polling
- Resolve jQuery dependency loading issue with defer attribute

## [1.0.0] - 2025-11-06

### Changed
- Add FAQ page reference to README
- Add GitHub Actions workflow for PHP testing
- Reset CHANGELOG for fresh 1.0.0 release
- Initial repository setup for Markdown Support Plugin

### Fixed
- Downgrade doctrine/instantiator to 1.x for PHP 7.4/8.0 support
- Remove direct Parsedown require from test file
- Downgrade to PHPUnit 9.x for PHP 7.4+ compatibility
- Only run Composer/PHPUnit tests on PHP 8.1+

[2.1.0]: https://github.com/markus-michalski/osticket-markdown-support/releases/tag/v2.1.0
[2.2.0]: https://github.com/markus-michalski/osticket-markdown-support/releases/tag/v2.2.0
[2.2.1]: https://github.com/markus-michalski/osticket-markdown-support/releases/tag/v2.2.1
[Unreleased]: https://github.com/markus-michalski/osticket-markdown-support/compare/v3.0.1...HEAD
[2.2.2]: https://github.com/markus-michalski/osticket-markdown-support/releases/tag/v2.2.2
[2.3.0]: https://github.com/markus-michalski/osticket-markdown-support/releases/tag/v2.3.0
[3.0.0]: https://github.com/markus-michalski/osticket-markdown-support/releases/tag/v3.0.0
[3.0.1]: https://github.com/markus-michalski/osticket-markdown-support/releases/tag/v3.0.1
