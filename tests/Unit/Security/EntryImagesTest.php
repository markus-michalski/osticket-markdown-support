<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Security;

use MarkdownSupport\Tests\Support\FakeAttachments;
use PHPUnit\Framework\TestCase;

/**
 * Uploaded images are shown in the browser, but only those attached to the entry
 *
 * @group security
 */
final class EntryImagesTest extends TestCase
{
    private const KEY = 'aBcDeFgHiJkLmNoPqRsTuVwXyZ01-_.9';
    private const OTHER_KEY = '0123456789abcdefghijklmnopqrstuv';
    private const URL = '/scp/file.php?key=' . self::KEY . '&expires=1&signature=old&disposition=inline';
    private const SOURCE = "Before [link](https://example.com/?a=1&b=2)\n\n![A \"shot\"](" . self::URL . ")\n\nAfter";

    protected function setUp(): void
    {
        FakeAttachments::reset();
    }

    protected function tearDown(): void
    {
        FakeAttachments::reset();
    }

    public function testBrowserOutputShowsImagesOfTheEntry(): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY);

        $html = $this->createBody(self::SOURCE, 7)->toHtml();

        self::assertStringContainsString(
            'src="/file.php?key=' . strtolower(self::KEY) . '&amp;id=5&amp;disposition=inline"'
                . ' data-cid="' . self::KEY . '"',
            $html
        );
        self::assertStringNotContainsString('cid:', $html);
    }

    /**
     * osTicket 1.18.0-1.18.4 does not tell the body which entry it belongs to
     */
    public function testImagesAreShownWithoutTheIdOfTheEntry(): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY);

        $html = (new \MarkdownThreadEntryBody(self::SOURCE, ['balanced' => true]))->toHtml();

        self::assertStringContainsString('id=5&amp;', $html);
    }

    public function testTheAttachmentOfTheEntryIsUsedIfAnotherEntryHasTheSameSource(): void
    {
        FakeAttachments::add(4, 8, self::SOURCE, self::KEY);
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY);

        self::assertStringContainsString('id=5&amp;', $this->createBody(self::SOURCE, 7)->toHtml());
    }

    /**
     * osTicket stores long texts as a file and leaves the column empty
     */
    public function testTheIdOfTheEntryIsEnoughToFindTheImage(): void
    {
        FakeAttachments::add(5, 7, '', self::KEY);

        self::assertStringContainsString('id=5&amp;', $this->createBody(self::SOURCE, 7)->toHtml());
    }

    /**
     * An object of another type can have the same ID as the entry
     */
    public function testImageOfAnotherObjectTypeGetsNoUrl(): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY, 'image/png', 'D');

        self::assertStringContainsString('src="cid:', $this->createBody(self::SOURCE, 7)->toHtml());
    }

    public function testEntriesWithTheSameSourceAreNotAllRead(): void
    {
        $source = self::SOURCE . "\n\n![other](/file.php?key=" . self::OTHER_KEY . ')';
        for ($id = 1; $id <= 20; $id += 2) {
            FakeAttachments::add($id, $id, $source, self::KEY);
            FakeAttachments::add($id + 1, $id, $source, self::OTHER_KEY);
        }

        $html = $this->createBody($source, null)->toHtml();

        self::assertStringContainsString('id=1&amp;', $html);
        self::assertStringContainsString('id=2&amp;', $html);
        self::assertSame(2, FakeAttachments::$read);
    }

    public function testOnlyTheImageSourceChanges(): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY);
        $body = $this->createBody(self::SOURCE, 7);

        $restored = preg_replace(
            '/src="[^"]*" data-cid="([^"]*)"/',
            'src="cid:$1"',
            $body->toHtml()
        );

        self::assertSame($body->display('email'), $restored);
    }

    /**
     * @dataProvider entryIdProvider
     */
    public function testImageOfAnotherEntryGetsNoUrl(?int $entryId): void
    {
        FakeAttachments::add(5, 8, 'Another entry', self::KEY);

        $html = $this->createBody(self::SOURCE, $entryId)->toHtml();

        self::assertStringContainsString('src="cid:' . self::KEY . '"', $html);
        self::assertStringNotContainsString('file.php', $html);
    }

    /**
     * @return array<string, array{int|null}>
     */
    public static function entryIdProvider(): array
    {
        return ['osTicket 1.18.5' => [7], 'osTicket 1.18.0-1.18.4' => [null]];
    }

    public function testOnlyAttachedImagesGetAUrlIfBothAreUsed(): void
    {
        $source = self::SOURCE . "\n\n![foreign](/file.php?key=" . self::OTHER_KEY . ')';
        FakeAttachments::add(5, 7, $source, self::KEY);
        FakeAttachments::add(6, 8, 'Another entry', self::OTHER_KEY);

        $html = $this->createBody($source, 7)->toHtml();

        self::assertStringContainsString('id=5&amp;', $html);
        self::assertStringContainsString('src="cid:' . self::OTHER_KEY . '"', $html);
    }

    /**
     * @dataProvider unsafeTypeProvider
     */
    public function testFilesThatAreNoSafeImagesGetNoUrl(string $type): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY, $type);

        self::assertStringContainsString('src="cid:', $this->createBody(self::SOURCE, 7)->toHtml());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeTypeProvider(): array
    {
        return [
            'svg' => ['image/svg+xml'],
            'svg alias' => ['image/svg'],
            'svg with parameter' => ['IMAGE/SVG+XML; charset=utf-8'],
            'html' => ['text/html'],
        ];
    }

    public function testAttachmentWithoutAFileGetsNoUrl(): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY, null);

        self::assertStringContainsString('src="cid:', $this->createBody(self::SOURCE, 7)->toHtml());
    }

    public function testReferencesInTextStayText(): void
    {
        $text = '"cid:' . self::KEY . '" and src="cid:' . self::KEY . '"';
        $source = $text . "\n\n`" . $text . "`\n\n![" . $text . '](https://example.com/a.png)';
        FakeAttachments::add(5, 7, $source, self::KEY);
        $body = $this->createBody($source, 7);

        self::assertSame($body->display('email'), $body->toHtml());
    }

    /**
     * The HTML saved by osTicket needs the references to attach the images
     */
    public function testOutputForStorageEmailAndPdfKeepsReferences(): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY);
        $body = $this->createBody(self::SOURCE, 7);

        $outputs = [$body->display(), $body->getClean(), $body->display('email'), $body->display('pdf')];
        foreach ($outputs as $html) {
            self::assertStringContainsString('src="cid:' . self::KEY . '"', $html);
        }
        self::assertSame([], FakeAttachments::$queries);
    }

    public function testSearchTextNeedsNoImages(): void
    {
        FakeAttachments::add(5, 7, self::SOURCE, self::KEY);

        $this->createBody(self::SOURCE, 7)->getSearchable();

        self::assertSame([], FakeAttachments::$queries);
    }

    public function testManyImagesNeedOneQuery(): void
    {
        $keys = array_map(static fn (int $i): string => sprintf('Key%029d', $i), range(1, 50));
        $source = implode("\n\n", array_map(static fn (string $key): string => "![a](/file.php?key=$key&expires=1)", $keys));
        foreach ($keys as $i => $key) {
            FakeAttachments::add($i + 100, 7, $source, $key);
        }

        $html = $this->createBody($source, 7)->toHtml();

        preg_match_all('/&amp;id=(\d+)&amp;[^"]*" data-cid="([^"]+)"/', $html, $matches);
        self::assertSame(array_map('strval', range(100, 149)), $matches[1]);
        self::assertSame($keys, $matches[2]);
        self::assertCount(1, FakeAttachments::$queries);
    }

    public function testEntriesWithoutUploadedImagesNeedNoQuery(): void
    {
        $this->createBody('![a](https://example.com/a.png)', 7)->toHtml();

        self::assertSame([], FakeAttachments::$queries);
    }

    private function createBody(string $source, ?int $entryId): \MarkdownThreadEntryBody
    {
        $options = ['balanced' => true];
        if ($entryId !== null) {
            $options['image_options'] = ['type' => 'H', 'object_id' => $entryId];
        }

        return new \MarkdownThreadEntryBody($source, $options);
    }
}
