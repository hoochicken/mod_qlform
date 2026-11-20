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
 * Textarea for the form xml (written with [ and ] instead of < and >)
 */
class XmlField extends FormField
{
    protected $type = 'Xml';

    protected function getInput(): string
    {
        return '<textarea class="form-control" style="width:100%;min-height:400px;font-family:monospace;" name="' . $this->name . '" id="' . $this->id . '">'
            . htmlspecialchars((string)$this->value, ENT_COMPAT, 'UTF-8')
            . '</textarea>';
    }
}
