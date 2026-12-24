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
    private const MAX_LINES = 20000; // Nested blocks count again on each level
    private const MAX_INLINE_ELEMENTS = 20000; // Each one needs 1 to 2 KB of memory
    private const MAX_SECONDS = 1.0;

    /** Entries that take longer share a time budget per request */
    private const SLOW_SECONDS = 0.1;
    private const MAX_SLOW_SECONDS = 3.0;

    private static float $slowSeconds = 0.0;

    private int $depth = 0;
    private int $attributeBytes = 0;
    private int $lineCount = 0;
    private int $inlineCount = 0;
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
            return $renderer->text(self::replaceInvalidUtf8($markdown));
        } catch (RenderLimitException $e) {
            return self::asText($markdown);
        } finally {
            $seconds = microtime(true) - $start;
            if ($seconds > self::SLOW_SECONDS) {
                self::$slowSeconds += $seconds;
            }
        }
    }

    /**
     * Parsedown would drop text that is not valid UTF-8. osTicket also runs without the
     * mbstring extension, but has no replacement for mb_scrub().
     */
    private static function replaceInvalidUtf8(string $text): string
    {
        return htmlspecialchars_decode(htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_NOQUOTES);
    }

    private static function asText(string $markdown): string
    {
        return '<pre>' . htmlspecialchars($markdown, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
    }

    /**
     * Parsedown calls this for each level of nested blocks
     */
    protected function linesElements(array $lines)
    {
        $this->checkTime();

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

        return parent::linesElements($lines);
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

    /**
     * Parsedown calls this for the text between inline elements
     */
    protected function inlineText($text)
    {
        $this->checkTime();
        if (++$this->inlineCount > self::MAX_INLINE_ELEMENTS) {
            throw new RenderLimitException('Markdown contains too many inline elements');
        }

        return parent::inlineText($text);
    }

    /**
     * An element with a handler contains Markdown that is parsed now, so each one is
     * a nesting level. Link references can repeat a long URL many times.
     */
    protected function element(array $Element)
    {
        foreach ($Element['attributes'] ?? [] as $value) {
            $this->attributeBytes += strlen((string) $value);
        }
        if ($this->attributeBytes > self::MAX_ATTRIBUTE_BYTES) {
            throw new RenderLimitException('Markdown contains too many long links');
        }

        // osTicket's filter cuts an address off at a ">", which libxml 2.15 does not escape there
        foreach (['href', 'src'] as $name) {
            if (isset($Element['attributes'][$name])) {
                $Element['attributes'][$name] = strtr(
                    $Element['attributes'][$name],
                    ['"' => '%22', '<' => '%3C', '>' => '%3E']
                );
            }
        }

        if (!isset($Element['handler'])) {
            return parent::element($Element);
        }

        $this->checkTime();
        if (++$this->depth > self::MAX_DEPTH) {
            throw new RenderLimitException('Markdown is nested too deeply');
        }
        $html = parent::element($Element);
        $this->depth--;

        return $html;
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

    /**
     * Parsedown takes "0" as first item of a list for an empty item
     */
    protected function blockList($Line, ?array $CurrentBlock = null)
    {
        $Block = parent::blockList($Line, $CurrentBlock);
        if (isset($Block) && $Block['li']['handler']['argument'] === [] && substr($Line['text'], -1) === '0') {
            $Block['li']['handler']['argument'] = ['0'];
        }

        return $Block;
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

        return ['extent' => $length, 'element' => ['text' => str_repeat('`', $length)]];
    }

    /**
     * Parsedown finds only complete entities such as &copy; here, which are safe as
     * HTML. In safe mode it would escape them a second time.
     */
    protected function inlineSpecialCharacter($Excerpt)
    {
        $Inline = parent::inlineSpecialCharacter($Excerpt);
        if (isset($Inline['element']['rawHtml'])) {
            $entity = $Inline['element']['rawHtml'];
            $character = html_entity_decode($entity, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($character !== $entity && html_entity_decode($entity, ENT_QUOTES | ENT_HTML401, 'UTF-8') === $entity) {
                // Older versions of libxml do not know this name
                $Inline['element'] = ['text' => $character];
            } else {
                $Inline['element']['allowRawHtmlInSafeMode'] = true;
            }
        }

        return $Inline;
    }

    private function checkTime(): void
    {
        if (microtime(true) > $this->deadline) {
            throw new RenderLimitException('Markdown takes too long to render');
        }
    }
}
