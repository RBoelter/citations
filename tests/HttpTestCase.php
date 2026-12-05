<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\client\CitationsHttpClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * A CitationsHttpClient backed by Guzzle's MockHandler: no network, every
 * request is recorded, every log line is collected.
 */
abstract class HttpTestCase extends TestCase
{
    /** @var array<int, array{request: RequestInterface, options: array}> */
    protected array $history = [];

    /** @var string[] */
    protected array $log = [];

    /**
     * @param array<int, Response|\Throwable> $responses One per expected request
     */
    protected function http(array $responses): CitationsHttpClient
    {
        $this->history = [];
        $this->log = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new CitationsHttpClient(new Client(['handler' => $stack]), function (string $message): void {
            $this->log[] = $message;
        });
    }

    protected function request(int $index = 0): RequestInterface
    {
        $this->assertArrayHasKey($index, $this->history, 'request ' . $index . ' was not sent');
        return $this->history[$index]['request'];
    }

    protected static function fixture(string $name): string
    {
        return file_get_contents(__DIR__ . '/fixtures/' . $name);
    }

    protected static function anyRequest(): Request
    {
        return new Request('GET', 'https://example.org/?pwd=secret');
    }
}
