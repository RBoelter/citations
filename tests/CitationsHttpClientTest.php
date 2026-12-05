<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\client\CitationsHttpClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Response;

class CitationsHttpClientTest extends HttpTestCase
{
    public function testReturnsTheBodyAndSendsHeadersAndTimeouts(): void
    {
        $http = $this->http([new Response(200, [], 'body')]);

        $this->assertSame('body', $http->get('Test', 'https://example.org/x', ['Accept' => 'application/xml']));
        $this->assertSame('application/xml', $this->request()->getHeaderLine('Accept'));
        $this->assertSame(CitationsHttpClient::TIMEOUT, $this->history[0]['options']['timeout']);
        $this->assertSame(CitationsHttpClient::CONNECT_TIMEOUT, $this->history[0]['options']['connect_timeout']);
        $this->assertSame([], $this->log);
    }

    public function testAnErrorStatusIsLoggedWithoutTheUrl(): void
    {
        $http = $this->http([new Response(401, [], 'Wrong credentials.')]);

        $this->assertNull($http->get('Crossref', 'https://example.org/servlet?usr=someone&pwd=topsecret'));
        $this->assertSame(['Crossref request failed: HTTP 401'], $this->log);
    }

    public function testANetworkErrorIsLoggedWithoutTheUrl(): void
    {
        $http = $this->http([new ConnectException('cURL error 6 for https://example.org/?pwd=topsecret', self::anyRequest())]);

        $this->assertNull($http->get('Crossref', 'https://example.org/?pwd=topsecret'));
        $this->assertCount(1, $this->log);
        $this->assertStringContainsString('Crossref request failed: ', $this->log[0]);
        $this->assertStringContainsString('ConnectException', $this->log[0]);
        $this->assertStringNotContainsString('topsecret', $this->log[0]);
        $this->assertStringNotContainsString('example.org', $this->log[0]);
    }

    public function testAnInvalidHeaderValueIsLoggedWithoutTheValue(): void
    {
        // A key with a line break makes Guzzle refuse to build the request,
        // with an exception that quotes the header value.
        $http = $this->http([new Response(200, [], 'never sent')]);

        $this->assertNull($http->get('Scopus', 'https://example.org/', ['X-ELS-APIKey' => "topsecret\nkey"]));
        $this->assertSame([], $this->history, 'nothing was sent');
        $this->assertCount(1, $this->log);
        $this->assertStringContainsString('Scopus request failed: ', $this->log[0]);
        $this->assertStringNotContainsString('topsecret', $this->log[0]);
    }

    public function testASuccessStatusOtherThan200CountsAsFailure(): void
    {
        $http = $this->http([new Response(204)]);

        $this->assertNull($http->get('Scopus', 'https://example.org/'));
        $this->assertSame(['Scopus request failed: HTTP 204'], $this->log);
    }
}
