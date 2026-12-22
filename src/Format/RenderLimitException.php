<?php

declare(strict_types=1);

namespace MarkdownSupport\Format;

/**
 * Markdown is nested too deeply or takes too long to render
 */
final class RenderLimitException extends \RuntimeException
{
}
