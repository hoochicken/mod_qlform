<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace QlformNamespace\Module\Qlform\Site\Rule;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Form Rule class for the Joomla Platform.
 *
 * @package     Joomla.Platform
 * @subpackage  Form
 * @since       11.1
 */
class FoldernameRule extends FormRule
{
    /**
     * Method to test whether captcha AND ajax are used
     * henerates warinign if both
     *
     * @param SimpleXMLElement $element The SimpleXMLElement object representing the <field /> tag for the form field object.
     * @param mixed $value The form field value to validate.
     * @param null $group The field name group control value. This acts as an array container for the field.
     *                                      For example if the field has name="foo" and the group value is set to "bar" then the
     *                                      full field name would end up being "bar[foo]".
     * @param Registry|null $input An optional Registry object with the entire data set to validate against the entire form.
     * @param Form|null $form The form object for which the field is being tested.
     *
     * @return  boolean  True if the value is valid, false otherwise.
     *
     * @throws \Exception
     * @since   11.1
     */
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        try {
            $inputApp = Factory::getApplication()->getInput();
            $jform = $inputApp->get('jform', [], 'array');
            if (!is_array($jform) || !isset($jform['params'])) {
                throw new \Exception(Text::_('MOD_QLFORM_MSG_FOLDERNAMEINVALID'));
            }
            if (!isset($jform['params']['fileupload_enabled'])) {
                return true;
            }
            if (isset($jform['params']['fileupload_enabled']) && 0 == $jform['params']['fileupload_enabled']) {
                return true;
            }
            if (!preg_match('?[a-zA-Z0-9_\-/]*$?', $value)) {
                throw new \Exception(Text::_('MOD_QLFORM_MSG_FOLDERNAMEINVALID'));
            }

            $destination = $value;
            $destination = str_replace('JPATH_ROOT', JPATH_ROOT, $destination);

            if (!is_dir($destination) && !mkdir($destination, 0755, true) && !is_dir($destination)) {
                throw new \Exception(Text::sprintf('MOD_QLFORM_MSG_FOLDERMKDIRFAILURE', $destination));
            }
            return true;
        } catch (\Exception $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage());
            return false;
        }
    }
}
