<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\processor\CitationsProcessorInterface;
use APP\plugins\generic\citations\classes\processor\CrossrefProcessor;
use GuzzleHttp\Psr7\Response;

class CrossrefProcessorTest extends HttpTestCase
{
    private const SETTINGS = ['crossrefUser' => 'user@example.org/role', 'crossrefPwd' => 'p&ss word', 'showList' => '1'];

    public function testWithoutCredentialsNothingIsRequestedAndNoCountIsReturned(): void
    {
        foreach ([[], ['crossrefUser' => 'u'], ['crossrefPwd' => 'p'], ['crossrefUser' => ' ', 'crossrefPwd' => 'p']] as $settings) {
            $processor = new CrossrefProcessor($this->http([]));

            $result = $processor->process('10.1234/cited', $settings);

            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_NOT_CONFIGURED], $result);
            $this->assertSame([], $this->history);
        }
    }

    public function testAFailedRequestReturnsNoCount(): void
    {
        $processor = new CrossrefProcessor($this->http([new Response(401, [], 'Wrong credentials. Incorrect username or password.')]));

        $result = $processor->process('10.1234/cited', self::SETTINGS);

        $this->assertSame(['error' => CitationsProcessorInterface::ERROR_REQUEST_FAILED], $result);
        $this->assertArrayNotHasKey('count', $result);
    }

    public function testAnUnreadableAnswerReturnsNoCount(): void
    {
        foreach (['<html>maintenance</html>', '<crossref_result><broken', '<crossref_result xmlns="x"/>'] as $body) {
            $processor = new CrossrefProcessor($this->http([new Response(200, [], $body)]));

            $result = $processor->process('10.1234/cited', self::SETTINGS);

            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_INVALID_RESPONSE], $result, $body);
        }
    }

    public function testCountsAndListsTheForwardLinks(): void
    {
        $processor = new CrossrefProcessor($this->http([new Response(200, [], self::fixture('crossref-two-links.xml'))]));

        $result = $processor->process('10.1234/cited', self::SETTINGS);

        $this->assertSame(2, $result['count']);
        $this->assertCount(2, $result['citations']);
        $this->assertSame([
            'title' => 'A study of E. coli',
            'journal' => 'Journal of Tests',
            'doi' => '10.5555/citing.one',
            'authors' => 'Alice First, Bob Second',
            'year' => '2024',
            'volume' => '12',
            'issue' => '3',
            'pages' => '45',
            'source' => 'crossref',
            'type' => 'Article',
        ], $result['citations'][0]);
        $this->assertSame('Book', $result['citations'][1]['type']);
        $this->assertSame('10.5555/citing.two', $result['citations'][1]['doi']);
        $this->assertSame('', $result['citations'][1]['authors'], 'no contributor list');
    }

    public function testMarkupAsChildElementsKeepsItsText(): void
    {
        $body = '<crossref_result xmlns="http://www.crossref.org/qrschema/2.0"><query_result><body><forward_link>'
            . '<journal_cite><article_title>Growth of <i>E. coli</i> at p&lt;.05</article_title>'
            . '<journal_title>Tests</journal_title></journal_cite>'
            . '</forward_link></body></query_result></crossref_result>';
        $processor = new CrossrefProcessor($this->http([new Response(200, [], $body)]));

        $citation = $processor->process('10.1234/cited', self::SETTINGS)['citations'][0];

        $this->assertSame('Growth of E. coli at p<.05', $citation['title']);
        $this->assertSame('', $citation['volume'], 'a missing element is empty');
    }

    public function testWithoutTheListOptionOnlyTheCountIsReturned(): void
    {
        $processor = new CrossrefProcessor($this->http([new Response(200, [], self::fixture('crossref-two-links.xml'))]));

        $result = $processor->process('10.1234/cited', ['showList' => null] + self::SETTINGS);

        $this->assertSame(['count' => 2, 'citations' => []], $result);
    }

    public function testAnAnswerWithoutForwardLinksIsZero(): void
    {
        $body = '<?xml version="1.0"?><crossref_result xmlns="http://www.crossref.org/qrschema/2.0"><query_result><head/><body/></query_result></crossref_result>';
        $processor = new CrossrefProcessor($this->http([new Response(200, [], $body)]));

        $this->assertSame(['count' => 0, 'citations' => []], $processor->process('10.1234/cited', self::SETTINGS));
    }

    public function testAnAnswerThatStartsWithTheResultElementIsRead(): void
    {
        // strpos() returned 0 here, which the old code took for "not found".
        $body = '<crossref_result xmlns="http://www.crossref.org/qrschema/2.0"><query_result><body><forward_link/></body></query_result></crossref_result>';
        $processor = new CrossrefProcessor($this->http([new Response(200, [], $body)]));

        $this->assertSame(1, $processor->process('10.1234/cited', self::SETTINGS)['count']);
    }

    public function testCredentialsAndDoiAreEncodedIntoTheQuery(): void
    {
        $processor = new CrossrefProcessor($this->http([new Response(200, [], self::fixture('crossref-two-links.xml'))]));

        $processor->process('10.1234/a&b', self::SETTINGS);

        parse_str($this->request()->getUri()->getQuery(), $query);
        $this->assertSame('doi.crossref.org', $this->request()->getUri()->getHost());
        $this->assertSame(['usr' => 'user@example.org/role', 'pwd' => 'p&ss word', 'doi' => '10.1234/a&b'], $query);
        $this->assertSame('application/xml', $this->request()->getHeaderLine('Accept'));
    }
}
