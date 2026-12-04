<?php

namespace APP\plugins\generic\citations\classes;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\citations\CitationsPlugin;
use PKP\core\JSONMessage;
use PKP\core\PKPRequest;
use PKP\submission\PKPSubmission;

class CitationsHandler extends Handler
{
    public function __construct(private CitationsPlugin $plugin)
    {
        parent::__construct();
    }

    /**
     * Returns the citations of one of the journal's published articles as
     * JSON: <HOST>/index.php/<journal>/citations/get/<submissionId>
     *
     * The DOI is read from the article, never taken from the request. The
     * services are asked with the journal's own credentials, so this endpoint
     * must not query them for an arbitrary DOI.
     *
     * @param array $args The request arguments; the first is the submission id
     * @param PKPRequest $request The request
     *
     * @return JSONMessage The JSON response
     */
    public function get(array $args, PKPRequest $request): JSONMessage
    {
        $context = $request->getContext();
        if ($context === null) {
            return new JSONMessage(false, 'Missing context');
        }

        $submissionId = $args[0] ?? '';
        if (!is_string($submissionId) || !ctype_digit($submissionId)) {
            return new JSONMessage(false, 'Missing submission');
        }

        $submission = Repo::submission()->get((int) $submissionId, $context->getId());
        if ($submission === null
            || (int) $submission->getData('contextId') !== (int) $context->getId()
            || (int) $submission->getData('status') !== PKPSubmission::STATUS_PUBLISHED) {
            return new JSONMessage(false, 'Unknown submission');
        }

        $doi = (string) $submission->getStoredPubId('doi');
        if ($doi === '') {
            return new JSONMessage(false, 'Missing DOI');
        }

        $settings = $this->plugin->getCitationSettings($context->getId());
        if (empty($settings)) {
            return new JSONMessage(false, 'Missing settings');
        }

        $result = $this->plugin->createCitationsService()
            ->citations($context->getId(), $submission->getId(), $doi, $settings);

        return new JSONMessage(true, $result);
    }
}
