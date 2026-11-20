<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Model;

use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\FormModel as BaseFormModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class FormModel extends BaseFormModel
{
    public string $str_xml = '';
    public ?string $form_name = null;
    public string $formControl = 'jform';
    public $form = null;

    /**
     * Method for getting the form from the model.
     *
     * @param array $data Data for the form.
     * @param boolean $loadData True if the form is to load its own data (default case), false if not.
     *
     * @return  mixed  A JForm object on success, false on failure
     *
     * @since   11.1
     */
    public function getForm($data = [], $loadData = true): Form|false
    {
        // Get the form.
        if (empty($this->form_name)) $this->form_name = 'form' . md5((string)rand(0, 1000));
        $form = $this->loadForm($this->form_name, $this->str_xml, ['control' => $this->formControl, 'load_data' => false]);
        if (!$form instanceof Form) return false;
        return $this->form = $form;
    }

    /**
     * Method to check data via jForm->validate
     *
     * @param array $data An array of data (post data) to be validated
     * @return    bool            true on success, false on failure
     * @since    1.6
     */
    public function check(array $data): bool
    {
        $form = $this->getForm();
        if (!$form instanceof Form) return false;
        return true === $form->validate($data) && 0 === count($form->getErrors());
    }

    public function setFormControl(string $str): void
    {
        $this->formControl = $str;
    }
}