<?php

namespace APP\plugins\generic\citations;

use APP\core\Application;
use APP\plugins\generic\citations\classes\CitationsHandler;
use APP\plugins\generic\citations\classes\CitationsService;
use APP\plugins\generic\citations\classes\client\CitationsHttpClient;
use APP\plugins\generic\citations\classes\form\CitationsSettingsForm;
use APP\plugins\generic\citations\classes\processor\CrossrefProcessor;
use APP\plugins\generic\citations\classes\processor\EuropePmcProcessor;
use APP\plugins\generic\citations\classes\processor\ScopusProcessor;
use APP\template\TemplateManager;
use Exception;
use Illuminate\Support\Facades\Cache;
use PKP\core\JSONMessage;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

class CitationsPlugin extends GenericPlugin
{
    /**
     * @copydoc Plugin::register()
     *
     * @param null|mixed $mainContextId
     *
     * @throws Exception
     */
    public function register($category, $path, $mainContextId = null): bool
    {
        $success = parent::register($category, $path, $mainContextId);
        if (Application::isUnderMaintenance()) {
            return true;
        }
        if ($success && $this->getEnabled($mainContextId)) {
            $request = Application::get()->getRequest();
            $templateMgr = TemplateManager::getManager($request);
            $templateMgr->addStyleSheet(
                'citations',
                $request->getBaseUrl() . '/' . $this->getPluginPath() . '/css/citations.css'
            );
            Hook::add('Templates::Article::Details', [$this, 'citationsContent']);
            Hook::add('Templates::Preprint::Details', [$this, 'citationsContent']);
            Hook::add('LoadHandler', [$this, 'setPageHandler']);
        }
        return $success;
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName(): string
    {
        return __('plugins.generic.citations.title');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription(): string
    {
        return __('plugins.generic.citations.desc');
    }

    /**
     * The stored settings of a journal, or an empty array when the plugin has
     * never been configured there.
     */
    public function getCitationSettings(?int $contextId): array
    {
        if ($contextId === null) {
            return [];
        }
        // json_decode() requires a string; getSetting() returns null before
        // the plugin has ever been configured/saved.
        $settings = json_decode($this->getSetting($contextId, 'settings') ?? '[]', true);
        return is_array($settings) ? $settings : [];
    }

    /**
     * Composition root of the citation services.
     */
    public function createCitationsService(): CitationsService
    {
        $http = new CitationsHttpClient(
            Application::get()->getHttpClient(),
            fn (string $message) => error_log('citations: ' . $message)
        );

        return new CitationsService(
            [
                'crossref' => new CrossrefProcessor($http),
                'scopus' => new ScopusProcessor($http),
                'europepmc' => new EuropePmcProcessor($http),
            ],
            Cache::store()
        );
    }

    public function citationsContent($hookName, $args): void
    {
        $request = Application::get()->getRequest();
        $smarty = & $args[1];
        $submission = $this->getSubmission($smarty);
        $doi = (string) $submission?->getStoredPubId('doi');
        $settings = $this->getCitationSettings($request->getContext()?->getId());
        if ($submission === null || $doi === '' || empty($settings)) {
            return;
        }

        $smarty->assign([
            'citationsImagePath' => $request->getBaseUrl() . '/' . $this->getPluginPath() . '/images/',
            'citationsSubmissionId' => $submission->getId(),
            'citationsDoi' => $doi,
            'citationsMaxHeight' => max(0, (int) ($settings['maxHeight'] ?? 0)),
        ]);
        $smarty->addJavaScript('citations', $request->getBaseUrl() . '/' . $this->getPluginPath() . '/js/citations.js');
        $args[2] .= $smarty->fetch($this->getTemplateResource('citations.tpl'));
    }

    /**
     * Serves the citations page handler. The LoadHandler hook passes the
     * handler by reference in its fourth parameter (OJS 3.4 and 3.5);
     * HANDLER_CLASS was deprecated in 3.4 and throws in 3.5.
     */
    public function setPageHandler($hookName, $params): bool
    {
        $page = & $params[0];
        if ($this->getEnabled() && $page === 'citations') {
            $handler = & $params[3];
            $handler = new CitationsHandler($this);
            return true;
        }
        return false;
    }

    /**
     * @copydoc Plugin::getActions()
     */
    public function getActions($request, $actionArgs): array
    {
        $router = $request->getRouter();
        return array_merge(
            $this->getEnabled() ? [
                new LinkAction(
                    'settings',
                    new AjaxModal(
                        $router->url(
                            $request,
                            null,
                            null,
                            'manage',
                            null,
                            ['verb' => 'settings', 'plugin' => $this->getName(), 'category' => 'generic']
                        ),
                        $this->getDisplayName()
                    ),
                    __('manager.plugins.settings'),
                    null
                ),
            ] : [],
            parent::getActions($request, $actionArgs)
        );
    }

    /**
     * @copydoc Plugin::manage()
     *
     * @throws Exception
     */
    public function manage($args, $request): JSONMessage
    {
        if ($request->getUserVar('verb') === 'settings') {
            $context = $request->getContext();
            $contextId = ($context == null) ? 0 : $context->getId();
            $templateMgr = TemplateManager::getManager($request);
            $templateMgr->registerPlugin('function', 'plugin_url', [$this, 'smartyPluginUrl']);

            $templateMgr->assign('citationsProviderOptions', [
                'all' => 'plugins.generic.citations.options.all',
                'scopus' => 'plugins.generic.citations.options.scopus',
                'crossref' => 'plugins.generic.citations.options.crossref'
            ]);
            $form = new CitationsSettingsForm($this, $contextId);
            if (!$request->getUserVar('save')) {
                $form->initData();
                return new JSONMessage(true, $form->fetch($request));
            }
            $form->readInputData();
            if ($form->validate()) {
                $form->execute();
                return new JSONMessage(true);
            }
        }
        return parent::manage($args, $request);
    }

    private function getSubmission($smarty): ?object
    {
        $application = Application::getName();
        if (str_contains($application, 'ojs')) {
            return $smarty->getTemplateVars('article');
        }
        if (str_contains($application, 'ops')) {
            return $smarty->getTemplateVars('preprint');
        }
        return null;
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\citations\CitationsPlugin', '\CitationsPlugin');
}
