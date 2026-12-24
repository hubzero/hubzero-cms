<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

use Hubzero\Facades\Date;
use Hubzero\Facades\Document;
use Hubzero\Facades\Html;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Route;
use Hubzero\Facades\Toolbar;

// No direct access
defined('_HZEXEC_') or die();

/**
 * What this template is given.
 *
 * @var \Hubzero\Component\View&object{filters: mixed, rows: mixed} $this
 */

$canDo = Components\Installer\Admin\Helpers\Installer::getActions();

Document::setTitle(Lang::txt('COM_INSTALLER_SUPERGROUPS_HEADER'));
Toolbar::title(Lang::txt('COM_INSTALLER_SUPERGROUPS_HEADER'), 'supergroups');

if ($canDo->get('core.create')) {
    Toolbar::addNew();
}
if ($canDo->get('core.edit')) {
    Toolbar::editList();
}
if ($canDo->get('core.delete')) {
    Toolbar::deleteList('COM_INSTALLER_SUPERGROUPS_REMOVE_CONFIRM');
}
if ($canDo->get('core.edit') && $canDo->get('core.edit.state')) {
    Toolbar::divider();
    Toolbar::custom('update', 'refresh', '', 'COM_INSTALLER_SUPERGROUPS_UPDATE');
}
Toolbar::divider();
Toolbar::help('supergroups');

Html::behavior('multiselect');

$sort = $this->filters['sort'];
$dir  = $this->filters['sort_Dir'];

$link = 'index.php?option=' . $this->option . '&controller=' . $this->controller;
?>

<form action="<?php echo Route::url($link); ?>"
    method="post"
    name="adminForm"
    id="adminForm"
>
    <fieldset id="filter-bar">
        <div class="filter-search fltlft">
            <label class="filter-search-lbl" for="filter_search">
                <?php echo Lang::txt('JSEARCH_FILTER_LABEL'); ?>
            </label>
            <input type="text"
                name="filter_search"
                id="filter_search"
                class="filter"
                value="<?php echo $this->escape($this->filters['search']); ?>"
            />
            <button type="submit"><?php echo Lang::txt('JSEARCH_FILTER_SUBMIT'); ?></button>
            <button type="button" class="filter-clear"><?php echo Lang::txt('JSEARCH_FILTER_CLEAR'); ?></button>
        </div>
    </fieldset>

    <table class="adminlist">
        <thead>
            <tr>
                <th scope="col">
                    <input type="checkbox"
                        name="checkall-toggle"
                        id="checkall-toggle"
                        value=""
                        class="checkbox-toggle toggle-all"
                    />
                    <label for="checkall-toggle" class="sr-only visually-hidden">
                        <?php echo Lang::txt('JGLOBAL_CHECK_ALL'); ?>
                    </label>
                </th>
                <th scope="col">
                    <?php echo Html::grid('sort', 'COM_INSTALLER_SUPERGROUPS_COL_GROUP', 'title', $dir, $sort); ?>
                </th>
                <th scope="col" class="priority-3">
                    <?php echo Html::grid('sort', 'COM_INSTALLER_SUPERGROUPS_COL_REPOSITORY', 'url', $dir, $sort); ?>
                </th>
                <th scope="col" class="priority-4"><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_COL_BRANCH'); ?></th>
                <th scope="col"><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_COL_INSTALLED'); ?></th>
                <th scope="col" class="priority-5">
                    <?php echo Html::grid('sort', 'COM_INSTALLER_SUPERGROUPS_COL_MODIFIED', 'modified', $dir, $sort); ?>
                </th>
                <th scope="col" class="priority-5">
                    <?php echo Html::grid('sort', 'COM_INSTALLER_SUPERGROUPS_COL_ID', 'id', $dir, $sort); ?>
                </th>
            </tr>
        </thead>
        <tfoot>
            <tr>
                <td colspan="7"><?php echo $this->rows->pagination; ?></td>
            </tr>
        </tfoot>
        <tbody>
        <?php if (!$this->rows->count()) : ?>
            <tr>
                <td colspan="7">
                    <?php echo $this->filters['search']
                        ? Lang::txt('COM_INSTALLER_SUPERGROUPS_NO_MATCHES')
                        : Lang::txt('COM_INSTALLER_SUPERGROUPS_NONE'); ?>
                </td>
            </tr>
        <?php endif; ?>
        <?php
        $i = 0;
        foreach ($this->rows as $row) :
            $title = $row->get('cn')
                ? ($row->get('title') ?: $row->get('cn'))
                : Lang::txt('COM_INSTALLER_SUPERGROUPS_GROUP_GONE', $row->get('gidNumber'));
            ?>
            <tr class="row<?php echo $i % 2; ?>">
                <td>
                    <?php echo Html::grid('id', $i, $row->get('id'), false, 'id'); ?>
                </td>
                <td>
                    <?php if ($canDo->get('core.edit')) : ?>
                        <a href="<?php echo Route::url($link . '&task=edit&id=' . $row->get('id')); ?>">
                            <?php echo $this->escape($title); ?>
                        </a>
                    <?php else : ?>
                        <?php echo $this->escape($title); ?>
                    <?php endif; ?>
                    <?php if ($row->get('cn')) : ?>
                        <br /><span class="smallsub"><?php echo $this->escape($row->get('cn')); ?></span>
                    <?php endif; ?>
                </td>
                <td class="priority-3">
                    <?php echo $this->escape($row->get('url')); ?>
                </td>
                <td class="priority-4">
                    <?php echo $row->get('git_branch')
                        ? $this->escape($row->get('git_branch'))
                        : Lang::txt('COM_INSTALLER_SUPERGROUPS_BRANCH_DEFAULT'); ?>
                </td>
                <td>
                    <?php if (!$row->repository()->exists()) : ?>
                        <?php echo Lang::txt('JNO'); ?>
                    <?php elseif ($row->get('installed_version')) : ?>
                        <code><?php echo $this->escape(substr($row->get('installed_version'), 0, 10)); ?></code>
                    <?php else : ?>
                        <?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_EXISTING'); ?>
                    <?php endif; ?>
                </td>
                <td class="priority-5">
                    <?php if ($row->get('modified')) : ?>
                        <time datetime="<?php echo $this->escape($row->get('modified')); ?>">
                            <?php echo Date::of($row->get('modified'))->toLocal(Lang::txt('DATE_FORMAT_HZ1')); ?>
                        </time>
                    <?php endif; ?>
                </td>
                <td class="priority-5">
                    <?php echo $row->get('id'); ?>
                </td>
            </tr>
            <?php
            $i++;
        endforeach;
        ?>
        </tbody>
    </table>

    <input type="hidden" name="option" value="<?php echo $this->option; ?>" />
    <input type="hidden" name="controller" value="<?php echo $this->controller; ?>" />
    <input type="hidden" name="task" value="" autocomplete="off" />
    <input type="hidden" name="boxchecked" value="0" />
    <input type="hidden" name="filter_order" value="<?php echo $this->escape($sort); ?>" />
    <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($dir); ?>" />
    <?php echo Html::input('token'); ?>
</form>
