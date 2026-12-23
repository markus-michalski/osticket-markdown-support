<?php

declare(strict_types=1);

namespace MarkdownSupport\Core;

use MarkdownSupport\File\AtomicFile;

/**
 * CorePatcher - Handles osTicket core file patching
 *
 * Responsible for:
 * - Extending ThreadEntryBody::$types via Reflection
 * - Patching class.thread.php for fromFormattedText() support
 * - Removing that patch again
 *
 * WARNING: Core file patching is fragile and may break on osTicket updates.
 *
 * @package MarkdownSupport
 */
final class CorePatcher
{
    private const PATCHES = [
        // Standard indentation (8 spaces)
        [
            'search' => "case 'html':\n            return new HtmlThreadEntryBody(\$text, array('strip-embedded'=>false) + \$options);",
            'replace' => "case 'html':\n            return new HtmlThreadEntryBody(\$text, array('strip-embedded'=>false) + \$options);\n        case 'markdown':\n            return new MarkdownThreadEntryBody(\$text, \$options);"
        ],
        // Alternative indentation (12 spaces)
        [
            'search' => "case 'html':\n                return new HtmlThreadEntryBody(\$text, array('strip-embedded'=>false) + \$options);",
            'replace' => "case 'html':\n                return new HtmlThreadEntryBody(\$text, array('strip-embedded'=>false) + \$options);\n            case 'markdown':\n                return new MarkdownThreadEntryBody(\$text, \$options);"
        ]
    ];

    private string $includeDir;

    public function __construct(string $includeDir)
    {
        $this->includeDir = rtrim($includeDir, '/');
    }

    /**
     * Extend ThreadEntryBody::$types array using Reflection
     *
     * This is the CORE technique that allows us to add 'markdown' as a valid
     * ThreadEntryBody type WITHOUT modifying core files.
     *
     * @return bool True if successful
     */
    public function extendThreadEntryTypes(): bool
    {
        if (!class_exists('ThreadEntryBody')) {
            $this->log('Warning: ThreadEntryBody class not found');
            return false;
        }

        try {
            $reflection = new \ReflectionClass('ThreadEntryBody');
            $typesProperty = $reflection->getProperty('types');
            if (PHP_VERSION_ID < 80100) {
                $typesProperty->setAccessible(true);
            }

            $types = $typesProperty->getValue();

            if (!in_array('markdown', $types, true)) {
                $types[] = 'markdown';
                $typesProperty->setValue(null, $types);
            }

            return true;
        } catch (\ReflectionException $e) {
            $this->log('Failed to extend ThreadEntryBody::$types: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Whether the installed class.thread.php contains the added case
     */
    public function isPatched(): bool
    {
        $threadFile = $this->includeDir . '/class.thread.php';

        return file_exists($threadFile)
            && strpos((string) file_get_contents($threadFile), "case 'markdown':") !== false;
    }

    /**
     * Patch ThreadEntryBody::fromFormattedText() to support 'markdown' format
     *
     * This adds a case statement to handle 'markdown' format in the factory method.
     *
     * @return bool True if patch applied or already exists
     */
    public function patchFromFormattedText(): bool
    {
        $threadFile = $this->includeDir . '/class.thread.php';

        if (!file_exists($threadFile)) {
            $this->log('Error: class.thread.php not found');
            return false;
        }

        $content = file_get_contents($threadFile);
        if ($content === false) {
            $this->log('Error: Cannot read class.thread.php');
            return false;
        }

        // Check if already patched
        if (strpos($content, "case 'markdown':") !== false) {
            return true;
        }

        // Apply patch
        $patchedContent = $this->applyPatch($content);
        if ($patchedContent === $content) {
            $this->log('Error: Unable to apply patch - pattern not found');
            return false;
        }

        // The file may be incomplete while osTicket is being updated
        if (!$this->isValidPhp($patchedContent)) {
            $this->log('Error: class.thread.php is incomplete');
            return false;
        }

        // Write patched file
        if (!AtomicFile::write($threadFile, $patchedContent)) {
            $this->log('Error: Failed to write patched file');
            return false;
        }

        return true;
    }

    /**
     * Remove the added case from the installed class.thread.php
     *
     * @return bool True if the file does not contain the patch any more
     */
    public function removePatch(): bool
    {
        $threadFile = $this->includeDir . '/class.thread.php';
        $content = file_exists($threadFile) ? file_get_contents($threadFile) : '';
        if ($content === false) {
            $this->log('Error: Cannot read class.thread.php');
            return false;
        }

        $original = $content;
        foreach (self::PATCHES as $patch) {
            $original = str_replace($patch['replace'], $patch['search'], $original);
        }

        // Another request can be writing the file at the moment. If the case remains, cron removes it.
        if ($original !== $content && !$this->isValidPhp($original)) {
            $this->log('Error: class.thread.php is incomplete');
            return false;
        }

        if ($original !== $content && !AtomicFile::write($threadFile, $original)) {
            $this->log('Error: Failed to remove the patch from class.thread.php');
            return false;
        }

        return true;
    }

    private function isValidPhp(string $code): bool
    {
        try {
            token_get_all($code, TOKEN_PARSE);
            return true;
        } catch (\ParseError $e) {
            return false;
        }
    }

    /**
     * Apply the markdown case patch to content
     */
    private function applyPatch(string $content): string
    {
        foreach (self::PATCHES as $pattern) {
            $patched = str_replace($pattern['search'], $pattern['replace'], $content);
            if ($patched !== $content) {
                return $patched;
            }
        }

        return $content; // No pattern matched
    }

    /**
     * Log message to error log
     */
    private function log(string $message): void
    {
        error_log('[Markdown-Support] ' . $message);
    }
}
