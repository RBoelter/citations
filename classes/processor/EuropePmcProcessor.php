<?php

namespace APP\plugins\generic\citations\classes\processor;

use APP\plugins\generic\citations\classes\client\CitationsHttpClient;
use SimpleXMLElement;

class EuropePmcProcessor implements CitationsProcessorInterface
{
    /**
     * The query has to be scoped to the REF field (the reference lists of
     * other articles) and the DOI has to be quoted. An unscoped, unquoted
     * DOI is parsed as free text, which matches the article's own record
     * and misses nearly every citing paper - for 10.1371/journal.pmed.0020124
     * that is 17 hits instead of 2490, one of them the article itself.
     *
     * Note this counts only references that carry the DOI, so it stays below
     * Europe PMC's own citedByCount (2490 vs 5054 for the DOI above). That
     * number exists only for articles Europe PMC indexes itself, which many
     * journals are not, so REF is what works for every article - and it is
     * the same query the linked result list in citations.tpl uses, so the
     * badge and the linked page agree.
     *
     * pageSize=1 because only hitCount is read; format=xml so the response
     * shape does not depend on the Accept header being honoured.
     */
    private const PMC_API_URL = 'https://www.ebi.ac.uk/europepmc/webservices/rest/search?query=%s&format=xml&pageSize=1';

    public function __construct(private CitationsHttpClient $http)
    {
    }

    public function process(string $doi, array $settings): array
    {
        if ($doi === '') {
            return ['error' => self::ERROR_NOT_CONFIGURED];
        }
        if (!QuotedTerm::canQuote($doi)) {
            return ['error' => self::ERROR_NOT_INDEXED];
        }

        $url = sprintf(self::PMC_API_URL, rawurlencode(sprintf('REF:"%s"', $doi)));
        $data = $this->http->get('Europe PMC', $url, ['Accept' => 'application/xml']);
        if ($data === null) {
            return ['error' => self::ERROR_REQUEST_FAILED];
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($data, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false || !is_numeric((string) $xml->{'hitCount'})) {
            return ['error' => self::ERROR_INVALID_RESPONSE];
        }

        return ['count' => (int) $xml->{'hitCount'}];
    }
}
