<?php

namespace APP\plugins\generic\citations\classes\processor;

use APP\plugins\generic\citations\classes\client\CitationsHttpClient;

class ScopusProcessor implements CitationsProcessorInterface
{
    private const SCOPUS_API_URL = 'https://api.elsevier.com/content/search/scopus';

    public function __construct(private CitationsHttpClient $http)
    {
    }

    public function process(string $doi, array $settings): array
    {
        $apiKey = trim((string) ($settings['scopusKey'] ?? ''));
        if ($apiKey === '' || $doi === '') {
            return ['error' => self::ERROR_NOT_CONFIGURED];
        }

        $data = $this->search('DOI("' . $doi . '")', $apiKey, '&field=eid,citedby-count');
        if (!is_array($data)) {
            return ['error' => $data];
        }

        $entry = $data['search-results']['entry'][0] ?? null;
        if (!is_array($entry) || empty($entry['eid'])) {
            // Scopus answers an unknown DOI with an entry that only carries
            // "error": "Result set was empty". Not indexed is not zero citations.
            return ['error' => self::ERROR_NOT_INDEXED];
        }

        $count = is_numeric($entry['citedby-count'] ?? null) ? (int) $entry['citedby-count'] : 0;
        $result = ['count' => $count, 'citations' => []];

        if (!empty($settings['showList']) && $count > 0) {
            $citations = $this->search('REF("' . $entry['eid'] . '")', $apiKey);
            $entries = is_array($citations) ? $citations['search-results']['entry'] ?? null : null;
            foreach (is_array($entries) ? $entries : [] as $citation) {
                if (is_array($citation) && empty($citation['error'])) {
                    $result['citations'][] = $this->mapScopusCitationResult($citation);
                }
            }
        }

        return $result;
    }

    /**
     * The API key goes into the X-ELS-APIKey header, not into the URL
     * (https://dev.elsevier.com/tecdoc_api_authentication.html).
     *
     * @return array|string The decoded response, or an error code
     */
    private function search(string $query, string $apiKey, string $fields = ''): array|string
    {
        $body = $this->http->get(
            'Scopus',
            self::SCOPUS_API_URL . '?query=' . rawurlencode($query) . $fields,
            ['Accept' => 'application/json', 'X-ELS-APIKey' => $apiKey]
        );
        if ($body === null) {
            return self::ERROR_REQUEST_FAILED;
        }

        $data = json_decode($body, true);
        return is_array($data) ? $data : self::ERROR_INVALID_RESPONSE;
    }

    private function mapScopusCitationResult(array $citation): array
    {
        $text = fn (string $key): string => is_scalar($citation[$key] ?? null) ? CitationText::plain((string) $citation[$key]) : '';

        return [
            'title' => $text('dc:title'),
            'doi' => $text('prism:doi'),
            'authors' => $text('dc:creator'),
            'year' => $text('prism:coverDate'),
            'journal' => $text('prism:publicationName'),
            'volume' => $text('prism:volume'),
            'issue' => $text('prism:issueIdentifier'),
            'pages' => $text('prism:pageRange'),
            'type' => $text('subtypeDescription'),
            'source' => 'scopus',
        ];
    }
}
