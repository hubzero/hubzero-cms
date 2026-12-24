<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

use Hubzero\Facades\Html;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Route;
use Hubzero\Facades\Toolbar;

// No direct access
defined('_HZEXEC_') or die();

/**
 * What this template is given.
 *
 * @var \Hubzero\Component\View&object{failed: mixed, success: mixed} $this
 */

$this->css();

Toolbar::title(Lang::txt('COM_INSTALLER_SUPERGROUPS_HEADER'), 'supergroups');
Toolbar::custom('display', 'back', 'back', 'COM_INSTALLER_SUPERGROUPS_BACK', false);

$link = 'index.php?option=' . $this->option . '&controller=' . $this->controller;
?>

<form action="<?php echo Route::url($link); ?>"
    method="post"
    name="adminForm"
    id="adminForm"
>

    <?php if ($this->success) : ?>
        <table class="adminlist success">
            <thead>
                <tr>
                    <th scope="col"><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_UPDATED'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->success as $item) : ?>
                    <tr>
                        <td>
                            <strong><?php echo $this->escape($item['title']); ?></strong>

                            <?php $this->view('_result')->set('result', $item['result'])->display(); ?>

                            <?php if ($item['migrations']) : ?>
                                <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_MIGRATIONS_RUN'); ?></p>
                                <pre><?php echo $this->escape(implode("\n", $item['migrations'])); ?></pre>
                            <?php endif; ?>

                            <?php if (!empty($item['notice'])) : ?>
                                <p class="warning"><?php echo $item['notice']; ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php
    $this->view('_failed')
        ->set('failed', $this->failed)
        ->set('heading', 'COM_INSTALLER_SUPERGROUPS_UPDATE_FAILED')
        ->display();
    ?>

    <input type="hidden" name="option" value="<?php echo $this->option; ?>" />
    <input type="hidden" name="controller" value="<?php echo $this->controller; ?>" />
    <input type="hidden" name="task" value="" autocomplete="off" />
    <input type="hidden" name="boxchecked" value="0" />
    <?php echo Html::input('token'); ?>
</form>
