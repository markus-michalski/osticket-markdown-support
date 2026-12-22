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
    private const MAX_BYTES = 65535; // Length of a stored entry
    private const MAX_ATTRIBUTE_BYTES = 262144;
    private const MAX_DEPTH = 100;
    private const MAX_LINES = 50000; // Nested blocks count again on each level
    private const MAX_SECONDS = 1.0;

    /** Entries that take longer share a time budget per request */
    private const SLOW_SECONDS = 0.1;
    private const MAX_SLOW_SECONDS = 3.0;

    private static float $slowSeconds = 0.0;

    private int $depth = 0;
    private int $attributeBytes = 0;
    private int $lineCount = 0;
    private float $deadline;

    public static function render(string $markdown): string
    {
        if (strlen($markdown) > self::MAX_BYTES) {
            return self::asText($markdown);
        }

        $renderer = new self();
        $renderer->setSafeMode(true); // Escapes raw HTML and unsafe URLs
        $start = microtime(true);
        $renderer->deadline = $start + max(
            self::SLOW_SECONDS,
            min(self::MAX_SECONDS, self::MAX_SLOW_SECONDS - self::$slowSeconds)
        );

        try {
            return $renderer->text($markdown);
        } catch (RenderLimitException $e) {
            return self::asText($markdown);
        } finally {
            $seconds = microtime(true) - $start;
            if ($seconds > self::SLOW_SECONDS) {
                self::$slowSeconds += $seconds;
            }
        }
    }

    private static function asText(string $markdown): string
    {
        return '<pre>' . htmlspecialchars($markdown, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
    }

    protected function lines(array $lines)
    {
        $this->enter();

        $this->lineCount += count($lines);
        if ($this->lineCount > self::MAX_LINES) {
            throw new RenderLimitException('Markdown contains too many nested lines');
        }

        foreach ($lines as $i => $line) {
            if (strpos($line, "\t") !== false) {
                $this->checkTime();
                $lines[$i] = self::expandTabs($line);
            }
        }

        $html = parent::lines($lines);
        $this->depth--;

        return $html;
    }

    /**
     * Same result as Parsedown, but without measuring the whole line for each tab
     */
    private static function expandTabs(string $line): string
    {
        $parts = explode("\t", $line);
        $expanded = [];
        $column = 0;

        foreach ($parts as $i => $part) {
            if ($i > 0) {
                $spaces = 4 - $column % 4;
                $expanded[] = str_repeat(' ', $spaces);
                $column += $spaces;
            }
            $expanded[] = $part;
            $column += mb_strlen($part, 'UTF-8');
        }

        return implode('', $expanded);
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
     * Link references can repeat a long URL many times
     */
    protected function element(array $Element)
    {
        foreach ($Element['attributes'] ?? [] as $value) {
            $this->attributeBytes += strlen((string) $value);
        }
        if ($this->attributeBytes > self::MAX_ATTRIBUTE_BYTES) {
            throw new RenderLimitException('Markdown contains too many long links');
        }

        return parent::element($Element);
    }

    /**
     * Parsedown calls this for each line that does not continue a block
     */
    protected function blockCode($Line, $Block = null)
    {
        $this->checkTime();

        return parent::blockCode($Line, $Block);
    }

    protected function blockCodeContinue($Line, $Block)
    {
        $this->checkTime();

        return parent::blockCodeContinue($Line, $Block);
    }

    protected function blockFencedCodeContinue($Line, $Block)
    {
        $this->checkTime();

        return parent::blockFencedCodeContinue($Line, $Block);
    }

    protected function blockListContinue($Line, array $Block)
    {
        $this->checkTime();

        return parent::blockListContinue($Line, $Block);
    }

    protected function blockQuoteContinue($Line, array $Block)
    {
        $this->checkTime();

        return parent::blockQuoteContinue($Line, $Block);
    }

    protected function blockTableContinue($Line, array $Block)
    {
        $this->checkTime();

        return parent::blockTableContinue($Line, $Block);
    }

    protected function blockFencedCode($Line)
    {
        $text = $Line['text'];
        $length = strspn($text, $text[0]);
        if ($length < 3 || strpos($text, '`', $length) !== false) {
            return null;
        }

        return parent::blockFencedCode($Line);
    }

    /**
     * Finds the closing marker with string functions. Same result as Parsedown for
     * closed code; markers without a counterpart stay text.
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
                $code = $code === '' ? ' ' : $code;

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
