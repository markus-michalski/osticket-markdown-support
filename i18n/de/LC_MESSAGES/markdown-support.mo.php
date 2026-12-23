<?php

/**
 * German translation for Markdown Support Plugin
 *
 * @package Markdown Support
 * @language German
 */

return array (
  '' => 'Project-Id-Version: markdown-support
Language: de
MIME-Version: 1.0
Content-Type: text/plain; charset=UTF-8
Content-Transfer-Encoding: 8bit
Plural-Forms: nplurals=2; plural=(n != 1);
',

  // Main configuration
  'Enable Markdown Support' => 'Markdown-Unterstützung aktivieren',
  'When enabled, Markdown formatting will be available for ticket threads. This adds the "markdown" type to ThreadEntryBody and enables Markdown-to-HTML rendering.' => 'Wenn aktiviert, steht Markdown-Formatierung für Ticket-Threads zur Verfügung. Dies fügt den Typ "markdown" zu ThreadEntryBody hinzu und aktiviert die Markdown-zu-HTML-Darstellung.',

  // Default format
  'Default Thread Entry Format' => 'Standard-Thread-Eintragsformat',
  'Default format for new thread entries when replying to tickets. Users can switch between Markdown and HTML (WYSIWYG) using the editor dropdown.' => 'Standardformat für neue Thread-Einträge beim Antworten auf Tickets. Benutzer können über die Auswahl im Editor zwischen Markdown und HTML (WYSIWYG) wechseln.',
  'HTML (WYSIWYG)' => 'HTML (WYSIWYG)',
  'Markdown' => 'Markdown',

  // Format switching
  'Allow Format Switching' => 'Format-Wechsel erlauben',
  'Allow users to switch between HTML (WYSIWYG) and Markdown formats in the editor dropdown. If disabled, only the default format will be available.' => 'Erlaubt Benutzern, über die Auswahl im Editor zwischen HTML (WYSIWYG) und Markdown zu wechseln. Wenn deaktiviert, ist nur das Standardformat verfügbar.',

  // Auto-convert
  'Auto-Convert Markdown Syntax' => 'Markdown-Syntax automatisch konvertieren',
  'Automatically detect and convert Markdown syntax (e.g., # Heading, **bold**) to Markdown format when creating thread entries. This helps ensure proper rendering even if user forgets to select Markdown format.' => 'Markdown-Syntax automatisch erkennen und konvertieren (z.B. # Überschrift, **fett**) beim Erstellen von Thread-Einträgen. Dies stellt sicher, dass die Darstellung korrekt ist, auch wenn der Benutzer vergisst, das Markdown-Format auszuwählen.',

  // Toolbar
  'Show Markdown Toolbar' => 'Markdown-Symbolleiste anzeigen',
  'Show a toolbar with Markdown formatting buttons (bold, italic, links, etc.) above the editor. This makes it easier for users who are not familiar with Markdown syntax.' => 'Zeigt eine Symbolleiste mit Markdown-Formatierungsschaltflächen (fett, kursiv, Links, etc.) über dem Editor an. Dies erleichtert Benutzern, die nicht mit der Markdown-Syntax vertraut sind, die Nutzung.',

  // Version tracking
  'Installed Version' => 'Installierte Version',
  'Currently installed version (automatically updated)' => 'Aktuell installierte Version (wird automatisch aktualisiert)',

  // Missing requirements
  'Markdown Support is inactive: the PHP version is too old' => 'Markdown-Unterstützung ist inaktiv: Die PHP-Version ist zu alt',
  'The plugin requires PHP 8.2 or newer.' => 'Das Plugin benötigt PHP 8.2 oder neuer.',
  'Markdown Support is inactive: the Parsedown version is not supported' => 'Markdown-Unterstützung ist inaktiv: Die Parsedown-Version wird nicht unterstützt',
  'Run "composer install --no-dev" in the plugin folder after each update with Git. The PHP error log contains the path of the loaded version.' => 'Führe nach jedem Update mit Git "composer install --no-dev" im Plugin-Ordner aus. Der Pfad der geladenen Version steht im PHP-Fehlerlog.',
  'Markdown Support is inactive: the vendor folder is missing' => 'Markdown-Unterstützung ist inaktiv: Der Ordner vendor fehlt',
  'Run "composer install --no-dev" in the plugin folder or install the release ZIP, which contains the folder.' => 'Führe "composer install --no-dev" im Plugin-Ordner aus oder installiere das Release-ZIP, das den Ordner enthält.',

  // Editor, see src/Asset/EditorTexts.php
  'Format' => 'Format',
  'Select input format' => 'Eingabeformat auswählen',
  'Markdown Formatting Tools' => 'Markdown-Formatierung',
  'Bold (Ctrl+B)' => 'Fett (Strg+B)',
  'Italic (Ctrl+I)' => 'Kursiv (Strg+I)',
  'Heading (Ctrl+H)' => 'Überschrift (Strg+H)',
  'Link (Ctrl+K)' => 'Link (Strg+K)',
  'Inline Code' => 'Code im Text',
  'Code Block' => 'Codeblock',
  'Unordered List' => 'Aufzählung',
  'Ordered List' => 'Nummerierte Liste',
  'Blockquote' => 'Zitat',
  'Horizontal Rule' => 'Trennlinie',
  'Insert Image' => 'Bild einfügen',
  'Toggle Preview' => 'Vorschau ein- oder ausblenden',
  'bold text' => 'fetter Text',
  'italic text' => 'kursiver Text',
  'code' => 'Code',
  'code here' => 'Code hier einfügen',
  'Link Text' => 'Linktext',
  'List Item' => 'Listenpunkt',
  'Quote' => 'Zitat',
  'Enter the URL:' => 'URL eingeben:',
  'Programming language (optional):' => 'Programmiersprache (optional):',
  'Preview' => 'Vorschau',
  'Markdown Preview' => 'Markdown-Vorschau',
  'Preview will be shown here...' => 'Hier erscheint die Vorschau ...',
  'Preview is not available.' => 'Die Vorschau ist nicht verfügbar.',
  'Uploading image...' => 'Bild wird hochgeladen ...',
  'Upload failed' => 'Hochladen fehlgeschlagen',
  'Upload failed: Security token not found. Please reload the page.' => 'Hochladen fehlgeschlagen: Das Sicherheitstoken fehlt. Bitte lade die Seite neu.',
  'Image upload is not available for this field.' => 'In diesem Feld können keine Bilder hochgeladen werden.',

  // Error messages
  'Auto-convert requires Markdown Support to be enabled' => 'Automatische Konvertierung erfordert, dass Markdown-Unterstützung aktiviert ist',
);
