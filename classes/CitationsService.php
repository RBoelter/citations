<?php

namespace APP\plugins\generic\citations\classes;

use APP\plugins\generic\citations\classes\processor\CitationsProcessorInterface;
use Illuminate\Contracts\Cache\Repository;

/**
 * Collects the citations of one article from the configured services and
 * caches the result.
 *
 * Every article page asks for its citations, and the services are slow and
 * rate-limited (the journal's Scopus key has a quota), so a result is kept for
 * a day. A result in which a service failed is kept for a short time only, so
 * the service is asked again soon but not on every page view.
 */
class CitationsService
{
    public const SUCCESS_TTL = 86400;
    public const FAILURE_TTL = 900;

    private const PROVIDERS = ['all', 'scopus', 'crossref'];

    /** Errors after which asking again soon may give a different answer. */
    private const TRANSIENT_ERRORS = [
        CitationsProcessorInterface::ERROR_REQUEST_FAILED,
        CitationsProcessorInterface::ERROR_INVALID_RESPONSE,
    ];

    /**
     * @param array<string, CitationsProcessorInterface> $processors Keyed crossref, scopus and europepmc
     */
    public function __construct(private array $processors, private Repository $cache)
    {
    }

    /**
     * The citations of one article, from the cache when possible. The cache
     * key contains a hash of the DOI and the settings, so a change of either
     * takes effect at once.
     */
    public function citations(int $contextId, int $submissionId, string $doi, array $settings): array
    {
        $key = 'citations:' . $contextId . ':' . $submissionId . ':' . sha1(json_encode([$doi, $settings]));
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        $result = $this->collect($doi, $settings);
        $this->cache->put($key, $result, $this->hasTransientError($result) ? self::FAILURE_TTL : self::SUCCESS_TTL);

        return $result;
    }

    /**
     * Asks every configured service, without the cache.
     */
    public function collect(string $doi, array $settings): array
    {
        $provider = in_array($settings['provider'] ?? null, self::PROVIDERS, true) ? $settings['provider'] : 'all';

        $result = [];
        if ($provider === 'all' || $provider === 'crossref') {
            $result['crossref'] = $this->processors['crossref']->process($doi, $settings);
        }
        if ($provider === 'all' || $provider === 'scopus') {
            $result['scopus'] = $this->processors['scopus']->process($doi, $settings);
        }
        if (!empty($settings['showPmc'])) {
            $result['europepmc'] = $this->processors['europepmc']->process($doi, $settings);
        }
        if (!empty($settings['showGoogle'])) {
            $result['google'] = true;
        }

        if (!empty($result['crossref']['citations']) && !empty($result['scopus']['citations'])) {
            $result['scopus']['citations'] = $this->removeDoubletsFromScopus($result['crossref']['citations'], $result['scopus']['citations']);
        }

        // "Enable total number of citations" unticked: no service shows a number.
        if (empty($settings['showTotal'])) {
            foreach ($result as $name => $entry) {
                if (is_array($entry)) {
                    unset($result[$name]['count']);
                }
            }
        }

        return $result;
    }

    private function hasTransientError(array $result): bool
    {
        foreach ($result as $entry) {
            if (is_array($entry) && in_array($entry['error'] ?? null, self::TRANSIENT_ERRORS, true)) {
                return true;
            }
        }
        return false;
    }

    /** checks if the doi of a scopus citation is already in the crossref citations and removes it if so
     * @param array $crossrefCitations The Crossref citations
     * @param array $scopusCitations The Scopus citations
     *
     * @return array The Scopus citations without doublets
     */
    private function removeDoubletsFromScopus(array $crossrefCitations, array $scopusCitations): array
    {
        $crossrefDois = [];
        foreach ($crossrefCitations as $crossrefCitation) {
            if (!empty($crossrefCitation['doi'])) {
                $crossrefDois[strtolower(trim($crossrefCitation['doi']))] = true;
            }
        }

        return array_values(array_filter(
            $scopusCitations,
            fn (array $scopusCitation): bool => empty($scopusCitation['doi'])
                || !isset($crossrefDois[strtolower(trim($scopusCitation['doi']))])
        ));
    }
}
