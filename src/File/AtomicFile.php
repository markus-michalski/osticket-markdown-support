<?php

declare(strict_types=1);

namespace MarkdownSupport\File;

/**
 * Replaces files so that other requests see either the old or the new content
 *
 * If the directory is not writable or the file would get another owner, the
 * existing file is overwritten instead.
 */
final class AtomicFile
{
    public static function write(string $file, string $content): bool
    {
        $file = realpath($file) ?: $file;

        if (!self::replace($file, $content)) {
            return false;
        }

        // Without this, PHP keeps running the old version of the file for a while
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        return true;
    }

    /**
     * Read a file that another request may be writing with this class at the moment
     *
     * @return string|false
     */
    public static function read(string $file)
    {
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            return false;
        }

        // overwrite() holds an exclusive lock
        flock($handle, LOCK_SH);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    private static function replace(string $file, string $content): bool
    {
        $temporary = dirname($file) . '/.markdown-support-' . bin2hex(random_bytes(8));
        $handle = @fopen($temporary, 'x');
        if ($handle === false) {
            return self::overwrite($file, $content);
        }

        $written = @fwrite($handle, $content) === strlen($content);
        $written = @fclose($handle) && $written;

        if ($written && self::copyAttributes($file, $temporary) && @rename($temporary, $file)) {
            return true;
        }

        @unlink($temporary);

        // Not enough space: keep the existing file
        return $written && self::overwrite($file, $content);
    }

    private static function copyAttributes(string $from, string $to): bool
    {
        clearstatcache();
        $original = @stat($from);
        $copy = @stat($to);
        if ($original === false || $copy === false) {
            return false;
        }

        return ($original['uid'] === $copy['uid'] || @chown($to, $original['uid']))
            && ($original['gid'] === $copy['gid'] || @chgrp($to, $original['gid']))
            && @chmod($to, $original['mode'] & 0777);
    }

    private static function overwrite(string $file, string $content): bool
    {
        $original = is_writable($file) ? self::read($file) : false;
        if ($original === false) {
            return false;
        }

        if (@file_put_contents($file, $content, LOCK_EX) === strlen($content)) {
            return true;
        }

        @file_put_contents($file, $original, LOCK_EX);
        return false;
    }
}
