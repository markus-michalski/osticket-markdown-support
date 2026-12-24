<?php

namespace MarkdownSupport\Tests\Mocks;

/**
 * Mock osTicket Classes for Testing
 *
 * These mocks allow testing the Markdown plugin without requiring
 * a full osTicket installation.
 */

/**
 * Mock Plugin base class
 */
class Plugin
{
    /** @var array<string, string> */
    public static $translations = [];

    public static function translate($domain)
    {
        $translations = self::$translations;
        return [
            function ($text) use ($translations) {
                return $translations[$text] ?? $text;
            },
            function ($singular, $plural, $n) {
                return $n != 1 ? $plural : $singular;
            },
        ];
    }

    protected $config;
    protected $instances = [];

    public function __construct()
    {
        $this->config = new PluginConfig();
    }

    public function getConfig()
    {
        return $this->config;
    }

    public function getName()
    {
        return 'Markdown Support';
    }

    public function isSingleton()
    {
        return true;
    }

    public function getNumInstances()
    {
        return count($this->instances);
    }

    public function addInstance($vars, &$errors)
    {
        $this->instances[] = $vars;
        return true;
    }

    public function bootstrap()
    {
        // Override in child classes
    }

    public function enable()
    {
        return true;
    }

    public function init()
    {
    }

    public function isActive()
    {
        return true;
    }

    public function getId()
    {
        return 7;
    }
}

// Make Plugin available globally for class.MarkdownPlugin.php
if (!class_exists('Plugin', false)) {
    class_alias(Plugin::class, 'Plugin');
}

/**
 * Mock OsticketConfig class
 */
class OsticketConfig
{
    public static $richText = true;

    public function isRichTextEnabled()
    {
        return self::$richText;
    }
}

if (!class_exists('OsticketConfig', false)) {
    class_alias(OsticketConfig::class, 'OsticketConfig');
}

/**
 * Mock Config class: settings of a namespace in the database
 */
class Config
{
    /** @var array<string, array<string, mixed>> Settings per namespace */
    public static $values = [];

    private $namespace;

    /** @var array<string, string> */
    private $loaded;

    public function __construct($namespace = null)
    {
        $this->namespace = $namespace;
        // osTicket reads the values once and does not add new keys to them later
        $this->loaded = self::$values[$namespace] ?? [];
    }

    public function get($key, $default = null)
    {
        return $this->loaded[$key] ?? $default;
    }

    public function set($key, $value)
    {
        return self::$values[$this->namespace][$key] = $value;
    }

    public function destroy()
    {
        unset(self::$values[$this->namespace]);
        return true;
    }
}

if (!class_exists('Config', false)) {
    class_alias(Config::class, 'Config');
}

/**
 * Mock PluginConfig class
 */
class PluginConfig
{
    private $config = [
        'enabled' => true,
        'installed_version' => '1.0.0',
        'auto_convert_to_markdown' => false,
        'default_format' => 'markdown',
        'allow_format_switch' => true,
        'show_preview' => true,
        'show_toolbar' => true,
    ];

    public function get($key)
    {
        return $this->config[$key] ?? null;
    }

    public function set($key, $value)
    {
        $this->config[$key] = $value;
    }

    public function getForm()
    {
        return new MockForm();
    }

    public function pre_save(&$config = [], &$errors = [])
    {
        return true;
    }

    public function getOptions()
    {
        return [];
    }
}

// Make PluginConfig available globally
if (!class_exists('PluginConfig', false)) {
    class_alias(PluginConfig::class, 'PluginConfig');
}

/**
 * Mock Form class (for PluginConfig validation)
 */
class MockForm
{
    private $fields;

    public function __construct($fields = [])
    {
        $this->fields = $fields;
        foreach ($fields as $field) {
            $field->setForm($this);
        }
    }

    public function getField($name)
    {
        return $this->fields[$name] ?? new MockFormField();
    }
}

/**
 * Mock FormField class
 */
class MockFormField
{
    private $form;
    private $errors = [];

    public function setForm($form)
    {
        $this->form = $form;
    }

    public function getForm()
    {
        return $this->form;
    }

    public function addError($message)
    {
        $this->errors[] = $message;
    }

    public function errors()
    {
        return $this->errors;
    }
}

/**
 * Mock BooleanField class
 */
class BooleanField extends MockFormField
{
    /** @var bool|null Submitted value */
    public $value;

    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }

    /**
     * Like osTicket, runs the validators when the value is read
     */
    public function getClean()
    {
        if (isset($this->config['validators'])) {
            $this->config['validators']($this, $this->value);
        }
        return $this->value;
    }
}

if (!class_exists('BooleanField', false)) {
    class_alias(BooleanField::class, 'BooleanField');
}

/**
 * Mock ChoiceField class
 */
class ChoiceField extends MockFormField
{
    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }
}

if (!class_exists('ChoiceField', false)) {
    class_alias(ChoiceField::class, 'ChoiceField');
}

/**
 * Mock TextboxField class
 */
class TextboxField extends MockFormField
{
    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }
}

if (!class_exists('TextboxField', false)) {
    class_alias(TextboxField::class, 'TextboxField');
}

/**
 * Mock SectionBreakField class: shows its label and hint, has no value
 */
class SectionBreakField extends MockFormField
{
    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }

    public function get($name)
    {
        return $this->config[$name] ?? null;
    }
}

if (!class_exists('SectionBreakField', false)) {
    class_alias(SectionBreakField::class, 'SectionBreakField');
}

/**
 * Mock VisibilityConstraint class
 */
class VisibilityConstraint
{
    const HIDDEN = 1;

    public function __construct($query, $visibility)
    {
        // No-op in mock
    }
}

if (!class_exists('VisibilityConstraint', false)) {
    class_alias(VisibilityConstraint::class, 'VisibilityConstraint');
}

/**
 * Mock Q class (query builder)
 */
class Q
{
    public function __construct($conditions)
    {
        // No-op in mock
    }
}

if (!class_exists('Q', false)) {
    class_alias(Q::class, 'Q');
}

/**
 * Mock ThreadEntryBody base class
 */
class ThreadEntryBody
{
    public $body;
    protected $type;
    protected $options;

    // Static array of supported types (will be extended by plugin)
    public static $types = ['text', 'html'];

    public function __construct($body, $type = 'text', $options = array())
    {
        $this->body = $body;
        $this->type = $type;
        $this->options = $options;
    }

    public function getBody()
    {
        return $this->body;
    }

    public function getType()
    {
        return $this->type;
    }

    public function display($output = false)
    {
        return $this->body;
    }

    public function toHtml()
    {
        return $this->body;
    }

    public function getSearchable()
    {
        return strip_tags($this->body);
    }

    public function getClean()
    {
        return $this->body;
    }

    public function isEmpty()
    {
        return empty(trim($this->body));
    }
}

// Make ThreadEntryBody available globally
if (!class_exists('ThreadEntryBody', false)) {
    class_alias(ThreadEntryBody::class, 'ThreadEntryBody');
}

/**
 * Mock TextThreadEntryBody: escapes its source in every output, like osTicket 1.18
 */
class TextThreadEntryBody extends ThreadEntryBody
{
    public function __construct($body, $options = array())
    {
        parent::__construct($body, 'text', $options);
    }

    public function getClean()
    {
        return self::escape(trim($this->body));
    }

    public function toHtml()
    {
        return $this->display('html');
    }

    public function display($output = false)
    {
        $escaped = self::escape($this->body);
        switch ($output) {
            case 'html':
            case 'email':
                return '<div style="white-space:pre-wrap">' . $escaped . '</div>';
            case 'pdf':
                return nl2br($escaped);
            default:
                return '<pre>' . $escaped . '</pre>';
        }
    }

    private static function escape($text)
    {
        return htmlspecialchars($text, ENT_COMPAT | ENT_HTML401, 'UTF-8', false);
    }
}

if (!class_exists('TextThreadEntryBody', false)) {
    class_alias(TextThreadEntryBody::class, 'TextThreadEntryBody');
}

/**
 * Mock Attachment model
 */
class Attachment
{
    public static function objects()
    {
        return new self();
    }

    public function filter($criteria)
    {
        return \MarkdownSupport\Tests\Support\FakeAttachments::find($criteria);
    }
}

if (!class_exists('Attachment', false)) {
    class_alias(Attachment::class, 'Attachment');
}

/**
 * Mock Format utility class (osTicket's HTML sanitization)
 */
class Format
{
    /**
     * Sanitize HTML to prevent XSS attacks
     *
     * Mimics osTicket's Format::sanitize() behavior:
     * - Removes javascript: URLs (including URL-encoded variants)
     * - Strips dangerous event handlers (onclick, onerror, etc.)
     * - Removes dangerous HTML tags (<script>, <iframe>, etc.)
     *
     * @param string $html HTML to sanitize
     * @return string Sanitized HTML
     */
    public static function sanitize($html)
    {
        return self::localizeInlineImages(self::safe_html($html));
    }

    /**
     * Like osTicket 1.18, turns file.php URLs into references, also in the text
     */
    public static function localizeInlineImages($html)
    {
        return preg_replace(
            '`src="(?:https?:/)?(?:/[^/"]+)*?/file\\.php\\?(?:\w+=[^&]+&(?:amp;)?)*?key=([^&]+)[^"]*`',
            'src="cid:$1',
            $html
        );
    }

    /**
     * Like osTicket, decodes the HTML first unless told otherwise
     */
    public static function safe_html($html, $options = [])
    {
        if ($options['decode'] ?? true) {
            $html = html_entity_decode($html, ENT_COMPAT, 'UTF-8');
            // The HTML parser also decodes numeric entities without a semicolon, but escapes the result
            $html = preg_replace_callback('/&#(x[0-9a-f]+|\d+)(?![0-9a-f;])/i', static function ($match) {
                return htmlspecialchars(html_entity_decode('&#' . $match[1] . ';', ENT_QUOTES, 'UTF-8'));
            }, $html);
            // Characters that start neither an entity nor a tag are escaped again
            $html = preg_replace(['/&(?!#?\w+;)/', '~<(?![a-z/!?])~i'], ['&amp;', '&lt;'], $html);
        }

        // Remove javascript: URLs (including URL-encoded variants)
        $html = preg_replace('/javascript\s*:/i', '', $html);
        $html = preg_replace('/java%09script\s*:/i', '', $html);
        $html = preg_replace('/java%0[ad]script\s*:/i', '', $html);
        $html = preg_replace('/java%20script\s*:/i', '', $html);

        // Remove data: URLs (can contain malicious scripts)
        $html = preg_replace('/data\s*:[^"\'>\s]+/i', '', $html);

        // Remove dangerous event handlers
        $html = preg_replace('/\s*on\w+\s*=\s*["\'][^"\']*["\']/i', '', $html);
        $html = preg_replace('/\s*on\w+\s*=\s*[^\s>]+/i', '', $html);

        // Remove dangerous tags
        $dangerous_tags = ['script', 'iframe', 'object', 'embed', 'applet', 'meta', 'link', 'style', 'form'];
        foreach ($dangerous_tags as $tag) {
            $html = preg_replace('/<' . $tag . '[^>]*>.*?<\/' . $tag . '>/is', '', $html);
            $html = preg_replace('/<' . $tag . '[^>]*\/?>/is', '', $html);
        }

        return $html;
    }

    /**
     * Remove emoji that osTicket's database cannot store (excerpt of the ranges)
     */
    public static function strip_emoticons($text)
    {
        return preg_replace('/[\x{1F300}-\x{1F6FF}\x{2702}-\x{27B0}\x{A9}-\x{AE}\x{B0}\x{BA}]/u', '', $text);
    }

    /**
     * HTML entity encoding
     *
     * @param string $text Text to encode
     * @return string Encoded text
     */
    public static function htmlchars($text)
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Convert HTML to plain text
     *
     * @param string $html HTML to convert
     * @return string Plain text
     */
    public static function html2text($html)
    {
        // Remove HTML tags
        $text = strip_tags($html);

        // Decode HTML entities
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Normalize whitespace
        $text = preg_replace('/\s+/', ' ', $text);

        return trim($text);
    }
}

// Make Format available globally
if (!class_exists('Format', false)) {
    class_alias(Format::class, 'Format');
}

/**
 * Mock Http: osTicket sends the response and exits
 */
class HttpResponse extends \Exception
{
}

class Http
{
    public static function response($code, $content = false, $contentType = 'text/html', $charset = 'UTF-8')
    {
        throw new HttpResponse((string) $content, $code);
    }
}

if (!class_exists('Http', false)) {
    class_alias(HttpResponse::class, 'HttpResponse');
    class_alias(Http::class, 'Http');
}

/**
 * Mock Signal system (osTicket's event system)
 */
class Signal
{
    private static $handlers = [];

    public static function connect($signal, $callback)
    {
        if (!isset(self::$handlers[$signal])) {
            self::$handlers[$signal] = [];
        }
        self::$handlers[$signal][] = $callback;
    }

    public static function send($signal, ...$args)
    {
        if (!isset(self::$handlers[$signal])) {
            return;
        }

        foreach (self::$handlers[$signal] as $callback) {
            call_user_func_array($callback, $args);
        }
    }

    public static function getHandlers($signal)
    {
        return self::$handlers[$signal] ?? [];
    }

    public static function clearHandlers($signal = null)
    {
        if ($signal === null) {
            self::$handlers = [];
        } else {
            self::$handlers[$signal] = [];
        }
    }
}

// Make Signal available globally
if (!class_exists('Signal', false)) {
    class_alias(Signal::class, 'Signal');
}

/**
 * Mock Ticket class
 */
class Ticket
{
    private $id;
    private $number;

    public function __construct($id = 1, $number = 'ABC-123')
    {
        $this->id = $id;
        $this->number = $number;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getNumber()
    {
        return $this->number;
    }
}

// Make Ticket available globally
if (!class_exists('Ticket', false)) {
    class_alias(Ticket::class, 'Ticket');
}
