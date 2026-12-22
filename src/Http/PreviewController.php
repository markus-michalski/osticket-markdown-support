<?php

declare(strict_types=1);

namespace MarkdownSupport\Http;

use MarkdownSupport\Format\MarkdownRenderer;

/**
 * Renders the live preview of the editor
 *
 * Registered in osTicket's ajax.php for agents and clients, which checks the
 * session and the CSRF token.
 */
final class PreviewController
{
    /** Route below ajax.php */
    public const ROUTE = 'markdown/preview';

    private const MAX_BYTES = 65536;

    /**
     * Handle an agent request; scp/ajax.php only gets here with a valid login
     */
    public function forAgent(): void
    {
        $this->respond(!empty($GLOBALS['thisstaff']));
    }

    /**
     * Handle a client request; ajax.php is also available without login
     */
    public function forClient(): void
    {
        $this->respond(!empty($GLOBALS['thisclient']));
    }

    /**
     * @param array<mixed> $request
     * @return array{int, array{success: bool, html?: string, error?: string}} HTTP status and response data
     */
    public function preview(bool $signedIn, array $request): array
    {
        if (!$signedIn) {
            return [403, ['success' => false, 'error' => 'Login required']];
        }

        $markdown = $request['markdown'] ?? null;
        if (!is_string($markdown)) {
            return [400, ['success' => false, 'error' => 'Invalid request - markdown field required']];
        }

        if (strlen($markdown) > self::MAX_BYTES) {
            return [422, ['success' => false, 'error' => 'Text is too long for the preview']];
        }

        $html = trim($markdown) === '' ? '' : MarkdownRenderer::render($markdown);

        return [200, ['success' => true, 'html' => $html]];
    }

    private function respond(bool $signedIn): void
    {
        [$status, $data] = $this->preview($signedIn, $_POST);

        // Ends the request; scp/ajax.php would answer with status 200 otherwise
        \Http::response($status, (string) json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE), 'application/json');
    }
}
