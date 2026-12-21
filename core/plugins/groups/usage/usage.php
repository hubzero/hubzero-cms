<?php
/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

// No direct access
defined('_HZEXEC_') or die();

/**
 * Groups Plugin class for usage
 */
class plgGroupsUsage extends \Hubzero\Plugin\Plugin
{
	/**
	 * Affects constructor behavior. If true, language files will be loaded automatically.
	 *
	 * @var  boolean
	 */
	protected $_autoloadLanguage = true;

	/**
	 * Loads the plugin language file
	 *
	 * @param   string   $extension  The extension for which a language file should be loaded
	 * @param   string   $basePath   The basepath to use
	 * @return  boolean  true, if the file has successfully loaded.
	 */
	public function loadLanguage($extension = '', $basePath = PATH_APP)
	{
		if (empty($extension))
		{
			$extension = 'plg_' . $this->_type . '_' . $this->_name;
		}

		$group = \Hubzero\User\Group::getInstance(Request::getCmd('cn'));
		if ($group && $group->isSuperGroup())
		{
			$basePath = PATH_APP . DS . 'site' . DS . 'groups' . DS . $group->get('gidNumber');
		}

		$lang = \App::get('language');
		return $lang->load(strtolower($extension), $basePath, null, false, true)
			|| $lang->load(strtolower($extension), PATH_APP . DS . 'plugins' . DS . $this->_type . DS . $this->_name, null, false, true)
			|| $lang->load(strtolower($extension), PATH_APP . DS . 'plugins' . DS . $this->_type . DS . $this->_name, null, false, true)
			|| $lang->load(strtolower($extension), PATH_CORE . DS . 'plugins' . DS . $this->_type . DS . $this->_name, null, false, true);
	}

	/**
	 * Return the alias and name for this category of content
	 *
	 * @return  array
	 */
	public function &onGroupAreas()
	{
		$area = array(
			'name' => 'usage',
			'title' => Lang::txt('USAGE'),
			'default_access' => $this->params->get('plugin_access', 'members'),
			'display_menu_tab' => $this->params->get('display_tab', 1),
			'icon' => 'f080'
		);
		return $area;
	}

	/**
	 * Return data on a group view (this will be some form of HTML)
	 *
	 * @param   object   $group       Current group
	 * @param   string   $option      Name of the component
	 * @param   string   $authorized  User's authorization level
	 * @param   integer  $limit       Number of records to pull
	 * @param   integer  $limitstart  Start of records to pull
	 * @param   string   $action      Action to perform
	 * @param   array    $access      What can be accessed
	 * @param   array    $areas       Active area(s)
	 * @return  array
	 */
	public function onGroup($group, $option, $authorized, $limit, $limitstart, $action, $access, $areas=null)
	{
		$return = 'html';
		$active = 'usage';

		// The output array we're returning
		$arr = array(
			'html' => '',
			'metadata' => array()
		);

		//get this area details
		$this_area = $this->onGroupAreas();

		// Check if our area is in the array of areas we want to return results for
		if (is_array($areas) && $limit)
		{
			if (!in_array($this_area['name'], $areas))
			{
				return $arr;
			}
		}

		if ($return == 'html')
		{
			//set group members plugin access level
			$group_plugin_acl = $access[$active];

			//get the group members
			$members = $group->get('members');

			//if set to nobody make sure cant access
			if ($group_plugin_acl == 'nobody')
			{
				$arr['html'] = '<p class="info">' . Lang::txt('GROUPS_PLUGIN_OFF', ucfirst($active)) . '</p>';
				return $arr;
			}

			//check if guest and force login if plugin access is registered or members
			if (User::isGuest()
			 && ($group_plugin_acl == 'registered' || $group_plugin_acl == 'members'))
			{
				$url = Route::url('index.php?option=com_groups&cn='.$group->get('cn').'&active='.$active, false, true);

				App::redirect(
					Route::url('index.php?option=com_users&view=login&return=' . base64_encode($url)),
					Lang::txt('GROUPS_PLUGIN_REGISTERED', ucfirst($active)),
					'warning'
				);
				return;
			}

			//check to see if user is member and plugin access requires members
			if (!in_array(User::get('id'), $members)
			 && $group_plugin_acl == 'members'
			 && $authorized != 'admin')
			{
				$arr['html'] = '<p class="info">' . Lang::txt('GROUPS_PLUGIN_REQUIRES_MEMBER', ucfirst($active)) . '</p>';
				return $arr;
			}

			//instantiate the db
			$database = App::get('db');

			//reference group for other functions
			$this->group = $group;


			//add usage stylesheet to view
			$this->css();

			//add datepicker stylesheet to view
			$this->css('jquery.datepicker.css', 'system')
			->css('jquery.timepicker.css', 'system');

			//add google charts loader (modern API, replaces deprecated jsapi)
			Document::addScript('https://www.gstatic.com/charts/loader.js');

			//add jquery from google cdn
			//Document::addScript('https://ajax.googleapis.com/ajax/libs/jquery/1.6.0/jquery.min.js');

			//add usage custom script
			$this->js('usage.js');

			//add datepicker script
			//$this->js('datepicker.js');

			//get the page id if we want to view stats on a specific page (0 = all pages)
			$pid = Request::getInt('pid', 0);

			//get the period to group page traffic by
			$window = Request::getCmd('window', 'day');
			if (!in_array($window, array('day', 'week', 'month')))
			{
				$window = 'day';
			}

			//get start and end dates (inclusive, Y-m-d)
			$end   = $this->parseDate(Request::getString('end', ''), gmdate('Y-m-d'));
			$start = $this->parseDate(Request::getString('start', ''), gmdate('Y-m-d', strtotime('-30 days')));
			if ($start > $end)
			{
				list($start, $end) = array($end, $start);
			}

			//cap the range so a stray start date can't produce an enormous chart
			$earliest = gmdate('Y-m-d', strtotime($end . ' 00:00:00 UTC -9999 days'));
			if ($start < $earliest)
			{
				$start = $earliest;
			}

			//import and create view
			$view = $this->view('default', 'index');

			//page traffic data for the chart
			$view->traffic = $this->getGroupPageTraffic($group->get('gidNumber'), $pid, $start, $end, $window);

			//get the group pages
			$query = "SELECT id, title FROM `#__xgroups_pages` WHERE state=1 AND gidNumber=" . $database->quote($group->get('gidNumber'));
			$database->setQuery($query);
			$view->pages = $database->loadAssocList();

			$view->option = $option;
			$view->group = $group;
			$view->authorized = $authorized;
			$view->database = $database;

			$view->pid = $pid;
			$view->start = $start;
			$view->end = $end;
			$view->window = $window;

			foreach ($this->getErrors() as $error)
			{
				$view->setError($error);
			}

			$arr['html'] = $view->loadTemplate();
		}

		return $arr;
	}

	/**
	 * Get a count of all resources
	 *
	 * @param      integer $gid        Group ID
	 * @param      string  $authorized Authorization level
	 * @return     integer
	 */
	public static function getResourcesCount($gid, $authorized)
	{
		if (!$gid)
		{
			return 0;
		}

		include_once \Component::path('com_resources') . DS . 'models' . DS . 'entry.php';

		return \Components\Resources\Models\Entry::all()
			->whereEquals('group_owner', $gid)
			->total();
	}

	/**
	 * Get a count of all wiki pages
	 *
	 * @param   integer  $gid         Group ID
	 * @param   string   $authorized  Authorization level
	 * @return  integer
	 */
	public static function getWikipageCount($gid, $authorized)
	{
		if (!$gid)
		{
			return 0;
		}

		$database = App::get('db');
		$database->setQuery("SELECT COUNT(*) FROM `#__wiki_pages` AS p WHERE p.scope=" . $database->quote('group') . " AND p.scope_id=" . $database->quote($gid));
		return $database->loadResult();
	}

	/**
	 * Get a count of all wiki attachments
	 *
	 * @param   integer  $gid         Group ID
	 * @param   string   $authorized  Authorization level
	 * @return  integer
	 */
	public static function getWikifileCount($gid, $authorized)
	{
		if (!$gid)
		{
			return 0;
		}

		$database = App::get('db');
		$database->setQuery("SELECT id FROM `#__wiki_pages` AS p WHERE p.scope=" . $database->quote('group') . " AND p.scope_id=" . $database->quote($gid));
		$pageids = $database->loadObjectList();
		if ($pageids)
		{
			$ids = array();
			foreach ($pageids as $pageid)
			{
				$ids[] = $pageid->id;
			}

			$database->setQuery("SELECT COUNT(*) FROM `#__wiki_attachments` WHERE page_id IN (" . implode(',', $ids) . ")");
			return $database->loadResult();
		}

		return 0;
	}

	/**
	 * Get a count of all forum posts
	 *
	 * @param      integer $gid        Group ID
	 * @param      string  $authorized Authorization level
	 * @param      string  $state      State of threads
	 * @return     integer
	 */
	public static function getForumCount($gid, $authorized, $state='')
	{
		if (!$gid)
		{
			return 0;
		}

		include_once \Component::path('com_forum') . DS . 'models' . DS . 'manager.php';

		$filters = array();
		switch ($state)
		{
			case 'sticky':
				$filters['sticky'] = 1;
			break;
			case 'closed':
				$filters['state'] = 2;
			break;
			case 'open':
			default:
				$filters['state'] = 1;
			break;
		}
		$filters['start'] = 0;

		$forum = new \Components\Forum\Models\Manager('group', $gid);

		return $forum->posts($filters)->total();
	}

	/**
	 * Get a count of all the group pages
	 *
	 * @param      string $gid Group alias
	 * @return     integer
	 */
	public static function getGroupPagesCount($gid)
	{
		if (!$gid)
		{
			return 0;
		}

		// get group pages if any
		$pageArchive = \Components\Groups\Models\Page\Archive::getInstance();
		$pages = $pageArchive->pages('list', array(
			'gidNumber' => $gid,
			'state'     => array(0,1),
		));

		return count($pages);
	}

	/**
	 * Parse a date from the request
	 *
	 * Accepts m/d/Y (as formatted by the datepicker), Y-m-d, or Y-m-d H:i:s.
	 *
	 * @param   string  $value    Date string
	 * @param   string  $default  Date (Y-m-d) to use if $value is empty or invalid
	 * @return  string  Date as Y-m-d
	 */
	protected function parseDate($value, $default)
	{
		$value = trim((string) $value);
		$utc   = new \DateTimeZone('UTC');

		foreach (array('!m/d/Y', '!Y-m-d', '!Y-m-d H:i:s') as $format)
		{
			$date   = \DateTime::createFromFormat($format, $value, $utc);
			$errors = \DateTime::getLastErrors();

			if ($date && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])))
			{
				return $date->format('Y-m-d');
			}
		}

		return $default;
	}

	/**
	 * Get page traffic (pageviews and unique visitors) for a group over a date range
	 *
	 * Hits are counted per period: day, week (starting Sunday), or month.
	 * Every period in the range is returned, including those with no traffic.
	 * Unique visitors are counted by distinct IP address within each period.
	 *
	 * @param   integer  $gid     Group ID
	 * @param   integer  $pageid  Page ID (0 for all group pages)
	 * @param   string   $start   Start date (Y-m-d, inclusive)
	 * @param   string   $end     End date (Y-m-d, inclusive)
	 * @param   string   $window  Period to count by (day, week, month)
	 * @return  array    List of periods, each array(
	 *                     'date'     => period start (Y-m-d),
	 *                     'from'     => first day counted (Y-m-d),
	 *                     'to'       => last day counted (Y-m-d),
	 *                     'partial'  => true if the range cuts the period short,
	 *                     'views'    => int,
	 *                     'visitors' => int
	 *                   )
	 */
	public function getGroupPageTraffic($gid, $pageid, $start, $end, $window = 'day')
	{
		$database = App::get('db');
		$utc      = new \DateTimeZone('UTC');

		$current = new \DateTime($start, $utc);
		$last    = new \DateTime($end, $utc);
		$next    = clone $last;
		$next->modify('+1 day');

		switch ($window)
		{
			case 'month':
				$period = "DATE_FORMAT(`date`, '%Y-%m-01')";
				$current->modify('first day of this month');
				$step = '+1 month';
				break;

			case 'week':
				$period = "DATE(`date` - INTERVAL (DAYOFWEEK(`date`) - 1) DAY)";
				$current->modify('-' . $current->format('w') . ' days');
				$step = '+1 week';
				break;

			case 'day':
			default:
				$period = "DATE(`date`)";
				$step = '+1 day';
				break;
		}

		$query = "SELECT " . $period . " AS period, COUNT(*) AS views, COUNT(DISTINCT `ip`) AS visitors
			FROM `#__xgroups_pages_hits`
			WHERE `gidNumber`=" . $database->quote((int) $gid) . "
			AND `date` >= " . $database->quote($start . ' 00:00:00') . "
			AND `date` < " . $database->quote($next->format('Y-m-d') . ' 00:00:00');
		if ($pageid)
		{
			$query .= " AND `pageid`=" . $database->quote((int) $pageid);
		}
		$query .= " GROUP BY period";

		$database->setQuery($query);
		$rows = $database->loadAssocList('period');
		if (!$rows)
		{
			$rows = array();
		}

		// Include every period in the range, even those without hits.
		// Periods follow the calendar, so the first and last may extend past
		// the range; those only count the days inside it and are flagged partial.
		$traffic = array();
		while ($current <= $last)
		{
			$key = $current->format('Y-m-d');

			$periodEnd = clone $current;
			$periodEnd->modify($step . ' -1 day');
			$periodEnd = $periodEnd->format('Y-m-d');

			$from = max($key, $start);
			$to   = min($periodEnd, $end);

			$traffic[] = array(
				'date'     => $key,
				'from'     => $from,
				'to'       => $to,
				'partial'  => ($from != $key || $to != $periodEnd),
				'views'    => isset($rows[$key]) ? (int) $rows[$key]['views'] : 0,
				'visitors' => isset($rows[$key]) ? (int) $rows[$key]['visitors'] : 0
			);

			$current->modify($step);
		}

		return $traffic;
	}

	/**
	 * Get a count of all blog entries
	 *
	 * @param      string $gid Group alias
	 * @return     integer
	 */
	public static function getGroupBlogCount($gid)
	{
		if (!$gid)
		{
			return 0;
		}

		include_once \Component::path('com_blog') . DS . 'models' . DS . 'entry.php';

		$total = \Components\Blog\Models\Entry::all()
			->whereEquals('scope', 'group')
			->whereEquals('scope_id', $gid)
			->where('state', '!=', \Components\Blog\Models\Entry::STATE_DELETED)
			->total();

		return $total;
	}

	/**
	 * Get a count of all blog comments
	 *
	 * @param      string $gid Group alias
	 * @return     integer
	 */
	public static function getGroupBlogCommentCount($gid)
	{
		if (!$gid)
		{
			return 0;
		}

		$database = App::get('db');

		$query = "SELECT count(*) FROM `#__blog_entries` as be, `#__blog_comments` as bc WHERE be.scope='group' AND be.scope_id=" . $database->quote($gid) . " AND be.id=bc.entry_id";
		$database->setQuery($query);

		$count = $database->loadResult();
		return $count;
	}

	/**
	 * Get a count of all the group calendar events
	 *
	 * @param      string $gid Group alias
	 * @return     integer
	 */
	public static function getGroupCalendarCount($gid)
	{
		$database = App::get('db');

		$query = "SELECT COUNT(*) FROM `#__events` WHERE scope=".$database->quote('group')." AND scope_id=" . $database->quote($gid) . " AND state=1";
		$database->setQuery($query);
		return $database->loadResult();
	}
}
