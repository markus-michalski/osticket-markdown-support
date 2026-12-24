<?php

declare(strict_types=1);

namespace MarkdownSupport\Format;

/**
 * Lets the browser load the uploaded images of a thread entry.
 *
 * The HTML of an entry refers to them as "cid:<file key>". Only files attached to
 * the entry get a URL: the source can name the key of any file. osTicket's own
 * Format::viewableImages() checks this since 1.18.5 only, and before that it also
 * replaced references outside of images.
 */
final class EntryImages
{
    private const IMAGE = '~<img\s(?:[^<>"]++|"[^"]*")*+>~i';
    private const REFERENCE = '~(?<=\ssrc=")cid:([\w.-]{32})"~';

    /**
     * @param string $html Filtered HTML of the entry
     * @param string $source Markdown source of the entry as stored in the database
     * @param int|null $entryId Known since osTicket 1.18.5
     */
    public static function addUrls(string $html, string $source, ?int $entryId): string
    {
        $keys = self::findKeys($html);
        if ($keys === []) {
            return $html;
        }

        $urls = self::findUrls($keys, $source, $entryId);

        return self::replaceReferences($html, static function (string $key) use ($urls): ?string {
            return $urls[strtolower($key)] ?? null;
        });
    }

    /**
     * Remove references to files that are not attached to the entry
     */
    public static function removeOthers(string $html, int $entryId): string
    {
        $keys = self::findKeys($html);
        if ($keys === []) {
            return $html;
        }

        $attached = [];
        $filter = ['type' => 'H', 'object_id' => $entryId, 'file__key__in' => $keys];
        foreach (\Attachment::objects()->filter($filter) as $attachment) {
            $file = $attachment->getFile();
            if ($file) {
                $attached[strtolower($file->getKey())] = true;
            }
        }

        $result = preg_replace_callback(self::IMAGE, static function (array $image) use ($attached): string {
            return (string) preg_replace_callback(self::REFERENCE, static function (array $match) use ($attached): string {
                return isset($attached[strtolower($match[1])]) ? $match[0] : '"';
            }, $image[0]);
        }, $html);

        // Showing no HTML is better than showing files of others
        return $result ?? '';
    }

    /**
     * @return string[] Keys of the files that the HTML refers to
     */
    private static function findKeys(string $html): array
    {
        $keys = [];
        self::replaceReferences($html, static function (string $key) use (&$keys): ?string {
            $keys[$key] = true;
            return null;
        });

        return array_map('strval', array_keys($keys));
    }

    /**
     * @param callable(string): (string|null) $getUrl Null keeps the reference
     */
    private static function replaceReferences(string $html, callable $getUrl): string
    {
        $result = preg_replace_callback(self::IMAGE, static function (array $image) use ($getUrl): string {
            return (string) preg_replace_callback(self::REFERENCE, static function (array $match) use ($getUrl): string {
                $url = $getUrl($match[1]);

                // osTicket's scripts find the image by data-cid
                return $url === null
                    ? $match[0]
                    : htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false) . '" data-cid="' . $match[1] . '"';
            }, $image[0]);
        }, $html);

        return $result ?? $html;
    }

    /**
     * @param string[] $keys
     * @return array<string, string> URL per file key in lower case
     */
    private static function findUrls(array $keys, string $source, ?int $entryId): array
    {
        $entry = $entryId !== null
            ? ['object_id' => $entryId]
            : ['thread_entry__format' => 'markdown', 'thread_entry__body' => $source];

        $urls = [];
        // One query for all images, an entry can contain thousands of them
        foreach (\Attachment::objects()->filter(['type' => 'H', 'file__key__in' => $keys] + $entry) as $attachment) {
            $file = $attachment->getFile();
            if (!$file || !self::isSafeImage((string) $file->getType())) {
                continue;
            }

            $url = $file->getDownloadUrl(['id' => $attachment->getId(), 'disposition' => 'inline']);
            if ($url) {
                $urls[strtolower($file->getKey())] = $url;
            }

            // Without the ID, every entry with the same source is found; each of them will do
            if (count($urls) === count($keys)) {
                break;
            }
        }

        return $urls;
    }

    /**
     * Like AttachmentFile::isInlineSafeImage(), which osTicket has since 1.18.4
     */
    private static function isSafeImage(string $type): bool
    {
        $type = strtolower(trim(explode(';', $type, 2)[0]));

        return str_starts_with($type, 'image/') && !in_array($type, ['image/svg+xml', 'image/svg'], true);
    }
}
