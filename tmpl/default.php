<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Helper\ModuleHelper;

\defined('_JEXEC') or die;

/** @var \Joomla\CMS\Form\Form|false $objForm */
/** @var \Joomla\Registry\Registry $params */
/** @var stdClass $module */
/** @var string $messages */
/** @var bool $validated */

$sfx = htmlspecialchars((string) $params->get('moduleclass_sfx', ''));
$messageType = (int) $params->get('messageType');
$isAjax = 1 === (int) $params->get('ajax', 0);
$showMessages = $isAjax || ((1 === $messageType || 3 === $messageType) && '' !== $messages);
$showForm = 1 !== (int) $params->get('hideform') || !$validated;
?>
<div class="qlformContainer qlform<?= $sfx; ?>">
    <span hidden>{emailcloak=off}</span>
    <?php require ModuleHelper::getLayoutPath('mod_qlform', 'default_copyright'); ?>
    <?php if ($showMessages) : ?>
        <?php require ModuleHelper::getLayoutPath('mod_qlform', 'default_message'); ?>
    <?php endif; ?>
    <?php if ($showForm) : ?>
        <?php if ('1' === (string) $params->get('showpretext', '0')) : ?>
            <?php require ModuleHelper::getLayoutPath('mod_qlform', 'default_pretext'); ?>
        <?php endif; ?>
        <?php if (is_object($objForm)) : ?>
            <?php require ModuleHelper::getLayoutPath('mod_qlform', 'default_form'); ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (1 === (int) $params->get('backbool')) : ?>
        <?php require ModuleHelper::getLayoutPath('mod_qlform', 'default_back'); ?>
    <?php endif; ?>
    <?php if (1 === (int) $params->get('authorbool')) : ?>
        <?php require ModuleHelper::getLayoutPath('mod_qlform', 'default_author'); ?>
    <?php endif; ?>
</div>
