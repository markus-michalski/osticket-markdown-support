<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Http;

use MarkdownSupport\Http\EditDialog;
use PHPUnit\Framework\TestCase;

final class EditDialogTest extends TestCase
{
    /** Like thread-entry-edit.tmpl.php of osTicket 1.18 */
    private const DIALOG = <<<'HTML'
<form method="post" action="#tickets/1/thread/5/edit"><input type="text" name="title" value="a"/>
<textarea style="display: block; width: 100%; height: auto; min-height: 150px;"
    data-draft-id="1"
    data-signature="&lt;p&gt;Jane &gt; Joe&lt;/p&gt;"
    name="body"
    class="large richtext">&lt;p&gt;&lt;strong&gt;a&lt;/strong&gt;&lt;/p&gt;</textarea>
<textarea name="other">b</textarea></form>
HTML;

    protected function tearDown(): void
    {
        unset($_SERVER['PATH_INFO'], $_SERVER['ORIG_PATH_INFO']);
    }

    /**
     * @testWith ["/tickets/1/thread/5/edit", 5]
     *           ["/tickets/1/thread/5/edit_resend", 5]
     *           ["/tasks/12/thread/34/edit", 34]
     *           ["/tickets/1/thread/5/previous", null]
     *           ["/tickets/1/edit", null]
     *           ["/x/tickets/1/thread/5/edit", null]
     *           ["/tickets/1/thread/5/edit/6", null]
     *           ["", null]
     */
    public function testEntryIsTakenFromThePath(string $path, ?int $expected): void
    {
        $_SERVER['PATH_INFO'] = $path;

        self::assertSame($expected, EditDialog::getEntryId());
    }

    public function testRequestWithoutPathIsNoDialog(): void
    {
        self::assertNull(EditDialog::getEntryId());

        $_SERVER['ORIG_PATH_INFO'] = '/tasks/1/thread/2/edit';
        self::assertSame(2, EditDialog::getEntryId());
    }

    /**
     * @dataProvider sourceProvider
     */
    public function testDialogShowsTheSource(string $source): void
    {
        $html = EditDialog::insertSource(self::DIALOG, $source);

        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        $textareas = $document->getElementsByTagName('textarea');
        self::assertSame(2, $textareas->length);
        $body = $textareas->item(0);
        self::assertSame("\n" . $source, $body->textContent); // Browsers ignore the first line break
        self::assertSame('body', $body->getAttribute('name'));
        self::assertSame('large', trim($body->getAttribute('class')));
        self::assertSame('true', $body->getAttribute('data-markdown'));
        self::assertSame('markdown', $body->getAttribute('data-markdown-format'));
        self::assertSame('<p>Jane > Joe</p>', $body->getAttribute('data-signature'));
        self::assertSame('b', $textareas->item(1)->textContent);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function sourceProvider(): array
    {
        return [
            'text' => ["# T\n\n**a**"],
            'closing tag' => ['</textarea><script>alert(1)</script>'],
            'entities' => ['`&lt;b&gt;` &amp; "c"'],
            'references of a replacement pattern' => ['$1 \\1 ${2} \\\\0'],
            'line break first' => ["\n    code"],
        ];
    }

    /**
     * The format is sent even if the editor is not loaded, and before the field of the editor
     */
    public function testDialogSendsTheFormat(): void
    {
        self::assertStringContainsString(
            '<input type="hidden" name="format[body]" value="markdown"><textarea',
            EditDialog::insertSource(self::DIALOG, 'a')
        );
    }

    /**
     * @testWith ["{\"entry\":\"<textarea name=\\\"body\\\">a<\\/textarea>\"}"]
     *           ["No such ticket thread entry"]
     *           [""]
     */
    public function testOtherResponsesStayUnchanged(string $response): void
    {
        self::assertSame($response, EditDialog::insertSource($response, 'secret'));
    }
}
