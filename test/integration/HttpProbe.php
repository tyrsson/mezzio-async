<?php

declare(strict_types=1);

namespace WebwareTestIntegration\Async;

use RuntimeException;

use function fclose;
use function file_get_contents;
use function fsockopen;
use function json_decode;
use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_contains;
use function stream_context_create;

/**
 * Talks to a server on 127.0.0.1 for the integration suite.
 */
final readonly class HttpProbe
{
    public function __construct(
        private int $port,
    ) {}

    public function isListening(): bool
    {
        set_error_handler(static fn(): bool => true);

        try {
            $socket = fsockopen('127.0.0.1', $this->port);
        } finally {
            restore_error_handler();
        }

        if (false === $socket) {
            return false;
        }

        fclose($socket);

        return true;
    }

    /**
     * @return array{status: int, body: string, headers: list<string>, json: array<string, mixed>}
     * @throws RuntimeException
     */
    public function request(string $path, string $method = 'GET', ?string $content = null, string $headers = ''): array
    {
        if ('POST' === $method && ! str_contains($headers, 'Content-Type')) {
            $headers .= "Content-Type: application/x-www-form-urlencoded\r\n";
        }

        $context = stream_context_create(['http' => [
            'method'          => $method,
            'header'          => $headers,
            'content'         => $content ?? '',
            'ignore_errors'   => true,
            'follow_location' => 0,
            'timeout'         => 10,
        ]]);

        set_error_handler(static fn(): bool => true);

        try {
            $body = file_get_contents(sprintf('http://127.0.0.1:%d%s', $this->port, $path), context: $context);
        } finally {
            restore_error_handler();
        }

        /** @var list<string> $responseHeaders */
        $responseHeaders = $http_response_header ?? [];
        if (false === $body || [] === $responseHeaders) {
            throw new RuntimeException('The server did not answer.');
        }

        preg_match('#HTTP/\S+ (\d+)#', $responseHeaders[0], $matches);

        /** @var array<string, mixed> $json */
        $json = json_decode($body, associative: true) ?? [];

        return ['status' => (int) $matches[1], 'body' => $body, 'headers' => $responseHeaders, 'json' => $json];
    }
}
