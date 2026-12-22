<?php

declare(strict_types=1);

namespace MarkdownSupport\File;

/**
 * Replaces files so that other requests see either the old or the new content
 */
final class AtomicFile
{
    public static function write(string $file, string $content): bool
    {
        $temporary = @tempnam(dirname($file), '.markdown-support-');
        if ($temporary === false) {
            return false;
        }

        $permissions = @fileperms($file);
        $written = dirname($temporary) === dirname($file)
            && @file_put_contents($temporary, $content) === strlen($content)
            && @chmod($temporary, $permissions === false ? 0644 : $permissions & 0777)
            && @rename($temporary, $file);

        if (!$written) {
            @unlink($temporary);
            return false;
        }

        // Without this, PHP keeps running the old version of the file for a while
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        return true;
    }
}
