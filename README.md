# Markdown Support Plugin for osTicket

> 📖 **[Documentation & FAQ](https://faq.markus-michalski.net/en/osticket/markdown-support)** - the authoritative documentation: configuration, usage and troubleshooting

## Overview

Adds Markdown to osTicket ticket threads with an editor for writing and previewing it. Entries are rendered on the server with Parsedown in SafeMode and sanitized with osTicket's `Format::safe_html`.

- Editor with toolbar and keyboard shortcuts
- Live preview below the editor
- Format switcher between Markdown and HTML
- Image upload
- Optional detection of Markdown syntax, for example in tickets created over the API (off by default)

## Requirements

- osTicket **1.18.0–1.18.5**
- PHP **8.2–8.4**

## Installation

### ZIP download (recommended)

1. Download the latest release ZIP from [Releases](https://github.com/markus-michalski/osticket-markdown-support/releases)
2. Extract the ZIP file
3. Upload the `markdown-support` folder to `include/plugins/` on your osTicket server

### Git

```bash
cd /path/to/osticket/include/plugins
git clone https://github.com/markus-michalski/osticket-markdown-support.git markdown-support
cd markdown-support
composer install --no-dev
```

The repository does not contain the `vendor/` folder, so the plugin stays inactive without `composer install` (the release ZIP already contains it). Run the command again after each update with `git pull`.

### Enable the plugin

In the osTicket admin panel, go to **Manage → Plugins → Add New Plugin** and click **Install** next to **Markdown Support**. Then select the plugin in the list and choose **More → Enable**.

The plugin does not change osTicket's files. It creates the database table `<prefix>markdown_source`, so the database user needs the permission to create tables, as for an osTicket update.

The browser needs access to `css/markdown-editor.css` and `js/markdown-editor.js` in the plugin folder. On Apache, the plugin's `.htaccess` file allows this if Apache evaluates it (`AllowOverride All`); on nginx, allow access to both files in the server configuration.

If the PHP version or the libraries in `vendor/` do not match, the plugin stays inactive and gives the reason in the PHP error log and in its configuration form. If the message about Parsedown names the folder of another plugin, update that plugin.

## Upgrading from 2.3.0 or earlier

Check the PHP version before the update: the plugin requires PHP 8.2 or newer and stays inactive on older versions. With an installation from Git, run `composer install --no-dev` after the update.

Back up the database: Markdown entries are converted to HTML, and earlier versions of the plugin cannot reverse this. To go back to an earlier version, restore the backup.

The database user needs the permission to create tables. The conversion runs during the first page views after the update. It is complete when this query returns 0 (replace `ost_` with your table prefix):

```sql
SELECT COUNT(*) FROM ost_thread_entry WHERE format = 'markdown';
```

Until then, the web server needs write access to `include/class.thread.php`. After the conversion, the plugin removes the case that earlier versions added to this file. If the PHP error log contains `Failed to remove the patch from class.thread.php`, remove `case 'markdown':` and the line below it manually. If entries remain, the PHP error log names them and the reason.

The plugin deletes files that it no longer uses. If the web server has no permission to do this, delete them manually:

- `api/markdown-preview.php`
- `include/plugins/markdown-support/markdown-preview.php`
- `include/plugins/markdown-support/i18n/de_DE/LC_MESSAGES/markdown-support.mo.php`
- `include/plugins/markdown-support/TicketFormatHandler.php`
- `include/plugins/markdown-support/src/Format/FormatHandlerInterface.php`
- `include/plugins/markdown-support/src/Format/MarkdownDetectorInterface.php`
- `include/class.thread.php.markdown-backup`

If `include/.htaccess` contains rules of version 2.2.2 or earlier, remove only the two blocks that start with `# Allow static assets and API endpoints for plugins` and `# Allow PHP API endpoints in plugin directories`. Do not delete the file, because osTicket needs it.

## Disabling or deleting the plugin

- **Disable:** Existing Markdown entries are still displayed formatted. The Markdown editor is no longer available; entries are edited as HTML.
- **Delete:** Existing Markdown entries are still displayed formatted. Their Markdown source is deleted, so they can only be edited as HTML, also if you install the plugin again.

## 📄 License

This plugin is released under the GNU General Public License v2 or later, compatible with osTicket core.

See [LICENSE](./LICENSE) for details.

## 💬 Support

- Email: [support@markus-michalski.net](mailto:support@markus-michalski.net)
- Documentation: https://faq.markus-michalski.net/en/osticket/markdown-support

## ☕ Support Development

This plugin is completely free and open source. If it saves you time or makes your work easier, I'd appreciate a small donation to keep me caffeinated while developing and maintaining this plugin!

[![Donate](https://img.shields.io/badge/Donate-PayPal-blue.svg)](https://paypal.me/tondiar)

Your support helps me continue improving this and other osTicket plugins. Thank you! 🙏

## Changelog

See [CHANGELOG.md](./CHANGELOG.md) for version history.
