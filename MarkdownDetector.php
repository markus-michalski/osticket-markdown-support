<?php

/**
 * MarkdownDetector - Detects Markdown syntax in plain text
 *
 * Used for auto-detection of Markdown formatting during ticket creation.
 * Provides confidence scoring for intelligent format selection.
 *
 * @package MarkdownSupport
 * @version 1.0.0
 */
class MarkdownDetector
{
    /** Minimum confidence score to treat text as Markdown */
    public const DEFAULT_THRESHOLD = 10;

    /**
     * Markdown syntax patterns for detection
     * Each pattern has a weight for confidence scoring
     *
     * Italic, inline code, blockquotes and horizontal rules also occur in plain
     * text, so each of them is below the threshold. The last three stay below it
     * in pairs as well (quoted emails, signatures, backticks as apostrophes).
     *
     * Repeated groups have to be possessive: otherwise long text exhausts the
     * stack of the PCRE JIT compiler, and the pattern finds nothing at all.
     */
    private $patterns = [
        // Headers (# Heading); a single # needs a blank line or the end of the text
        // after it, because it also starts comments in scripts
        'headers' => [
            'pattern' => '/^(?:#{2,6}[ \t]+\S|#[ \t]+\S.*+(?:\z|\n[ \t\r]*+(?:\n|\z)))/m',
            'weight' => 15
        ],
        // Bold (**text**), but not 2**3 or src/**/x
        'bold' => [
            'pattern' => '/(?<![\w\/])\*\*(?=[^\s*])(?:[^*\n]++|\n(?![ \t\r]*\n))++(?<!\s)\*\*(?![\w\/])/',
            'weight' => 10
        ],
        // Italic (*text*), but not 5*3
        'italic' => [
            'pattern' => '/(?<![\w*\/])\*(?=[^\s*])[^*\n]+(?<!\s)\*(?![\w*\/])/',
            'weight' => 8
        ],
        // Code blocks (```code```)
        'code_blocks' => [
            'pattern' => '/```[\s\S]*?```/',
            'weight' => 20
        ],
        // Inline code (`code`)
        'inline_code' => [
            'pattern' => '/`[^`]+`/',
            'weight' => 5
        ],
        // Unordered lists (- item or * item), at least two items. Up to 50 indented
        // lines (nested items, continuation lines) can be between them, and a single
        // blank line before each line.
        'unordered_lists' => [
            'pattern' => '/^([*\-])[ \t]+\S.*+\n'
                . '(?:(?:[ \t\r]*+\n)?+[ \t]++\S.*+\n){0,50}+(?:[ \t\r]*+\n)?+\1[ \t]+\S/m',
            'weight' => 12
        ],
        // Ordered lists (1. item, 2. item), at least two items; a single one can be a
        // date. Same rule for the lines between them.
        'ordered_lists' => [
            'pattern' => '/^1\.[ \t]+\S.*+\n'
                . '(?:(?:[ \t\r]*+\n)?+[ \t]++\S.*+\n){0,50}+(?:[ \t\r]*+\n)?+2\.[ \t]+\S/m',
            'weight' => 12
        ],
        // Links ([text](url)), the target has to be a URL or a path
        'links' => [
            'pattern' => '/\[[^\[\]\n]+\]\(<?'
                . '(?:(?:https?|ftp):\/\/|(?:mailto|tel|cid):|www\.|\.{0,2}\/|[\w.\/\-]+\.[a-z][a-z0-9]{1,4}(?=[)?#> \t]))'
                . '[^\s)]*(?:[ \t]+["\'][^"\'\n]*["\'])?\)/i',
            'weight' => 15
        ],
        // Blockquotes (> text)
        'blockquotes' => [
            'pattern' => '/^>[ \t]+\S/m',
            'weight' => 4
        ],
        // Horizontal rules (---)
        'horizontal_rules' => [
            'pattern' => '/^---+\r?$/m',
            'weight' => 4
        ]
    ];

    /**
     * False positive patterns to exclude
     * These are patterns that LOOK like Markdown but aren't
     */
    private $falsePositivePatterns = [
        // Email addresses (contain @ which can be confused with lists)
        '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/',
        // Math expressions (5*3 should not trigger italic detection)
        // Handled by pattern design instead
    ];

    /**
     * Check if text contains Markdown syntax
     *
     * @param string $text Text to analyze
     * @param int $threshold Minimum confidence score (0-100) to return true
     * @return bool True if Markdown syntax detected with confidence >= threshold
     */
    public function hasMarkdownSyntax($text, $threshold = self::DEFAULT_THRESHOLD)
    {
        if (empty(trim($text))) {
            return false;
        }

        $confidence = $this->getConfidenceScore($text);
        return $confidence >= $threshold;
    }

    /**
     * Calculate confidence score (0-100) that text is Markdown
     *
     * Higher score = more confident that text contains Markdown syntax
     *
     * @param string $text Text to analyze
     * @return int Confidence score (0-100)
     */
    public function getConfidenceScore($text)
    {
        if (empty(trim($text))) {
            return 0;
        }

        // Check for false positives first
        if ($this->hasFalsePositives($text)) {
            // Don't return 0 immediately, but reduce confidence later
        }

        $totalWeight = 0;
        $maxPossibleWeight = 100;

        foreach ($this->patterns as $name => $config) {
            $weight = $config['weight'];

            if (count($this->findMatches($name, $config['pattern'], $text)) > 0) {
                // Add weight (cap at pattern's max weight even for multiple matches)
                $totalWeight += $weight;
            }
        }

        // Calculate percentage (0-100)
        $confidence = min(100, ($totalWeight / $maxPossibleWeight) * 100);

        return (int) $confidence;
    }

    /**
     * Get detailed analysis of Markdown features found
     *
     * @param string $text Text to analyze
     * @return array Array of features found with counts
     */
    public function analyzeFeatures($text)
    {
        $features = [];

        foreach ($this->patterns as $name => $config) {
            $matches = $this->findMatches($name, $config['pattern'], $text);

            if (count($matches) > 0) {
                $features[$name] = [
                    'count' => count($matches),
                    'weight' => $config['weight'],
                    'matches' => $matches
                ];
            }
        }

        return $features;
    }

    /**
     * Find all matches of a pattern
     *
     * @param string $name Name of the pattern
     * @param string $pattern Regular expression
     * @param string $text Text to analyze
     * @return string[] Matches, empty if PCRE cannot evaluate the pattern
     */
    private function findMatches($name, $pattern, $text)
    {
        if (preg_match_all($pattern, $text, $matches) === false) {
            error_log(sprintf(
                '[Markdown-Support] Markdown pattern "%s" failed for a text of %d bytes (PCRE error %d)',
                $name,
                strlen($text),
                preg_last_error()
            ));
            return [];
        }

        return $matches[0];
    }

    /**
     * Check if text contains false positive patterns
     *
     * @param string $text Text to check
     * @return bool True if false positives detected
     */
    private function hasFalsePositives($text)
    {
        foreach ($this->falsePositivePatterns as $pattern) {
            if (preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }
}
