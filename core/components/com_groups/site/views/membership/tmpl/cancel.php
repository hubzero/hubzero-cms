<?php
/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2026 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

// No direct access
defined('_HZEXEC_') or die();

$base = 'index.php?option=' . $this->option . '&cn=' . $this->group->get('cn');
?>
<header id="content-header">
	<h2><?php echo $this->escape($this->title); ?></h2>

	<div id="content-header-extra">
		<ul id="useroptions">
			<li class="last">
				<a class="group btn" href="<?php echo Route::url('index.php?option=' . $this->option); ?>">
					<?php echo Lang::txt('COM_GROUPS_ACTION_BACK_TO_ALL_GROUPS'); ?>
				</a>
			</li>
		</ul>
	</div><!-- / #content-header-extra -->
</header>

<section class="main section">
	<div class="section-inner">
		<?php if ($this->error) { ?>
			<p class="error"><?php echo $this->error; ?></p>
			<p>
				<a class="btn btn-secondary" href="<?php echo Route::url($base); ?>"><?php echo Lang::txt('COM_GROUPS_ACTION_BACK_TO_GROUP'); ?></a>
			</p>
		<?php } else { ?>
			<form action="<?php echo Route::url($base . '&task=cancel'); ?>" method="post">
				<p class="warning"><?php echo Lang::txt('COM_GROUPS_CANCEL_CONFIRM', $this->escape($this->group->get('description')), $this->escape(User::get('email'))); ?></p>
				<p>
					<input type="hidden" name="t" value="<?php echo $this->escape($this->token); ?>" />
					<?php echo Html::input('token'); ?>
					<button type="submit" class="btn btn-danger"><?php echo Lang::txt('COM_GROUPS_CANCEL_BUTTON'); ?></button>
					<a class="btn btn-secondary" href="<?php echo Route::url($base); ?>"><?php echo Lang::txt('COM_GROUPS_ACTION_BACK_TO_GROUP'); ?></a>
				</p>
			</form>
		<?php } ?>
	</div>
</section>
