<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Language\Text;
use QlformNamespace\Module\Qlform\Site\Helper\FormProcessor;

\defined('_JEXEC') or die;

/** @var \Joomla\Registry\Registry $params */
/** @var \Joomla\CMS\Captcha\Captcha $objCaptcha */
/** @var FormProcessor $objHelper */
$captchaLabel = (string) $params->get('captchalabel', '');
$captchaDesc = (string) $params->get('captchadesc', '');
?>
<fieldset id="fieldsetCaptcha" class="mb-3">
    <div class="control-group captcha">
        <?php if ('' !== $captchaLabel && 1 !== (int) $params->get('captchaLabelswithin')) : ?>
            <label class="form-label" for="id_captcha"><?= Text::_($captchaLabel); ?></label>
        <?php endif; ?>
        <div class="controls">
            <?= $objCaptcha->display($objHelper->formControl . '[captcha]', 'id_captcha', 'captcha'); ?>
        </div>
        <?php if ('' !== $captchaDesc) : ?>
            <div class="form-text"><?= Text::_($captchaDesc); ?></div>
        <?php endif; ?>
    </div>
</fieldset>
