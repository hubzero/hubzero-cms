<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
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

Toolbar::title(Lang::txt('COM_GROUPS'), 'groups.png');
Toolbar::custom('display', 'back', 'back', 'COM_GROUPS_BACK', false);
Toolbar::spacer();
Toolbar::custom('doupdate', 'merge', '', 'COM_GROUPS_MERGE_CODE', false);

Html::behavior('tooltip');
?>

<?php
$formAction = Route::url(
    'index.php?option=' . $this->option
    . '&controller=' . $this->controller,
);
?>
<form action="<?php echo $formAction; ?>" method="post" name="adminForm" id="adminForm">

    <?php if (!empty($this->success)) : ?>
        <table class="adminlist success">
            <thead>
                <tr>
                    <th scope="col">
                        <?php echo Lang::txt('COM_GROUPS_FETCH_SUCCESS'); ?>
                    </th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->success as $success) : ?>
                    <tr>
                        <td class="merge-success">
                            <?php
                                $group = \Hubzero\User\Group::getInstance($success['group'])
                                    ?: new \Hubzero\User\Group();
                                echo '<strong>'
                                    . $this->escape($group->get('description'))
                                    . ' (' . $this->escape($group->get('cn'))
                                    . ')</strong>';
                                $descTxt = Lang::txt('COM_GROUPS_FETCH_SUCCESS_DESC');
                                echo '<p>' . $descTxt . '</p>';
                            ?>
                            <hr />
                            <code><?php echo implode('<br>', $this->escape((array) $success['message'])); ?></code>

                            <?php
                            $upToDate = Lang::txt('COM_GROUPS_FETCH_CODE_UP_TO_DATE');
                            if (
                                $success['message'][0] != $upToDate
                                && !preg_match('/ineligible/', $success['message'][0])
                            ) : ?>
                                <label class="merge">
                                    <?php echo Lang::txt('COM_GROUPS_MERGE'); ?>
                                    <?php $gid = $group->get('gidNumber'); ?>
                                    <input
                                        type="checkbox"
                                        name="id[]"
                                        checked="checked"
                                        value="<?php echo $gid; ?>"
                                    />
                                </label>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <br /><br />

    <?php if (!empty($this->failed)) : ?>
        <table class="adminlist failed">
            <thead>
                <tr>
                    <th scope="col"><?php echo Lang::txt('COM_GROUPS_FETCH_FAIL'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->failed as $failed) : ?>
                    <tr>
                        <td>
                            <?php
                                $group = \Hubzero\User\Group::getInstance($failed['group'])
                                    ?: new \Hubzero\User\Group();
                                echo '<strong>'
                                    . $this->escape($group->get('description'))
                                    . ' (' . $this->escape($group->get('cn'))
                                    . ')</strong>';
                            ?>
                            <br />
                            <br />
                            <pre><?php echo implode('<br>', $this->escape((array) $failed['message'])); ?></pre>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <input type="hidden" name="option" value="<?php echo $this->option; ?>" />
    <input type="hidden" name="controller" value="<?php echo $this->controller; ?>">
    <input type="hidden" name="task" value="doupdate" />
    <input type="hidden" name="boxchecked" value="0" />
    <?php echo Html::input('token'); ?>
</form>