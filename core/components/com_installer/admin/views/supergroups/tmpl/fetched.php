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

// Those with something to install, merge or run
$pending = array_filter($this->success, function ($item) {
    return $item['result']['state'] != 'current' || $item['migrations'];
});

Toolbar::title(Lang::txt('COM_INSTALLER_SUPERGROUPS_HEADER'), 'supergroups');
Toolbar::custom('display', 'back', 'back', 'COM_INSTALLER_SUPERGROUPS_BACK', false);
if ($pending) {
    Toolbar::spacer();
    Toolbar::custom('doupdate', 'merge', '', 'COM_INSTALLER_SUPERGROUPS_APPLY', false);
}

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
                    <th scope="col"><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_FETCHED'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->success as $item) : ?>
                    <?php
                    $result = $item['result'];
                    $branch = $this->escape($result['branch']);
                    $commit = substr($result['commit'], 0, 10);
                    ?>
                    <tr>
                        <td class="merge-success">
                            <strong><?php echo $this->escape($item['title']); ?></strong>

                            <?php if ($result['state'] == 'current') : ?>
                                <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_UP_TO_DATE', $branch, $commit); ?></p>
                            <?php elseif ($result['state'] == 'new') : ?>
                                <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_WILL_INSTALL', $branch, $commit); ?></p>
                                <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_WILL_INSTALL_DESC'); ?></p>
                            <?php else : ?>
                                <?php if ($result['from']) : ?>
                                    <?php $from = $this->escape($result['from']); ?>
                                    <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_WILL_SWITCH', $from, $branch); ?></p>
                                <?php endif; ?>
                                <?php if ($result['total']) : ?>
                                    <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_WILL_MERGE', $result['total']); ?></p>
                                    <pre><?php
                                    echo $this->escape(implode("\n", $result['commits']));
                                    echo $result['total'] > count($result['commits']) ? "\n..." : '';
                                    ?></pre>
                                <?php endif; ?>
                                <?php if ($result['dropped']) : ?>
                                    <p class="warning">
                                        <?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_WILL_DROP', $result['dropped']); ?>
                                    </p>
                                <?php endif; ?>
                                <?php if ($result['local']) : ?>
                                    <p class="warning"><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_WILL_REPLACE'); ?></p>
                                    <pre><?php echo $this->escape(implode("\n", $result['local'])); ?></pre>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($item['migrations']) : ?>
                                <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_MIGRATIONS_PENDING'); ?></p>
                                <pre><?php echo $this->escape(implode("\n", $item['migrations'])); ?></pre>
                            <?php endif; ?>

                            <?php if (!empty($item['notice'])) : ?>
                                <p class="warning"><?php echo $item['notice']; ?></p>
                            <?php endif; ?>

                            <?php if ($result['state'] != 'current' || $item['migrations']) : ?>
                                <label class="merge" for="update<?php echo $item['id']; ?>">
                                    <?php
                                    if ($result['state'] == 'new') {
                                        echo Lang::txt('COM_INSTALLER_SUPERGROUPS_INSTALL');
                                    } elseif ($result['state'] == 'behind') {
                                        echo Lang::txt('COM_INSTALLER_SUPERGROUPS_MERGE');
                                    } else {
                                        echo Lang::txt('COM_INSTALLER_SUPERGROUPS_MIGRATE');
                                    }
                                    ?>
                                    <input type="checkbox"
                                        name="id[]"
                                        id="update<?php echo $item['id']; ?>"
                                        checked="checked"
                                        value="<?php echo $item['id']; ?>"
                                    />
                                </label>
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
        ->set('heading', 'COM_INSTALLER_SUPERGROUPS_FETCH_FAILED')
        ->display();
    ?>

    <input type="hidden" name="option" value="<?php echo $this->option; ?>" />
    <input type="hidden" name="controller" value="<?php echo $this->controller; ?>" />
    <input type="hidden" name="task" value="" autocomplete="off" />
    <input type="hidden" name="boxchecked" value="0" />
    <?php echo Html::input('token'); ?>
</form>
