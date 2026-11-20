<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Checks requirements for file upload (php fileinfo, plugin qlformuploader)
 */
class FileuploadField extends FormField
{
    protected $type = 'Fileupload';

    protected function getInput(): string
    {
        $app = Factory::getApplication();
        $tmpInfo = Text::sprintf('MOD_QLFORM_MSG_YOURTMPFOLDERIS', $app->get('tmp_path'), JPATH_BASE);

        $uploadEnabled = (int)$this->form->getValue('fileupload_enabled', 'params', 0);
        $emailEnabled = (int)$this->form->getValue('fileemail_enabled', 'params', 0);

        /* if deactivated anyway => no checking */
        if (0 === $uploadEnabled && 0 === $emailEnabled) {
            return $tmpInfo;
        }

        $errors = [];
        if (!extension_loaded('fileinfo')) {
            $errors[] = [Text::_('MOD_QLFORM_MSG_PHPEXTENSIONFILEINFONOTLOADED'), 'notice'];
        }

        $plugin = $this->getPluginQlformuploader();
        if (null === $plugin) {
            $errors[] = [Text::_('MOD_QLFORM_MSG_PLGQLFORMREQUIRED'), 'warning'];
        }
        if (null === $plugin || 1 !== (int)$plugin->enabled) {
            $errors[] = [Text::_('MOD_QLFORM_MSG_PLGQLFORMTOBEENABLED'), 'warning'];
        }

        foreach ($errors as $error) {
            $app->enqueueMessage($error[0], $error[1]);
        }
        if (null === $plugin) {
            $tmpInfo = Text::_('MOD_QLFORM_FILEUPLOADCOMMENT') . '<br />' . $tmpInfo;
        }
        return $tmpInfo;
    }

    private function getPluginQlformuploader(): ?object
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['extension_id', 'enabled']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('qlformuploader'));
        return $db->setQuery($query)->loadObject() ?: null;
    }
}
