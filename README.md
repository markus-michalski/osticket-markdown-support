# Markdown Support Plugin for osTicket

> 📖 **[Complete Documentation & FAQ](https://faq.markus-michalski.net/en/osticket/markdown-support)** - Detailed guides, troubleshooting, API integration, and technical details

## Overview

Adds Markdown formatting support to osTicket 1.18.0–1.18.5 ticket threads with a user-friendly editor interface, live preview, and automatic format detection.

Perfect for support teams who prefer Markdown's simplicity over HTML WYSIWYG editors, especially for technical documentation, code snippets, and API integrations.

## Key Features

- ✅ **Markdown Editor with Toolbar** - 10+ formatting buttons (Bold, Italic, Headings, Links, Code, Lists, Quotes)
- ✅ **Live Preview** - Real-time rendering while typing
- ✅ **Keyboard Shortcuts** - Ctrl+B (Bold), Ctrl+I (Italic), Ctrl+K (Link), Ctrl+H (Heading)
- ✅ **Format Switcher** - Switch between Markdown and HTML
- ✅ **Auto-Detection** - Automatically detects Markdown syntax in API-created tickets
- ✅ **Mobile-Responsive** - Optimized for desktop and mobile devices
- ✅ **Dark Mode Support** - Automatic theme detection
- ✅ **XSS Protection** - 2-layer security (Parsedown SafeMode + Format::safe_html)
- ✅ **Minimal Core Change** - Adds one case to `class.thread.php`, automatically applied again after osTicket updates

## Use Cases

- **Technical Support Teams** - Use Markdown for code blocks and syntax highlighting
- **Internal Notes** - Fast formatting without WYSIWYG complexity
- **API Integrations** - Auto-detect Markdown in API-created tickets
- **Documentation** - Create structured responses with headings and lists
- **Copy-Paste from GitHub** - Markdown content pastes seamlessly

## Requirements

- osTicket **1.18.0–1.18.5**
- PHP **8.2–8.4**
- jQuery (included in osTicket)

## Installation

### Step 1: Install Plugin Files

#### Method 1: ZIP Download (Recommended)

1. Download the latest release ZIP from [Releases](https://github.com/markus-michalski/osticket-markdown-support/releases)
2. Extract the ZIP file
3. Upload the `markdown-support` folder to `/include/plugins/` on your osTicket server

#### Method 2: Git Repository

```bash
cd /path/to/osticket/include/plugins
git clone https://github.com/markus-michalski/osticket-markdown-support.git markdown-support
cd markdown-support
composer install --no-dev
```

The repository does not contain the `vendor/` folder, so the plugin stays inactive without `composer install` (the release ZIP already contains it). Run the command again after each update with `git pull`.

### Step 2: Enable Plugin in osTicket

1. Login to osTicket Admin Panel
2. Navigate to: **Admin Panel → Manage → Plugins**
3. Find **"Markdown Support"** in the list
4. Click **"Enable"**

The plugin adds a Markdown case to `include/class.thread.php`, so the web server needs write access to that file. The change is applied again after an osTicket update and removed when you delete the plugin.

### Step 3: Configure Plugin (Optional)

1. Click **"Configure"** next to "Markdown Support"
2. Adjust settings:
   - ✅ **Enable Markdown Support** - Enable/disable Markdown globally
   - 📝 **Default Format** - Set default format for new entries (HTML/Markdown)
   - 🔄 **Allow Format Switching** - Let users switch between formats
   - 🤖 **Auto-Convert Markdown Syntax** - Automatically detect Markdown patterns in API tickets
   - 🛠️ **Show Toolbar** - Show/hide formatting toolbar

## Configuration Options

| Setting | Description | Default |
|---------|-------------|---------|
| Enable Markdown Support | Globally enable/disable Markdown formatting | ✅ On |
| Default Thread Entry Format | Default format for new entries | Markdown |
| Allow Format Switching | Users can switch between HTML and Markdown | ✅ On |
| Auto-Convert Markdown Syntax | Automatically detect Markdown patterns | ❌ Off |
| Show Markdown Toolbar | Show formatting buttons | ✅ On |

**Tip:** Enable "Auto-Convert Markdown Syntax" if you create tickets via API with Markdown content but no explicit format parameter.

## Usage

### Toolbar Buttons

| Button | Markdown | Shortcut | Description |
|--------|----------|----------|-------------|
| **B** | `**text**` | Ctrl+B | Bold text |
| *I* | `*text*` | Ctrl+I | Italic text |
| H | `## text` | Ctrl+H | Heading (cycles H1-H6) |
| 🔗 | `[text](url)` | Ctrl+K | Insert link |
| `<>` | `` `code` `` | - | Inline code |
| `{ }` | ` ```lang ` | - | Code block |
| • | `- item` | - | Unordered list |
| 1. | `1. item` | - | Ordered list |
| " | `> quote` | - | Blockquote |
| — | `---` | - | Horizontal rule |

### Live Preview

The live preview pane shows real-time rendering of your Markdown content. Updates automatically with 500ms debouncing for optimal performance.

- **Desktop**: Side-by-side editor and preview
- **Mobile**: Stacked layout with toggle button

## Troubleshooting

### Plugin not visible in Admin Panel

Check file permissions:
```bash
chmod 755 /path/to/osticket/include/plugins/markdown-support
chmod 644 /path/to/osticket/include/plugins/markdown-support/*.php
```

### JavaScript/CSS not loading

The `.htaccess` file in the plugin directory allows access to the editor's CSS and JavaScript file. If assets don't load:

1. Check that the `.htaccess` file was uploaded to `include/plugins/markdown-support/`
2. Check that Apache evaluates it (`AllowOverride All`)
3. With nginx, allow access to `css/markdown-editor.css` and `js/markdown-editor.js` in the plugin directory

### Upgrading from 2.3.0 or earlier

Check the PHP version before the update: the plugin requires PHP 8.2 or newer and stays inactive on older versions. With an installation from Git, run `composer install --no-dev` after the update.

The plugin deletes files that it no longer uses. If the web server has no permission to do this, delete them manually:

- `api/markdown-preview.php`
- `include/plugins/markdown-support/markdown-preview.php`
- `include/plugins/markdown-support/i18n/de_DE/`
- `include/plugins/markdown-support/TicketFormatHandler.php`
- `include/plugins/markdown-support/src/Format/FormatHandlerInterface.php`
- `include/plugins/markdown-support/src/Format/MarkdownDetectorInterface.php`
- `include/class.thread.php.markdown-backup`

If `include/.htaccess` contains rules of version 2.2.2 or earlier, remove only the two blocks that start with `# Allow static assets and API endpoints for plugins` and `# Allow PHP API endpoints in plugin directories`. Do not delete the file, because osTicket needs it.

### Disabling or deleting the plugin

- **Disable:** Existing Markdown entries are still displayed formatted. The editor is no longer available.
- **Delete:** Existing Markdown entries become text entries and show their Markdown source. This is not reverted if you install the plugin again.

### Markdown not rendering

Check error log:
```bash
tail -f /path/to/osticket/include/ost-errors.log
```

Common issues:
- `Parsedown.php not found` → Re-download plugin from releases
- `ThreadEntryBody class not found` → osTicket version mismatch (requires 1.18.0–1.18.5)
- `[Markdown-Support] PHP 8.2 or newer is required` (in the PHP error log) → Update PHP; until then the plugin stays inactive
- `[Markdown-Support] Parsedown 1.8 is required` (in the PHP error log) → Run `composer install --no-dev` in the plugin folder. If the path in the message belongs to another plugin, update that plugin
- `[Markdown-Support] vendor/autoload.php not found` (in the PHP error log) → Run `composer install --no-dev` in the plugin folder or use the release ZIP

### Editor not appearing on "New Ticket" form

The plugin uses a MutationObserver to detect dynamically loaded textareas. If the editor doesn't appear:

1. Check browser console for JavaScript errors
2. Verify assets are loading (Network tab should show 200 OK for CSS/JS)
3. Hard refresh the page (Ctrl+Shift+R)

## 📄 License

This Plugin is released under the GNU General Public License v2, compatible with osTicket core.

See [LICENSE](./LICENSE) for details.

## 💬 Support

**📖 Full Documentation:** https://faq.markus-michalski.net/en/osticket/markdown-support

For questions or issues, please create an issue on GitHub:
https://github.com/markus-michalski/osticket-markdown-support/issues

## 🤝 Contributing

Developed by [Markus Michalski](https://github.com/markus-michalski)

Inspired by the osTicket community's need for better Markdown support in ticket threads.

## ☕ Support Development

This plugin is completely free and open source. If it saves you time or makes your work easier, I'd appreciate a small donation to keep me caffeinated while developing and maintaining this plugin!

[![Donate](https://img.shields.io/badge/Donate-PayPal-blue.svg)](https://paypal.me/tondiar)

Your support helps me continue improving this and other osTicket plugins. Thank you! 🙏

## Changelog

See [CHANGELOG.md](./CHANGELOG.md) for version history.
