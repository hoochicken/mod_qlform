<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

/** @var string $messages */
$isEmpty = '' === trim(strip_tags((string) ($messages ?? '')));
?>
<div class="qlform message alert alert-info" role="alert" aria-live="polite"<?= $isEmpty ? ' hidden' : ''; ?>>
    <?= $messages ?? ''; ?>
</div>
