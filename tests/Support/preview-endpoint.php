<?php

/**
 * Runs markdown-preview.php in its own process, because the script calls exit.
 *
 * Usage: php preview-endpoint.php <method> (request body on stdin)
 * Writes the response to stdout and the HTTP status code to stderr.
 */

ini_set('display_errors', '0');

$requestBody = stream_get_contents(STDIN);

class RequestBodyStream
{
    public static $body = '';
    public $context;
    private $position = 0;

    public function stream_open($path, $mode, $options, &$openedPath)
    {
        return true;
    }

    public function stream_read($count)
    {
        $chunk = substr(self::$body, $this->position, $count);
        $this->position += strlen($chunk);
        return $chunk;
    }

    public function stream_eof()
    {
        return $this->position >= strlen(self::$body);
    }

    public function stream_stat()
    {
        return [];
    }
}

RequestBodyStream::$body = $requestBody;
stream_wrapper_unregister('php');
stream_wrapper_register('php', RequestBodyStream::class);

register_shutdown_function(static function () {
    fwrite(STDERR, (string) (http_response_code() ?: 200));
});

$_SERVER['REQUEST_METHOD'] = $argv[1];

require __DIR__ . '/../../markdown-preview.php';
