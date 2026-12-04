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

    /**
     * The citing-work types of a forward link, from
     * https://data.crossref.org/schemas/crossref_query_output2.0.xsd: the label,
     * the elements that can hold the work's title and the elements that can
     * hold its container (journal, book, proceedings, institution), each in
     * order of preference. A book chapter's container is the book; a book
     * without a chapter title is the cited work itself, inside its series.
     */
    private const TYPES = [
        'journal_cite' => ['Article', ['article_title'], ['journal_title']],
        'book_cite' => ['Book', ['chapter_title', 'volume_title'], ['volume_title', 'series_title']],
        'conf_cite' => ['Conference Paper', ['paper_title', 'volume_title'], ['volume_title', 'series_title']],
        'dissertation_cite' => ['Dissertation', ['title'], ['institution_name']],
        'report_cite' => ['Report', ['volume_title'], ['series_title', 'institution_name']],
        'standard_cite' => ['Standard', ['volume_title'], ['series_title', 'institution_name']],
        'database_cite' => ['Dataset', ['title'], ['institution_name']],
    ];

    /**
     * @return array The citations, one per forward link of a known type
     */
    private function extractCitationsFromXMLList(SimpleXMLElement $elementList): array
    {
        $result = [];
        foreach ($elementList as $item) {
            foreach ($item->children() as $cite) {
                if (isset(self::TYPES[$cite->getName()])) {
                    $result[] = $this->citation($cite, ...self::TYPES[$cite->getName()]);
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * @param string[] $titleElements
     * @param string[] $containerElements
     */
    private function citation(SimpleXMLElement $cite, string $label, array $titleElements, array $containerElements): array
    {
        [$titleElement, $title] = self::first($cite, $titleElements);
        [, $container] = self::first($cite, array_diff($containerElements, [$titleElement]));

        return [
            'title' => $title,
            'journal' => $container,
            // Every type has exactly one <doi>; its type attribute is optional.
            'doi' => self::text($cite->{'doi'}),
            'authors' => $this->extractAuthorList($cite),
            'year' => self::text($cite->{'year'}),
            'volume' => self::text($cite->{'volume'}),
            'issue' => self::text($cite->{'issue'}),
            'pages' => self::text($cite->{'first_page'}),
            'source' => 'crossref',
            'type' => $label,
        ];
    }

    /**
     * @param string[] $elements
     *
     * @return array{?string, string} The first element of the list that has text, and its text
     */
    private static function first(SimpleXMLElement $cite, array $elements): array
    {
        foreach ($elements as $element) {
            $text = self::text($cite->{$element});
            if ($text !== '') {
                return [$element, $text];
            }
        }
        return [null, ''];
    }

    private function extractAuthorList(SimpleXMLElement $cite): string
    {
        $names = [];
        // A citation without a contributor list (books often have none) has no
        // <contributors> element at all.
        $contributors = $cite->{'contributors'}->{'contributor'} ?? [];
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
        return implode(', ', $names);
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
