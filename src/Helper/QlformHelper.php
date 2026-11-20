<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Helper;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Captcha\Captcha;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Response\JsonResponse;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Module helper, created by Joomla's HelperFactory (Dispatcher and com_ajax).
 *
 * Contains the request flow that formerly lived in mod_qlform.php.
 * The actual form/mail/database work is done by QlformProcessor.
 */
class QlformHelper implements DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /**
     * com_ajax entry point:
     * index.php?option=com_ajax&module=qlform&method=recieveQlform&format=json
     *
     * Outputs a JsonResponse and closes the application (the JavaScript
     * expects the JsonResponse structure incl. "message" at top level).
     *
     * @return void
     */
    public function recieveQlformAjax(): void
    {
        $app = Factory::getApplication();
        $moduleId = $app->getInput()->getInt('moduleId', 0);
        $module = $this->getModule($moduleId, $app);

        if (null === $module) {
            echo new JsonResponse(['messages' => [], 'moduleId' => $moduleId], Text::_('MOD_QLFORM_MSG_MODULE_NOT_FOUND'), true);
            $app->close();
            return;
        }

        $params = new Registry($module->params);
        $module->params = $params;

        $layoutData = $this->process($module, $params, $app, true);

        $arrReturn = array_column($layoutData['objHelper']->arrMessages, 'str');
        echo  new JsonResponse(['messages' => $arrReturn, 'moduleId' => (int)$module->id], implode('. ', $arrReturn), !$layoutData['validated']);
        $app->close();
    }

    /**
     * Load a published qlform module the current user is allowed to see
     *
     * @param int $moduleId
     * @param CMSApplicationInterface $app
     * @return \stdClass|null
     */
    private function getModule(int $moduleId, CMSApplicationInterface $app): ?\stdClass
    {
        if (0 >= $moduleId) {
            return null;
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('module') . ' = ' . $db->quote('mod_qlform'))
            ->where($db->quoteName('published') . ' = 1')
            ->whereIn($db->quoteName('access'), $app->getIdentity()->getAuthorisedViewLevels())
            ->bind(':id', $moduleId, ParameterType::INTEGER);
        $module = $db->setQuery($query)->loadObject();
        return $module ?: null;
    }

    /**
     * Process the module: build form, validate & handle a sent form,
     * returns the variables for the layout.
     *
     * @param \stdClass $module
     * @param Registry $params
     * @param CMSApplicationInterface $app
     * @param bool $ajax
     * @return array
     */
    public function process(\stdClass $module, Registry $params, CMSApplicationInterface $app, bool $ajax = false): array
    {
        QlformProcessor::loadCustomClasses();

        $input = $app->getInput();
        $post = $input->post;

        $objHelper = new QlformProcessor($params, $module, $this->getDatabase());
        $objHelper->formControl = (string)$params->get('formControl', 'jform');

        $validated = false;
        $objForm = null;
        $objCaptcha = null;
        $data = [];
        $array_posts = null;
        $numModuleId = (int)$module->id;
        $boolShowCaptcha = false;
        $boolFieldModuleId = (bool)$params->get('fieldModuleId');

        try {
            if ($params->get('smtpCheck', false)) {
                $objHelper->checkSmtp();
            }

            $boolShowCaptcha = (bool)$objHelper->captchaDefault();

            if ($params->get('bootstrap', 0)) {
                HTMLHelper::_('bootstrap.framework');
            }

            if (!$ajax) {
                $objHelper->addStyles();
                $objHelper->addScript();
            }

            // Xml: getting xml string from params
            $strXmlRaw = (string)$params->get('xml', '');
            $strXml = $objHelper->transformText($strXmlRaw);

            // add additional fields like user id, module id etc.
            $objHelper->createAdditionalFields();
            if (0 < count($objHelper->arrFields)) {
                $strXml = $objHelper->addFieldsToXml($strXml, $objHelper->arrFields, 'additionalFields');
            }

            // transform xml to Joomla! form object
            $objForm = $objHelper->getForm($strXml, $numModuleId);
            $objHelper->addRulePaths($objHelper->cleanArrayByString((string)$params->get('additional_rule_paths', '')));
            $objHelper->addFieldPaths($objHelper->cleanArrayByString((string)$params->get('additional_field_paths', '')));
            if ($objForm instanceof Form && $params->get('stylesLabelswithin', false)) {
                $objForm = $objHelper->addPlaceholder($objForm);
            }

            // initiate captcha
            if ($boolShowCaptcha) {
                $objCaptcha = $objHelper->getCaptcha();
            }

            // check database connection
            $boolCheckDatabase = false;
            if ($params->get('todoDatabase')) {
                $objHelper->connectToDatabase();
                $boolCheckDatabase = $objHelper->checkDatabase($objHelper->objDatabase, $params->get('databasetable'), $strXml, $params->get('showDatabaseFormError'), $params->get('databaseaddcreated'));
            }

            $boolCheckDatabaseExternal = false;
            $arrParamsDatabaseExternal = [];
            if ($params->get('todoDatabaseExternal')) {
                foreach (['driver', 'host', 'user', 'password', 'database', 'prefix'] as $strAttribute) {
                    $arrParamsDatabaseExternal[$strAttribute] = (string)$params->get('databaseexternal' . $strAttribute, '');
                }
                $objHelper->connectToDatabase($arrParamsDatabaseExternal);
                $boolCheckDatabaseExternal = $objHelper->checkDatabase($objHelper->objDatabaseexternal, $params->get('databaseexternaltable'), $strXml, $params->get('showDatabaseexternalFormError'), $params->get('databaseexternaladdcreated'));
            }

            /* validation server side */
            $formSent = 0 < $post->getInt('formSent', 0);
            $honeypotOk = !$params->get('honeypot', false)
                || ($post->exists('JabBerwOcky') && '' === (string)$post->getString('JabBerwOcky', ''));
            $moduleIdOk = !$boolFieldModuleId
                || ($post->exists('moduleId') && $post->getInt('moduleId', 0) === $numModuleId);

            if ($honeypotOk && $moduleIdOk && $formSent && $objForm instanceof Form) {
                $data = (array)$input->get($objHelper->formControl, [], 'string');
                $objHelper->processData = false;
                if ($params->get('processData', 0)) {
                    $objHelper->initPreprocessing($data, $module, $objForm);
                }
                if ($objHelper->processData) {
                    $data = $objHelper->processFor($data, 'formDataBeforeValidation');
                }
                if ($params->get('captchaadded') && $boolShowCaptcha && $post->exists('captcha')) {
                    $data['captcha'] = $post->get('captcha', null, 'raw');
                }
                $dataToValidate = $data;
                $dataFiles = $input->files->get($objHelper->formControl);
                if (is_array($dataFiles)) {
                    $dataToValidate = array_merge($dataFiles, $dataToValidate);
                }
                if ($objHelper->processData) {
                    $dataToValidate = $objHelper->processFor($dataToValidate, 'formAndFileDataBeforeValidation');
                }
                $validatedForm = $objHelper->validate($dataToValidate);
                $objForm = $objHelper->form;
                $validatedCaptcha = false;
                if ($boolShowCaptcha && $objCaptcha instanceof Captcha) {
                    $validatedCaptcha = $objHelper->checkCaptcha($objCaptcha, $data);
                }
                if ($validatedForm && (!$boolShowCaptcha || $validatedCaptcha)) {
                    $validated = true;
                } else {
                    foreach ($data as $k => $v) {
                        if (is_string($v)) {
                            $data[$k] = strip_tags(html_entity_decode($v));
                        }
                    }
                    if ($objHelper->processData) {
                        $data = $objHelper->processFor($data, 'beforeBindToForm');
                    }
                    $objForm->bind($data);
                    $validated = false;
                }
            }

            if ($params->get('addPostToForm', 0)) {
                $array_posts = [];
                if ($post->exists($objHelper->formControl)) {
                    $array_posts[$objHelper->formControl] = $objHelper->subarrayToJson($post->get($objHelper->formControl, [], 'array'));
                }
                if ($post->exists('former')) {
                    $array_posts['former'] = $objHelper->subarrayToJson($post->get('former', [], 'array'));
                }
                $array_posts = $objHelper->stripQuotesInArrayValue($array_posts);
                $array_posts = $objHelper->mergeSubarrays($array_posts, 'former', $objHelper->formControl);
                if (is_array($array_posts)) {
                    $data = array_merge($data, $array_posts);
                }
            }

            if ($validated) {
                $this->handleValidatedData($objHelper, $params, $module, $objForm, $app, $data, $dataToValidate ?? [], $ajax, $boolCheckDatabase, $boolCheckDatabaseExternal, $arrParamsDatabaseExternal);
            }

            if (!$ajax) {
                /* Display messages */
                $dataForMessages = $objHelper->processData
                    ? $objHelper->processFor($data, 'message')
                    : [];
                $objHelper->prepareMessages((array)$dataForMessages);
            }
        } catch (\Throwable $e) {
            $objHelper->arrMessages[] = ['str' => $e->getMessage()];
        }

        $messages = (0 < count($objHelper->arrMessages))
            ? $objHelper->displayMessages($params->get('messageType'))
            : '';

        return [
            'objHelper' => $objHelper,
            'objForm' => $objForm,
            'objCaptcha' => $objCaptcha,
            'validated' => $validated,
            'messages' => (string)$messages,
            'numModuleId' => $numModuleId,
            'boolShowCaptcha' => $boolShowCaptcha,
            'boolFieldModuleId' => $boolFieldModuleId,
            'array_posts' => $array_posts,
            'data' => $data,
        ];
    }

    /**
     * Everything that happens after a successful validation:
     * file upload, e-mail, database, jmessage, custom actions, send copy, redirect
     */
    private function handleValidatedData(QlformProcessor $objHelper, Registry $params, \stdClass $module, $objForm, CMSApplicationInterface $app, array &$data, array $dataToValidate, bool $ajax, bool $boolCheckDatabase, bool $boolCheckDatabaseExternal, array $arrParamsDatabaseExternal): void
    {
        $input = $app->getInput();

        /* FILE_UPLOAD */
        $objHelper->files = $input->files->get($objHelper->formControl);
        if (($params->get('fileupload_enabled', 0) || $params->get('fileemail_enabled', 0))
            && is_array($objHelper->files) && 0 < count($objHelper->files)
            && $objHelper->checkPlgQlformuploaderExists()) {
            $objHelper->loadPlgQlformuploaderFiler();
            foreach ($objHelper->files as $k => $v) {
                $objHelper->files[$k]['current'] = $objHelper->files[$k]['tmp_name'];
                $objHelper->files[$k]['fieldname'] = $k;
            }
            $objHelper->checkFiles();

            if ($params->get('fileupload_enabled')) {
                $objHelper->saveFiles();
                $data['filesUploaded'] = $objHelper->getFilesUploadedData();
                $data['hyperlinks'] = implode('<br />', array_column($data['filesUploaded'], 'hyperlink'));
                $data['links'] = implode('<br />', array_column($data['filesUploaded'], 'link'));
            }
        }

        if ($params->get('server_data')) {
            $data['server'] = $objHelper->getServerData($params->get('server_data_ip_anonymize'));
            if ($params->get('server_data_jsonify')) {
                $data['server'] = json_encode($data['server']);
            }
        }

        if ($params->get('show_data_sent')) {
            $objHelper->arrMessages[] = ['str' => '<strong>' . Text::_('MOD_QLFORM_SHOWDATASENT_LABEL') . '</strong><br />' . $objHelper->dump($data)];
        }
        $dataForEmail = $objHelper->isRemoveCaptchaFromData()
            ? $objHelper->removeCaptchaFromData($data)
            : $data;
        $dataJsonified = $objHelper->subarrayToJson($dataForEmail);

        /* E-MAIL */
        if ($params->get('todoEmail')) {
            if ($objHelper->processData) {
                $dataJsonified = $objHelper->processFor($dataJsonified, 'email');
            }
            $objHelper->sendEmails($dataJsonified, $dataToValidate, $objForm, $data);
        }

        $dataJsonified = $objHelper->subarrayToJson($data);
        $dataWithoutServer = $data;
        unset($dataWithoutServer['server']);

        /* DATABASE */
        if ($params->get('todoDatabase') && $boolCheckDatabase) {
            if ($objHelper->processData) {
                $dataJsonified = $objHelper->processFor($dataJsonified, 'database');
            }
            if ($params->get('databaseaddcreated')) {
                $dataJsonified['created'] = date('Y-m-d H:i:s');
            }
            if ($params->get('showDataSavedToDatabase')) {
                $objHelper->arrMessages[] = ['str' => '<strong>' . Text::_('MOD_QLFORM_SHOWDATASAVEDTODATABASE_LABEL') . '</strong><br />' . $objHelper->dump($dataJsonified, 'foreachstring')];
            }
            $objHelper->saveToDatabase($params->get('databasetable'), $dataJsonified, [], $params->get('dbUniqueId'));
        }

        /* DATABASE EXTERNAL */
        if ($params->get('todoDatabaseExternal') && $boolCheckDatabaseExternal) {
            if ($objHelper->processData) {
                $dataJsonified = $objHelper->processFor($dataJsonified, 'databaseExternal');
            }
            if ($params->get('databaseexternaladdcreated')) {
                $dataJsonified['created'] = date('Y-m-d H:i:s');
            }
            if ($params->get('showDataSavedToDatabaseexternal')) {
                $objHelper->arrMessages[] = ['str' => '<strong>' . Text::_('MOD_QLFORM_SHOWDATASAVEDTODATABASE_LABEL') . '</strong><br />' . $objHelper->dump($dataJsonified, 'foreachstring')];
            }
            $objHelper->saveToDatabase($params->get('databaseexternaltable'), $dataJsonified, $arrParamsDatabaseExternal, $params->get('dbExternalUniqueId'));
        }

        /* CUSTOM ACTIONS */
        if ($params->get('todoSomethingElse')) {
            if ($objHelper->processData) {
                $data = $objHelper->processFor($data, 'somethingElse');
            }
            $objHelper->doSomethingElse($data, $module, $objForm);
        }
        if ($params->get('todoSomethingCompletelyDifferent')) {
            if ($objHelper->processData) {
                $data = $objHelper->processFor($data, 'completlyDifferent');
            }
            $objHelper->doSomethingCompletelyDifferent($data, $module, $objForm);
        }

        /* JOOMLA MESSAGES */
        if ($params->get('todoJmessage')) {
            $dataJmessage = $objHelper->processData
                ? $objHelper->processFor($data, 'jmessage')
                : $data;
            $objHelper->sendJmessageAll($dataJmessage);
        }

        /* SEND COPY */
        $postForm = $input->post->get($objHelper->formControl, [], 'array');
        $sendcopyField = (string)$params->get('sendcopyfieldname', '');
        if ($params->get('todoSendcopy') && 1 === (int)($postForm['sendcopy'] ?? 0) && !empty($data[$sendcopyField])) {
            if ($objHelper->processData) {
                $dataWithoutServer = $objHelper->processFor($dataWithoutServer, 'sendcopy');
            }
            $dataWithoutServer = $objHelper->subarrayToJson($dataWithoutServer);
            $pretext = (string)$params->get('sendcopypretext', '');
            if ($params->get('sendcopyswitch', false)) {
                $fieldvalue = (string)($data[$params->get('switchsendcopyfieldname', '')] ?? '');
                $pretext = $objHelper->unfoldByPretextSwitch($pretext, $fieldvalue);
            }
            $objHelper->mail((string)$data[$sendcopyField], Text::_('MOD_QLFORM_COPY') . ': ' . Text::_((string)$params->get('emailsubject')), $dataWithoutServer, $objForm, $pretext, (bool)$params->get('sendcopylabels', true), true);
        }

        /* REDIRECT */
        $strLocation = (string)$params->get('location', '');
        if ($params->get('locationbool') && '' !== trim($strLocation)) {
            $app->redirect(Text::_($strLocation));
        }

        /* JS AFTER SEND (non ajax) */
        if (!$ajax && 1 === (int)$params->get('formBehaviourAfterSendUse', 0)) {
            $app->getDocument()->getWebAssetManager()->addInlineScript((string)$params->get('formBehaviourAfterSend', ''));
        }

        $objHelper->arrMessages[] = ['str' => $params->get('message')];
    }
}
