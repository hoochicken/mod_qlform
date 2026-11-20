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

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Displays overview of functionalities used by this module
 * and warns about missing custom class files
 */
class FunctionalityField extends FormField
{
    protected $type = 'Functionality';

    protected function getInput(): string
    {
        $arr_actions = [
            'fileemail_enabled' => false,
            'fileupload_enabled' => false,
            'todoEmail' => false,
            'todoDatabase' => false,
            'todoDatabaseExternal' => false,
            'todoJmessage' => false,
            'todoSomethingElse' => 'modQlformSomethingElse',
            'todoSomethingCompletelyDifferent' => 'modQlformSomethingCompletelyDifferent',
            'validate' => 'modQlformValidation',
            'processData' => 'modQlformPreprocessData',
        ];
        $used = [];
        $filesNeeded = [];
        foreach ($arr_actions as $k => $v) {
            $value = (int)$this->form->getValue($k, 'params', 0);
            $active = ('validate' !== $k && 1 === $value) || ('validate' === $k && in_array($value, [2, 3], true));
            if (!$active) {
                continue;
            }
            $used[] = Text::_('MOD_QLFORM_' . strtoupper(str_replace('_enabled', '', $k)) . '_LABEL');
            if (false === $v) {
                continue;
            }
            $file = 'modules/mod_qlform/php/classes/' . $v . '.php';
            if (!file_exists(JPATH_ROOT . '/' . $file)) {
                $filesNeeded[$k] = $file;
            }
        }
        foreach ($filesNeeded as $k => $v) {
            Factory::getApplication()->enqueueMessage(Text::sprintf('MOD_QLFORM_MSG_FUNCTIONALITY_FILESNEEDED', $k, $v), 'error');
        }
        if (0 === count($used)) {
            return Text::_('MOD_QLFORM_FUNCTIONALITY_UNUSED');
        }
        $strUl = '<ul>';
        foreach ($used as $v) {
            $strUl .= '<li>' . $v . '</li>';
        }
        $strUl .= '</ul>';
        return sprintf(Text::_('MOD_QLFORM_FUNCTIONALITY_USAGES'), count($used), $strUl);
    }
}
