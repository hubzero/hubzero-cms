<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

use Hubzero\Facades\Lang;
use Hubzero\Facades\Route;

// no direct access
defined('_HZEXEC_') or die();

/**
 * What this template is given.
 *
 * @var \Modules\Mygroups\Mygroups $this
 */

/**
 * Set by the code that includes this file.
 *
 * @var mixed $group
 * @var mixed $status
 */
?>
<li class="group<?php echo $group->published == 2 ? ' archived' : ''; ?>">
    <?php
    $linkUrl = Route::url('index.php?option=com_groups&cn=' . $group->cn);
    ?>
    <a href="<?= $linkUrl ?>"><?= $this->escape(stripslashes((string) $group->description)) ?></a>
    <span><span
        class="<?= $status ?> status"><?= Lang::txt('MOD_MYGROUPS_STATUS_' . strtoupper($status)) ?></span></span>
    <?php if (!$group->approved) : ?>
        <span class="status pending-approval"><?php echo Lang::txt('MOD_MYGROUPS_GROUP_STATUS_PENDING'); ?></span>
    <?php endif; ?>
    <?php if ($group->published == 2) : ?>
        <span class="status archived"><?php echo Lang::txt('MOD_MYGROUPS_GROUP_STATUS_ARCHIVED'); ?></span>
    <?php endif; ?>
    <?php if ($group->regconfirmed && !$group->registered) : ?>
        <span class="actions">
            <button type="submit" form="hz-post-action"
                formaction="<?= Route::url('index.php?option=com_groups&cn=' . $group->cn . '&task=accept') ?>"
                class="action-accept">
                <?php echo Lang::txt('MOD_MYGROUPS_ACTION_ACCEPT'); ?>
            </button>
            <button type="submit" form="hz-post-action"
                formaction="<?= Route::url('index.php?option=com_groups&cn=' . $group->cn . '&task=cancel') ?>"
                class="action-cancel">
                <?php echo Lang::txt('MOD_MYGROUPS_ACTION_DECLINE'); ?>
            </button>
        </span>
    <?php endif; ?>
</li>
