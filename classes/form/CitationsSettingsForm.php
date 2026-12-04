<?php

namespace APP\plugins\generic\citations\classes\form;

use APP\core\Application;
use APP\notification\Notification;
use APP\notification\NotificationManager;
use APP\plugins\generic\citations\CitationsPlugin;
use APP\template\TemplateManager;
use Exception;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;

class CitationsSettingsForm extends Form
{
    public CitationsPlugin $plugin;

    public int $contextId;

    private const PLUGIN_VARS = [
        'provider',
        'showList',
        'showTotal',
        'scopusKey',
        'crossrefUser',
        'crossrefPwd',
        'maxHeight',
        'showGoogle',
        'showPmc'
    ];

    /**
     * Constructor.
     *
     * @copydoc Form::__construct()
     */
    public function __construct(CitationsPlugin $plugin, int $contextId)
    {
        parent::__construct($plugin->getTemplateResource('settings.tpl'));
        $this->plugin = $plugin;
        $this->contextId = $contextId;
        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    /**
     * @copydoc Form::initData()
     *
     * Stored secrets are left out on purpose: they are never sent back to
     * the browser (see StoredSecrets).
     */
    public function initData(): void
    {
        $data = $this->plugin->getCitationSettings($this->getContextId());
        foreach (self::PLUGIN_VARS as $var) {
            if (array_key_exists($var, $data) && !array_key_exists($var, StoredSecrets::FIELDS)) {
                $this->setData($var, $data[$var]);
            }
        }
        parent::initData();
    }

    /**
     * @copydoc Form::readInputData()
     */
    public function readInputData(): void
    {
        $this->readUserVars(array_merge(self::PLUGIN_VARS, array_values(StoredSecrets::FIELDS)));
        parent::readInputData();
    }

    /**
     * @copydoc Form::fetch()
     *
     * @param null|mixed $template
     *
     * @throws Exception
     */
    public function fetch($request, $template = null, $display = false): ?string
    {
        $stored = StoredSecrets::storedFlags($this->plugin->getCitationSettings($this->getContextId()));
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'citationsScopusKeyStored' => $stored['scopusKey'],
            'citationsCrossrefPwdStored' => $stored['crossrefPwd'],
        ]);
        return parent::fetch($request, $template, $display);
    }

    /**
     * @copydoc Form::execute()
     */
    public function execute(...$args)
    {
        $contextId = $this->getContextId();
        $input = [];
        foreach (array_merge(self::PLUGIN_VARS, array_values(StoredSecrets::FIELDS)) as $var) {
            $input[$var] = $this->getData($var);
        }
        $data = StoredSecrets::merge($input, $this->plugin->getCitationSettings($contextId));
        $this->plugin->updateSetting($contextId, 'settings', json_encode($data));

        $notificationMgr = new NotificationManager();
        $notificationMgr->createTrivialNotification(
            Application::get()->getRequest()->getUser()->getId(),
            Notification::NOTIFICATION_TYPE_SUCCESS,
            ['contents' => __('common.changesSaved')]
        );
        return parent::execute(...$args);
    }

    private function getContextId(): int
    {
        return (int) Application::get()->getRequest()->getContext()?->getId();
    }
}
