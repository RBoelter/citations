<?php

namespace APP\plugins\generic\citations\classes\processor;

use APP\plugins\generic\citations\classes\client\CitationsHttpClient;
use SimpleXMLElement;

class CrossrefProcessor implements CitationsProcessorInterface
{
    /**
     * Crossref's Cited-by retrieval only accepts the credentials as query
     * parameters (https://www.crossref.org/documentation/cited-by/retrieve-citations/).
     * CitationsHttpClient never logs the URL for that reason.
     */
    private const CROSSREF_API_URL = 'https://doi.crossref.org/servlet/getForwardLinks?usr=%s&pwd=%s&doi=%s';

    public function __construct(private CitationsHttpClient $http)
    {
    }

    /**
     * @param string $doi The DOI to process
     * @param array $settings The plugin settings
     *
     * @return array The count and citations, or an error code
     */
    public function process(string $doi, array $settings): array
    {
        $user = trim((string) ($settings['crossrefUser'] ?? ''));
        $password = (string) ($settings['crossrefPwd'] ?? '');
        if ($user === '' || $password === '' || $doi === '') {
            return ['error' => self::ERROR_NOT_CONFIGURED];
        }

        $data = $this->http->get(
            'Crossref',
            sprintf(self::CROSSREF_API_URL, urlencode($user), urlencode($password), urlencode($doi)),
            ['Accept' => 'application/xml']
        );
        if ($data === null) {
            return ['error' => self::ERROR_REQUEST_FAILED];
        }

        $xml = str_contains($data, '<crossref_result') ? $this->parse($data) : null;
        if ($xml === null || !isset($xml->query_result->body)) {
            return ['error' => self::ERROR_INVALID_RESPONSE];
        }

        $links = $xml->query_result->body->forward_link;
        return [
            'count' => count($links),
            'citations' => empty($settings['showList']) ? [] : $this->extractCitationsFromXMLList($links),
        ];
    }

    private function parse(string $data): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($data, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml === false ? null : $xml;
    }

    /** Extracts the citations from the XML
     * @param SimpleXMLElement $elementList The List of XML elements
     *
     * @return array The citations
     */
    private function extractCitationsFromXMLList(SimpleXMLElement $elementList): array
    {
        $result = [];
        foreach ($elementList as $item) {
            if ($item->{'journal_cite'}) {
                $result[] = $this->getArticleCite($item, 'journal_cite');
            } elseif ($item->{'book_cite'}) {
                $result[] = $this->getArticleCite($item, 'book_cite');
            }
        }
        return $result;
    }

    /** Extracts the citation data from the XML
     * @param SimpleXMLElement $item The XML element
     * @param string $type The type of the citation
     *
     * @return array The citation data
     */
    public function getArticleCite(SimpleXMLElement $item, string $type): array
    {
        return array_merge(
            $this->extractBookOrArticleTitle($item, $type),
            $this->extractDoi($item, $type),
            $this->extractAuthorList($item, $type),
            $this->extractRemainingCitationData($item, $type),
            ['type' => $type === 'book_cite' ? 'Book' : 'Article']
        );
    }

    /** Extracts the titles of the book or article from the XML
     * @param SimpleXMLElement $item The XML element
     * @param string $type The type of the citation
     *
     * @return array The titles
     */
    private function extractBookOrArticleTitle(SimpleXMLElement $item, string $type): array
    {
        switch ($type) {
            case 'book_cite':
                return [
                    'title' => self::text($item->{$type}->{'volume_title'}),
                    'journal' => self::text($item->{$type}->{'series_title'}),
                ];
            case 'journal_cite':
                return [
                    'title' => self::text($item->{$type}->{'article_title'}),
                    'journal' => self::text($item->{$type}->{'journal_title'}),
                ];
            default:
                return ['title' => '', 'journal' => ''];
        }
    }

    /** Extracts the DOI from the XML
     * @param SimpleXMLElement $item The XML element
     * @param string $type The type of the citation
     *
     * @return array The DOI
     */
    private function extractDoi(SimpleXMLElement $item, string $type): array
    {
        $result['doi'] = '';
        foreach ($item->{$type}->{'doi'} as $doi) {
            if ($doi['type'] == 'journal_article' || $doi['type'] == 'book_content') {
                $result['doi'] = self::text($doi);
            }
        }
        return $result;
    }

    /** Extracts the authors from the XML
     * @param SimpleXMLElement $item The XML element
     * @param string $type The type of the citation
     *
     * @return array The authors
     */
    private function extractAuthorList(SimpleXMLElement $item, string $type): array
    {
        $names = [];
        // A citation without a contributor list (books often have none) has no
        // <contributors> element at all.
        $contributors = $item->{$type}->{'contributors'}->{'contributor'} ?? [];
        foreach ($contributors as $contributor) {
            $name = trim(self::text($contributor->{'given_name'}) . ' ' . self::text($contributor->{'surname'}));
            if ($name === '') {
                continue;
            }
            if ((string) $contributor['first-author'] === 'true') {
                array_unshift($names, $name);
            } else {
                $names[] = $name;
            }
        }
        return ['authors' => implode(', ', $names)];
    }

    /** Extracts the remaining citation data from the XML
     * @param SimpleXMLElement $item The XML element
     * @param string $type The type of the citation
     *
     * @return string[] The remaining citation data
     */
    private function extractRemainingCitationData(SimpleXMLElement $item, string $type): array
    {
        return [
            'year' => self::text($item->{$type}->{'year'}),
            'volume' => self::text($item->{$type}->{'volume'}),
            'issue' => self::text($item->{$type}->{'issue'}),
            'pages' => self::text($item->{$type}->{'first_page'}),
            'source' => 'crossref',
        ];
    }

    /**
     * Plain text of an element. Markup in a title arrives either escaped
     * (&lt;i&gt;) or as child elements (<i>); (string) on a SimpleXMLElement
     * would drop the text inside child elements, textContent keeps it.
     */
    private static function text(?SimpleXMLElement $element): string
    {
        if ($element === null || $element->getName() === '') {
            return '';
        }
        return CitationText::plain(dom_import_simplexml($element)->textContent);
    }
}
