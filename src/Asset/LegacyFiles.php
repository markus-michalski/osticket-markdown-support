<?php

declare(strict_types=1);

namespace MarkdownSupport\Asset;

use MarkdownSupport\File\AtomicFile;

/**
 * Removes files and Apache rules that versions up to 2.2.2 have created
 *
 * The preview is part of osTicket's own ajax.php now, and the .htaccess file of
 * the plugin allows access to its stylesheet and script.
 */
final class LegacyFiles
{
    private const HTACCESS_RULES = '/\n\n# Allow static assets and API endpoints for plugins\n.*?<\/FilesMatch>'
        . '(\n\n# Allow PHP API endpoints in plugin directories\n.*?<\/FilesMatch>)?/s';

    private string $pluginDir;
    private string $osticketRoot;

    public function __construct(string $pluginDir, string $osticketRoot)
    {
        $this->pluginDir = rtrim($pluginDir, '/');
        $this->osticketRoot = rtrim($osticketRoot, '/');
    }

    /**
     * @return bool True if nothing is left
     */
    public function remove(): bool
    {
        $api = $this->removeFile($this->osticketRoot . '/api/markdown-preview.php');
        $plugin = $this->removeFile($this->pluginDir . '/markdown-preview.php');

        return $this->removeHtaccessRules() && $api && $plugin;
    }

    private function removeFile(string $file): bool
    {
        if (!is_file($file) || @unlink($file)) {
            return true;
        }

        error_log('[Markdown-Support] Please delete this file, it is no longer used: ' . $file);
        return false;
    }

    private function removeHtaccessRules(): bool
    {
        $file = $this->osticketRoot . '/include/.htaccess';
        $content = is_file($file) ? @file_get_contents($file) : '';
        if ($content === false) {
            return false;
        }

        $newContent = preg_replace(self::HTACCESS_RULES, '', $content);
        if ($newContent === null || $newContent === $content) {
            return $newContent !== null;
        }

        if (!AtomicFile::write($file, $newContent)) {
            error_log('[Markdown-Support] Cannot remove the rules for plugins from ' . $file);
            return false;
        }

        return true;
    }
}
