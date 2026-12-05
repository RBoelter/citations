<?php

namespace APP\plugins\generic\citations\classes\processor;

/**
 * One citation service.
 *
 * process() returns ['count' => int, 'citations' => list] when the service
 * answered, or ['error' => one of the ERROR_* codes] when it did not. A result
 * without a count is not displayed: a failed or unconfigured service must not
 * show up as "0 citations". When the count arrived but the list request
 * failed, the result has the count, an empty list and the error.
 */
interface CitationsProcessorInterface
{
    /** The service has no credentials in the plugin settings. */
    public const ERROR_NOT_CONFIGURED = 'not_configured';

    /** The request failed (network, timeout, or a status other than 200). */
    public const ERROR_REQUEST_FAILED = 'request_failed';

    /** The service answered with something that could not be read. */
    public const ERROR_INVALID_RESPONSE = 'invalid_response';

    /** The service answered, but does not know the article. */
    public const ERROR_NOT_INDEXED = 'not_indexed';

    public function process(string $doi, array $settings): array;
}
