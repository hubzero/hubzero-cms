<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Helpers;

use Components\Groups\Models\Page;
use Components\Groups\Tables\PageHit;
use Components\Groups\Models\Orm\Field;
use Hubzero\Facades\Component;
use Hubzero\Facades\Event;
use Hubzero\Facades\Request;
use Hubzero\Facades\Config;
use Hubzero\Facades\Route;
use Hubzero\Facades\User;
use Hubzero\Facades\Lang;
use Hubzero\Facades\App;
use stdClass;
use Hubzero\Facades\Date;

class Pages
{
    /**
     * Build default home page object,
     * Check to see if group have a home page override
     *
     * @param    \Hubzero\User\Group    $group    \Hubzero\User\Group Object
     * @param    \Hubzero\Base\Model\ItemList|null  $pages  The group's pages
     * @return   \Hubzero\Base\Model\ItemList|null
     */
    public static function addHomePage($group, $pages = null)
    {
        if (!$pages) {
            return $pages;
        }

        // check to see if we have a home page override
        if ($pages->fetch('home', 1) !== null) {
            $home = $pages->fetch('home', 1);
            $home->set('alias', 'overview');
            return $pages;
        }

        // create page object
        $home = new Page(0);
        $home
            ->set('id', 0)
            ->set('gidNumber', $group->get('gidNumber'))
            ->set('title', 'Home')
            ->set('alias', 'overview')
            ->set('ordering', 0)
            ->set('state', 1)
            ->set('privacy', 'default')
            ->set('home', 1)
            ->set('parent', 0);

        // create page version object
        $homeVersion = new Page\Version(0);
        $homeVersion
            ->set('pageid', 0)
            ->set('version', 1)
            ->set('approved', 1)
            ->set('content', self::getDefaultHomePage($group));

        // add the version to home page object
        $home->versions()->add($homeVersion);

        // add default home page to view
        $pages->add($home);

        // return updated pages
        return $pages;
    }

    /**
     * Get Default Home Page
     *
     * @param    \Hubzero\User\Group    $group    \Hubzero\User\Group Object
     * @return   string
     */
    public static function getDefaultHomePage($group)
    {
        // create view object
        $view = new \Hubzero\Component\View([
            'name'   => 'pages',
            'layout' => '_view_default',
        ]);
        $groupConfig = Component::params('com_groups');
        $customFields = $groupConfig->get('custom_fields');
        // pass vars to view
        $view->set('user', User::getInstance());
        $view->set('group', $group);
        $view->set('fields', Field::getAllGroupFields($group->get('gidNumber')));
        // get group desc
        $view->set('publicDesc', $view->get('group')->getDescription('parsed', 0, 'public'));
        $view->set('privateDesc', $view->get('group')->getDescription('parsed', 0, 'private'));

        // make sure we have a public desc
        if ($view->get('publicDesc') == '') {
            $view->set('publicDesc', $view->get('group')->get('description'));
        }

        // return template
        return $view->loadTemplate();
    }

    /**
     * Is page Active based on current segment
     *
     * @param  mixed  $page
     * @return boolean       [description]
     */
    public static function isPageActive($page)
    {
        $segments = self::getCurrentPathSegments();
        return $page->get('alias') == array_pop($segments);
    }

    /**
     * Get Current Route Segments
     *
     * @return  array<mixed>
     */
    private static function getCurrentPathSegments()
    {
        // get group
        $cn = Request::getString('cn', '');
        $group = \Hubzero\User\Group::getInstance($cn) ?: new \Hubzero\User\Group();

        // use Route so in case the hub is /members/groups/... instead of top level /groups
        $root = trim(Request::base(true), '/');
        $base = trim(Route::url('index.php?option=com_groups&cn=' . $group->get('cn')), '/');
        if ($root) {
            $base = substr($base, strlen($root));
        }

        if (preg_match("/^\/?groups\/(.*?)/i", Request::path())) {
            // remove /groups/{group_cname} from path
            $path = trim(str_replace($base, '', Request::path()), '/');

            if ($path == 'index.php') {
                return [];
            }

            $segments = explode('/', $path);
        } else {
            // Try to find a menu item
            $item = App::get('menu')->getActive();
            // Strip the menu route from the URI
            $up = ltrim(Request::path(), '/');
            $path = trim(substr($up, strlen($item ? $item->route : '')), '/');
            // Check if the first segment is the group name.
            // Due to the way some paths are built, a menu item can result
            // in a path like /menualias/cn/page instead of /menualias/page
            $segments = explode('/', $path);
            if ($segments[0] == $cn) {
                array_shift($segments);
            }
        }

        // get path segments & clean up
        // return path segments
        return array_values(array_filter($segments));
    }

    /**
     * Get True Group Tab
     *
     * Since we trick the overview tab to allow for displaying group pages,
     * php pages, group login, or group components, this allows us to get the true active tab
     * for use with displaying the correct content
     *
     * @param    \Hubzero\User\Group  $group    \Hubzero\User\Group Object
     * @param   \Hubzero\Base\Model\ItemList  $pages  The group's pages
     * @return   \Components\Groups\Models\Page|null  The page
     */
    public static function getActivePage($group, $pages)
    {
        // get path segments
        $segments = self::getCurrentPathSegments();

        // vars to hold page objs
        $page = null;
        $temp = $pages->filter(function ($page) {
            if (
                $page->get('alias') == 'overview'
                && $page->get('depth') == 0
            ) {
                return $page;
            }
        });
        $homePage = $temp->first();

        // if we dont have segments that means were on the
        // overview page
        if (
            count($segments) == 0
            || $segments[0] == 'overview'
        ) {
            return $homePage;
        }

        // loop through each segment to to get right page
        // make sure a page was found
        $urlString = ltrim(implode('/', $segments), '/');
        foreach ($pages as $p) {
            if (ltrim($p->url(false), '/') == $urlString) {
                $page = $p;
                break;
            }
        }

        // make sure we have page
        // make sure page is child of parent
        if (!$page) {
            return null;
        }

        // return page object
        return $page;
    }

    /**
     * Is Current User a Page Approver?
     *
     * @param   mixed  $username
     * @return bool
     */
    public static function isPageApprover($username = null)
    {
        $username  = (!is_null($username)) ? $username : User::get('username');
        return (in_array($username, self::getPageApprovers())) ? true : false;
    }

    /**
     * Get page approvers
     *
     * @return array<mixed>
     */
    public static function getPageApprovers()
    {
        $approvers = Component::params('com_groups')->get('approvers', '');
        return array_map("trim", explode(',', $approvers));
    }

    /**
     * Get page approvers Emails and names
     * (used for emailing purposes)
     *
     * @return array<mixed>
     */
    public static function getPageApproversEmail()
    {
        $emails    = [];
        $approvers = self::getPageApprovers();

        foreach ($approvers as $approver) {
            $profile = User::getInstance($approver);
            if ($profile->get('id')) {
                $emails[$profile->get('email')] = $profile->get('name');
            }
        }

        return $emails;
    }

    /**
     * Send mail to page approvers
     *
     * @param     string  $type      type of object needing approval
     * @param     \Components\Groups\Models\Module|\Components\Groups\Models\Page  $object    object needing approval
     * @param     \Hubzero\User\Group|null  $group   the object's group; by default, the one the request names
     * @return    void
     */
    public static function sendApproveNotification($type, $object, $group = null)
    {
        // build title
        $title = Lang::txt('Page "%s" Requires Approval', $object->get('title'));
        if ($type == 'module') {
            $title = Lang::txt('Module "%s" Requires Approval', $object->get('title'));
        }

        // get approvers w/ emails
        $approvers = self::getPageApproversEmail();

        // subject details
        $subject = Config::get('sitename') . ' ' . Lang::txt('Groups') . ', ' . $title;

        // from details
        $from = [
            'name'  => Config::get('sitename') . ' ' . Lang::txt('Groups'),
            'email' => Config::get('mailfrom'),
        ];

        // build html email
        $eview = new \Hubzero\Mail\View([
            'base_path' => dirname(__DIR__) . DS . 'site',
            'name'      => 'emails',
            'layout'    => $type . '_plain',
        ]);
        $eview->set('option', Request::getCmd('option', 'com_groups'));
        $eview->set('controller', Request::getCmd('controller', 'groups'));
        $eview->set(
            'group',
            $group ?: \Hubzero\User\Group::getInstance(Request::getCmd('cn', Request::getCmd('gid'))),
        );
        $eview->set('object', $object);

        $plain = $eview->loadTemplate(false);
        $plain = str_replace("\n", "\r\n", $plain);

        $eview->setLayout($type);
        $html = $eview->loadTemplate();
        $html = str_replace("\n", "\r\n", $html);

        // create new message
        $message = new \Hubzero\Mail\Message();

        // build message object and send
        $message
            ->setSubject($subject)
            ->addFrom($from['email'], $from['name'])
            ->setTo($from['email'], $from['name'])
            ->setBcc($approvers)
            ->addHeader('X-Mailer', 'PHP/' . phpversion())
            ->addHeader('X-Component', 'com_groups')
            ->addHeader('X-Component-Object', $type . '_approval')
            ->addPart($plain, 'text/plain')
            ->addPart($html, 'text/html')
            ->send();
    }

    /**
     * Send mail that page has been approved
     *
     * @param     string  $type      type of object just approved
     * @param     \Components\Groups\Models\Module|\Components\Groups\Models\Page  $object    object approved
     * @return    void
     */
    public static function sendApprovedNotification($type, $object)
    {
        // build title
        $title = Lang::txt('Page "%s" Approved', $object->get('title'));
        if ($type == 'module') {
            $title = Lang::txt('Module "%s" Approved', $object->get('title'));
        }

        // get \Hubzero\User\Group object
        $group = \Hubzero\User\Group::getInstance(Request::getCmd('cn', Request::getCmd('gid')))
            ?: new \Hubzero\User\Group();

        // array to hold manager emails
        $managers = [];

        // get all manager email addresses
        foreach ($group->get('managers') as $m) {
            $profile = User::getInstance($m);
            if ($profile->get('id')) {
                $managers[$profile->get('email')] = $profile->get('name');
            }
        }

        // subject details
        $subject = Config::get('sitename') . ' ' . Lang::txt('Groups') . ', ' . $title;

        // from details
        $from = [
            'name'  => Config::get('sitename') . ' ' . Lang::txt('Groups'),
            'email' => Config::get('mailfrom'),
        ];

        // build html email
        $eview = new \Hubzero\Component\View([
            'base_path' => dirname(__DIR__) . DS . 'site',
            'name'      => 'emails',
            'layout'    => $type,
        ]);

        $eview->set('option', Request::getCmd('option', 'com_groups'));
        $eview->set('controller', Request::getCmd('controller', 'groups'));
        $eview->set('group', $group);
        $eview->set('object', $object);
        $html = $eview->loadTemplate();
        $html = str_replace("\n", "\r\n", $html);

        // create new message
        $message = new \Hubzero\Mail\Message();

        // build message object and send
        $message
            ->setSubject($subject)
            ->addFrom($from['email'], $from['name'])
            ->setTo($from['email'], $from['name'])
            ->setBcc($managers)
            ->addHeader('X-Mailer', 'PHP/' . phpversion())
            ->addHeader('X-Component', 'com_groups')
            ->addHeader('X-Component-Object', $type . '_approved')
            ->addPart($html, 'text/html')
            ->send();
    }

    /**
     * Whether content has to wait for a page approver
     *
     * @param   string  $content  Content already filtered for the group it is in
     * @return  bool
     */
    public static function needsApproval($content)
    {
        return str_contains($content, '<?') || str_contains($content, '<script');
    }

    /**
     * Get the privacy a new page starts with
     *
     * In a group that isn't fully public, members only, so private group
     * content isn't published publicly by default. ('default' privacy would
     * inherit the overview tab's access, which can be public even on a
     * restricted group.) The author can still choose otherwise.
     *
     * @param   \Hubzero\User\Group  $group
     * @return  string
     */
    public static function defaultPrivacy($group)
    {
        $isPrivateGroup = ($group->get('join_policy') != 0 || $group->get('discoverability') == 1);

        return $isPrivateGroup ? 'members' : 'default';
    }

    /**
     * Save content as a page's next version
     *
     * The site and the API both save through here, so neither can publish
     * what the other would have held back: content is filtered for the kind of
     * group it is in, and a version with PHP or scripts in it is stored
     * unapproved and mailed to the page approvers. Content that is the same as
     * the newest version's makes no new version.
     *
     * @param   \Hubzero\User\Group  $group
     * @param   \Components\Groups\Models\Page  $page  The page, already stored
     * @param   \Components\Groups\Models\Page\Version  $version  A new version holding the content
     * @return  bool  False when it was not stored; the version has the error
     */
    public static function saveVersion($group, $page, $version)
    {
        if (!is_object($group->params)) {
            $group->params = new \Hubzero\Config\Registry($group->params);
        }
        $version->set('page_trusted', $group->params->get('page_trusted', 0));

        // get currrent version #
        $currentVersionNumber = $page->version()->get('version');

        // did the page content change?
        $oldContent = trim($page->version()->get('content', ''));
        $newContent = trim((string) $version->get('content', ''));

        if (!$version->get('page_trusted', 0)) {
            $newContent = Page\Version::purify($newContent, $group->isSuperGroup());
        }

        // only create a new version and send approve notif if content has changed
        if ($oldContent === $newContent) {
            return true;
        }

        // set page version vars
        $version->set('pageid', $page->get('id'));
        $version->set('version', $currentVersionNumber + 1);
        $version->set('created', Date::toSql());
        $version->set('created_by', User::get('id'));
        $version->set('approved', 1);
        $version->set('approved_on', Date::toSql());
        $version->set('approved_by', User::get('id'));

        // if we have php or script tags we must get page approved by admin
        // check the $newContent var since its already been purified
        // and has has php/script tags removed if not super group
        if (self::needsApproval($newContent)) {
            $version->set('approved', 0);
            $version->set('approved_on', null);
            $version->set('approved_by', null);
        }

        // check version again (because were not on store() method)
        if (!$version->check()) {
            return false;
        }

        // save version settings
        // dont run check on version store, skips onContentBeforeSave in Html format hadler
        if (!$version->store(false, $group->isSuperGroup())) {
            return false;
        }

        // send to approvers
        if ($version->get('approved', 0) == 0) {
            self::sendApproveNotification('page', $page, $group);
        }

        return true;
    }

    /**
     * Make an older version of a page its newest one again
     *
     * It keeps the approval it had: a version still waiting for an approver
     * goes on waiting.
     *
     * @param   \Hubzero\User\Group  $group
     * @param   \Components\Groups\Models\Page  $page
     * @param   \Components\Groups\Models\Page\Version  $version  The version to copy; becomes the copy
     * @return  bool  False when it was not stored; the version has the error
     */
    public static function restoreVersion($group, $page, $version)
    {
        // get the current version for this page
        $currentVersionNumber = $page->version()->get('version');

        // duplicate page version unsetting the id & updating version #
        $version->set('id', null);
        $version->set('version', $currentVersionNumber + 1);

        // attempt to save new version
        return $version->store(false, $group->isSuperGroup());
    }

    /**
     * Log something done to a group's pages or categories
     *
     * It goes to the group, to whoever did it and to each manager.
     *
     * @param   \Hubzero\User\Group  $group
     * @param   array<string, mixed>  $activity
     * @return  void
     */
    public static function logActivity($group, $activity)
    {
        $recipients = [
            ['group', $group->get('gidNumber')],
            ['user', User::get('id')],
        ];
        foreach ($group->get('managers') as $recipient) {
            $recipients[] = ['user', $recipient];
        }

        Event::trigger('system.logActivity', [
            'activity'   => $activity,
            'recipients' => $recipients,
        ]);
    }

    /**
     * Get code flags
     *
     * @return  array<string, mixed>
     */
    public static function getCodeFlags()
    {
        return [
            'php' => [
                'minor'    => [],
                'elevated' => [
                    'include',
                    'require',
                    'call_user_func',
                    'curl',
                    'chgrp',
                    'chmod',
                    'file_put_contents',
                    'file_get_contents',
                    'lchgrp',
                    'lchown',
                    'link',
                    'mkdir',
                    'move_uploaded_file',
                    'rename',
                    'rmdir',
                    'symlink',
                    'tempnam',
                    'touch',
                    'unlink',
                ],
                'severe'   => [
                    'die',
                    'exit',
                    'exec',
                    'dl',
                    'show_source',
                    'apache_',
                    'closelog',
                    'debugger_',
                    'define_syslog_variables',
                    'escapeshellarg',
                    'escapeshellcmd',
                    'openlog',
                    'passthru',
                    'pclose',
                    'pcntl_exec',
                    'popen',
                    'proc_',
                    'shell_exec',
                    'syslog',
                    'system',
                    'url_exec',
                    'assert',
                    'posix_',
                    'phpinfo',
                    'eval',
                    'define_syslog_variables',
                    'fp',
                    'fput',
                    'ftp_',
                    'ini_',
                    'inject_code',
                    'mysqli_',
                    'php_uname',
                    'phpAds_',
                    'system',
                    'xmlrpc_entity_decode',
                ],
            ],
            'mysql' => [
                'minor'    => [],
                'elevated' => [],
                'severe'   => [
                    'drop',
                    'rename',
                    'truncate',
                    'delete',
                ],
            ],
        ];
    }

    /**
     * Get page checkout details
     *
     * @param    mixed  $pageid    Id of page to get info
     * @return   \stdClass|null
     */
    public static function getCheckout($pageid)
    {
        $db = App::get('db');

        // get person who has page checkedout
        $sql = "SELECT * FROM `#__xgroups_pages_checkout`"
            . " WHERE `userid`<>" . User::get('id')
            . " AND `pageid`=" . $db->quote((int) $pageid)
            . " ORDER BY `when` LIMIT 1";
        $db->setQuery($sql);
        return $db->loadObject();
    }

    /**
     * Checkout Page
     *
     * @param    mixed  $pageid    Id of page to get info
     *
     * @return  void
     */
    public static function checkout($pageid)
    {
        $db = App::get('db');

        // check in other pages
        self::checkinForUser();

        // mark page as checked out
        $sql = "INSERT INTO `#__xgroups_pages_checkout` (`pageid`,`userid`,`when`)
			    VALUES("
            . $db->quote((int) $pageid) . ","
            . $db->quote((int) User::get('id')) . ", "
            . $db->quote(Date::toSql()) . ");";
        $db->setQuery($sql);
        $db->query();
    }

    /**
     * Checkin Page
     *
     * @param    mixed  $pageid    Id of page to get info
     *
     * @return  void
     */
    public static function checkin($pageid)
    {
        $db = App::get('db');

        // check in page
        $sql = "DELETE FROM `#__xgroups_pages_checkout` WHERE `pageid`=" . $db->quote((int) $pageid);
        $db->setQuery($sql);
        $db->query();
    }

    /**
     * Checkin all pages for user
     *
     * @return   void
     */
    public static function checkinForUser()
    {
        $db = App::get('db');

        // check in all pages for this user
        $sql = "DELETE FROM `#__xgroups_pages_checkout` WHERE `userid`=" . $db->quote((int) User::get('id'));
        $db->setQuery($sql);
        $db->query();
    }

    /**
     * Checkin in all abandoned checkouts
     *
     * @return   void
     */
    public static function checkinAbandoned()
    {
        $db = App::get('db');

        // check in all pages for this user
        $sql = "DELETE FROM `#__xgroups_pages_checkout` WHERE `when` < NOW() - INTERVAL 12 HOUR";
        $db->setQuery($sql);
        $db->query();
    }

    /**
     * Display Group Page
     *
     * @param    \Hubzero\User\Group    $group    \Hubzero\User\Group Object
     * @param    \Components\Groups\Models\Page|null    $page     \Components\Groups\Models\Page Object
     * @param   bool  $markHit
     * @return   string
     */
    public static function displayPage($group, $page, $markHit = true)
    {
        // create view object
        $view = new \Hubzero\Component\View([
            'name'   => 'pages',
            'layout' => '_view',
        ]);

        // if super group add super group folder
        // to available paths
        if ($group->isSuperGroup()) {
            $base = $group->getBasePath();
            $view->addTemplatePath(PATH_APP . $base . DS . 'template' . DS . 'pages');
        }

        // get needed vars
        $database    = App::get('db');
        $authorized  = \Components\Groups\Helpers\View::authorize($group);
        $version     = ($page) ? $page->approvedVersion() : null;

        // stops from displaying pages that dont exist
        if ($page === null) {
            App::abort(404, Lang::txt('Group Page Not Found'));
        }

        // stops from displaying unpublished pages
        // make sure we have approved version to display
        if ($page->get('state') == $page::APP_STATE_UNPUBLISHED || $version === null) {
            // determine which layout to use
            $layout = ($version === null) ? '_view_notapproved' : '_view_unpublished';

            // show unpublished or no version layout
            $hasPagePermission = Permissions::userHasPermissionForGroupAction($group, 'group.pages');
            if ($authorized == 'manager' || $hasPagePermission) {
                $view->setLayout($layout);
                $view->set('group', $group);
                $view->set('page', $page);
                $view->set('version', $version);
                return $view->loadTemplate();
            }

            // show 404
            App::abort(404, Lang::txt('Group Page Not Found'));
        }

        // build page hit object
        // mark page hit
        if ($markHit) {
            $groupsTablePageHit = new PageHit($database);
            $pageHit            = new stdClass();
            $pageHit->gidNumber = $group->get('gidNumber');
            $pageHit->pageid    = $page->get('id');
            $pageHit->userid    = User::get('id');
            $pageHit->date      = date('Y-m-d H:i:s');
            $pageHit->ip        = Request::ip();
            $groupsTablePageHit->save($pageHit);
        }

        // parse old wiki content
        //$content = self::parseWiki($group, $version->get('content'), $fullparse = true);
        $noContentMsg = '<p class="warning">'
            . Lang::txt('COM_GROUPS_PAGES_PAGE_NO_CONTENT') . '</p>';
        $content = $version->get('content', $noContentMsg);

        // parse php tags and modules
        $content = self::parse($group, $page, $content);

        // set content
        $version->set('content', trim($content));

        // set vars to view
        $view->set('user', User::getInstance());
        $view->set('group', $group);
        $view->set('page', $page);
        $view->set('version', $version);
        $view->set('authorized', $authorized);
        $view->set('config', Component::params('com_groups'));
        $view->set('option ', 'com_groups');

        // return rendered template
        return $view->loadTemplate();
    }

    /**
     * Parse Wiki content
     *
     * @param    \Hubzero\User\Group    $group        \Hubzero\User\Group Object
     * @param    string    $content      Content to parse
     * @param    BOOL      $fullparse    Fully parse wiki content
     * @return   string
     */
    public static function parseWiki($group, $content, $fullparse = true)
    {
        // do we have wiki content that needs parsing?
        if (self::isWiki($content)) {
            // create path
            $path = Component::params('com_groups')->get('uploadpath');

            // build wiki config
            $wikiConfig = [
                'option'   => 'com_groups',
                'scope'    => '',
                'pagename' => $group->get('cn'),
                'pageid'   => 0,
                'filepath' => $path . DS . $group->get('gidNumber') . DS . 'uploads',
                'domain'   => $group->get('cn'),
            ];

            // create wiki parser
            $wikiParser = \Components\Wiki\Helpers\Parser::getInstance();

            // parse content
            $content = $wikiParser->parse("\n" . $content, $wikiConfig, $fullparse);
        }

        //return content
        return (string) $content;
    }

    /**
     * Function to determine if content contains wiki syntax
     *
     * @param  mixed  $content
     * @return boolean          [description]
     */
    private static function isWiki($content)
    {
        // trim content
        $content = trim($content);

        // First, remove <pre> tags
        //   This is in case the content is HTML but contains a block of
        //   sample wiki markup.
        $content = (string) preg_replace('/<pre>(.*?)<\/pre>/i', '', $content);

        // If wiki <pre> syntax is found
        if ((strstr($content, '{{{') && strstr($content, '}}}')) || strstr($content, '#!html')) {
            return true;
        }

        // If wiki bold syntax is found (highly unlikely HTML content will contain this string)
        if (
            preg_match('/\'\'\'(.*?)\'\'\'/i', $content)
            || preg_match('/===(.*?)===/i', $content)
        ) {
            return true;
        }

        // If no HTML tags found ...
        $htmlPattern = '/^(<([a-z]+)[^>]*>.+<\/([a-z]+)[^>]*>'
            . '|<(\?|%|([a-z]+)[^>]*).*(\?|%|)>)/is';
        if (!preg_match($htmlPattern, $content)) {
            return true;
        }
        return false;
    }

    /**
     *  Parse Page Includes & php
     *
     * @param   \Hubzero\User\Group  $group
     * @param   \Components\Groups\Models\Page  $page
     * @param   mixed  $document
     * @return      string
     */
    private static function parse($group, $page, $document)
    {
        // create new group document helper
        $groupDocument = new Document();

        // strip out scripts & php tags if not super group
        $params = new \Hubzero\Config\Registry($group->params);

        if (!$group->isSuperGroup() && !$params->get('page_trusted', 0)) {
            $document = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $document);
            $document = preg_replace('/<\?[\s\S]*?\?>/', '', $document);
        }

        //get config
        $config = Component::params('com_groups');

        // are we allowed to display group modules
        if (!$group->isSuperGroup() && !$config->get('page_modules', 0)) {
            $groupDocument->set('allowed_tags', []);
        }

        // set group doc needed props
        // parse and render content
        $groupDocument
            ->set('group', $group)
            ->set('page', $page)
            ->set('document', $document)
            ->parse()
            ->render();

        // get doc content
        $document = $groupDocument->output();

        // if there is PHP were safe to assume its not Wiki content
        $formatHandler = '';
        if (str_contains($document, '<?php')) {
            $formatHandler = '<!-- {FORMAT:HTML} -->';
        }

        // only parse php if Super Group
        if ($group->isSuperGroup()) {
            // run as closure to ensure no $this scope
            $eval = function () use ($document) {
                ob_start();
                eval("?>$document<?php ");
                return (string) ob_get_clean();
            };
            $document = $eval();
        }

        // return content
        // add HTML format handler. Basically if php is in content lets make sure wiki handler doesnt touch it.
        // addresses cases where html an html tag not the first string in the content block
        return $formatHandler . $document;
    }

    /**
     * Generate Group Page Preview
     *
     * @param    mixed  $page   Group page object
     * @param   mixed  $version
     * @param   bool  $contentOnly
     * @return   string
     */
    public static function generatePreview($page, $version = 0, $contentOnly = false)
    {
        // get groups
        $gidNumber = $page->get('gidNumber');
        $group     = \Hubzero\User\Group::getInstance($gidNumber) ?: new \Hubzero\User\Group();

        //get config
        $config = Component::params('com_groups');

        // load page version
        $content = $page->version($version)->content('parsed');

        // create new group document helper
        $groupDocument = new Document();

        // strip out scripts & php tags if not super group
        if (!$group->isSuperGroup()) {
            $content = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $content);
            $content = preg_replace('/<\?[\s\S]*?\?>/', '', $content);
        }

        // are we allowed to display group modules
        if (!$group->isSuperGroup() && !$config->get('page_modules', 0)) {
            $groupDocument->set('allowed_tags', []);
        }

        // set group doc needed props
        // parse and render content
        $groupDocument
            ->set('group', $group)
            ->set('page', $page)
            ->set('document', $content)
            ->parse()
            ->render();

        // get doc content
        $content = $groupDocument->output();

        // only parse php if Super Group
        if ($group->isSuperGroup()) {
            // run as closure to ensure no $this scope
            $eval = function () use ($content) {
                ob_start();
                eval("?>$content<?php ");
                return (string) ob_get_clean();
            };
            $content = $eval();
        }

        // do we want to retun only content?
        if ($contentOnly) {
            return $content;
        }

        // get group css
        $pageCss = View::getPageCss($group);

        $css = '';
        foreach ($pageCss as $p) {
            $p = rtrim(Request::root(), '/') . '/' . ltrim($p, '/');
            $css .= '<link rel="stylesheet" href="' . $p . '" />';
        }

        // output html
        // return html
        return '<!DOCTYPE html>
				<html>
					<head>
						<title>' . $group->get('description') . '</title>
						' . $css . '
						<style>#system-debug { display: none !important; }</style>
					</head>
					<body class="group-page-preview">
						' . $content . '
					</body>
				</html>';
    }
}
