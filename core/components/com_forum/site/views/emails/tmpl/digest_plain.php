<?php
/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

// The settings the links under each group can switch to
require_once PATH_CORE . '/components/com_groups/helpers/emaillink.php';

$intervals    = array('daily' => 2, 'weekly' => 3, 'monthly' => 4);
$emailOptions = Components\Groups\Helpers\EmailLink::forumOptions(isset($intervals[$this->interval]) ? $intervals[$this->interval] : 0);

// Compute some counts for later use
$groups = count($this->posts);
$posts  = 0;

array_walk($this->posts, function($val, $idx) use (&$posts)
{
	$posts += count($val);
});
?>
You have <?php echo $posts; ?> new post<?php echo ($posts > 1) ? 's' : ''; ?> across <?php echo $groups; ?> of your groups

=======================
<?php foreach ($this->posts as $group => $posts) : ?>
<?php $group = Hubzero\User\Group::getInstance($group); ?>
<?php echo $group->description; ?>
<?php foreach ($posts as $post) : ?>
<?php $inst = $post; ?>

<?php
$name = Lang::txt('JANONYMOUS');
if (!$post->anonymous)
{
	$name = User::getInstance($post->created_by)->get('name');
}
?>

<?php echo $name; ?> | <?php echo Date::of($post->created)->toLocal('M j, Y g:i:s a'); ?>

<?php echo Hubzero\Utility\Sanitize::stripAll($inst->get('comment')); ?>
<?php $base = rtrim(Request::root(), '/'); ?>
<?php $sef  = Route::urlForClient('site', $inst->link()); ?>
<?php $link = $base . '/' . trim($sef, '/'); ?>
View this post on <?php echo Config::get('sitename'); ?>: <?php echo $link; ?>
<?php endforeach; ?>

<?php
if (!empty($this->unsubscribe[$group->get('gidNumber')]))
{
	$unsubscribe = $this->unsubscribe[$group->get('gidNumber')];

	echo "\n" . Lang::txt('PLG_GROUPS_FORUM_EMAIL_UNSUBSCRIBE_FORUM') . ":\n" . $unsubscribe . "\n";

	foreach ($emailOptions as $value => $label)
	{
		echo Lang::txt('PLG_GROUPS_FORUM_EMAIL_CHANGE') . ' ' . Lang::txt($label) . ":\n" . $unsubscribe . '&o=' . $value . "\n";
	}
}
?>
-----------------------
<?php endforeach; ?>

This email was sent to you on behalf of <?php echo Request::root(); ?> because you are subscribed 
to these group discussion threads. To unsubscribe, please log in and adjust your email preferences 
for the group of interest.
