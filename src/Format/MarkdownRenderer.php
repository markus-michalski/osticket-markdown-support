<?php

declare(strict_types=1);

namespace MarkdownSupport\Format;

/**
 * Renders Markdown with Parsedown in safe mode
 *
 * Content that is too long, nested too deeply or takes too much time is shown as
 * plain text.
 */
final class MarkdownRenderer extends \Parsedown
{
    private const MAX_BYTES = 262144; // Four times the length of a stored entry
    private const MAX_DEPTH = 100;
    private const MAX_SECONDS = 1.0;

    private int $depth = 0;
    private float $deadline;

    public static function render(string $markdown): string
    {
        if (strlen($markdown) > self::MAX_BYTES) {
            return self::asText($markdown);
        }

        $renderer = new self();
        $renderer->setSafeMode(true); // Escapes raw HTML and unsafe URLs
        $renderer->deadline = microtime(true) + self::MAX_SECONDS;

        try {
            return $renderer->text($markdown);
        } catch (RenderLimitException $e) {
            return self::asText($markdown);
        }
    }

    private static function asText(string $markdown): string
    {
        return '<pre>' . htmlspecialchars($markdown, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
    }

    protected function lines(array $lines)
    {
        $this->enter();
        $html = parent::lines($lines);
        $this->depth--;

        return $html;
    }

    public function line($text, $nonNestables = [])
    {
        $this->enter();
        $html = parent::line($text, $nonNestables);
        $this->depth--;

        return $html;
    }

    /**
     * Parsedown calls this after each inline element
     */
    protected function unmarkedText($text)
    {
        $this->checkTime();

        return parent::unmarkedText($text);
    }

    /**
     * Same result as Parsedown for closed code, but without its slow expression.
     * Markers without a counterpart stay text.
     */
    protected function inlineCode($Excerpt)
    {
        $text = $Excerpt['text'];
        $length = strspn($text, '`');
        $offset = $length;

        while (($end = strpos($text, '`', $offset)) !== false) {
            $endLength = strspn($text, '`', $end);
            if ($endLength === $length) {
                $code = trim(substr($text, $length, $end - $length), ' ');

                return [
                    'extent' => $end + $endLength,
                    'element' => ['name' => 'code', 'text' => preg_replace("/ *\n/", ' ', $code)],
                ];
            }
            $offset = $end + $endLength;
        }

        return ['extent' => $length, 'markup' => str_repeat('`', $length)];
    }

    private function enter(): void
    {
        $this->checkTime();

        if (++$this->depth > self::MAX_DEPTH) {
            throw new RenderLimitException('Markdown is nested too deeply');
        }
    }

    private function checkTime(): void
    {
        if (microtime(true) > $this->deadline) {
            throw new RenderLimitException('Markdown takes too long to render');
        }
    }
}
