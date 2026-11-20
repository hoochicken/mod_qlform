<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Captcha\Captcha;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use QlformNamespace\Module\Qlform\Site\Helper\FormProcessor;

\defined('_JEXEC') or die;

/** @var Registry $params */
/** @var \Joomla\CMS\Form\Form $objForm */
/** @var stdClass $module */
/** @var bool $boolFieldModuleId */
/** @var FormProcessor $objHelper */
/** @var bool $boolShowCaptcha */
/** @var Captcha|null $objCaptcha */
/** @var int $numModuleId */
/** @var array|null $array_posts */

$isAjax = 1 === (int) $params->get('ajax', 0);
$labelsWithin = 1 === (int) $params->get('stylesLabelswithin', 0);
$hasUpload = 1 === (int) $params->get('fileupload_enabled', 0) || 1 === (int) $params->get('fileemail_enabled', 0);
$formClass = trim($params->get('formclass', '') . ' form-validate');
$onclick = (1 === (int) $params->get('formBehaviourBeforeSendUse', 0)) ? 'qlformBeforeSend_' . $module->id . '(' . $module->id . ')' : '';

/**
 * label of a field, [{ and }] can be used for html within labels: {{a href="..."}}link{{/a}}
 */
$renderLabel = static function (FormField $field, string $class): string {
    $label = preg_replace('/class="/', 'class="' . $class . ' ', $field->label, 1, $count);
    if (0 === $count) {
        $label = preg_replace('/<label /', '<label class="' . $class . '" ', $label, 1);
    }
    return str_replace(['{{', '}}'], ['<', '>'], $label);
};

/** labels are shown always for these, even with "labels within fields" */
$alwaysLabelled = static fn (FormField $field): bool => $objHelper->formControl . '_sendcopy' === trim($field->id)
    || in_array(strtolower($field->type), ['spacer', 'checkboxes', 'checkbox', 'list', 'radio'], true);
?>
<form method="post" action="<?= Text::_(htmlspecialchars((string) $params->get('action', ''))); ?>"
      id="mod_qlform_<?= $module->id; ?>"
      class="<?= htmlspecialchars($formClass); ?>"<?= $hasUpload ? ' enctype="multipart/form-data"' : ''; ?>>
    <?php if (1 === (int) $params->get('addPostToForm') && is_array($array_posts ?? null)) : ?>
        <?php foreach ($array_posts as $k => $v) : ?>
            <input type="hidden" name="former[<?= htmlspecialchars((string) $k); ?>]" value="<?= str_replace('"', '', (string) $v); ?>"/>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if (1 === (int) $params->get('honeypot', 0)) : ?>
        <div hidden aria-hidden="true" style="display:none;">
            <input name="JabBerwOcky" type="text" value="" tabindex="-1" autocomplete="off"/>
        </div>
    <?php endif; ?>
    <?php if ($isAjax) : ?>
        <input name="qlformAjax" type="hidden" value="1"/>
    <?php endif; ?>
    <input name="formSent" type="hidden" value="1"/>

    <?php foreach ($objForm->getFieldsets() as $fieldset) : ?>
        <fieldset id="<?= htmlspecialchars($fieldset->name); ?>" class="mb-3<?= isset($fieldset->class) ? ' ' . htmlspecialchars($fieldset->class) : ''; ?>">
            <?php if (!empty($fieldset->label)) : ?>
                <legend id="legend<?= htmlspecialchars($fieldset->name); ?>"><?= Text::_($fieldset->label); ?></legend>
            <?php endif; ?>
            <?php foreach ($objForm->getFieldset($fieldset->name) as $field) : ?>
                <?php if ($field->hidden && str_contains($field->input, 'MAX_FILE_SIZE')) : ?>
                    <?= $field->value; ?><input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) $params->get('fileupload_maxfilesize', 0); ?>"/>
                <?php elseif ($field->hidden) : ?>
                    <?= $field->input; ?>
                <?php elseif ('checkbox' === strtolower($field->type)) : ?>
                    <?php /* bootstrap 5: label next to the checkbox, inside .form-check */ ?>
                    <div class="mb-3 control-group <?= $field->id; ?> labelled <?= $field->class; ?>">
                        <div class="controls <?= $field->id; ?>">
                            <?= preg_replace('#</div>\s*$#', $renderLabel($field, 'form-check-label') . '</div>', trim($field->input), 1); ?>
                        </div>
                    </div>
                <?php else : ?>
                    <div class="mb-3 control-group <?= $field->id; ?> <?= $labelsWithin ? 'notlabelled' : 'labelled'; ?> <?= $field->class; ?>">
                        <?php if (!$labelsWithin || $alwaysLabelled($field)) : ?>
                            <?= $renderLabel($field, 'form-label'); ?>
                        <?php endif; ?>
                        <div class="controls <?= $field->id; ?>">
                            <?= $field->input; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </fieldset>
    <?php endforeach; ?>

    <?php if ($boolShowCaptcha && $objCaptcha instanceof Captcha) : ?>
        <?php require ModuleHelper::getLayoutPath('mod_qlform', 'default_captcha'); ?>
    <?php endif; ?>

    <div class="submit control-group mb-3">
        <div class="controls">
            <button class="btn btn-primary submit<?= $isAjax ? ' ajax' : ''; ?>"<?= $onclick ? ' onclick="' . $onclick . '"' : ''; ?> type="submit"><?= htmlspecialchars(Text::_((string) $params->get('submit'))); ?></button>
        </div>
    </div>
    <?php if ($boolFieldModuleId || $isAjax) : ?>
        <input type="hidden" value="<?= $numModuleId; ?>" name="moduleId"/>
    <?php endif; ?>
</form>
