<?php
/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

// No direct access
defined('_HZEXEC_') or die();

// get group logger to get created log entry
$logger     = \Components\Groups\Models\Log\Archive::getInstance();

//parse the logs
$group_edits          = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'group_edited'), true)->count();
$membership_requests  = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_requested'), true)->count();
$membership_accepted  = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_approved'), true)->count();
$membership_denied    = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_denied'), true)->count();
$membership_cancelled = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_cancelled'), true)->count();
$invites_sent         = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_invites_sent'), true)->count();
$invites_accepted     = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_invite_accepted'), true)->count();
$promotions           = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_promoted'), true)->count();
$demotions            = $logger->logs('list', array('gidNumber' => $this->group->get('gidNumber'), 'action' => 'membership_demoted'), true)->count();
?>
<h3 class="heading"><?php echo Lang::txt('USAGE'); ?></h3>

<section class="main section">
	<div id="page_views">

		<div id="page_views_heading">
			<h3><?php echo Lang::txt('PLG_GROUPS_USAGE_PAGE_TRAFFIC'); ?></h3>
			<div id="page_view_settings">
				<form name="page_selector" action="<?php echo Route::url('index.php?option=com_groups&cn=' . $this->group->get('cn') . '&active=usage'); ?>" method="get">
					<span class="pagepicker">
						<label for="page_view_selector"><?php echo Lang::txt('PLG_GROUPS_USAGE_COUNT'); ?></label>
						<select name="pid" id="page_view_selector">
							<option value=""<?php if (!$this->pid) { echo ' selected="selected"'; } ?>><?php echo Lang::txt('PLG_GROUPS_USAGE_ALL_PAGES'); ?></option>
							<?php foreach ($this->pages as $page) : ?>
								<option value="<?php echo (int) $page['id']; ?>"<?php if ($this->pid == $page['id']) { echo ' selected="selected"'; } ?>><?php echo $this->escape($page['title']); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<span class="windowpicker">
						<label for="window_selector"><?php echo Lang::txt('PLG_GROUPS_USAGE_VIEWS_BY'); ?></label>
						<select name="window" id="window_selector">
							<?php foreach (array('day', 'week', 'month') as $window) : ?>
								<option value="<?php echo $window; ?>"<?php if ($this->window == $window) { echo ' selected="selected"'; } ?>><?php echo Lang::txt('PLG_GROUPS_USAGE_WINDOW_' . strtoupper($window)); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<span class="datepickers">
						<label for="date_start"><?php echo Lang::txt('PLG_GROUPS_USAGE_FROM'); ?></label>
						<input type="text" name="start" id="date_start" class="datepicker" value="<?php echo date('m/d/Y', strtotime($this->start)); ?>" />
						<label for="date_end"><?php echo Lang::txt('PLG_GROUPS_USAGE_TO'); ?></label>
						<input type="text" name="end" id="date_end" class="datepicker" value="<?php echo date('m/d/Y', strtotime($this->end)); ?>" />
					</span>
					<input type="submit" id="submit" value="<?php echo Lang::txt('PLG_GROUPS_USAGE_GO'); ?>" />
				</form>
			</div><!-- /.end page_view_settings -->
		</div><!-- /.end page_views_heading -->

		<?php
		$chartLabels = array(
			'date'     => Lang::txt('PLG_GROUPS_USAGE_DATE'),
			'views'    => Lang::txt('PLG_GROUPS_USAGE_PAGEVIEWS'),
			'visitors' => Lang::txt('PLG_GROUPS_USAGE_UNIQUE_VISITORS'),
			'partial'  => Lang::txt('PLG_GROUPS_USAGE_PARTIAL')
		);
		?>
		<div id="page_views_chart" data-traffic="<?php echo $this->escape(json_encode($this->traffic)); ?>" data-labels="<?php echo $this->escape(json_encode($chartLabels)); ?>">
			<noscript>
				<p class="info"><?php echo Lang::txt('PLG_GROUPS_USAGE_JAVASCRIPT_REQUIRED'); ?></p>
			</noscript>
		</div>

		<div id="page_views_toolbar">
			<button type="button" class="dropbtn" aria-haspopup="true" aria-expanded="false" aria-controls="toolbar-dropdown"><?php echo Lang::txt('PLG_GROUPS_USAGE_EXPORT'); ?></button>
			<div id="toolbar-dropdown" class="toolbar-content">
				<a id="toolbar-csv" download="pagetraffic.csv" href="#"><?php echo Lang::txt('PLG_GROUPS_USAGE_EXPORT_CSV'); ?></a>
				<a id="toolbar-png" download="pagetraffic.png" href="#"><?php echo Lang::txt('PLG_GROUPS_USAGE_EXPORT_PNG'); ?></a>
				<a id="toolbar-svg" download="pagetraffic.svg" href="#"><?php echo Lang::txt('PLG_GROUPS_USAGE_EXPORT_SVG'); ?></a>
			</div>
		</div>
		<div id="page_views_caption">
			<p><?php echo Lang::txt('PLG_GROUPS_USAGE_ZOOM_HELP'); ?></p>
			<p><?php echo Lang::txt('PLG_GROUPS_USAGE_TRAFFIC_HELP'); ?></p>
			<p><?php echo Lang::txt('PLG_GROUPS_USAGE_PARTIAL_HELP'); ?></p>
		</div>
	</div>

	<table class="data">
		<caption><?php echo Lang::txt('TBL_CAPTION_OVERVIEW'); ?></caption>
		<thead>
			<tr>
				<th scope="col" class="textual-data"><?php echo Lang::txt('TBL_TH_ITEM'); ?></th>
				<th scope="col" class="numerical-data"><?php echo Lang::txt('TBL_TH_VALUE'); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_TH_PAGES'); ?>:</th>
				<td><?php echo plgGroupsUsage::getGroupPagesCount($this->group); ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_TH_MEMBERS'); ?>:</th>
				<td><?php echo count($this->group->get('members')); ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_TH_RESOURCES'); ?>:</th>
				<td><?php echo plgGroupsUsage::getResourcesCount($this->group->get('cn'), $this->authorized); ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_TH_OPEN_DISCUSSIONS'); ?>:</th>
				<td><?php echo plgGroupsUsage::getForumCount($this->group->get('gidNumber'), $this->authorized, 'open'); ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_TH_CLOSED_DISCUSSIONS'); ?>:</th>
				<td><?php echo plgGroupsUsage::getForumCount($this->group->get('gidNumber'), $this->authorized, 'closed'); ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_TH_STICKY_DISCUSSIONS'); ?>:</th>
				<td><?php echo plgGroupsUsage::getForumCount($this->group->get('gidNumber'), $this->authorized, 'sticky'); ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_TH_WIKI_PAGES'); ?>:</th>
				<td><?php echo plgGroupsUsage::getWikipageCount($this->group->get('gidNumber'), $this->authorized); ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_TH_WIKI_FILES'); ?>:</th>
				<td><?php echo plgGroupsUsage::getWikifileCount($this->group->get('gidNumber'), $this->authorized); ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_TH_BLOG'); ?>:</th>
				<td><?php echo plgGroupsUsage::getGroupBlogCount($this->group->get('gidNumber')); ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_TH_BLOG_COMMENTS'); ?>:</th>
				<td><?php echo plgGroupsUsage::getGroupBlogCommentCount($this->group->get('gidNumber')); ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_TH_CALENDAR'); ?>:</th>
				<td><?php echo plgGroupsUsage::getGroupCalendarCount($this->group->get('gidNumber')); ?></td>
			</tr>
		</tbody>
	</table>

	<table class="data">
		<caption><?php echo Lang::txt('TBL_CAPTION_ACTIVITY'); ?></caption>
		<thead>
			<tr>
				<th scope="col" class="textual-data"><?php echo Lang::txt('TBL_TH_ITEM'); ?></th>
				<th scope="col" class="numerical-data"><?php echo Lang::txt('TBL_TH_VALUE'); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_GROUP_EDITS'); ?>:</th>
				<td><?php echo $group_edits; ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_MEMBERSHIP_REQUESTS'); ?>:</th>
				<td><?php echo $membership_requests; ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_MEMBERSHIP_ACCEPTED'); ?>:</th>
				<td><?php echo $membership_accepted; ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_MEMBERSHIP_DENIED'); ?>:</th>
				<td><?php echo $membership_denied; ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_MEMBERSHIP_CANCELLED'); ?>:</th>
				<td><?php echo $membership_cancelled; ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_INVITES_SENT'); ?>:</th>
				<td><?php echo $invites_sent; ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_INVITES_ACCEPTED'); ?>:</th>
				<td><?php echo $invites_accepted; ?></td>
			</tr>
			<tr class="odd">
				<th scope="row"><?php echo Lang::txt('TBL_PROMOTIONS'); ?>:</th>
				<td><?php echo $promotions; ?></td>
			</tr>
			<tr class="even">
				<th scope="row"><?php echo Lang::txt('TBL_DEMOTIONS'); ?>:</th>
				<td><?php echo $demotions; ?></td>
			</tr>
		</tbody>
	</table>
</section><!-- /.main section -->