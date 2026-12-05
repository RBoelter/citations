<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\processor\CitationsProcessorInterface;
use APP\plugins\generic\citations\classes\processor\ScopusProcessor;
use GuzzleHttp\Psr7\Response;

class ScopusProcessorTest extends HttpTestCase
{
    private const KEY = 'the-scopus-key';

    private static function found(string $count): Response
    {
        return new Response(200, [], json_encode(['search-results' => ['entry' => [['eid' => '2-s2.0-1', 'citedby-count' => $count]]]]));
    }

    public function testWithoutKeyNothingIsRequestedAndNoCountIsReturned(): void
    {
        foreach ([[], ['scopusKey' => ''], ['scopusKey' => '  ']] as $settings) {
            $processor = new ScopusProcessor($this->http([]));

            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_NOT_CONFIGURED], $processor->process('10.1/x', $settings));
            $this->assertSame([], $this->history);
        }
    }

    public function testTheKeyIsSentAsHeaderAndNeverInTheUrl(): void
    {
        $processor = new ScopusProcessor($this->http([self::found('7')]));

        $processor->process('10.1/x', ['scopusKey' => self::KEY]);

        $this->assertSame(self::KEY, $this->request()->getHeaderLine('X-ELS-APIKey'));
        $this->assertStringNotContainsString(self::KEY, (string) $this->request()->getUri());
        parse_str($this->request()->getUri()->getQuery(), $query);
        $this->assertSame('DOI("10.1/x")', $query['query']);
        $this->assertSame('eid,citedby-count', $query['field']);
    }

    public function testTheCitedByCountIsReturned(): void
    {
        $processor = new ScopusProcessor($this->http([self::found('7')]));

        $this->assertSame(['count' => 7, 'citations' => []], $processor->process('10.1/x', ['scopusKey' => self::KEY]));
        $this->assertCount(1, $this->history, 'no list request without the list option');
    }

    public function testAnIndexedArticleWithoutCitationsIsZero(): void
    {
        $processor = new ScopusProcessor($this->http([self::found('0')]));

        $this->assertSame(['count' => 0, 'citations' => []], $processor->process('10.1/x', ['scopusKey' => self::KEY, 'showList' => '1']));
        $this->assertCount(1, $this->history, 'nothing to list');
    }

    public function testAFailedRequestReturnsNoCount(): void
    {
        foreach ([new Response(401, [], '{"error-response":{"error-code":"APIKEY_INVALID"}}'), new Response(500)] as $response) {
            $processor = new ScopusProcessor($this->http([$response]));

            $result = $processor->process('10.1/x', ['scopusKey' => self::KEY]);

            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_REQUEST_FAILED], $result);
        }
    }

    public function testAnUnreadableAnswerReturnsNoCount(): void
    {
        $processor = new ScopusProcessor($this->http([new Response(200, [], 'not json')]));

        $this->assertSame(['error' => CitationsProcessorInterface::ERROR_INVALID_RESPONSE], $processor->process('10.1/x', ['scopusKey' => self::KEY]));
    }

    public function testADoiThatWouldBreakOutOfTheQuotedTermIsNotSearched(): void
    {
        // From the security report: x") OR TITLE("climate ran any Scopus search with the journal's key.
        foreach (['x") OR TITLE("climate', '10.1/a\\'] as $doi) {
            $processor = new ScopusProcessor($this->http([]));

            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_NOT_INDEXED], $processor->process($doi, ['scopusKey' => self::KEY]), $doi);
            $this->assertSame([], $this->history, $doi);
        }
    }

    public function testARecordIdThatWouldBreakOutOfTheQuotedTermIsSkipped(): void
    {
        $records = json_encode(['search-results' => ['entry' => [
            ['eid' => '2-s2.0-x") OR TITLE("y', 'citedby-count' => '99'],
            ['eid' => '2-s2.0-ok', 'citedby-count' => '3'],
        ]]]);
        $processor = new ScopusProcessor($this->http([new Response(200, [], $records), new Response(200, [], '{}')]));

        $this->assertSame(3, $processor->process('10.1/x', ['scopusKey' => self::KEY, 'showList' => '1'])['count']);
        parse_str($this->request(1)->getUri()->getQuery(), $query);
        $this->assertSame('REF("2-s2.0-ok")', $query['query']);
    }

    public function testOfSeveralRecordsForTheDoiTheMostCitedIsUsed(): void
    {
        // As Scopus answers for 10.1371/journal.pmed.0020124: a book chapter reprint first, the article second.
        $records = json_encode(['search-results' => ['entry' => [
            ['eid' => '2-s2.0-reprint', 'citedby-count' => '1185'],
            ['eid' => '2-s2.0-article', 'citedby-count' => '7843'],
            ['eid' => '2-s2.0-other', 'citedby-count' => '12'],
            ['error' => 'not a record', 'citedby-count' => '99999'],
        ]]]);
        $processor = new ScopusProcessor($this->http([new Response(200, [], $records), new Response(200, [], '{}')]));

        $result = $processor->process('10.1/x', ['scopusKey' => self::KEY, 'showList' => '1']);

        $this->assertSame(7843, $result['count']);
        parse_str($this->request(1)->getUri()->getQuery(), $query);
        $this->assertSame('REF("2-s2.0-article")', $query['query'], 'the list belongs to the same record');
    }

    public function testOnTiedCountsTheFirstRecordIsUsed(): void
    {
        $records = json_encode(['search-results' => ['entry' => [
            ['eid' => '2-s2.0-first', 'citedby-count' => '5'],
            ['eid' => '2-s2.0-second', 'citedby-count' => '5'],
        ]]]);
        $processor = new ScopusProcessor($this->http([new Response(200, [], $records), new Response(200, [], '{}')]));

        $processor->process('10.1/x', ['scopusKey' => self::KEY, 'showList' => '1']);

        parse_str($this->request(1)->getUri()->getQuery(), $query);
        $this->assertSame('REF("2-s2.0-first")', $query['query']);
    }

    public function testAnArticleScopusDoesNotKnowReturnsNoCount(): void
    {
        $empty = json_encode(['search-results' => ['opensearch:totalResults' => '0', 'entry' => [['@_fa' => 'true', 'error' => 'Result set was empty']]]]);
        $processor = new ScopusProcessor($this->http([new Response(200, [], $empty)]));

        $this->assertSame(['error' => CitationsProcessorInterface::ERROR_NOT_INDEXED], $processor->process('10.1/x', ['scopusKey' => self::KEY]));
    }

    public function testTheListIsFetchedWithTheKeyInTheHeader(): void
    {
        $list = json_encode(['search-results' => ['entry' => [
            [
                'dc:title' => 'Citing <inf>2</inf> paper, p<0.05 and n>3',
                'prism:doi' => '10.9/citing',
                'dc:creator' => 'Doe J.',
                'prism:coverDate' => '2025-01-01',
                'prism:publicationName' => 'Journal',
                'prism:volume' => '4',
                'prism:issueIdentifier' => '2',
                'prism:pageRange' => '1-9',
                'subtypeDescription' => 'Article',
                'dc:description' => ['ignored'],
            ],
            ['error' => 'Result set was empty'],
        ]]]);
        $processor = new ScopusProcessor($this->http([self::found('1'), new Response(200, [], $list)]));

        $result = $processor->process('10.1/x', ['scopusKey' => self::KEY, 'showList' => '1']);

        $this->assertSame(1, $result['count']);
        $this->assertSame([[
            'title' => 'Citing 2 paper, p<0.05 and n>3',
            'doi' => '10.9/citing',
            'authors' => 'Doe J.',
            'year' => '2025-01-01',
            'journal' => 'Journal',
            'volume' => '4',
            'issue' => '2',
            'pages' => '1-9',
            'type' => 'Article',
            'source' => 'scopus',
        ]], $result['citations']);
        parse_str($this->request(1)->getUri()->getQuery(), $query);
        $this->assertSame('REF("2-s2.0-1")', $query['query']);
        $this->assertSame(self::KEY, $this->request(1)->getHeaderLine('X-ELS-APIKey'));
        $this->assertStringNotContainsString(self::KEY, (string) $this->request(1)->getUri());
    }

    public function testAFailedListRequestKeepsTheCountAndReportsTheFailure(): void
    {
        $cases = [
            CitationsProcessorInterface::ERROR_REQUEST_FAILED => new Response(500),
            CitationsProcessorInterface::ERROR_INVALID_RESPONSE => new Response(200, [], 'not json'),
        ];
        foreach ($cases as $error => $listResponse) {
            $processor = new ScopusProcessor($this->http([self::found('3'), $listResponse]));

            $this->assertSame(
                ['count' => 3, 'citations' => [], 'error' => $error],
                $processor->process('10.1/x', ['scopusKey' => self::KEY, 'showList' => '1']),
                $error
            );
        }
    }
}
