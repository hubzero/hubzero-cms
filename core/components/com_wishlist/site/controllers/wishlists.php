<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Wishlist\Site\Controllers;

use Components\Wishlist\Models\Wishlist;
use Components\Wishlist\Models\Wish;
use Components\Wishlist\Models\Attachment;
use Components\Wishlist\Models\Comment;
use Components\Wishlist\Models\Plan;
use Components\Wishlist\Models\Vote;
use Components\Wishlist\Helpers\Economy;
use Hubzero\Component\SiteController;
use Hubzero\Utility\Str;
use Hubzero\Content\Server;
use Hubzero\Bank\Teller;
use Hubzero\Facades\Filesystem;
use Hubzero\Facades\Component;
use Hubzero\Facades\Request;
use Hubzero\Facades\Pathway;
use Hubzero\Facades\Config;
use Hubzero\Facades\Event;
use Hubzero\Facades\Lang;
use Hubzero\Facades\User;
use Hubzero\Facades\Date;
use Hubzero\Facades\App;
use Hubzero\Facades\Document;
use Hubzero\Facades\Html;
use Hubzero\Facades\Route;

/**
 * Wishlist controller class
 *
 * Set on the controller as it runs:
 *
 * @property  int     $banking      Whether points can be offered, set by execute() and a task
 * @property  int     $_admin       The user's role on the list (0 to 3), set by authorizeAdmin()
 * @property  string  $_title       The page title, set by buildTitle()
 * @property  string  $_subtitle    The page subtitle, set by a task
 * @property  string  $_list_title  The title of the list being shown
 * @property  string  $_msg         A message for the user, set by a task
 * @property  string  $_wishtitle   The subject of the wish being shown
 * @property  string  $_wishpath    The link to the wish being shown
 * @property  string  $_taskname    The pathway name of the task, set by a task
 * @property  string  $_taskpath    The pathway link of the task, set by a task
 * @property  int     $_listid      The list whose settings are shown, set by settingsTask()
 * @property  int     $listid       The list being shown, kept for plugins (unread)
 *
 * @property  mixed  $plugin
 */
class Wishlists extends SiteController
{
    /**
     * Determine task and execute
     *
     * @return  void
     */
    public function execute()
    {
        $upconfig = Component::params('com_members');
        $this->banking = $this->config->get('banking', $upconfig->get('bankAccounts', 0));

        $this->registerTask('__default', 'wishlist');
        $this->registerTask('editprivacy', 'editwish');
        $this->registerTask('grantwish', 'editwish');
        $this->registerTask('withdraw', 'deletewish');
        $this->registerTask('add', 'addwish');

        parent::execute();
    }

    /**
     * Build the page title
     *
     * @return  void
     */
    protected function buildTitle()
    {
        $this->_title = Lang::txt(strtoupper($this->option));

        // The site's own list is called "Wish list", and the component is
        // called "Wish List", so the page called itself "Wish List - Wish
        // list". A list whose name only repeats the component's adds nothing.
        if ($this->_list_title && strcasecmp(trim($this->_list_title), trim($this->_title)) !== 0) {
            $this->_title .= ' - ' . $this->_list_title;
        }
        if ($this->task && in_array($this->task, ['settings', 'add'])) {
            $this->_title .= ': ' . Lang::txt(strtoupper($this->option) . '_' . strtoupper($this->task));
        }
        Document::setTitle($this->_title);
    }

    /**
     * Build the breadcrumbs
     *
     * @param   \Components\Wishlist\Models\Wishlist  $wishlist  Wishlist
     * @return  void
     */
    protected function buildPathway($wishlist)
    {
        Pathway::clear();

        $comtitle  = Lang::txt(strtoupper($this->option));
        $comtitle .= ($this->_list_title
            && strcasecmp(trim($this->_list_title), trim($comtitle)) !== 0)
            ? ' - ' . $this->_list_title
            : '';

        $wishlist->pathway();

        if ($this->task) {
            switch ($this->task) {
                case 'wish':
                    Pathway::append(
                        $this->_wishtitle,
                        $this->_wishpath,
                    );
                    break;
                case 'add':
                case 'savewish':
                case 'editwish':
                    Pathway::append(
                        $this->_taskname,
                        $this->_taskpath,
                    );
                    break;
                case 'settings':
                    Pathway::append(
                        Lang::txt(strtoupper($this->option . '_' . $this->task)),
                        'index.php?option=' . $this->option . '&task=settings&id=' . $this->_listid,
                    );
                    break;
                case 'view':
                case 'cancel':
                case 'reply':
                case 'rateitem':
                case 'savereply':
                case 'savevote':
                case 'saveplan':
                case 'movewish':
                case 'editprivacy':
                case 'grantwish':
                case 'deletewish':
                case 'withdraw':
                case 'addbonus':
                case 'wishlist':
                case 'display':
                    // nothing
                    break;

                default:
                    // XSS fix, passing raw user supplied/maniuplatable data to function that creates link.
                    // See ticket 1420
                    Pathway::append(
                        Lang::txt(strtoupper($this->option) . '_' . strtoupper($this->task)),
                        'index.php?option=' . $this->option . '&task=' . htmlentities($this->task),
                    );
                    break;
            }
        }
    }

    /**
     * Display a login form
     *
     * @param   string|null  $return  URL to return to after logging in. Defaults to the current URL.
     * @return  void
     */
    public function loginTask($return = null)
    {
        if (User::isGuest()) {
            if (!$return) {
                $return = Request::getString(
                    'REQUEST_URI',
                    Route::url('index.php?option=' . $this->option . '&task=' . $this->task, false, true),
                    'server',
                );
            }
            $return = base64_encode($return);
            App::redirect(
                Route::url('index.php?option=com_users&view=login&return=' . $return, false),
                $this->_msg,
                'warning',
            );
        }
    }

    /**
     * Show a list of entries for this list
     *
     * @return  void
     */
    public function wishlistTask()
    {
        $params = App::get('menu.params');

        // Incoming
        $id     = Request::getInt('id', $params->get('id', 0));
        $refid  = Request::getInt('rid', $params->get('rid', 1));
        $cat    = Request::getWord('category', $params->get('category', 'general'));
        $saved  = Request::getInt('saved', 0);

        // are we viewing this from within a plugin?
        $plugin = (isset($this->plugin) && $this->plugin != '') ? $this->plugin : '';

        $cats = $this->config->get('categories', 'general, resource');
        if ($cat && !preg_replace("/" . $cat . "/", '', $cats) && !$plugin) {
            // oups, this looks like a wrong URL
            App::redirect(
                Route::url('index.php?option=' . $this->option),
            );
        }

        if ($id) {
            $model = Wishlist::oneOrFail($id);
        } else {
            $refid = $refid ?: 1;
            $cat   = $cat ?: 'general';

            $model = Wishlist::oneByReference($refid, $cat);

            if ($model->isNew()) {
                $model->set('referenceid', $refid);
                $model->set('category', $cat);
                $model->stage();
            }
        }

        // cannot find this list
        if (!$model->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        // remember list id for plugin use
        $this->listid = isset($this->listid) ? $this->listid : $id;

        // get admin privileges
        $this->authorizeAdmin();

        // Authorize list owners
        if (!User::isGuest()) {
            $owners = $model->getOwners($this->config->get('group'));

            if (in_array(User::get('id'), $owners['individuals'])) {
                $this->_admin = 2;
            } elseif (in_array(User::get('id'), $owners['advisory'])) {
                $this->_admin = 3;
            }
        }

        $model->set('admin', $this->_admin);

        // Set page title
        $this->_list_title = ($model->isPublic() || $this->_admin == 2)
            ? $model->get('title')
            : '';
        $this->_subtitle   = ($model->isPublic() || $this->_admin == 2)
            ? $model->get('title')
            : '';
        $this->buildTitle();

        // Set the pathway
        $this->buildPathway($model);

        // need to log in to private list
        if (!$model->isPublic() && User::isGuest()) {
            if (!$plugin) {
                $this->_msg = Lang::txt('COM_WISHLIST_WARNING_WISHLIST_PRIVATE_LOGIN_REQUIRED');
                $this->loginTask();
                return;
            } else {
                // not authorized
                App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
            }
        }

        // Query filters defaults
        $dflt = isset($this->banking) && $this->banking ? 'bonus' : 'date';
        if ($this->_admin) {
            $dflt = 'ranking';
        }

        $filters = $this->getFilters($this->_admin);

        // Get individual wishes
        $entries = Wish::all()
            ->whereEquals('wishlist', $model->get('id'));

        $w = $entries->getTableName();

        if ($filters['search']) {
            $entries
                ->whereLike('subject', strtolower((string) $filters['search']), 1)
                ->orWhereLike('about', strtolower((string) $filters['search']), 1)
                ->resetDepth();
        }

        if ($filters['filterby']) {
            // list  filtering
            switch ($filters['filterby']) {
                case 'granted':
                    $entries->whereEquals('status', Wish::WISH_STATE_GRANTED);
                    break;
                case 'open':
                    $entries->whereEquals('status', Wish::WISH_STATE_OPEN);
                    break;
                case 'accepted':
                    $entries
                        ->whereIn('status', [
                            Wish::WISH_STATE_OPEN,
                            Wish::WISH_STATE_ACCEPTED,
                        ])
                        ->whereEquals('accepted', 1);
                    break;
                case 'pending':
                    $entries
                        ->whereEquals('accepted', 0)
                        ->whereEquals('status', Wish::WISH_STATE_OPEN);
                    break;
                case 'rejected':
                    $entries->whereEquals('status', Wish::WISH_STATE_REJECTED);
                    break;
                case 'withdrawn':
                    $entries->whereEquals('status', Wish::WISH_STATE_WITHDRAWN);
                    break;
                case 'deleted':
                    $entries->whereEquals('status', Wish::WISH_STATE_DELETED);
                    break;
                case 'useraccepted':
                    $entries
                        ->whereEquals('accepted', 3)
                        ->where('status', '!=', Wish::WISH_STATE_DELETED);
                    break;
                case 'private':
                    $entries
                        ->whereEquals('private', 1)
                        ->where('status', '!=', Wish::WISH_STATE_DELETED);
                    break;
                case 'public':
                    $entries
                        ->whereEquals('private', 0)
                        ->where('status', '!=', Wish::WISH_STATE_DELETED);
                    break;
                case 'assigned':
                    $entries
                        ->where('status', '!=', Wish::WISH_STATE_DELETED)
                        ->whereRaw('assigned IS NOT NULL');
                    break;
                case 'mine':
                    $entries
                        ->where('status', '!=', Wish::WISH_STATE_DELETED)
                        ->whereEquals('assigned', User::get('id'));
                    break;
                case 'submitter':
                    $entries
                        ->where('status', '!=', Wish::WISH_STATE_DELETED)
                        ->whereEquals('proposed_by', User::get('id'));
                    break;
                case 'all':
                default:
                    $entries->where('status', '!=', wish::WISH_STATE_DELETED);
                    break;
            }
        }

        if (!$this->_admin) {
            $entries->whereEquals('private', 0);
        }

        // If filtering by tags...
        if (isset($filters['tag']) && $filters['tag']) {
            $tags = $filters['tag'];
            if (is_string($tags)) {
                $tags = trim($tags);
                $tags = preg_split("/(,|;)/", $tags);
            }

            foreach ($tags as $k => $tag) {
                $tags[$k] = strtolower(preg_replace("/[^a-zA-Z0-9]/", '', $tag));
            }

            $to = '#__tags_object';
            $t  = '#__tags';
            $entries
                ->join($to, $to . '.objectid', $w . '.id', 'left')
                ->join($t, $to . '.tagid', $t . '.id', 'left')
                ->whereEquals($to . '.tbl', 'wishlist')
                ->whereIn($t . '.tag', $tags, 1)
                ->group($w . '.id');
        }

        // Get a total
        $total = $entries->copy()->total();

        // Select vote totals
        $vote = Vote::blank();

        $entries
            ->select($entries->getTableName() . '.*')
            ->select(
                "(SELECT COUNT(*) FROM `"
                    . $vote->getTableName()
                    . "` AS v WHERE v.helpful='yes' AND v.category='wish' AND v.referenceid="
                    . $entries->getTableName()
                    . ".id)",
                'positive',
            )
            ->select(
                "(SELECT COUNT(*) FROM `"
                    . $vote->getTableName()
                    . "` AS v WHERE v.helpful='no' AND v.category='wish' AND v.referenceid="
                    . $entries->getTableName()
                    . ".id)",
                'negative',
            );

        // Whether the viewer ranked each wish, its comments, and its bonus
        Wish::selectListFigures($entries, (int) User::get('id'));

        // list sorting
        if ($filters['sortby']) {
            switch ($filters['sortby']) {
                case 'date':
                    $entries
                        ->order('status', 'asc')
                        ->order('proposed', 'desc');
                    break;
                case 'submitter':
                    $u = User::getTableName(); //'#__users';
                    $entries
                        ->select($u . '.name', 'authorname')
                        ->join($u, $u . '.id', $entries->getTableName() . '.proposed_by', 'left')
                        ->order($u . '.name', 'asc');
                    break;
                case 'feedback':
                    $entries
                        ->order('positive', 'desc')
                        ->order('status', 'asc');
                    break;
                case 'ranking':
                    $entries
                        ->order('status', 'asc')
                        ->order('ranking', 'desc')
                        ->order('positive', 'desc')
                        ->order('proposed', 'desc');
                    break;
                case 'bonus':
                    $entries
                        ->order('status', 'asc')
                        ->order('bonus', 'desc')
                        ->order('positive', 'desc')
                        ->order('proposed', 'desc');
                    break;
                case 'all':
                default:
                    $entries
                        ->order('accepted', 'desc')
                        ->order('status', 'asc')
                        ->order('proposed', 'desc');
                    break;
            }
        }

        $rows = $entries
            ->limit($filters['limit'])
            ->start($filters['start'])
            ->rows();

        // Get count of granted wishes
        /*
        $sp_filters = $this->view->filters;
        $sp_filters['filterby'] = 'granted';
        //$objWish->get_count($model->get('id'), $sp_filters, $this->_admin, User::getInstance());
        $model->set('granted_count', $model->wishes('count', $sp_filters, true));
        $model->set('granted_percentage', ($total > 0 && $model->get('granted_count') > 0
            ? round(($model->get('granted_count')/$total) * 100, 0) : 0));
        */

        // Some extras
        $model->set('banking', ($this->banking ? $this->banking : 0));
        // do not allow points for individual wish lists
        $model->set('banking', ($model->get('category') == 'user' ? 0 : $this->banking));

        $this->view
            ->set('filters', $filters)
            ->set('title', $this->_title)
            ->set('config', $this->config)
            ->set('wishlist', $model)
            ->set('total', $total)
            ->set('wishes', $rows)
            ->setLayout('display')
            ->display();
    }

    /**
     * Show an entry and associated content
     *
     * @return  void
     */
    public function wishTask()
    {
        $wishid  = Request::getInt('wishid', 0);
        $id      = Request::getInt('id', 0);
        $refid   = Request::getInt('rid', 0);
        $cat     = Request::getCmd('category', '');
        $action  = Request::getWord('action', '');
        $com     = Request::getInt('com', 0, 'get');
        $canedit = false;
        $saved   = Request::getInt('saved', 0);

        $wish = Wish::oneOrFail($wishid);

        // Get wishlist info
        $wishlist = Wishlist::oneOrFail($wish->get('wishlist'));

        // Pass off some data
        $wish->set('category', $wishlist->get('category'));
        $wish->set('referenceid', $wishlist->get('referenceid'));

        // get admin privileges
        $this->authorizeAdmin();

        // Set page title
        $this->_list_title = $wishlist->title();

        if (!$wishlist->isPublic() && !$this->_admin) {
            $this->_list_title = '';
        }
        $this->buildTitle();

        // Set the pathway
        $this->_wishpath  = $wish->link();
        $this->_wishtitle = Str::truncate($wish->get('subject'), 80);
        $this->buildPathway($wishlist);

        // Go through some access checks
        if (User::isGuest()) {
            if ($action) {
                $this->_msg = ($action == 'addbonus') ? Lang::txt('COM_WISHLIST_MSG_LOGIN_TO_ADD_POINTS') : '';
                $this->loginTask();
                return;
            }

            if (!$wishlist->isPublic()) {
                // need to log in to private list
                $this->_msg = Lang::txt('COM_WISHLIST_WARNING_WISHLIST_PRIVATE_LOGIN_REQUIRED');
                $this->loginTask();
                return;
            }

            if ($wish->isPrivate()) {
                // need to log in to view private wish
                $this->_msg = Lang::txt('COM_WISHLIST_WARNING_LOGIN_PRIVATE_WISH');
                $this->loginTask();
                return;
            }
        }

        // Deleted wish
        if ($wish->isDeleted() && !$wish->access('manage')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        // Need to be admin to view private wish
        if ($wish->isPrivate() && !$wish->access('view')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
        }

        // Get list filters
        $filters = $this->getFilters($wish->get('admin'));

        $owners = $wishlist->getOwners();

        $votes = $wish->rankings;

        // first consider votes by list owners
        if ($votes->count() > 0) {
            $imp     = 0;
            $divisor = 0;
            $co_adv  = 0.8;
            $co_reg  = 0.2;
            $effort  = 0;
            $counter = 0;

            foreach ($votes as $vote) {
                if (
                    count($owners['advisory']) > 0
                    && $this->config->get('votesplit', 0)
                    && in_array($vote->get('userid'), $owners['advisory'])
                ) {
                    $imp += $vote->get('importance') * $co_adv;
                    $divisor += $co_adv;
                } else {
                    $imp += $vote->get('importance') * $co_reg;
                    $divisor += $co_reg;
                }
                if ($vote->get('effort') != 6) {
                    $effort += $vote->get('effort');
                    $counter++;
                }
            }

            // weighted average
            $wish->set('average_imp', ($imp / $divisor));

            // Set average effort
            if ($counter) {
                $wish->set('average_effort', ($effort / $counter));
            } else {
                $wish->set('average_effort', 7);
            }
        }

        // Build owners drop-down for assigning wishes
        $wish->set('assignlist', $this->userSelect('assigned', $owners['individuals'], $wish->get('assigned'), 1));

        // Do we have a due date?
        $wish->set('urgent', 0);
        if ($wish->get('due') && $wish->get('due') != '0000-00-00 00:00:00') {
            $delivery = $this->convertTime($wish->get('average_effort'));
            if ($wish->get('due') < $delivery['warning']) {
                $wish->set('urgent', 1);
            }
            if ($wish->get('due') < $delivery['immediate']) {
                $wish->set('urgent', 2);
            }
        }

        // check available user funds
        if ($action == 'addbonus' && $this->banking) {
            $BTL = new Teller(User::get('id'));
            $balance = $BTL->summary();
            $credit  = $BTL->creditSummary();
            $funds   = $balance - $credit;
            $funds   = ($funds > 0) ? $funds : '0';
            $wish->set('funds', $funds);
        }

        if ($action == 'move') {
            $wish->set('cats', $this->config->get('categories', 'general, resource'));
        }

        // Record some extra actions
        $wish->set('action', $action);
        $wish->set('saved', $saved);
        $wish->set('com', $com);

        // Turn on/off banking
        $wishlist->set('banking', ($wishlist->get('category') == 'user' ? 0 : $this->banking));

        $this->view
            ->set('title', $this->_title)
            ->set('config', $this->config)
            ->set('admin', $this->_admin)
            ->set('wishlist', $wishlist)
            ->set('wish', $wish)
            ->set('filters', $filters)
            ->setLayout('wish')
            ->display();
    }

    /**
     * Save wishlist settings
     *
     * @return  void
     */
    public function savesettingsTask()
    {
        // Incoming
        $listid  = Request::getInt('listid', 0);
        $action  = Request::getWord('action', '');

        // Get the wish list
        $wishlist = Wishlist::oneOrFail($listid);

        if (!$wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        if (!$wishlist->access('manage')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
        }

        // Check for request forgeries -- before the owner removal below. The
        // three Remove buttons on the settings page and the settings form all
        // POST the token.
        Request::checkToken(['get', 'post']);

        // Deleting a user/group
        if ($action == 'delete') {
            $user  = Request::getInt('user', 0);
            $group = Request::getInt('group', 0);

            if ($user) {
                $wishlist->removeOwner('individuals', $user);
            } elseif ($group) {
                $wishlist->removeOwner('group', $group);
            }

            // update priority on all wishes
            $wishlist->rank();

            App::redirect(
                Route::url($wishlist->link('', '&saved=1')),
            );
        }

        $fields = Request::getArray('fields', [], 'post');

        // The settings form posts title, description and public; the list is
        // the one whose manage right was checked above, and what it is a list
        // OF is not the form's to change.
        unset(
            $fields['id'],
            $fields['category'],
            $fields['referenceid'],
            $fields['created_by'],
            $fields['created'],
            $fields['state'],
        );

        $wishlist->set($fields);
        $wishlist->removeAttribute('admin');

        // store new content
        if (!$wishlist->save()) {
            App::abort(500, $wishlist->getError());
        }

        // Save new owners
        if ($newowners = Request::getString('newowners', '', 'post')) {
            $wishlist->addOwner('individuals', $newowners);
        }
        if ($newadvisory = Request::getString('newadvisory', '', 'post')) {
            $wishlist->addOwner('advisory', $newadvisory);
        }
        if ($newgroups = Request::getString('newgroups', '', 'post')) {
            $wishlist->addOwner('groups', $newgroups);
        }

        // update priority on all wishes
        $wishlist->rank();

        App::redirect(
            Route::url($wishlist->link('', '&saved=1')),
        );
    }

    /**
     * Display wishlist settings
     *
     * @return  void
     */
    public function settingsTask()
    {
        // get list id
        $id  = Request::getInt('id', 0);

        $wishlist = Wishlist::oneOrFail($id);

        if (!$wishlist->get('id')) {
            // list not found
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        // Get List Title
        $this->_list_title = $wishlist->get('title');

        if (!$wishlist->isPublic() && !$wishlist->access('manage')) {
            $this->_list_title = '';
        }
        $this->buildTitle();

        // Set the pathway
        $this->_listid = $id;
        $this->buildPathway($wishlist);

        // Login required
        if (User::isGuest()) {
            $this->_msg = Lang::txt('COM_WISHLIST_WARNING_LOGIN_MANAGE_SETTINGS');
            $this->loginTask();
            return;
        }

        // Settings (owners, advisory members) are for list managers only
        if (!$wishlist->access('manage')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
        }

        $this->view
            ->set('title', $this->_title)
            ->set('wishlist', $wishlist)
            ->display();
    }

    /**
     * Save a wish's implementation plan
     *
     * @return  void
     */
    public function saveplanTask()
    {
        $wishid = Request::getInt('wishid', 0);

        // Make sure we have wish id
        if (!$wishid) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        $objWish = Wish::oneOrFail($wishid);

        if (!$objWish->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        $wishlist = Wishlist::oneOrFail($objWish->get('wishlist'));

        if (!$wishlist->get('id')) {
            // list not found
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        // Get List Title
        $this->_list_title = $wishlist->get('title');

        // Login required
        if (User::isGuest()) {
            // Set page title
            $this->_list_title = $wishlist->get('title');
            if (!$wishlist->isPublic() && !$wishlist->access('manage')) {
                $this->_list_title = '';
            }
            $this->buildTitle();

            // Set the pathway
            $this->buildPathway($wishlist);
            $this->loginTask();
            return;
        }

        // The implementation plan, assignee and due date are offered to list
        // managers only (views/wishlists/tmpl/wish.php); the handler has to
        // draw the same line
        if (!$wishlist->access('manage')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH_ACTION'));
        }

        $pageid = Request::getInt('pageid', 0, 'post');

        // Initiate extended database class
        $old  = Plan::oneOrNew($pageid);

        // pageid= resolves any plan revision on the hub; it has to be this wish's
        if ($old->get('id') && (int) $old->get('wishid') !== (int) $wishid) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        $page = Plan::oneOrNew($pageid);
        $page->set('version', Request::getInt('version', 1, 'post'));

        $create_revision = Request::getInt('create_revision', 0, 'post');
        if ($create_revision) {
            $page->set('id', null);
            $page->set('version', $old->get('version') + 1);
        }

        $page->set('wishid', $wishid);
        $page->set('created_by', User::get('id'));
        $page->set('created', Date::toSql());
        $page->set('approved', 1);
        $page->set('pagetext', Request::getString('pagetext', '', 'post'));

        // Stripslashes just to make sure
        $oldpagetext = rtrim(stripslashes($old->get('pagetext')));
        $newpagetext = rtrim(stripslashes($page->get('pagetext')));

        // Compare against previous revision
        // We don't want to create a whole new revision if just the tags were changed
        if ($oldpagetext != $newpagetext or (!$create_revision && $pageid)) {
            $page->set('pagehtml', $page->content);

            // Store content
            if (!$page->save()) {
                App::abort(500, $page->getError());
            }
        }

        // do we have a due date?
        $isdue = Request::getInt('isdue', 0);
        $due   = Request::getString('publish_up', '');

        if ($due) {
            $publishtime = $due . ' 00:00:00';
            $due = Date::of(strtotime($publishtime))->toSql();
        }

        //is this wish assigned to anyone?
        $assignedto = Request::getInt('assigned', 0);

        $new_assignee = ($assignedto && $objWish->get('assigned') != $assignedto) ? 1 : 0;

        $objWish->set('due', ($due ? $due : null));
        $objWish->set('assigned', ($assignedto ? $assignedto : 0));

        // store our due date
        if (!$objWish->save()) {
            App::abort(500, $objWish->getError());
        }

        if ($new_assignee) {
            // Build e-mail components
            $admin_email = Config::get('mailfrom');

            // to wish assignee
            $subject = Lang::txt(strtoupper($this->option))
                . ', '
                . Lang::txt('COM_WISHLIST_WISH')
                . ' #'
                . $wishid
                . ' '
                . Lang::txt('COM_WISHLIST_MSG_HAS_BEEN_ASSIGNED_TO_YOU');

            $from = [
                'name'  => Config::get('sitename') . ' ' . Lang::txt(strtoupper($this->option)),
                'email' => Config::get('mailfrom'),
            ];

            $message = [];

            // Plain text email
            $eview = new \Hubzero\Mail\View([
                'name'   => 'emails',
                'layout' => 'wish_plain',
            ]);
            $eview->set('option', $this->option);
            $eview->set('controller', $this->controller);
            $eview->set('wish', $objWish);
            $eview->set('wishlist', $wishlist);
            $eview->set('action', 'assigned');

            $message['plaintext'] = $eview->loadTemplate(false);
            $message['plaintext'] = str_replace("\n", "\r\n", $message['plaintext']);

            // HTML email
            $eview->setLayout('wish_html');

            $message['multipart'] = $eview->loadTemplate();
            $message['multipart'] = str_replace("\n", "\r\n", $message['multipart']);

            // Send message
            if (
                !Event::trigger(
                    'xmessage.onSendMessage',
                    ['wishlist_wish_assigned', $subject, $message, $from, [$objWish->get('assigned')], $this->option],
                )
            ) {
                $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_ASSIGNEE'));
            }
        }

        App::redirect(
            Route::url($objWish->link('plan')),
        );
    }

    /**
     * Display a form for creating a wish
     *
     * @return  void
     */
    public function addwishTask()
    {
        // Incoming
        $wishid   = Request::getInt('wishid', 0);
        $listid   = Request::getInt('id', 0);
        $refid    = Request::getInt('rid', 0);
        $category = Request::getCmd('category', '');

        $wish = Wish::oneOrNew($wishid);

        if (!$listid && $refid) {
            if (!$category) {
                App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
            }

            $wishlist = Wishlist::oneByReference($refid, $category);

            if (!$wishlist->get('id')) {
                $wishlist->set('category', $category);
                $wishlist->set('referenceid', $refid);
                $wishlist->stage();
            }
        } else {
            $wishlist = Wishlist::oneOrFail($listid);
        }

        if (!$wishlist->get('id')) {
            // list not found
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        // Build page title
        $this->_list_title = ($wishlist->isPublic() or $wishlist->access('manage'))
            ? $wishlist->get('title')
            : '';
        $this->buildTitle();

        // Set the pathway
        $this->_taskpath = $wish->get('id')
                            ? $wish->link('edit')
                            : 'index.php?option='
                                . $this->option
                                . '&task=add&category='
                                . $category
                                . '&rid='
                                . $refid;
        $this->_taskname = $wish->get('id')
                            ? Lang::txt('COM_WISHLIST_EDITWISH')
                            : Lang::txt('COM_WISHLIST_ADD');
        $this->buildPathway($wishlist);

        // Login required
        if (User::isGuest()) {
            $this->_msg = Lang::txt('COM_WISHLIST_WARNING_WISHLIST_LOGIN_TO_ADD');
            $this->loginTask();
            return;
        }

        // get admin privileges
        if (!$wishlist->isPublic() && !$wishlist->access('manage')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
        }

        // Get some defaults
        if (!$wish->get('id')) {
            $wish->set('proposed_by', User::get('id'));
            $wish->set('status', 0);
            $wish->set('anonymous', 0);
            $wish->set('private', 0);
            $wish->set('wishlist', $wishlist->get('id'));
            $wish->set('category', $wishlist->get('category'));
            $wish->set('referenceid', $wishlist->get('referenceid'));
        }

        // do not allow points for individual wish lists
        $this->banking = $wishlist->get('category') == 'user' ? 0 : $this->banking;

        // Is banking turned on?
        $funds = 0;
        if ($this->banking) {
            $BTL = new Teller(User::get('id'));
            $balance = $BTL->summary();
            $credit  = $BTL->creditSummary();
            $funds   = $balance - $credit;
            $funds   = ($funds > 0) ? $funds : '0';
        }

        // Get URL to page explaining virtual economy
        $aconfig = Component::params('com_answers');

        $this->view
            ->set('infolink', $aconfig->get('infolink', Request::base(true) . '/kb/points/'))
            ->set('funds', $funds)
            ->set('banking', $this->banking)
            ->set('title', $this->_title)
            ->set('config', $this->config)
            ->set('admin', $this->_admin)
            ->set('wishlist', $wishlist)
            ->set('wish', $wish)
            ->setLayout('editwish')
            ->display();
    }

    /**
     * Save chanegs to a wish
     *
     * @return  void
     */
    public function savewishTask()
    {
        // Login required
        if (User::isGuest()) {
            $this->_msg = Lang::txt('COM_WISHLIST_WARNING_WISHLIST_LOGIN_TO_ADD');
            $this->loginTask();
            return;
        }

        // The wish form posts a token
        Request::checkToken();

        $listid = Request::getInt('wishlist', 0);
        $reward = Request::getString('reward', '');
        $funds  = Request::getInt('funds', '0');
        $tags   = Request::getString('tags', '');

        // Get wish list info
        $wishlist = Wishlist::oneOrFail($listid);

        if (!$wishlist->get('id')) {
            // list not found
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        // trim and addslashes all posted items
        $fields = Request::getArray('fields', [], 'post');

        $existingId = isset($fields['id']) ? (int) $fields['id'] : 0;
        $row = Wish::oneOrNew($existingId);
        $canManage = $wishlist->access('manage');

        // The manage right is granted per list, and for a personal list that
        // includes its own owner -- so checking it against a list the caller
        // named in the request says nothing about the wish they are editing.
        // Tie the two together first: the wish must belong to this list.
        if (!$row->isNew() && (int) $row->get('wishlist') !== (int) $wishlist->get('id')) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Editing an existing wish requires ownership or list-manage rights
        if (!$row->isNew() && !$canManage && $row->get('proposed_by') != User::get('id')) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Only managers may add to a private list (as addwishTask)
        if ($row->isNew() && !$canManage && !$wishlist->isPublic()) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
        }

        // Non-managers may only set descriptive fields
        if (!$canManage) {
            $managerFields = [
                'status',
                'assigned',
                'ranking',
                'private',
                'proposed_by',
                'granted',
                'granted_by',
                'granted_vid',
                'accepted',
            ];
            foreach ($managerFields as $k) {
                unset($fields[$k]);
            }
        }

        // initiate class and bind posted items to database fields
        $isNewWish = $row->isNew();
        $row->set($fields);

        // The list a wish belongs to is the one resolved and access-checked
        // above, never a posted field -- otherwise an author could move their
        // own wish into someone else's list. A new wish needs this set too:
        // the model requires a non-zero wishlist.
        $row->set('wishlist', $wishlist->get('id'));

        if ($isNewWish) {
            $row->set('proposed_by', User::get('id'));
        }

        $wishid = $row->get('id');

        // Managers may attribute the wish to another user
        $by = Request::getString('by', '', 'post');
        if ($by && $canManage) {
            $ruser = User::getInstance($by);
            if ($ruser->get('id')) {
                $row->set('proposed_by', $ruser->get('id'));
            } else {
                $this->setError(Lang::txt('COM_WISHLIST_ERROR_INVALID_USER_NAME'));
            }
        }

        // If offering a reward, do some checks
        if ($reward) {
            // Is it an actual number?
            if (!is_numeric($reward)) {
                $this->setError(Lang::txt('COM_WISHLIST_ERROR_INVALID_AMOUNT'));
            }
            // Are they offering more than they can afford?
            if ($reward > $funds) {
                $this->setError(Lang::txt('COM_WISHLIST_ERROR_NO_FUNDS'));
            }
        }

        // Verify subject is in, before it hits the table
        $subject = $row->get('subject');
        if (!isset($subject) || $subject == '') {
            $this->setError(Lang::txt('COM_WISHLIST_ERROR_NO_SUBJECT'));
        }

        // Error view
        if ($this->getError()) {
            // Set the pathway
            $this->_taskpath = $wishid
                            ? 'index.php?option=' . $this->option . '&task=editwish&category='
                            . $wishlist->get('category')
                            . '&rid='
                            . $wishlist->get('referenceid')
                            . '&wishid='
                            . $wishid
                            : 'index.php?option=' . $this->option . '&task=add&category='
                            . $wishlist->get('category') . '&rid=' . $wishlist->get('referenceid');
            $this->_taskname = $wishid
                                ? Lang::txt('COM_WISHLIST_EDITWISH')
                                : Lang::txt('COM_WISHLIST_ADD');
            $this->buildPathway($wishlist);

            // Get URL to page explaining virtual economy
            $aconfig = Component::params('com_answers');
            $infolink = $aconfig->get('infolink', Request::base(true) . '/kb/points/');

            $this->view
                ->set('title', Lang::txt(strtoupper($this->option)))
                ->set('config', $this->config)
                ->set('admin', $this->_admin)
                ->set('wishlist', $wishlist)
                ->set('wish', $row)
                ->set('infolink', $infolink)
                ->set('funds', $funds)
                ->set('banking', $this->banking)
                ->setError($this->getError())
                ->setLayout('editwish')
                ->display();
            return;
        }

        //$row->set('anonymous', Request::getInt('anonymous', 0));
        //$row->set('private', Request::getInt('private', 0));
        //$row->set('about', Sanitize::clean($row->get('about')));
        $row->set('proposed', ($wishid ? $row->get('proposed') : Date::toSql()));

        // store new content
        if (!$row->save()) {
            App::abort(500, $row->getError());
        }

        // Add/change the tags
        $row->tag($tags);

        // send message about a new wish
        if (!$wishid) {
            // Build e-mail components
            $admin_email = Config::get('mailfrom');

            // Get author name
            $name  = $row->proposer->get('name', Lang::txt('COM_WISHLIST_UNKNOWN'));
            $login = $row->proposer->get('username', Lang::txt('COM_WISHLIST_UNKNOWN'));

            if ($row->get('anonymous')) {
                $name  = Lang::txt('JANONYMOUS');
                $login = Lang::txt('JANONYMOUS');
            }

            $this->_list_title = $wishlist->get('title');

            $subject = Lang::txt(strtoupper($this->option))
                . ', '
                . Lang::txt('COM_WISHLIST_NEW_WISH')
                . ' '
                . Lang::txt('COM_WISHLIST_FOR')
                . ' '
                . $this->_list_title
                . ' '
                . Lang::txt('from')
                . ' '
                . $name;
            $from = [
                'name'  => Config::get('sitename') . ' ' . Lang::txt(strtoupper($this->option)),
                'email' => Config::get('mailfrom'),
            ];

            $message = [];

            // Plain text email
            $eview = new \Hubzero\Mail\View([
                'name'   => 'emails',
                'layout' => 'wish_plain',
            ]);
            $eview->set('option', $this->option);
            $eview->set('controller', $this->controller);
            $eview->set('wish', $row);
            $eview->set('wishlist', $wishlist);
            $eview->set('action', 'created');

            $message['plaintext'] = $eview->loadTemplate(false);
            $message['plaintext'] = str_replace("\n", "\r\n", $message['plaintext']);

            // HTML email
            $eview->setLayout('wish_html');

            $message['multipart'] = $eview->loadTemplate();
            $message['multipart'] = str_replace("\n", "\r\n", $message['multipart']);

            $owners = $wishlist->getOwners();

            if (
                !Event::trigger(
                    'xmessage.onSendMessage',
                    ['wishlist_new_wish', $subject, $message, $from, $owners['individuals'], $this->option],
                )
            ) {
                $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MESSAGE_OWNERS'));
            }
        }

        if ($reward && $this->banking) {
            // put the  amount on hold
            $BTL = new Teller(User::get('id'));
            $BTL->hold(
                (int) $reward,
                Lang::txt('COM_WISHLIST_BANKING_HOLD')
                    . ' #'
                    . $row->get('id')
                    . ' '
                    . Lang::txt('COM_WISHLIST_FOR')
                    . ' '
                    . $this->_list_title,
                'wish',
                $row->get('id'),
            );
        }

        // Log activity
        Event::trigger('system.logActivity', [
            'activity' => [
                'action'      => ($wishid ? 'updated' : 'created'),
                'scope'       => 'wishlist.wish',
                'scope_id'    => $row->get('id'),
                'description' => Lang::txt(
                    'COM_WISHLIST_ACTIVITY_WISH_' . ($wishid ? 'UPDATED' : 'CREATED'),
                    '<a href="'
                        . Route::url($row->link('permalink'))
                        . '">'
                        . htmlspecialchars((string) $row->get('subject'), ENT_QUOTES, 'UTF-8')
                        . '</a>',
                ),
                'details'     => [
                    'subject'    => $row->get('subject'),
                    'url'      => Route::url($row->link('permalink')),
                ],
            ],
            'recipients' => [
                ['wishlist.' . $wishlist->get('category'), $wishlist->get('referenceid')],
                ['user', $row->get('proposed_by')],
            ],
        ]);

        $saved = $wishid ? 2 : 3;

        App::redirect(
            Route::url($row->link('permalink', ['saved' => $saved])),
        );
    }

    /**
     * Show a form for editing a wish
     *
     * @return  void
     */
    public function editwishTask()
    {
        $refid  = Request::getInt('rid', 0);
        $cat    = Request::getCmd('category', '');
        $status = Request::getWord('status', '');
        $vid    = Request::getInt('vid', 0);

        // Check if wish exists on this list
        if ($id = Request::getInt('id', 0)) {
            $wishlist = Wishlist::oneOrFail(Request::getInt('id', 0));
        } else {
            $wishlist = Wishlist::oneByReference($refid, $cat);
        }

        if (!$wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        // load wish
        $wish = Wish::oneOrFail(Request::getInt('wishid', 0));

        // wishid= resolves any wish on the hub; it has to be on THIS list, the
        // one access('manage') below is checked against
        if (!$wish->get('id') || (int) $wish->get('wishlist') !== (int) $wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND_ON_LIST'));
        }

        $changed = false;

        // Login required
        if (User::isGuest()) {
            // Set page title
            $this->_list_title = ($wishlist->isPublic() or $wishlist->get('admin') == 2)
                ? $wishlist->get('title')
                : '';
            $this->buildTitle();

            // Set the pathway
            $this->_taskpath = $wish->link();
            $this->_taskname = Lang::txt(strtoupper($this->option) . '_' . strtoupper((string) $this->task));
            $this->buildPathway($wishlist);
            $this->loginTask();
            return;
        }

        if (!$wishlist->access('manage') && $wish->get('proposed_by') != User::get('id')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
        }

        if ($this->task == 'editprivacy') {
            Request::checkToken();

            $private = Request::getInt('private', 0, 'get');
            if ($wish->get('private') != $private) {
                $wish->set('private', $private);
                $changed = true;
            }
        }

        if ($this->task == 'editwish' && ($status = Request::getWord('status', ''))) {
            Request::checkToken();

            $former_status   = $wish->get('status');
            $former_accepted = $wish->get('accepted');
            switch ($status) {
                case 'pending':
                    $wish->set('status', 0);
                    $wish->set('accepted', 0);
                    break;

                case 'accepted':
                    $wish->set('status', 0);
                    $wish->set('accepted', 1);
                    $wish->set('assigned', User::get('id')); // assign to person who accepted the wish
                    break;

                case 'rejected':
                    $wish->set('accepted', 0);
                    $wish->set('status', 3);

                    // return bonuses
                    if ($this->banking) {
                        $WE = new Economy($this->database);
                        $WE->cleanupBonus($wish->get('id'));
                    }
                    break;

                case 'granted':
                    $wish->set('status', 1);
                    $wish->set('granted', Date::toSql());
                    $wish->set('granted_by', User::get('id'));
                    $wish->set('granted_vid', ($vid ? $vid : 0));

                    //$w = Wish::oneOrNew($wish->get('id'));
                    $wish->set('points', $wish->bonus);

                    if ($this->banking) {
                        // Distribute bonus and earned points
                        $WE = new Economy($this->database);
                        $WE->distributePoints($wish->get('id'));
                    }
                    break;
            }

            if (
                $former_status != $wish->get('status')
                or $former_accepted != $wish->get('accepted')
            ) {
                $changed = true;
            }
        } elseif ($this->task == 'editwish') {
            // no status change, only information
            $this->addwishTask();

            return;
        }

        if ($changed) {
            // save changes
            if (!$wish->save()) {
                App::abort(500, $wish->getError());
            } elseif ($this->task == 'editwish') {
                // Build e-mail components

                // to wish author
                $subject1 = Lang::txt(strtoupper($this->option))
                    . ', '
                    . Lang::txt('COM_WISHLIST_YOUR_WISH')
                    . ' #'
                    . $wish->get('id')
                    . ' is '
                    . $status;

                // to wish assignee
                $subject2 = Lang::txt(strtoupper($this->option))
                    . ', '
                    . Lang::txt('COM_WISHLIST_WISH')
                    . ' #'
                    . $wish->get('id')
                    . ' '
                    . Lang::txt('COM_WISHLIST_HAS_BEEN')
                    . ' '
                    . Lang::txt('COM_WISHLIST_MSG_ASSIGNED_TO_YOU');

                $from = [
                    'name'  => Config::get('sitename') . ' ' . Lang::txt(strtoupper($this->option)),
                    'email' => Config::get('mailfrom'),
                ];

                $message = [];

                // Plain text email
                $eview = new \Hubzero\Mail\View([
                    'name'   => 'emails',
                    'layout' => 'wish_plain',
                ]);
                $eview->set('option', $this->option);
                $eview->set('controller', $this->controller);
                $eview->set('wish', $wish);
                $eview->set('wishlist', $wishlist);
                $eview->set('action', 'updated');
                $eview->set('status', $status);

                $message['plaintext'] = $eview->loadTemplate(false);
                $message['plaintext'] = str_replace("\n", "\r\n", $message['plaintext']);

                // HTML email
                $eview->setLayout('wish_html');

                $message['multipart'] = $eview->loadTemplate();
                $message['multipart'] = str_replace("\n", "\r\n", $message['multipart']);

                if (
                    !Event::trigger(
                        'xmessage.onSendMessage',
                        [
                            'wishlist_status_changed',
                            $subject1,
                            $message,
                            $from,
                            [$wish->get('proposed_by')],
                            $this->option,
                        ],
                    )
                ) {
                    $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_AUTHOR'));
                }

                if (
                    $wish->get('assigned')
                    && $wish->get('proposed_by') != $wish->get('assigned')
                    && $status == 'accepted'
                ) {
                    if (
                        !Event::trigger(
                            'xmessage.onSendMessage',
                            [
                                'wishlist_wish_assigned',
                                $subject2,
                                $message,
                                $from,
                                [$wish->get('assigned')],
                                $this->option,
                            ],
                        )
                    ) {
                        $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_ASSIGNEE'));
                    }
                }
            }
        }

        App::redirect(
            Route::url($wish->link()),
        );
    }

    /**
     * Move a wish
     *
     * @return  void
     */
    public function movewishTask()
    {
        // Check for request forgeries
        Request::checkToken();

        if (User::isGuest()) {
            $this->loginTask();
            return;
        }

        $listid   = Request::getInt('wishlist', 0);
        $wishid   = Request::getInt('wish', 0);
        $category = Request::getCmd('type', '');
        $refid    = Request::getInt('resource', 0);
        if ($category == 'group') {
            $refid    = Request::getCmd('group', '');
        }

        // some transfer options
        $options = [];
        $options['keepplan']     = Request::getInt('keepplan', 0);
        $options['keepcomments'] = Request::getInt('keepcomments', 0);
        $options['keepstatus']   = Request::getInt('keepstatus', 0);
        $options['keepfeedback'] = Request::getInt('keepfeedback', 0);

        // missing wish id
        if (!$wishid) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        // Moving a wish (to another list, a question or a ticket) is a
        // manager action on the list it is on; the form is offered there only
        $__wish = Wish::oneOrFail($wishid);
        $__list = Wishlist::oneOrFail($listid);

        if (!$__wish->get('id') || !$__list->get('id') || (int) $__wish->get('wishlist') !== (int) $__list->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND_ON_LIST'));
        }

        if (!$__list->access('manage')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH_ACTION'));
        }

        // missing or invalid resource ID
        if ($category == 'general') {
            $refid = 1; // default to main wish list
        }

        if ($category == 'question' or $category == 'ticket') {
            // move to a question or a ticket
            Event::trigger('support.transferItem', [
                'wish',
                $wishid,
                $category,
                $options,
            ]);
        } else {
            // moving to another list
            $oldlist = Wishlist::oneOrFail($listid);

            // Where do we put this wish?
            $newlist = Wishlist::oneByReference((int) $refid, $category);

            if (!$newlist->get('id')) {
                // Create wishlist for resource if doesn't exist
                if (!$newlist->stage()) {
                    App::abort(500, $newlist->getError());
                }
            }

            // cannot add a wish to a non-found list
            if (!$newlist->get('id')) {
                App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
            }

            if ($listid != $newlist->get('id')) {
                // Transfer wish
                $wish = Wish::oneOrNew($wishid);
                $wish->set('wishlist', $newlist->get('id'));
                $wish->set('assigned', 0); // moved wish is not assigned to anyone yet
                $wish->set('ranking', 0); // zero ranking
                $wish->set('due', null);

                // renew state if option chosen
                if (!$options['keepstatus']) {
                    $wish->set('status', 0);
                    $wish->set('accepted', 0);
                }

                if (!$wish->save()) {
                    App::abort(500, Lang::txt('COM_WISHLIST_ERROR_WISH_MOVE_FAILED'));
                }

                // also delete all previous owner votes for this wish
                if (!$wish->purge('rankings')) {
                    App::abort(500, Lang::txt('COM_WISHLIST_ERROR_WISH_MOVE_FAILED'));
                }

                // delete plan if option chosen
                if (!$options['keepplan']) {
                    if (!$wish->purge('plan')) {
                        App::abort(500, Lang::txt('COM_WISHLIST_ERROR_WISH_MOVE_FAILED'));
                    }
                }

                // delete comments if option chosen
                if (!$options['keepcomments']) {
                    if (!$wish->purge('comments')) {
                        App::abort(500, Lang::txt('COM_WISHLIST_ERROR_WISH_MOVE_FAILED'));
                    }
                }

                // delete community votes if option chosen
                if (!$options['keepfeedback']) {
                    if (!$wish->purge('votes')) {
                        App::abort(500, Lang::txt('COM_WISHLIST_ERROR_WISH_MOVE_FAILED'));
                    }
                }

                // send message about transferred wish

                $oldtitle = $oldlist->get('title');
                $newtitle = $newlist->get('title');

                $name  = $wish->proposer->get('name', Lang::txt('COM_WISHLIST_UNKNOWN'));
                $login = $wish->proposer->get('username', Lang::txt('COM_WISHLIST_UNKNOWN'));

                if ($wish->get('anonymous')) {
                    $name = Lang::txt('JANONYMOUS');
                }

                $subject1 = Lang::txt(strtoupper($this->option))
                    . ', '
                    . Lang::txt('COM_WISHLIST_NEW_WISH')
                    . ' '
                    . Lang::txt('COM_WISHLIST_FOR')
                    . ' '
                    . $newtitle
                    . ' '
                    . Lang::txt('COM_WISHLIST_FROM')
                    . ' '
                    . $name
                    . ' - '
                    . Lang::txt('COM_WISHLIST_TRANSFERRED');
                $subject2 = Lang::txt(strtoupper($this->option))
                    . ', '
                    . Lang::txt('COM_WISHLIST_YOUR_WISH')
                    . ' #'
                    . $wishid
                    . ' '
                    . Lang::txt('COM_WISHLIST_WISH_TRANSFERRED_TO_DIFFERENT_LIST');

                $from = [
                    'name'  => Config::get('sitename') . ' ' . Lang::txt(strtoupper($this->option)),
                    'email' => Config::get('mailfrom'),
                ];

                $message = [];

                // Plain text email
                $eview = new \Hubzero\Mail\View([
                    'name'   => 'emails',
                    'layout' => 'wish_plain',
                ]);
                $eview->set('option', $this->option);
                $eview->set('controller', $this->controller);
                $eview->set('wish', $wish);
                $eview->set('wishlist', $newlist);
                $eview->set('action', 'moved');
                $eview->set('oldlist', $oldlist);

                $message['plaintext'] = $eview->loadTemplate(false);
                $message['plaintext'] = str_replace("\n", "\r\n", $message['plaintext']);

                // HTML email
                $eview->setLayout('wish_html');

                $message['multipart'] = $eview->loadTemplate();
                $message['multipart'] = str_replace("\n", "\r\n", $message['multipart']);

                $owners = $newlist->getOwners();

                if (
                    !Event::trigger(
                        'xmessage.onSendMessage',
                        ['wishlist_new_wish', $subject1, $message, $from, $owners['individuals'], $this->option],
                    )
                ) {
                    $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MESSAGE_OWNERS'));
                }

                if (
                    !Event::trigger(
                        'xmessage.onSendMessage',
                        [
                            'support_item_transferred',
                            $subject2,
                            $message,
                            $from,
                            [$wish->get('proposed_by')],
                            $this->option,
                        ],
                    )
                ) {
                    $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_AUTHOR'));
                }
            }

            if ($listid == $newlist->get('id')) {
                // nothing changed
                $this->task = 'wishlist';
            }
        }

        // go back to wishlist
        $this->wishlistTask();
    }

    /**
     * Assign a point bonus to a wish
     *
     * @return  void
     */
    public function addbonusTask()
    {
        // The bonus form posts a token
        Request::checkToken();

        //$listid = Request::getInt('wishlist', 0);
        $wishid = Request::getInt('wish', 0);
        $amount = Request::getInt('amount', 0);

        $wishlist = Wishlist::oneOrFail(Request::getInt('wishlist', 0));

        if (!$wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        $wish = Wish::oneOrNew(Request::getInt('wish', 0));

        if (!$wish->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        // Login required
        if (User::isGuest()) {
            // Set page title
            if (!$wishlist->isPublic() && !$wishlist->access('manage')) {
                $this->_list_title = '';
            }
            $this->buildTitle();

            // Set the pathway
            $this->buildPathway($wishlist);
            $this->loginTask();
            return;
        }

        // check available user funds
        $BTL = new Teller(User::get('id'));
        $balance = $BTL->summary();
        $credit  = $BTL->creditSummary();
        $funds   = $balance - $credit;
        $funds   = ($funds > 0) ? $funds : '0';

        // missing amount
        if ($amount == 0) {
            App::abort(500, Lang::txt('COM_WISHLIST_ERROR_INVALID_AMOUNT'));
        }
        if ($amount < 0) {
            App::abort(500, Lang::txt('COM_WISHLIST_ERROR_NEGATIVE_BONUS'));
        } elseif ($amount > $funds) {
            App::abort(500, Lang::txt('COM_WISHLIST_ERROR_NO_FUNDS'));
        }

        // put the  amount on hold
        $BTL = new Teller(User::get('id'));
        $BTL->hold(
            $amount,
            Lang::txt('COM_WISHLIST_BANKING_HOLD')
                . ' #'
                . $wish->get('id')
                . ' '
                . Lang::txt('COM_WISHLIST_FOR')
                . ' '
                . $wishlist->get('title'),
            'wish',
            $wish->get('id'),
        );

        App::redirect(
            Route::url($wish->link()),
        );
    }

    /**
     * Mark a wish as deleted
     *
     * @return  void
     */
    public function deletewishTask()
    {
        // Check if wish exists on this list
        $wishlist = Wishlist::oneByReference(
            Request::getInt('rid', 0),
            Request::getCmd('category', ''),
        );

        if (!$wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND_ON_LIST'));
        }

        $wish = Wish::oneOrNew(Request::getInt('wishid', 0));

        // The wish has to be on the list the manage right is checked against
        if (!$wish->get('id') || (int) $wish->get('wishlist') !== (int) $wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        // Login required
        if (User::isGuest()) {
            // Set page title
            if (!$wishlist->isPublic() && !$wishlist->access('manage')) {
                $this->_list_title = '';
            }
            $this->buildTitle();

            // Set the pathway
            $this->buildPathway($wishlist);

            // Return to the wish, which can be requested with GET, not to this task
            $this->loginTask(Route::url($wish->link(), false, true));
            return;
        }

        // Reached from the confirmation's Yes button, which posts the token
        Request::checkToken();

        if (!$wishlist->access('manage') && $wish->get('proposed_by') != User::get('id')) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH'));
        }

        //[!] zooley - Mark as deleted instead of withdrawn? Seems to cause confusion if wish still appears in lists. */
        $wish->set('status', 2);

        if ($wish->save()) {
            // return bonuses
            if ($this->banking) {
                $WE = new Economy($this->database);
                $WE->cleanupBonus($wish->get('id'));
            }
        } else {
            $this->setError(Lang::txt('COM_WISHLIST_ERROR_WISH_DELETE_FAILED'));
        }

        // Log activity
        Event::trigger('system.logActivity', [
            'activity' => [
                'action'      => 'deleted',
                'scope'       => 'wishlist.wish',
                'scope_id'    => $wish->get('id'),
                'description' => Lang::txt(
                    'COM_WISHLIST_ACTIVITY_WISH_DELETED',
                    '<a href="'
                        . Route::url($wish->link('permalink'))
                        . '">'
                        . htmlspecialchars((string) $wish->get('subject'), ENT_QUOTES, 'UTF-8')
                        . '</a>',
                ),
                'details'     => [
                    'subject' => $wish->get('subject'),
                    'url'     => Route::url($wish->link('permalink')),
                ],
            ],
            'recipients' => [
                ['wishlist.' . $wishlist->get('category'), $wishlist->get('referenceid')],
                ['user', $wish->get('proposed_by')],
            ],
        ]);

        // Back to the wish list, by its address rather than the bare
        // "index.php?option=com_wishlist&...&task=wishlist", and saying the wish
        // was withdrawn (the list only says so when shown by this task)
        App::redirect(
            Route::url($wishlist->link(), false),
            $this->getError() ?: Lang::txt('COM_WISHLIST_NOTICE_WISH_DELETED'),
            ($this->getError() ? 'error' : 'message'),
        );
    }

    /**
     * Save a vote for a wish
     *
     * @return  void
     */
    public function savevoteTask()
    {
        Request::checkToken();

        $refid    = Request::getInt('rid', 0);
        $category = Request::getCmd('category', '');

        $wishlist = Wishlist::oneByReference($refid, $category);
        if (!$wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        $wishid   = Request::getInt('wishid', 0);

        $wish = Wish::oneOrFail($wishid);
        if (!$wish->get('id') || (int) $wish->get('wishlist') !== (int) $wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND_ON_LIST'));
        }

        // get vote
        $effort     = Request::getString('effort', '', 'post');
        $importance = Request::getString('importance', '', 'post');

        // Login required
        if (User::isGuest()) {
            // Set page title
            if (!$wishlist->isPublic() && !$wishlist->access('manage')) {
                $this->_list_title = '';
            }
            $this->buildTitle();

            // Set the pathway
            $this->buildPathway($wishlist);
            $this->_msg = Lang::txt('COM_WISHLIST_WARNING_LOGIN_TO_RANK');
            $this->loginTask();
            return;
        }

        // Need to be list admin
        if (!$wishlist->access('manage') || $wishlist->get('admin') == 1) {
            App::abort(403, Lang::txt('COM_WISHLIST_ALERTNOTAUTH_ACTION'));
        }

        // did user make selections?
        if (!$effort or !$importance) {
            App::redirect(
                Route::url($wish->link()),
                Lang::txt('Please be sure to provide both an importance and an effort'),
                'error',
            );
        }

        // is the wish ranked already?
        if (!$wish->rank($effort, $importance)) {
            App::redirect(
                Route::url($wish->link()),
                $wish->getError(),
                'error',
            );
        }

        // update priority on all wishes
        if (!$wishlist->rank()) {
            App::abort(500, $wishlist->getError());
        }

        // Log activity
        Event::trigger('system.logActivity', [
            'activity' => [
                'action'      => 'voted',
                'scope'       => 'wishlist.wish',
                'scope_id'    => $wish->get('id'),
                'description' => Lang::txt(
                    'COM_WISHLIST_ACTIVITY_WISH_VOTED',
                    '<a href="'
                        . Route::url($wish->link())
                        . '">'
                        . htmlspecialchars((string) $wish->get('subject'), ENT_QUOTES, 'UTF-8')
                        . '</a>',
                ),
                'details'     => [
                    'subject' => $wish->get('subject'),
                    'url'     => Route::url($wish->link()),
                ],
            ],
            'recipients' => [
                ['wishlist.' . $wishlist->get('category'), $wishlist->get('referenceid')],
                ['user', $wish->get('proposed_by')],
                ['user', User::get('id')],
            ],
        ]);

        App::redirect(
            Route::url($wish->link()),
        );
    }

    /**
     * Save a wish comment
     *
     * @return  void
     */
    public function savereplyTask()
    {
        Request::checkToken();

        // Incoming
        $id       = Request::getInt('referenceid', 0);
        $listid   = Request::getInt('listid', 0);
        $wishid   = Request::getInt('wishid', 0);
        $ajax     = Request::getInt('ajax', 0);
        $category = Request::getCmd('cat', '');
        $when     = Date::toSql();

        // Get wishlist info
        $wishlist = Wishlist::oneOrFail($listid);

        if (!$wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        $objWish = Wish::oneOrFail($wishid);

        // Get List Title
        $this->_list_title = $wishlist->get('title');

        // Build page title
        $this->buildTitle();

        // Set the pathway
        $this->buildPathway($wishlist);

        if (!$id && !$ajax) {
            // cannot proceed
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND'));
        }

        // is the user logged in?
        if (User::isGuest()) {
            $this->_msg = Lang::txt('COM_WISHLIST_WARNING_LOGIN_TO_ADD_COMMENT');
            $this->loginTask();
            return;
        }

        if ($id && $category) {
            $fields = Request::getArray('comment', [], 'post');

            // The wish has to be on the list that was named; both ids come from
            // the request and nothing above tied them together.
            if ((int) $objWish->get('wishlist') !== (int) $wishlist->get('id')) {
                App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISH_NOT_FOUND_ON_LIST'));
            }

            // Resolve the row before anything is bound onto it.
            //
            // This was Comment::blank()->set($fields). set() copies id, and a
            // Relational carrying an id is not new, so save() issues an UPDATE --
            // a posted comment[id] rewrote ANY comment on the hub, from any
            // logged-in account, with no ownership test anywhere in this method.
            // item_id rode in the same way and was never pinned, so a new comment
            // could be hung on any wish.
            $__cid   = isset($fields['id']) ? (int) $fields['id'] : 0;
            $row     = Comment::oneOrNew($__cid);
            $__isNew = $row->isNew();

            if (!$__isNew) {
                if (
                    (int) $row->get('item_id') !== (int) $wishid
                    || $row->get('created_by') != User::get('id')
                ) {
                    App::abort(403, Lang::txt('COM_WISHLIST_ERROR_ALERTNOTAUTH'));
                }

                // What the comment hangs off, who wrote it, when, and whether it
                // is published are not the form's to change on an edit.
                unset(
                    $fields['item_id'],
                    $fields['item_type'],
                    $fields['parent'],
                    $fields['created'],
                    $fields['created_by'],
                    $fields['state'],
                );
            }

            $row->set($fields);

            if ($__isNew) {
                // Both forms carry the wish as item_id; take it from the wish
                // this request already loaded rather than from the form.
                $row->set('item_id', $wishid);

                // A reply joins a thread, so its parent has to be a comment on
                // this same wish.
                if ($row->get('parent')) {
                    $__parent = Comment::oneOrNew((int) $row->get('parent'));

                    if (
                        !$__parent->get('id')
                        || (int) $__parent->get('item_id') !== (int) $wishid
                    ) {
                        App::abort(403, Lang::txt('COM_WISHLIST_ERROR_ALERTNOTAUTH'));
                    }
                }
            }

            // Perform some text cleaning, etc.
            $row->set(
                'content',
                (
                    $row->get('content') == Lang::txt('COM_WISHLIST_ENTER_COMMENTS')
                        ? ''
                        : $row->get('content')
                ),
            );

            // uploadTask() answers with the attachment's markup, or with why the file
            // was refused; that reason was appended to the comment and published.
            // A refused file sends the poster back with the reason instead. Only
            // when a file was sent: "no file" is one of uploadTask()'s reasons, and
            // it turned every comment without an attachment away.
            $attachment = '';
            $upload = Request::getArray('upload', [], 'files');
            if (!empty($upload['name'])) {
                $errorsBefore = count($this->getErrors());
                $attachment = $this->uploadTask($wishid);
                if (count($this->getErrors()) > $errorsBefore) {
                    App::redirect(Route::url($objWish->link()), $this->getError(), 'error');
                }
            }
            if ($attachment) {
                $row->set('content', $row->get('content') . "\n" . $attachment);
            }

            $row->set('anonymous', ($row->get('anonymous') ? $row->get('anonymous') : 0));

            // Create only. Applied on an edit as well, these would republish a
            // comment its author had removed and re-file it under whatever `cat`
            // the request carried.
            if ($__isNew) {
                $row->set('state', 1);
                $row->set('item_type', $category);
            }

            // Save the data. A refusal (an empty comment) is the poster's to fix,
            // not a server error: back to the wish with the reason.
            if (!$row->save()) {
                App::redirect(Route::url($objWish->link()), $row->getError(), 'error');
            }

            // Build e-mail components
            $name  = $row->creator->get('name', Lang::txt('COM_WISHLIST_UNKNOWN'));
            $login = $row->creator->get('username', Lang::txt('COM_WISHLIST_UNKNOWN'));

            if ($row->get('anonymous')) {
                $name = Lang::txt('JANONYMOUS');
            }

            $subject = Lang::txt(strtoupper($this->option))
                . ', '
                . Lang::txt('COM_WISHLIST_MSG_COMENT_POSTED_YOUR_WISH')
                . ' #'
                . $wishid
                . ' '
                . Lang::txt('COM_WISHLIST_BY')
                . ' '
                . $name;

            // email components
            $from = [
                'name'  => Config::get('sitename') . ' ' . Lang::txt(strtoupper($this->option)),
                'email' => Config::get('mailfrom'),
            ];

            // for the wish owner
            $subject1 = Lang::txt(strtoupper($this->option))
                . ', '
                . $name
                . ' '
                . Lang::txt('COM_WISHLIST_MSG_COMMENTED_YOUR_WISH')
                . ' #'
                . $wishid;

            // for the person to whom wish is assigned
            $subject2 = Lang::txt(strtoupper($this->option))
                . ', '
                . $name
                . ' '
                . Lang::txt('COM_WISHLIST_MSG_COMMENTED_ON_WISH')
                . ' #'
                . $wishid
                . ' '
                . Lang::txt('COM_WISHLIST_MSG_ASSIGNED_TO_YOU');

            // for original commentor
            $subject3 = Lang::txt(strtoupper($this->option))
                . ', '
                . $name
                . ' '
                . Lang::txt('COM_WISHLIST_MSG_REPLIED_YOUR_COMMENT')
                . ' #'
                . $wishid;

            // for others included in the conversation thread.
            $subject4 = Lang::txt(strtoupper($this->option))
                . ', '
                . $name
                . ' '
                . Lang::txt('COM_WISHLIST_MSG_COMMENTED_AFTER_YOU')
                . ' #'
                . $wishid;

            $message = [];

            // Plain text email
            $eview = new \Hubzero\Mail\View([
                'name'   => 'emails',
                'layout' => 'comment_plain',
            ]);
            $eview->set('option', $this->option);
            $eview->set('controller', $this->controller);
            $eview->set('wish', $objWish);
            $eview->set('wishlist', $wishlist);
            $eview->set('comment', $row);

            $message['plaintext'] = $eview->loadTemplate(false);
            $message['plaintext'] = str_replace("\n", "\r\n", $message['plaintext']);

            // HTML email
            $eview->setLayout('comment_html');

            $message['multipart'] = $eview->loadTemplate();
            $message['multipart'] = str_replace("\n", "\r\n", $message['multipart']);

            // collect ids of people who were already emailed
            $contacted = [];

            if ($objWish->get('proposed_by') != $row->get('created_by')) {
                $contacted[] = $objWish->get('proposed_by');

                // send message to wish owner
                if (
                    !Event::trigger(
                        'xmessage.onSendMessage',
                        [
                            'wishlist_comment_posted',
                            $subject1,
                            $message,
                            $from,
                            [$objWish->get('proposed_by')],
                            $this->option,
                        ],
                    )
                ) {
                    $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_AUTHOR'));
                }
            }

            if (
                $objWish->get('assigned')
                && $objWish->get('assigned') != $row->get('created_by')
                && !in_array($objWish->get('assigned'), $contacted)
            ) {
                $contacted[] = $objWish->get('assigned');

                // send message to person to who wish is assigned
                if (
                    !Event::trigger(
                        'xmessage.onSendMessage',
                        [
                            'wishlist_comment_posted',
                            $subject2,
                            $message,
                            $from,
                            [$objWish->get('assigned')],
                            $this->option,
                        ],
                    )
                ) {
                    $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_ASSIGNEE'));
                }
            }

            // get comment author if reply is posted to a comment
            if ($category == 'wishcomment') {
                $parent = Comment::oneOrNew($id);

                // send message to comment author
                if (
                    $parent->get('created_by') != $row->get('created_by')
                    && !in_array($parent->get('created_by'), $contacted)
                ) {
                    $contacted[] = $parent->get('created_by');
                    if (
                        !Event::trigger(
                            'xmessage.onSendMessage',
                            [
                                'wishlist_comment_thread',
                                $subject3,
                                $message,
                                $from,
                                [$parent->get('created_by')],
                                $this->option,
                            ],
                        )
                    ) {
                        $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_COMMENTOR'));
                    }
                }
            }

            // get all users who commented
            $commentors = [];
            foreach ($objWish->comments as $comment) {
                $commentors[] = $comment->get('created_by');
            }
            $comm = array_diff($commentors, $contacted);
            $comm = array_unique($comm);

            if (count($comm) > 0) {
                if (
                    !Event::trigger(
                        'xmessage.onSendMessage',
                        ['wishlist_comment_thread', $subject4, $message, $from, $comm, $this->option],
                    )
                ) {
                    $this->setError(Lang::txt('COM_WISHLIST_ERROR_FAILED_MSG_COMMENTOR'));
                }
            }

            // Log activity
            Event::trigger('system.logActivity', [
                'activity' => [
                    'action'      => 'created',
                    'scope'       => 'wishlist.comment',
                    'scope_id'    => $row->get('id'),
                    'description' => Lang::txt(
                        'COM_WISHLIST_ACTIVITY_COMMENT_CREATED',
                        $row->get('id'),
                        '<a href="'
                            . Route::url($objWish->link())
                            . '">'
                            . htmlspecialchars((string) $objWish->get('subject'), ENT_QUOTES, 'UTF-8')
                            . '</a>',
                    ),
                    'details'     => [
                        'wish'    => $objWish->get('id'),
                        'url'     => Route::url($objWish->link()),
                    ],
                ],
                'recipients' => [
                    ['wishlist.' . $category, $id],
                    ['user', $objWish->get('proposed_by')],
                    ['user', $row->get('created_by')],
                ],
            ]);
        }

        App::redirect(
            Route::url($objWish->link()),
        );
    }

    /**
     * Delete a comment
     *
     * @return  void
     */
    public function deletereplyTask()
    {
        // This is reached by a GET link, so the token has to be accepted from the
        // query string -- Comment::link() puts it there. Without any check, a page
        // a logged-in user visited could delete their replies for them.
        Request::checkToken(['get', 'post']);

        // Incoming
        $row = Comment::oneOrFail(Request::getInt('replyid', 0));

        // Do we have a reply ID?
        if (!$row->get('id')) {
            $this->setError(Lang::txt('COM_WISHLIST_ERROR_REPLY_NOT_FOUND'));
            return;
        }

        if ($row->get('created_by') != User::get('id')) {
            App::redirect(
                (string) Request::getString('HTTP_REFERER', null, 'server'),
                Lang::txt('COM_WISHLIST_ERROR_CANNOT_DELETE_REPLY'),
                'error',
            );
        }

        // Delete the comment
        $row->set('state', Comment::STATE_DELETED);

        if (!$row->save()) {
            App::abort(500, $row->getError());
        }

        // Log activity
        $wishlist = Wishlist::oneOrFail(Request::getInt('listid', 0));

        if (!$wishlist->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_ERROR_WISHLIST_NOT_FOUND'));
        }

        $wish = Wish::oneOrNew(Request::getInt('wishid', 0));

        Event::trigger('system.logActivity', [
            'activity' => [
                'action'      => 'deleted',
                'scope'       => 'wishlist.comment',
                'scope_id'    => $row->get('id'),
                'description' => Lang::txt(
                    'COM_WISHLIST_ACTIVITY_COMMENT_DELETED',
                    $row->get('id'),
                    '<a href="'
                        . Route::url($wish->link())
                        . '">'
                        . htmlspecialchars((string) $wish->get('subject'), ENT_QUOTES, 'UTF-8')
                        . '</a>',
                ),
                'details'     => [
                    'id'  => $row->get('id'),
                    'url' => Route::url($wish->link()),
                ],
            ],
            'recipients' => [
                ['wishlist.' . $wishlist->get('category'), $wishlist->get('referenceid')],
                ['user', $row->get('created_by')],
            ],
        ]);

        // Go back to the page
        App::redirect(
            (string) Request::getString('HTTP_REFERER', null, 'server'),
        );
    }

    /**
     * Reply to a comment
     *
     * @return  void
     */
    public function replyTask()
    {
        // is the user logged in?
        if (User::isGuest()) {
            // Get wishlist info
            $wish = Wish::oneOrFail(Request::getInt('refid', 0));

            $wishlist = Wishlist::oneOrFail($wish->get('wishlist'));

            // Set page title
            $this->_list_title = ($wishlist->isPublic() or $wishlist->get('admin') == 2)
                ? $wishlist->get('title')
                : '';
            $this->buildTitle();

            // Set the pathway
            $this->buildPathway($wishlist);
            $this->_msg = Lang::txt('COM_WISHLIST_WARNING_LOGIN_TO_ADD_COMMENT');
            $this->loginTask();
            return;
        }

        $this->wishTask();
    }

    /**
     * Vote for a wish
     *
     * @return  void
     */
    public function rateitemTask()
    {
        $wish = Wish::oneOrNew(Request::getInt('refid', 1));

        if (!$wish->get('id')) {
            // cannot proceed
            return;
        }

        // Load the wishlist
        $wishlist = Wishlist::oneOrFail($wish->get('wishlist'));

        // Login required
        if (User::isGuest()) {
            // Get List Title
            $this->_list_title = ($wishlist->isPublic() or $wishlist->access('manage'))
                ? $wishlist->get('title')
                : '';
            $this->buildTitle();

            // Set the pathway
            $this->buildPathway($wishlist);

            $this->_msg = Lang::txt('COM_WISHLIST_WARNING_WISHLIST_LOGIN_TO_RATE');

            // Return to the page the vote was cast from, which can be requested with GET, not to this task
            $route = Request::getCmd('page', 'wishlist') == 'wishlist' ? $wishlist->link() : $wish->link();
            $this->loginTask(Route::url($route, false, true));
            return;
        }

        // Require POST
        if (Request::method() !== 'POST') {
            App::abort(405, Lang::txt('JERROR_METHOD_NOT_ALLOWED'));
        }

        Request::checkToken();

        // Incoming
        $page = Request::getCmd('page', 'wishlist');
        $vote = Request::getWord('vote', ''); // assuming text only vote. Fix for sql injection ticket 1182

        //$this->authorize_admin($listid);
        $filters = $this->getFilters($wishlist->access('manage'));

        if ($wish->vote($vote)) {
            $wishlist->rank();
        }

        // update display
        if (Request::getInt('ajax', 0)) {
            $wish->set('vote', $vote);

            $this->view
                ->set('page', 'wishlist')
                ->set('filters', $filters)
                ->set('item', $wish)
                ->setLayout('_vote')
                ->display();
            return;
        }

        $filter = '&filterby='
            . $filters['filterby']
            . '&sortby='
            . $filters['sortby']
            . '&limitstart='
            . $filters['start']
            . '&limit='
            . $filters['limit']
            . '&tags='
            . $filters['tag'];

        if ($page == 'wishlist') {
            $route = $wishlist->link();
        } else {
            $route = $wish->link();
        }

        App::redirect(
            str_replace('&amp;', '&', Route::url($route . $filter)),
        );
    }

    /**
     * Get an array of filters from the request
     *
     * @param   int|bool  $admin
     * @return  array<string, mixed>
     */
    public function getFilters($admin = 0)
    {
        // Query filters defaults
        $filters = [];
        $filters['sortby']   = Request::getWord('sortby', '');
        $filters['filterby'] = Request::getWord('filterby', 'all');
        $filters['search']   = Request::getString('search', '');
        $filters['tag']      = Request::getString('tags', '');

        if ($admin) {
            $filters['sortby'] = ($filters['sortby']) ? $filters['sortby'] : 'ranking';
        } else {
            $default = isset($this->banking) && $this->banking ? 'bonus' : 'date';
            $filters['sortby'] = ($filters['sortby']) ? $filters['sortby'] : $default;
        }

        if (!in_array($filters['sortby'], ['date', 'submitter', 'feedback', 'ranking', 'bonus'])) {
            $filters['sortby'] = 'date';
        }

        if (
            !in_array(
                $filters['filterby'],
                ['all', 'open', 'accepted', 'rejected', 'granted', 'submitter', 'public', 'private'],
            )
        ) {
            $filters['filterby'] = 'all';
        }

        // Paging vars
        $filters['limit']    = Request::getInt('limit', Config::get('list_limit'));
        $filters['start']    = Request::getInt('limitstart', 0);
        $filters['new']      = Request::getInt('newsearch', 0);
        $filters['start']    = $filters['new'] ? 0 : $filters['start'];
        $filters['comments'] = Request::getInt('comments', 1, 'get');

        // Return the array
        return $filters;
    }

    /**
     * Authorize administrator access
     *
     * @param   integer  $listid  Wish list ID
     * @param   integer  $admin   If the use ris an admin
     * @return  void
     */
    public function authorizeAdmin($listid = 0, $admin = 0)
    {
        // Check if they're a site admin
        if (User::authorise('core.manage', $this->option)) {
            $admin = 1;
        }

        if ($listid) {
            $admingroup = $this->config->get('group', 'hubadmin');

            $wishlist = Wishlist::oneOrNew($listid);

            // Get list administrators
            $owners = $wishlist->getOwners($admingroup);

            $managers =  $owners['individuals'];
            $advisory =  $owners['advisory'];

            if (!User::isGuest()) {
                if (in_array(User::get('id'), $managers)) {
                    $admin = 2;  // individual group manager
                }
                if (in_array(User::get('id'), $advisory)) {
                    $admin = 3;  // advisory committee member
                }
            }
        }

        $this->_admin = $admin;
    }

    /**
     * Build a select list of users
     *
     * @param   string   $name
     * @param   array<mixed>    $ownerids
     * @param   string   $active
     * @param   integer  $nouser
     * @param   string|null   $javascript
     * @param   string   $order
     * @return  array<mixed>
     */
    public function userSelect($name, $ownerids, $active, $nouser = 0, $javascript = null, $order = 'a.name')
    {
        $users = [];
        $database = App::get('db');

        $query = $database
            ->getQuery()
            ->select('id', 'value')
            ->select('name', 'text')
            ->from('#__users')
            ->whereEquals('block', 0)
            ->whereIn('id', $ownerids)
            ->order('name', 'asc');

        $database->setQuery($query->toString());
        if ($nouser) {
            $users[] = Html::select('option', '', 'No User', 'value', 'text');
            $users = array_merge($users, $database->loadObjectList());
        } else {
            $users = $database->loadObjectList();
        }

        return Html::select('genericlist', $users, $name, ' ' . $javascript, 'value', 'text', $active, false, false);
    }

    /**
     * Upload a file
     *
     * @param   integer  $listdir  Wish ID
     * @return  string
     */
    public function uploadTask($listdir)
    {
        if (!$listdir) {
            $this->setError(Lang::txt('COM_WISHLIST_ERROR_NO_UPLOAD_DIRECTORY'));
            return '';
        }

        // Incoming file
        $file = Request::getArray('upload', [], 'files');
        if (!isset($file['name']) || !$file['name']) {
            $this->setError(Lang::txt('COM_WISHLIST_ERROR_NO_FILE'));
            return '';
        }

        // Make the filename safe
        $file['name'] = Filesystem::clean($file['name']);
        $file['name'] = str_replace(' ', '_', $file['name']);

        // Create an attachment entry
        $attachment = Attachment::blank()->set([
            'description' => Request::getString('description', ''),
            'wish'        => $listdir,
            'filename'    => $file['name'],
        ]);

        // Get media config
        $mediaConfig = Component::params('com_media');

        // Size limit is in MB, so we need to turn it into just B
        $sizeLimit = $mediaConfig->get('upload_maxsize', 10);
        $sizeLimit = $sizeLimit * 1024 * 1024;

        if ($file['size'] > $sizeLimit) {
            $max = preg_replace(
                '/<abbr \w+=\\"\w+\\">(\w{1,3})<\\/abbr>/',
                '$1',
                \Hubzero\Utility\Number::formatBytes($sizeLimit),
            );

            $this->setError(Lang::txt('COM_WISHLIST_ERROR_UPLOADING_FILE_TOO_BIG', $max));
            return $this->getError();
        }

        // Make sure that file is acceptable type
        if (!$attachment->isAllowedType()) {
            $this->setError($attachment->getError());
            return $this->getError();
        }

        $path = $attachment->link('dir');

        // Build the path if it doesn't exist
        if (!is_dir($path)) {
            if (!Filesystem::makeDirectory($path)) {
                $this->setError(Lang::txt('COM_WISHLIST_UNABLE_TO_CREATE_UPLOAD_PATH'));
                return 'ATTACHMENT: ' . $this->getError();
            }
        }

        // Perform the upload
        if (!Filesystem::upload($file['tmp_name'], $path . DS . $file['name'])) {
            $this->setError(Lang::txt('COM_WISHLIST_ERROR_UPLOADING'));
            return 'ATTACHMENT: ' . $this->getError();
        } else {
            // Scan for viruses
            $path = $path . DS . $file['name'];

            if (!Filesystem::isSafe($path)) {
                if (Filesystem::delete($path)) {
                    $this->setError(Lang::txt('COM_WISHLIST_ERROR_UPLOADING_VIRUS_SCAN'));
                    return $this->getError();
                }
            }

            if (!$attachment->save()) {
                $this->setError($attachment->getError());
            }

            return '{attachment#' . $attachment->get('id') . '}';
        }
    }

    /**
     * Download an attachment
     *
     * @return  void
     */
    public function downloadTask()
    {
        $file   = Request::getString('file', '');
        $wishid = Request::getInt('wishid', 0);

        $wish = Wish::oneOrFail($wishid);

        // Ensure we have a path
        if (!$wish->get('id') || $wish->isDeleted() || $wish->isWithdrawn()) {
            App::abort(404, Lang::txt('COM_WISHLIST_FILE_NOT_FOUND'));
        }

        $attachment = Attachment::oneByWishAndFile($wishid, $file);

        // Ensure we have a path
        if (!$attachment->get('id')) {
            App::abort(404, Lang::txt('COM_WISHLIST_FILE_NOT_FOUND'));
        }

        //make sure that file is acceptable type
        if (!$attachment->isAllowedType()) {
            App::abort(404, Lang::txt('Unknown file type.'));
        }

        $filename = $attachment->link('file');

        // Ensure the file exist
        if (!file_exists($filename)) {
            App::abort(404, Lang::txt('COM_WISHLIST_FILE_NOT_FOUND') . ' ' . $filename);
        }

        // Initiate a new content server and serve up the file
        $xserver = new Server();
        $xserver->filename($filename);
        $xserver->disposition('attachment');
        $xserver->acceptranges(false); // @TODO fix byte range support

        if (!$xserver->serve()) {
            // Should only get here on error
            App::abort(500, Lang::txt('COM_WISHLIST_SERVER_ERROR'));
        }

        exit();
    }

    /**
     * Convert effort value to a time
     *
     * @param   float  $rawnum  Number to convert
     * @param   array<mixed>  $due     Array to populate
     * @return  array<mixed>
     */
    public function convertTime($rawnum, $due = [])
    {
        $rawnum = round(floatval($rawnum));
        switch ($rawnum) {
            case 0:
                $i = (62 * 24 * 60 * 60);
                $w = (120 * 24 * 60 * 60);
                break; // 2 months

            case 1:
                $i = (14 * 24 * 60 * 60);
                $w = (32 * 24 * 60 * 60);
                break; // 2 weeks

            case 2:
                $i = (7 * 24 * 60 * 60);
                $w = (14 * 24 * 60 * 60);
                break; // 1 week

            case 3:
                $i = (2 * 24 * 60 * 60);
                $w = (6 * 24 * 60 * 60);
                break; // 2 days

            case 4:
                $i = (24 * 60 * 60);
                $w = (2 * 24 * 60 * 60);
                break; // 1 day

            case 5:
            default:
                $i = (24 * 60 * 60);
                $w = (2 * 24 * 60 * 60);
                break; // 4 hours
        }

        $due['immediate'] = Date::of(time() + $i)->toSql();
        $due['warning']   = Date::of(time() + $w)->toSql();

        return $due;
    }
}
