<?php

namespace APP\plugins\generic\citations\classes\client;

use Closure;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * Fetches a response body from one of the citation services.
 *
 * Crossref only accepts its credentials in the query string, so a request URL
 * can carry a password. Neither the URL nor an exception message (Guzzle puts
 * the full URL into it) is ever logged: a failure is reported with the service
 * name and the HTTP status or exception class only.
 */
class CitationsHttpClient
{
    public const CONNECT_TIMEOUT = 5;

    /**
     * Generous on purpose: Europe PMC's REF search took between 0.1 and 32
     * seconds for the same query (measured 2026-12-04). The request comes
     * from the browser asynchronously and its result is cached, so a slow
     * answer delays only the citation badges, and only for the first visitor.
     */
    public const TIMEOUT = 45;

    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param callable(string): void $log Receives one line per failed request
     */
    public function __construct(private ClientInterface $client, callable $log)
    {
        $this->log = Closure::fromCallable($log);
    }

    /**
     * @param string $service Name of the service, used in the log line
     * @param array<string, string> $headers
     *
     * @return ?string The response body, or null when the request failed or the
     *                 service did not answer with HTTP 200
     */
    public function get(string $service, string $url, array $headers = []): ?string
    {
        try {
            $response = $this->client->request('GET', $url, [
                'headers' => $headers + ['Cache-Control' => 'no-cache'],
                'connect_timeout' => self::CONNECT_TIMEOUT,
                'timeout' => self::TIMEOUT,
            ]);
        } catch (RequestException $e) {
            $status = $e->getResponse()?->getStatusCode();
            ($this->log)($service . ' request failed: ' . ($status !== null ? 'HTTP ' . $status : get_class($e)));
            return null;
        } catch (GuzzleException $e) {
            ($this->log)($service . ' request failed: ' . get_class($e));
            return null;
        }

        if ($response->getStatusCode() !== 200) {
            ($this->log)($service . ' request failed: HTTP ' . $response->getStatusCode());
            return null;
        }

        return (string) $response->getBody();
    }
}
