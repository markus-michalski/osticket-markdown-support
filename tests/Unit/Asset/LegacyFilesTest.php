<?php

declare(strict_types=1);

namespace MarkdownSupport\Tests\Unit\Asset;

use MarkdownSupport\Asset\LegacyFiles;
use MarkdownSupport\Tests\Support\TemporaryOsTicket;
use PHPUnit\Framework\TestCase;

final class LegacyFilesTest extends TestCase
{
    /** Rules written by versions up to 2.2.2 */
    private const OLD_RULES = <<<'HTACCESS'


# Allow static assets and API endpoints for plugins
<FilesMatch "\.(js|css|map|json|png|jpg|jpeg|gif|svg|ico|woff|woff2|ttf|eot|otf)$">
    # Apache 2.4
    <IfModule mod_authz_core.c>
        Require all granted
    </IfModule>

    # Apache 2.2
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Allow from all
    </IfModule>
</FilesMatch>

# Allow PHP API endpoints in plugin directories
<FilesMatch "^plugins/.+\.php$">
    # Apache 2.4
    <IfModule mod_authz_core.c>
        Require all granted
    </IfModule>

    # Apache 2.2
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Allow from all
    </IfModule>
</FilesMatch>
HTACCESS;

    private TemporaryOsTicket $osTicket;
    private LegacyFiles $files;
    private string $pluginDir;

    protected function setUp(): void
    {
        $this->osTicket = new TemporaryOsTicket();
        $this->pluginDir = $this->osTicket->include . '/plugins/markdown-support';
        $this->files = new LegacyFiles($this->pluginDir, $this->osTicket->root);
    }

    protected function tearDown(): void
    {
        $this->osTicket->remove();
    }

    public function testFilesOfEarlierVersionsAreRemoved(): void
    {
        file_put_contents($this->osTicket->root . '/api/markdown-preview.php', '<?php');
        file_put_contents($this->osTicket->root . '/api/http.php', '<?php');
        file_put_contents($this->osTicket->threadFile . '.markdown-backup', '<?php');
        file_put_contents($this->pluginDir . '/markdown-preview.php', '<?php');
        $translation = $this->pluginDir . '/i18n/de_DE/LC_MESSAGES/markdown-support.mo.php';
        mkdir(dirname($translation), 0777, true);
        file_put_contents($translation, '<?php');
        $unused = [
            $this->pluginDir . '/TicketFormatHandler.php',
            $this->pluginDir . '/src/Format/FormatHandlerInterface.php',
            $this->pluginDir . '/src/Format/MarkdownDetectorInterface.php',
        ];
        mkdir($this->pluginDir . '/src/Format', 0777, true);
        foreach ($unused as $file) {
            file_put_contents($file, '<?php');
        }

        self::assertSame([], $this->files->remove());

        self::assertSame(
            [$this->osTicket->root . '/api/http.php'],
            glob($this->osTicket->root . '/api/*')
        );
        self::assertFileDoesNotExist($this->pluginDir . '/markdown-preview.php');
        self::assertFileDoesNotExist($translation);
        self::assertSame([], array_filter($unused, 'is_file'));
        self::assertFileDoesNotExist($this->osTicket->threadFile . '.markdown-backup');
    }

    public function testRulesOfEarlierVersionsAreRemoved(): void
    {
        $own = "\n\n# Allow static assets for plugins (JavaScript, CSS)\n"
            . "<FilesMatch \"\\.png$\">\n    Allow from all\n</FilesMatch>\n";
        $file = $this->osTicket->include . '/.htaccess';
        file_put_contents($file, 'Deny from all' . self::OLD_RULES . $own);

        self::assertSame([], $this->files->remove());

        self::assertSame('Deny from all' . $own, file_get_contents($file));
    }

    public function testOtherContentStaysUnchanged(): void
    {
        $file = $this->osTicket->include . '/.htaccess';
        touch($file, 1000000000);

        self::assertSame([], $this->files->remove());

        clearstatcache();
        self::assertSame(1000000000, filemtime($file));
    }

    public function testFilesThatCannotBeDeletedAreReported(): void
    {
        $file = $this->pluginDir . '/markdown-preview.php';
        file_put_contents($file, '<?php');
        chmod($this->pluginDir, 0555);

        $remaining = $this->files->remove();
        chmod($this->pluginDir, 0755);

        self::assertSame([$file], $remaining);
    }
}
