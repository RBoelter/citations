<?php

namespace APP\plugins\generic\citations\classes;

use APP\plugins\generic\citations\classes\client\CitationsHttpClient;
use APP\plugins\generic\citations\classes\processor\CitationsProcessorInterface;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Collects the citations of one article from the configured services and
 * caches the result.
 *
 * Every article page asks for its citations, and the services are slow and
 * rate-limited (the journal's Scopus key has a quota), so a result is kept for
 * a day. A result in which a service failed is fresh for a short time only, so
 * the service is asked again soon but not on every page view.
 */
class CitationsService
{
    /** How long a result is fresh */
    public const SUCCESS_TTL = 86400;

    /** How long a result in which a service failed is fresh */
    public const FAILURE_TTL = 900;

    /** How long a result is kept after it went stale, to be shown while it is refreshed */
    public const KEEP_TTL = 7 * 86400;

    /**
     * How long one request may refresh a result before another one may start:
     * longer than the slowest refresh, four requests in a row (Crossref, two
     * for Scopus, Europe PMC) that each run into the client's timeouts.
     */
    public const REFRESH_LOCK_TTL = 4 * (CitationsHttpClient::CONNECT_TIMEOUT + CitationsHttpClient::TIMEOUT);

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
     * The citations of one article as sent to the browser, from the cache when
     * possible. The cache key contains a hash of the DOI and the settings, so a
     * change of either takes effect at once.
     *
     * Only one request at a time asks the services for an article. Requests
     * that arrive meanwhile get the stale result, or nothing while there is
     * none yet, so many readers of one article never multiply the requests.
     */
    public function citations(int $contextId, int $submissionId, string $doi, array $settings): array
    {
        $key = 'citations:' . $contextId . ':' . $submissionId . ':'
            . sha1(json_encode([$doi, $settings], JSON_INVALID_UTF8_SUBSTITUTE));
        $now = Carbon::now()->getTimestamp();

        $entry = $this->cache->get($key);
        $stale = null;
        if (is_array($entry) && is_array($entry['result'] ?? null) && is_int($entry['freshUntil'] ?? null)) {
            if ($entry['freshUntil'] > $now) {
                return $this->withoutDoublets($entry['result']);
            }
            $stale = $entry['result'];
        }

        $lock = $key . ':refreshing';
        if (!$this->lock($lock)) {
            return $this->withoutDoublets($stale ?? []);
        }

        try {
            $result = $this->collect($doi, $settings);
            $ttl = $this->hasTransientError($result) ? self::FAILURE_TTL : self::SUCCESS_TTL;
            // Cached with every service's full list: a list kept from an
            // earlier answer has to be compared with the current lists.
            $kept = $this->keepLastAnswers($result, $stale ?? []);
            $this->cache->put($key, ['result' => $kept, 'freshUntil' => $now + $ttl], self::KEEP_TTL);
        } finally {
            $this->cache->forget($lock);
        }

        return $this->withoutDoublets($kept);
    }

    /**
     * Takes the refresh lock of one result. A refresh that dies before its
     * finally block (fatal error, killed worker) leaves the lock behind until
     * it expires, but OJS 3.4's opcache store lets add() fail on an expired
     * item until get() has read and removed it, so the lock is read first.
     */
    private function lock(string $lock): bool
    {
        if ($this->cache->get($lock) !== null) {
            return false;
        }
        return $this->cache->add($lock, true, self::REFRESH_LOCK_TTL);
    }

    /**
     * Drops the error entries, which only tell the reader's browser which
     * services are configured. A service that failed for the moment keeps its
     * last good answer, with the new count when only its list failed.
     */
    private function keepLastAnswers(array $result, array $stale): array
    {
        foreach ($result as $name => $entry) {
            if (!is_array($entry) || !isset($entry['error'])) {
                continue;
            }
            $transient = in_array($entry['error'], self::TRANSIENT_ERRORS, true);
            $count = array_intersect_key($entry, ['count' => true]);
            if ($transient && isset($stale[$name])) {
                $result[$name] = array_replace($stale[$name], $count);
            } elseif ($count !== []) {
                $result[$name] = $count + ['citations' => []];
            } else {
                unset($result[$name]);
            }
        }
        return $result;
    }

    /** A work that Crossref lists is left out of the Scopus list. */
    private function withoutDoublets(array $result): array
    {
        if (!empty($result['crossref']['citations']) && !empty($result['scopus']['citations'])) {
            $result['scopus']['citations'] = $this->removeDoubletsFromScopus($result['crossref']['citations'], $result['scopus']['citations']);
        }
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
