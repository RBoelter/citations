<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\processor\CitationsProcessorInterface;
use APP\plugins\generic\citations\classes\processor\EuropePmcProcessor;
use GuzzleHttp\Psr7\Response;

class EuropePmcProcessorTest extends HttpTestCase
{
    public function testTheQueryIsScopedToTheReferencesAndQuoted(): void
    {
        $processor = new EuropePmcProcessor($this->http([new Response(200, [], '<responseWrapper><hitCount>2490</hitCount></responseWrapper>')]));

        $this->assertSame(['count' => 2490], $processor->process('10.1371/journal.pmed.0020124', []));

        parse_str($this->request()->getUri()->getQuery(), $query);
        $this->assertSame('REF:"10.1371/journal.pmed.0020124"', $query['query']);
        $this->assertSame('xml', $query['format']);
    }

    public function testADoiThatWouldBreakOutOfTheQuotedTermIsNotSearched(): void
    {
        foreach (['x" OR TITLE:"climate', '10.1/a\\'] as $doi) {
            $processor = new EuropePmcProcessor($this->http([]));

            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_NOT_INDEXED], $processor->process($doi, []), $doi);
            $this->assertSame([], $this->history, $doi);
        }
    }

    public function testAFailedRequestReturnsNoCount(): void
    {
        $processor = new EuropePmcProcessor($this->http([new Response(503)]));

        $this->assertSame(['error' => CitationsProcessorInterface::ERROR_REQUEST_FAILED], $processor->process('10.1/x', []));
    }

    public function testAnUnreadableAnswerReturnsNoCount(): void
    {
        foreach (['<html', '<responseWrapper/>', '<responseWrapper><hitCount>n/a</hitCount></responseWrapper>'] as $body) {
            $processor = new EuropePmcProcessor($this->http([new Response(200, [], $body)]));

            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_INVALID_RESPONSE], $processor->process('10.1/x', []), $body);
        }
    }
}
