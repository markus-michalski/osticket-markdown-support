<?php

declare(strict_types=1);

namespace MarkdownSupport\Asset;

use MarkdownSupport\File\AtomicFile;

/**
 * Removes files and Apache rules of earlier versions
 *
 * The preview is part of osTicket's own ajax.php now, and the .htaccess file of
 * the plugin allows access to its stylesheet and script. The German translation is
 * in i18n/de, but osTicket would prefer the old file for the locale de_DE.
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
     * @return string[] Files that have to be deleted or changed manually
     */
    public function remove(): array
    {
        $remaining = [];
        $files = [
            $this->osticketRoot . '/api/markdown-preview.php',
            $this->osticketRoot . '/include/class.thread.php.markdown-backup',
            $this->pluginDir . '/markdown-preview.php',
            $this->pluginDir . '/i18n/de_DE/LC_MESSAGES/markdown-support.mo.php',
            $this->pluginDir . '/TicketFormatHandler.php',
            $this->pluginDir . '/src/Format/FormatHandlerInterface.php',
            $this->pluginDir . '/src/Format/MarkdownDetectorInterface.php',
        ];
        foreach ($files as $file) {
            if (is_file($file) && !@unlink($file)) {
                $remaining[] = $file;
            }
        }

        $htaccess = $this->osticketRoot . '/include/.htaccess';
        if (!$this->removeRules($htaccess)) {
            $remaining[] = $htaccess;
        }

        return $remaining;
    }

    private function removeRules(string $file): bool
    {
        $content = is_file($file) ? @file_get_contents($file) : '';
        $newContent = $content === false ? null : preg_replace(self::HTACCESS_RULES, '', $content);

        return $newContent !== null && ($newContent === $content || AtomicFile::write($file, $newContent));
    }
}
