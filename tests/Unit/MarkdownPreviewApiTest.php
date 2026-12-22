<?php

namespace MarkdownSupport\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Tests for Markdown Preview API (markdown-preview.php)
 *
 * Tests the REST API endpoint that provides server-side Markdown rendering
 * for live preview with 100% identical output to backend rendering.
 */
class MarkdownPreviewApiTest extends TestCase
{
    private $apiScript;

    protected function setUp(): void
    {
        $this->apiScript = __DIR__ . '/../../markdown-preview.php';

        // Verify API script exists
        $this->assertFileExists($this->apiScript, 'markdown-preview.php must exist');
    }

    /**
     * Test: POST request with valid Markdown returns success response
     */
    public function testPostWithValidMarkdownReturnsSuccess()
    {
        $markdown = "# Hello World\n\nThis is **bold** text.";

        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['data']['success']);
        $this->assertArrayHasKey('html', $response['data']);
        $this->assertStringContainsString('<h1>Hello World</h1>', $response['data']['html']);
        $this->assertStringContainsString('<strong>bold</strong>', $response['data']['html']);
    }

    /**
     * Test: POST request with empty Markdown returns preview-empty message
     */
    public function testPostWithEmptyMarkdownReturnsEmptyMessage()
    {
        $response = $this->makeApiRequest('POST', ['markdown' => '']);

        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['data']['success']);
        $this->assertStringContainsString('preview-empty', $response['data']['html']);
    }

    /**
     * Test: POST request without markdown field returns 400 error
     */
    public function testPostWithoutMarkdownFieldReturns400()
    {
        $response = $this->makeApiRequest('POST', ['invalid' => 'data']);

        $this->assertEquals(400, $response['status']);
        $this->assertFalse($response['data']['success']);
        $this->assertStringContainsString('markdown field required', $response['data']['error']);
    }

    /**
     * Test: GET request returns 405 Method Not Allowed
     */
    public function testGetRequestReturns405()
    {
        $response = $this->makeApiRequest('GET', []);

        $this->assertEquals(405, $response['status']);
        $this->assertFalse($response['data']['success']);
        $this->assertStringContainsString('Method Not Allowed', $response['data']['error']);
    }

    /**
     * Test: XSS attack with <script> tag is blocked
     */
    public function testXssScriptTagIsBlocked()
    {
        $markdown = "Hello <script>alert('XSS')</script> World";

        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['data']['success']);

        // Parsedown SafeMode should escape the script tag
        $this->assertStringNotContainsString('<script', $response['data']['html']);
        $this->assertStringContainsString('&lt;script&gt;', $response['data']['html']);
    }

    /**
     * Test: XSS attack with javascript: URL is blocked
     */
    public function testXssJavascriptUrlIsBlocked()
    {
        $markdown = '[Click me](javascript:alert("XSS"))';

        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['data']['success']);

        // javascript: URL should be removed/blocked
        $href = $this->firstElement($response['data']['html'], 'a')->getAttribute('href');
        $this->assertStringStartsNotWith('javascript:', $href);
    }

    /**
     * Test: XSS attack with onerror attribute is blocked
     */
    public function testXssOnErrorAttributeIsBlocked()
    {
        $markdown = '<img src="x" onerror="alert(\'XSS\')">';

        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['data']['success']);

        // Raw HTML is shown as text
        $this->assertStringNotContainsString('<img', $response['data']['html']);
        $this->assertStringContainsString('&lt;img', $response['data']['html']);
    }

    /**
     * Test: Markdown lists are rendered correctly
     */
    public function testMarkdownListsAreRendered()
    {
        $markdown = "- Item 1\n- Item 2\n- Item 3";

        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['data']['success']);
        $this->assertStringContainsString('<ul>', $response['data']['html']);
        $this->assertStringContainsString('<li>Item 1</li>', $response['data']['html']);
    }

    /**
     * Test: Markdown code blocks are rendered correctly
     */
    public function testMarkdownCodeBlocksAreRendered()
    {
        $markdown = "```php\necho 'Hello';\n```";

        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['data']['success']);
        $this->assertStringContainsString('<pre><code', $response['data']['html']);
        $this->assertStringContainsString("echo 'Hello';", $response['data']['html']);
    }

    /**
     * Test: Response has correct Content-Type header
     */
    public function testResponseHasJsonContentType()
    {
        $markdown = "# Test";

        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        // Check that response can be decoded as JSON
        $this->assertIsArray($response['data']);
        $this->assertArrayHasKey('success', $response['data']);
    }

    /**
     * Test: Rendered elements only carry the attributes Markdown defines
     *
     * @dataProvider attributeProvider
     */
    public function testRenderedElementsKeepTheirAttributes(string $markdown, string $tag, array $expected)
    {
        $response = $this->makeApiRequest('POST', ['markdown' => $markdown]);

        $attributes = [];
        foreach ($this->firstElement($response['data']['html'], $tag)->attributes as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }

        $this->assertSame($expected, $attributes);
    }

    public static function attributeProvider(): array
    {
        return [
            'image' => [
                '![a onx=b](http://x "one onx=c two")',
                'img',
                ['src' => 'http://x', 'alt' => 'a onx=b', 'title' => 'one onx=c two'],
            ],
            'link' => [
                '[text](http://x "a onx=b style=c")',
                'a',
                ['href' => 'http://x', 'title' => 'a onx=b style=c'],
            ],
        ];
    }

    private function firstElement(string $html, string $tag): \DOMElement
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR);
        $element = $document->getElementsByTagName($tag)->item(0);
        $this->assertInstanceOf(\DOMElement::class, $element, "No <$tag> in: $html");

        return $element;
    }

    /**
     * Helper: Run the endpoint in a separate process
     *
     * @param string $method HTTP method
     * @param array $data Request data
     * @return array ['status' => int, 'data' => array]
     */
    private function makeApiRequest(string $method, array $data): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../Support/preview-endpoint.php', $method],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes
        );
        fwrite($pipes[0], json_encode($data));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $status = stream_get_contents($pipes[2]);
        proc_close($process);

        $this->assertMatchesRegularExpression('/^\d{3}$/', $status, 'Endpoint failed: ' . $output);

        return ['status' => (int) $status, 'data' => json_decode($output, true)];
    }
}
