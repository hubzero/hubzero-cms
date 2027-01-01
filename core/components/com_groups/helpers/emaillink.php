<?php
/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2026 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Helpers;

use Component;
use Config;
use Request;
use Route;

/**
 * Unsubscribe links in group emails
 *
 * The token in a link says which member it was sent to. That member also has
 * to be logged in, so a link does nothing for anyone the email is forwarded
 * to, or for mail gateways that fetch every link in a message.
 */
class EmailLink
{
	/**
	 * Absolute URL of a group plugin's unsubscribe page
	 *
	 * @param   object  $group   \Hubzero\User\Group
	 * @param   string  $plugin  Plugin name, e.g. 'forum'
	 * @param   string  $token   From \Hubzero\Mail\Token::buildEmailToken()
	 * @return  string  Empty when the hub's address is unknown
	 */
	public static function unsubscribe($group, $plugin, $token)
	{
		return self::absolute('index.php?option=com_groups&cn=' . $group->get('cn') . '&active=' . $plugin . '&action=unsubscribe&t=' . $token);
	}

	/**
	 * Absolute URL of the page to cancel a membership, for the member the
	 * token was made for
	 *
	 * @param   object  $group  \Hubzero\User\Group
	 * @param   string  $token  From \Hubzero\Mail\Token::buildEmailToken()
	 * @return  string  Empty when the hub's address is unknown
	 */
	public static function cancelMembership($group, $token)
	{
		return self::absolute('index.php?option=com_groups&cn=' . $group->get('cn') . '&task=cancel&t=' . $token);
	}

	/**
	 * Headers that have mail clients offer their own unsubscribe button
	 *
	 * The pages need a login, so this can't be offered as one-click (RFC 8058):
	 * the button opens the link instead.
	 *
	 * @param   string  $url  From unsubscribe() or cancelMembership()
	 * @return  array   Header names and values; empty without a URL
	 */
	public static function headers($url)
	{
		return $url ? array('List-Unsubscribe' => '<' . $url . '>') : array();
	}

	/**
	 * Forum email settings a link can switch a member to by adding "&o=" and
	 * the value, besides unsubscribing: those the hub offers, less the one the
	 * member has
	 *
	 * @param   integer  $current
	 * @return  array    Value => language key (plg_groups_forum) of its name
	 */
	public static function forumOptions($current = 0)
	{
		$params = Component::params('com_groups');

		if (!$params->get('enable_forum_email_digest', 0))
		{
			return array();
		}

		$options = array(
			1 => 'PLG_GROUPS_FORUM_UNSUBSCRIBE_OPTION_IMMEDIATE',
			2 => 'PLG_GROUPS_FORUM_UNSUBSCRIBE_OPTION_DAILY',
			3 => 'PLG_GROUPS_FORUM_UNSUBSCRIBE_OPTION_WEEKLY',
			4 => 'PLG_GROUPS_FORUM_UNSUBSCRIBE_OPTION_MONTHLY'
		);

		// Individual emails then follow the member's category subscriptions
		if ($params->get('enable_forum_email_categories', 0))
		{
			unset($options[1]);
		}

		unset($options[$current]);

		return $options;
	}

	/**
	 * Absolute URL on the site, also when called from cron or the admin
	 *
	 * @param   string  $url
	 * @return  string  Empty when the hub's address is unknown
	 */
	protected static function absolute($url)
	{
		$base = self::siteBase();

		if ($base === '')
		{
			return '';
		}

		return $base . '/' . ltrim(Route::urlForClient('site', $url, false), '/');
	}

	/**
	 * Scheme and host of the hub, without a trailing slash
	 *
	 * Digests and scheduled announcements are sent from cron, where there may
	 * be no request to take a host from and Request::root() is "http://:/".
	 *
	 * @return  string
	 */
	protected static function siteBase()
	{
		$base = rtrim((string) Config::get('live_site'), '/');

		if ($base === '')
		{
			$root = rtrim((string) Request::root(), '/');
			$base = parse_url($root, PHP_URL_HOST) ? $root : '';
		}

		return $base;
	}
}
