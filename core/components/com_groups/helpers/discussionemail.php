<?php
/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Helpers;

use Component;

/**
 * Group-level default for new members' discussion (forum) email.
 *
 * The group's `discussion_email_autosubscribe` column holds the value a new
 * member's `receive-forum-email` member option is set to on enrollment, so it
 * uses the same codes as that option:
 *
 *   0 = not subscribed
 *   1 = an email for each post, as it is made
 *   2 = daily digest, 3 = weekly digest, 4 = monthly digest
 *
 * NULL means the group has never saved the setting.
 */
class DiscussionEmail
{
	/**
	 * Not subscribed
	 *
	 * @var  integer
	 */
	const NONE = 0;

	/**
	 * An email for each post
	 *
	 * @var  integer
	 */
	const IMMEDIATE = 1;

	/**
	 * Daily digest
	 *
	 * @var  integer
	 */
	const DAILY = 2;

	/**
	 * Weekly digest
	 *
	 * @var  integer
	 */
	const WEEKLY = 3;

	/**
	 * Monthly digest
	 *
	 * @var  integer
	 */
	const MONTHLY = 4;

	/**
	 * Is the forum digest allowed hub-wide?
	 *
	 * @return  boolean
	 */
	public static function digestEnabled()
	{
		return (bool) Component::params('com_groups')->get('enable_forum_email_digest', 0);
	}

	/**
	 * Clamp a value to a code this hub can deliver.
	 *
	 * A digest code is only delivered by the forum digest cron, which does
	 * nothing while the digest is disabled, so a member subscribed to a digest
	 * then would receive no email at all: they get each post instead.
	 *
	 * @param   mixed    $value
	 * @return  integer
	 */
	public static function normalize($value)
	{
		$value = (int) $value;

		if ($value <= self::NONE)
		{
			return self::NONE;
		}

		if ($value > self::MONTHLY)
		{
			$value = self::MONTHLY;
		}

		if ($value > self::IMMEDIATE && !self::digestEnabled())
		{
			$value = self::IMMEDIATE;
		}

		return $value;
	}

	/**
	 * Build the value from the edit form's fields.
	 *
	 * @param   mixed    $subscribe  Truthy when the auto-subscribe box is checked
	 * @param   string   $mode       'immediate' or 'digest'
	 * @param   mixed    $frequency  The digest code (2, 3 or 4)
	 * @return  integer
	 */
	public static function fromForm($subscribe, $mode, $frequency)
	{
		if (!$subscribe)
		{
			return self::NONE;
		}

		if ($mode == 'digest')
		{
			$frequency = (int) $frequency;

			return self::normalize($frequency > self::IMMEDIATE ? $frequency : self::DAILY);
		}

		return self::IMMEDIATE;
	}

	/**
	 * The value to show on a group's edit form.
	 *
	 * A group that has never saved the setting gets the hub default, the
	 * "auto setup new members to receive discussion email" option.
	 *
	 * @param   mixed    $stored  The group's discussion_email_autosubscribe
	 * @return  integer
	 */
	public static function forDisplay($stored)
	{
		if (is_null($stored) || $stored === '')
		{
			$stored = Component::params('com_groups')->get('email_member_groupsidcussionemail_autosignup', 0)
				? self::IMMEDIATE
				: self::NONE;
		}

		return self::normalize($stored);
	}
}
