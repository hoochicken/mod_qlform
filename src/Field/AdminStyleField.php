<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Field;

use Joomla\CMS\Form\FormField;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Hidden admin style switch
 * (the former admin stylesheets adminBasic.css/adminPro.css were removed from the extension long ago,
 * so no stylesheet is loaded any more)
 */
class AdminStyleField extends FormField
{
    protected $type = 'AdminStyle';

    protected function getInput(): string
    {
        return '<input type="hidden" id="' . $this->id . '" name="' . $this->name . '" value="' . htmlspecialchars((string)$this->value, ENT_COMPAT, 'UTF-8') . '"/>';
    }
}
