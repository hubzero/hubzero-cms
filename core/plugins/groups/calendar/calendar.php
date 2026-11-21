<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Groups\Calendar;

use Hubzero\Plugin\Plugin;
use Hubzero\Facades\App;
use Hubzero\Facades\Component;
use Hubzero\Facades\Config;
use Hubzero\Facades\Date;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Request;
use Hubzero\Facades\Route;
use Hubzero\Facades\User;

/**
 * Groups Plugin class for calendar
 */
class Calendar extends Plugin
{
    /**
     * @var  array<mixed>
     */
    protected $access = [];
    /**
     * @var  string
     */
    protected $action;
    /**
     * @var  array<mixed>|null
     */
    protected $arrival;
    /**
     * @var  string
     */
    protected $authorized;
    /** @var int */
    protected $calendar;
    /**
     * The calendar event being shown. Kept apart from $event, which the
     * dispatcher sets to the event it is triggering.
     *
     * @var \Components\Events\Models\Event|null
     */
    private $calendarEvent = null;
    /** @var \Hubzero\Database\Driver */
    protected $database;
    /**
     * @var  array<mixed>|null
     */
    protected $departure;
    /**
     * @var  array<mixed>|null
     */
    protected $dietary;
    /**
     * @var  string|null
     */
    protected $dinner = null;
    /**
     * @var  string|null
     */
    protected $disability = null;
    /**
     * @var  \Hubzero\User\Group
     */
    protected $group;
    /**
     * @var  mixed
     */
    protected $members;
    /**
     * @var  mixed
     */
    protected $month;
    /**
     * @var  array<mixed>|null
     */
    protected $race;
    /**
     * @var  array<mixed>|null
     */
    protected $register;
    /**
     * @var  \Hubzero\User\User
     */
    protected $user;
    /** @var int */
    protected $year;

    /**
     * Affects constructor behavior. If true, language files will be loaded automatically.
     *
     * @var  boolean
     */
    protected $autoloadLanguage = true;

    /**
     * Loads the plugin language file
     *
     * @param   string   $extension  The extension for which a language file should be loaded
     * @param   string   $basePath   The basepath to use
     * @return  boolean  True, if the file has successfully loaded.
     */
    public function loadLanguage($extension = '', $basePath = PATH_APP)
    {
        if (empty($extension)) {
            $extension = 'plg_' . $this->pluginType . '_' . $this->pluginName;
        }

        $group = \Hubzero\User\Group::getInstance(Request::getCmd('cn'));
        if ($group && $group->isSuperGroup()) {
            $basePath = PATH_APP . DS . 'site' . DS . 'groups' . DS . $group->get('gidNumber');
        }

        $lang = App::get('language');
        return $lang->load(strtolower($extension), $basePath, null, false, true)
            || $lang->load(
                strtolower($extension),
                PATH_APP . DS . 'plugins' . DS . $this->pluginType . DS . $this->pluginName,
                null,
                false,
                true,
            )
            || $lang->load(
                strtolower($extension),
                PATH_CORE . DS . 'plugins' . DS . $this->pluginType . DS . $this->pluginName,
                null,
                false,
                true,
            );
    }

    /**
     * Return the alias and name for this category of content
     *
     * @return  array<mixed>
     */
    public function &onGroupAreas()
    {
        $area = [
            'name' => 'calendar',
            'title' => Lang::txt('PLG_GROUPS_CALENDAR'),
            'default_access' => $this->params->get('plugin_access', 'members'),
            'display_menu_tab' => $this->params->get('display_tab', 1),
            'icon' => 'f073',
        ];
        return $area;
    }

    /**
     * Return data on a group view (this will be some form of HTML)
     *
     * @param   \Hubzero\User\Group   $group       Current group
     * @param   string   $option      Name of the component
     * @param   string   $authorized  User's authorization level
     * @param   integer  $limit       Number of records to pull
     * @param   integer  $limitstart  Start of records to pull
     * @param   string   $action      Action to perform
     * @param   array<mixed>    $access      What can be accessed
     * @param   array<mixed>|null    $areas       Active area(s)
     * @return  array<mixed>
     */
    public function onGroup($group, $option, $authorized, $limit, $limitstart, $action, $access, $areas = null)
    {
        $returnhtml = true;
        $active = 'calendar';

        // The output array we're returning
        $arr = [
            'html' => '',
            'metadata' => [],
        ];

        //get this area details
        $this_area = $this->onGroupAreas();

        // Check if our area is in the array of areas we want to return results for
        if (is_array($areas) && $limit) {
            if (!in_array($this_area['name'], $areas)) {
                $returnhtml = false;
            }
        }

        //Create user object
        $user = User::getInstance();

        //get the group members
        $members = $group->get('members');

        // Set some variables so other functions have access
        $this->user       = $user;
        $this->authorized = $authorized;
        $this->members    = $members;
        $this->group      = $group;
        $this->option     = $option;
        $this->action     = $action;
        $this->access     = $access;
        $this->calendarEvent = null;

        //if we want to return content
        if ($returnhtml) {
            //set group members plugin access level
            $group_plugin_acl = $access[$active];

            //if were not trying to subscribe
            if ($this->action != 'subscribe') {
                //if set to nobody make sure cant access
                if ($group_plugin_acl == 'nobody') {
                    $arr['html'] = '<p class="info">' . Lang::txt('GROUPS_PLUGIN_OFF', ucfirst($active)) . '</p>';
                    return $arr;
                }

                //check if guest and force login if plugin access is registered or members
                if (
                    User::isGuest()
                    && ($group_plugin_acl == 'registered' || $group_plugin_acl == 'members')
                ) {
                    $url = Route::url(
                        'index.php?option=com_groups&cn=' . $group->get('cn') . '&active=' . $active,
                        false,
                        true,
                    );

                    App::redirect(
                        Route::url('index.php?option=com_users&view=login&return=' . base64_encode($url)),
                        Lang::txt('GROUPS_PLUGIN_REGISTERED', ucfirst($active)),
                        'warning',
                    );
                }

                //check to see if user is member and plugin access requires members
                if (!in_array($user->get('id'), $members) && $group_plugin_acl == 'members') {
                    $arr['html'] = '<p class="info">'
                        . Lang::txt('GROUPS_PLUGIN_REQUIRES_MEMBER', ucfirst($active))
                        . '</p>';
                    return $arr;
                }
            }

            // load events lang file
            Lang::load('com_events')
            || Lang::load('com_events', Component::path('com_events') . DS . 'site');

            //push styles to the view
            $this->css('calendar');
            $this->js('calendar');

            //get the request vars
            $this->month    = Request::getInt('month', Date::of()->format("m"), 'get');
            $this->month    = (strlen($this->month) == 1) ? '0' . $this->month : $this->month;
            $this->year     = Request::getInt('year', Date::of()->format("Y"), 'get');
            $this->calendar = Request::getInt('calendar', 0, 'get');

            // make sure month is always two digets
            if (strlen($this->month) == 1) {
                $this->month = 0 . $this->month;
            }

            //set vars for reuse purposes
            $this->database = App::get('db');

            //include needed event libs

            //run task based on action
            switch ($this->action) {
                //managing events
                case 'add':
                    $arr['html'] = $this->add();
                    break;
                case 'edit':
                    $arr['html'] = $this->edit();
                    break;
                case 'save':
                    $arr['html'] = $this->save();
                    break;
                case 'delete':
                    $this->delete();
                    break;
                case 'details':
                    $arr['html'] = $this->details();
                    break;
                case 'export':
                    $arr['html'] = $this->export();
                    break;
                case 'subscribe':
                    $arr['html'] = $this->subscribe();
                    break;
                case 'import':
                    $arr['html'] = $this->import();
                    break;

                    //event registration
                case 'register':
                    $arr['html'] = $this->register();
                    break;
                case 'doregister':
                    $arr['html'] = $this->doRegister();
                    break;
                case 'registrants':
                    $arr['html'] = $this->registrants();
                    break;
                case 'download':
                    $arr['html'] = $this->download();
                    break;

                    //event calendars
                case 'calendars':
                    $arr['html'] = $this->calendars();
                    break;
                case 'addcalendar':
                    $arr['html'] = $this->addCalendar();
                    break;
                case 'editcalendar':
                    $arr['html'] = $this->editCalendar();
                    break;
                case 'savecalendar':
                    $arr['html'] = $this->saveCalendar();
                    break;
                case 'deletecalendar':
                    $this->deleteCalendar();
                    break;
                case 'refreshcalendar':
                    $arr['html'] = $this->refreshCalendar();
                    break;
                case 'refreshcalendars':
                    $this->refreshCalendars();
                    break;
                case 'eventsources':
                    $this->eventSources();
                    break;
                case 'events':
                    $this->events();
                    break;
                default:
                    $arr['html'] = $this->display();
                    break;
            }
        }

        //get count of all future group events
        $arr['metadata']['count'] = $this->getAllFutureEvents();

        //get the upcoming events
        $upcoming_events = $this->getFutureEventsThisMonth();
        if ($upcoming_events > 0) {
            $title = $this->group->get('description') . " has {$upcoming_events} events this month.";
            $link = Route::url('index.php?option=com_groups&cn=' . $this->group->get('cn') . '&active=calendar');
            $arr['metadata']['alert'] = "<a class=\"alrt\" href=\"{$link}\"><span><h5>Calendar "
                . "Alert</h5>{$title}</span></a>";
        }

        // Return the output
        return $arr;
    }

    /**
     * Display a calendar
     *
     * @return  string
     */
    private function display()
    {
        $view = $this->view('display', 'calendar');

        //push the calendar content to view
        $view->set('month', $this->month);
        $view->set('year', $this->year);
        $view->set('calendar', $this->calendar);
        $view->set('user', $this->user);
        $view->set('authorized', $this->authorized);
        $view->set('members', $this->members);
        $view->set('option', $this->option);
        $view->set('group', $this->group);
        $view->set('params', $this->params);

        //get calendars
        $eventsCalendarArchive = \Components\Events\Models\Calendar\Archive::getInstance();
        $view->set('calendars', $eventsCalendarArchive->calendars('list', [
            'scope'     => 'group',
            'scope_id'  => $this->group->get('gidNumber'),
        ]));

        // event calendar model
        $eventsCalendar = \Components\Events\Models\Calendar::getInstance();

        //define our filters
        $view->set('filters', [
            'scope'    => 'group',
            'scope_id' => $this->group->get('gidNumber'),
            'orderby'  => 'publish_up DESC',
            // Deleting a group event sets its state to 0 rather than removing
            // the row, so a list that does not ask for published events lists
            // the deleted ones too
            'state'    => [1],
        ]);

        // get events count
        $view->set('eventsCount', $eventsCalendar->events('count', $view->get('filters')));

        // get events for no js
        $viewFilters = $view->get('filters');
        $viewFilters['limit'] = Request::getInt('limit', Config::get('list_limit'));
        $viewFilters['start'] = Request::getInt('limitstart', 0);
        $view->set('filters', $viewFilters);
        $view->set('events', $eventsCalendar->events('list', $view->get('filters')));

        // add hub fancyselect lib
        $this->js('jquery.fancyselect.min', 'system');
        $this->css('jquery.fancyselect.css', 'system');

        // add full calendar lib
        $this->js('moment.min', 'system');
        $this->js('jquery.fullcalendar.min', 'system');
        $this->css('jquery.fullcalendar.css', 'system');
        $this->css('jquery.fullcalendar.print.css', 'system', ['media' => 'print']);

        foreach ($this->getErrors() as $error) {
            $view->setError($error);
        }

        return $view->loadTemplate();
    }

    /**
     * Output event sources. For caledar
     *
     * @return  string
     */
    private function eventSources()
    {
        // array to hold sources
        $sources = [];

        // get calendars
        $eventsCalendarArchive = \Components\Events\Models\Calendar\Archive::getInstance();
        $calendars = $eventsCalendarArchive->calendars('list', [
            'scope'     => 'group',
            'scope_id'  => $this->group->get('gidNumber'),
        ]);

        // add each calendar to the sources
        foreach ($calendars as $calendar) {
            $source            = new \stdClass();
            $source->title     = $calendar->get('title');
            $source->url       = Route::url(
                'index.php?option=com_groups&cn='
                    . $this->group->get('cn')
                    . '&active=calendar&action=events&calendar_id='
                    . $calendar->get('id'),
            );
            $source->className = ($calendar->get('color')) ? 'fc-event-' . $calendar->get('color') : 'fc-event-default';
            array_push($sources, $source);
        }

        // add uncategorized source
        $source            = new \stdClass();
        $source->title     = 'Uncategorized';
        $source->url       = Route::url(
            'index.php?option=com_groups&cn='
                . $this->group->get('cn')
                . '&active=calendar&action=events&calendar_id=0',
        );
        $source->className = 'fc-event-default';
        array_push($sources, $source);

        // output sources
        echo json_encode($sources);
        exit();
    }

    /**
     * Returns events for a source.
     * Ajax only and returns json.
     *
     * @return  string
     */
    public function events()
    {
        // array to hold events
        $events = [];

        // get request params
        $start      = Request::getString('start');
        $end        = Request::getString('end');
        $calendarId = Request::getInt('calendar_id', 0);

        if ($start && !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $start)) {
            $start = '';
        }
        if ($end && !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $end)) {
            $end = '';
        }

        // format date/times
        $start = Date::of($start . ' 00:00:00');
        $end   = Date::of($end . ' 00:00:00');
        $end->modify('-1 second');
        $userLocalizer = new Helpers\UserLocalizer();

        // get calendar events
        $eventsCalendar = \Components\Events\Models\Calendar::getInstance();
        $rawEvents = $eventsCalendar->events('list', [
            'scope'        => 'group',
            'scope_id'     => $this->group->get('gidNumber'),
            'calendar_id'  => $calendarId,
            'state'        => [1],
            'publish_up'   => $start->format('Y-m-d H:i:s'),
            'publish_down' => $end->format('Y-m-d H:i:s'),
            'non_repeating'    => true,
        ]);

        // get repeating events
        $rawEventsRepeating = $eventsCalendar->events('repeating', [
            'scope'        => 'group',
            'scope_id'     => $this->group->get('gidNumber'),
            'calendar_id'  => $calendarId,
            'state'        => [1],
            'publish_up'   => $start->format('Y-m-d H:i:s'),
            'publish_down' => $end->format('Y-m-d H:i:s'),
        ]);

        // merge events with repeating events
        $rawEvents = $rawEvents->merge($rawEventsRepeating);

        $timezone = $userLocalizer->getTimezone();

        // loop through each event to return it
        foreach ($rawEvents as $rawEvent) {
            $up   = Date::of($rawEvent->get('publish_up'));
            $down = Date::of($rawEvent->get('publish_down'));
            $params = new \Hubzero\Config\Registry($rawEvent->get('params'));
            // Event times are stored in UTC. Show each event in its own zone:
            // emit the local wall-clock as a floating time (no offset) so it lands
            // on the day/time it occurs in that zone, and label it with the abbr.
            $eventTz     = $rawEvent->get('time_zone') ? $rawEvent->get('time_zone') : Config::get('offset');
            $timeFormat  = 'Y-m-d\TH:i:sO';
            $localFormat = 'Y-m-d\TH:i:s';
            $abbr        = Date::of($rawEvent->get('publish_up'))->toTimeZone($eventTz, 'T');

            $event            = new \stdClass();
            $event->id        = $rawEvent->get('id');
            $event->allDay    = $rawEvent->get('allday') == 1;
            $event->title     = $rawEvent->get('title') . ($event->allDay ? '' : ' (' . $abbr . ')');
            $event->url       = $rawEvent->link();
            $event->start     = ($event->allDay == 1)
                ? $up->setTimezone('UTC')->format($timeFormat, true)
                : Date::of($rawEvent->get('publish_up'))->toTimeZone($eventTz, $localFormat);
            $event->className = ($rawEvent->get('calendar_id'))
                ? 'calendar-' . $rawEvent->get('calendar_id')
                : 'calendar-0';
            if ($rawEvent->get('publish_down') && $rawEvent->get('publish_down') != '0000-00-00 00:00:00') {
                $event->end = ($event->allDay == 1)
                    ? $down->setTimezone('UTC')->format($timeFormat, true)
                    : Date::of($rawEvent->get('publish_down'))->toTimeZone($eventTz, $localFormat);
            }

            // add start & end for displaying dates user clicked on
            // instead of actual event start & end
            if ($rawEvent->get('repeating_rule') != '') {
                $event->url .= '?start=' . $up->toUnix();
                if ($rawEvent->get('publish_down') && $rawEvent->get('publish_down') != '0000-00-00 00:00:00') {
                    $event->url .= '&end=' . $down->toUnix();
                }
            }

            // accounts for how humans keep time.
            if ($event->allDay) {
                //google events don't put a time.
                if (!isset($event->end)) {
                    $event->end = '0000-00-00 00:00:00';
                }

                // Kevin: Don't change this value. Everyone else is wrong.
                // Seriously this is the correct way to do all-day events.
                // Previous entries may need to be corrected, but future events will be correct.
                $endDay = Date::of($event->end)->modify('-24 hours');
                if ($endDay < $up) {
                    $event->end = Date::of($event->start)->add('24 hours')->format($timeFormat);
                }
            }

            array_push($events, $event);
        }
        // output events
        echo json_encode($events);
        exit();
    }

    /**
     * Show a form for adding an entry
     *
     * @return  string
     */
    private function add()
    {
        return $this->edit();
    }

    /**
     * Show a form for editing en entry
     *
     * @return  string
     */
    private function edit()
    {
        //if we are not a member we cant create events
        if (!in_array($this->user->get('id'), $this->group->get('members'))) {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&year='
                        . $this->year
                        . '&month='
                        . $this->month,
                ),
                Lang::txt('Only group members are allowed to create & edit events.'),
                'warning',
            );
        }

        //create the view
        $view = $this->view('edit', 'calendar');

        //get the passed in event id
        $eventId = Request::getInt('event_id', 0, 'get');

        //load event data
        $view->set('event', new \Components\Events\Models\Event($eventId));

        //get calendars
        $eventsCalendarArchive = \Components\Events\Models\Calendar\Archive::getInstance();
        $view->set('calendars', $eventsCalendarArchive->calendars('list', [
            'scope'     => 'group',
            'scope_id'  => $this->group->get('gidNumber'),
            'readonly'  => 0,
        ]));

        // do we have access to edit
        if ($view->get('event')->get('id')) {
            //check to see if user has the correct permissions to edit
            if ($this->user->get('id') != $view->get('event')->get('created_by') && $this->authorized != 'manager') {
                //do not have permission to edit the event
                App::redirect(
                    Route::url(
                        'index.php?option='
                            . $this->option
                            . '&cn='
                            . $this->group->get('cn')
                            . '&active=calendar&year='
                            . $this->year
                            . '&month='
                            . $this->month,
                    ),
                    Lang::txt('You do not have the correct permissions to edit this event.'),
                    'error',
                );
            }

            // make sure this event is editable
            $eventCalendar = $view->get('event')->calendar();
            if ($eventCalendar->isSubscription()) {
                App::redirect(
                    Route::url(
                        'index.php?option='
                            . $this->option
                            . '&cn='
                            . $this->group->get('cn')
                            . '&active=calendar&action=details&event_id='
                            . $view->get('event')->get('id'),
                    ),
                    Lang::txt('You cannot edit imported events from remote calendar subscriptions.'),
                    'error',
                );
            } else {
                $allDay = $view->get('event')->get('allday');
                $endDate = $view->get('event')->get('publish_down');
                if ($allDay == '1' && !empty($endDate)) {
                    $newEndDate = Date::of($endDate)->modify('-24 hours')->toSql();
                    $view->get('event')->set('publish_down', $newEndDate);
                }
            }
        }

        //are we passing an events array back from save
        if (isset($this->calendarEvent)) {
            $view->set('event', $this->calendarEvent);
        }

        $timezone = $view->get('event')->get('time_zone');
        if ($view->get('event')->get('allday') == "1") {
            $timezone = 'UTC';
        }

        $view->set('timezone', $timezone ? $timezone : Config::get('offset'));

        //push some vars to the view
        $view->set('month', $this->month);
        $view->set('year', $this->year);
        $view->set('calendar', $this->calendar);
        $view->set('group', $this->group);
        $view->set('option', $this->option);
        $view->set('authorized', $this->authorized);
        $view->set('params', $this->params);

        //load com_events params file for registration fields
        $view->set('registrationFields', new \Hubzero\Html\Parameter(
            $view->get('event')->get('params'),
            Component::path('com_events') . DS . 'events.xml',
        ));

        //added need scripts and stylesheets
        $this->js('fileupload/jquery.fileupload', 'system');
        $this->js('fileupload/jquery.iframe-transport', 'system');
        $this->js('jquery.fancyselect.min', 'system');
        $this->js('jquery.timepicker', 'system');
        $this->js('toolbox', 'system');
        $this->css('jquery.datepicker.css', 'system');
        $this->css('jquery.timepicker.css', 'system');
        $this->css('jquery.fancyselect.css', 'system');
        $this->css('toolbox.css', 'system');

        //get any errors if there are any
        foreach ($this->getErrors() as $error) {
            $view->setError($error);
        }

        //load the view
        return $view->loadTemplate();
    }
    /**
     * Save an entry
     *
     * @return  string
     */
    private function save()
    {
        Request::checkToken();

        // As edit(): only group members create and edit events
        if (!in_array($this->user->get('id'), $this->group->get('members'))) {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&year='
                        . $this->year
                        . '&month='
                        . $this->month,
                ),
                Lang::txt('Only group members are allowed to create & edit events.'),
                'warning',
            );
        }

        //get request vars
        $event              = Request::getArray('event', [], 'post');
        $event['time_zone'] = Request::getString('time_zone', null);
        $event['params']    = Request::getArray('params', []);
        $event['content']   = Request::getString('content', '', 'post');
        $registration       = Request::getInt('include-registration', 0);

        //set vars for saving
        $event['catid']       = '-1';
        $event['state']       = 1;
        $event['scope']       = 'group';
        $event['scope_id']    = $this->group->get('gidNumber');
        $event['modified']    = Date::of()->toSql();
        $event['modified_by'] = $this->user->get('id');

        // repeating rule
        $event['repeating_rule'] = $this->buildRepeatingRule();

        //stringify params
        if (count($event['params']) > 0) {
            $params = new \Hubzero\Config\Registry($event['params']);
            $event['params'] = $params->toString();
        }

        $ignoreDst = false;
        if (isset($params)) {
            $ignoreDst = $params->get('ignore_dst') == 1 ? true : false;
        }

        //if we are updating set modified time and actor
        if (!isset($event['id']) || !$event['id']) {
            $event['id']         = null;
            $event['created']    = Date::toSql();
            $event['created_by'] = $this->user->get('id');
        } else {
            // Editing an existing event: it must belong to this group and be
            // the creator's (or a manager's) to modify
            $existing = new \Components\Events\Models\Event((int) $event['id']);
            if (
                !$existing->get('id')
                || $existing->get('scope') != 'group'
                || $existing->get('scope_id') != $this->group->get('gidNumber')
                || ($existing->get('created_by') != $this->user->get('id') && $this->authorized != 'manager')
            ) {
                App::abort(403, Lang::txt('You are not authorized to perform this action.'));
            }

            // As edit(): imported events are not editable
            if ($existing->calendar()->isSubscription()) {
                App::redirect(
                    Route::url(
                        'index.php?option='
                            . $this->option
                            . '&cn='
                            . $this->group->get('cn')
                            . '&active=calendar&action=details&event_id='
                            . $existing->get('id'),
                    ),
                    Lang::txt('You cannot edit imported events from remote calendar subscriptions.'),
                    'error',
                );
            }
        }

        // Handle all-day events, iCal is literal
        // Since Google adopts the behavior of adding 24 hours to whatever the end date is, I've done the same here.
        // If no end date set, it assumes the allday event was scheduled for just the publish_up day selected.
        $allday = (isset($event['allday']) && $event['allday'] == 1) ? true : false;
        if ($allday) {
            $event['publish_up'] = Date::parse($event['publish_up'])?->toSql();

            $event['publish_down'] = !empty($event['publish_down']) ? $event['publish_down'] : $event['publish_up'];
            $event['publish_down'] = Date::parse($event['publish_down'])?->add('24 hours')->toSql();
        }

        //parse publish up date/time
        if (isset($event['publish_up']) && $event['publish_up'] != '' && !$allday) {
            // combine date & time
            if (isset($event['publish_up_time'])) {
                $event['publish_up'] = $event['publish_up'] . ' ' . $event['publish_up_time'];
            }
            $event['publish_up'] = Date::parse($event['publish_up'], $event['time_zone'], $ignoreDst)?->toSql();
            unset($event['publish_up_time']);
        }

        //parse publish down date/time
        if (isset($event['publish_down']) && $event['publish_down'] != '' && !$allday) {
            // combine date & time
            if (isset($event['publish_down_time'])) {
                $event['publish_down'] = $event['publish_down'] . ' ' . $event['publish_down_time'];
            }
            $event['publish_down'] = Date::parse($event['publish_down'], $event['time_zone'], $ignoreDst)?->toSql();
            unset($event['publish_down_time']);
        }

        //parse register by date/time
        if (isset($event['registerby']) && $event['registerby'] != '') {
            //remove @ symbol
            $event['registerby'] = str_replace("@", "", $event['registerby']);
            $event['registerby'] = Date::parse($event['registerby'], $event['time_zone'])?->toSql();
        }

        //did we want to turn off registration?
        if (!$registration) {
            $event['registerby'] = null;
        }

        // calender_id cannot be an empty string due to database constrain; the
        // picker is not shown at all to a member when the group has no calendars
        if (($event['calendar_id'] ?? '') === '') {
            $event['calendar_id'] = null;
        }

        //instantiate new event object
        $eventsModelEvent = new \Components\Events\Models\Event();

        // attempt to bind
        if (!$eventsModelEvent->bind($event)) {
            $this->setError($eventsModelEvent->getError());
            $this->calendarEvent = $eventsModelEvent;
            return $this->edit();
        }

        if ($event['content']) {
            $event['content'] = \Hubzero\Utility\Sanitize::clean($event['content']);
        }

        if (
            isset($event['extra_info'])
            && $event['extra_info']
            && ! \Hubzero\Utility\Validate::url($event['extra_info'])
        ) {
            $this->setError('Website entered does not appear to be a valid URL.');
            $this->calendarEvent = $eventsModelEvent;
            return $this->edit();
        }

        //make sure we have both start and end time
        if ($event['publish_up'] == '') {
            $this->setError('You must enter an event start, an end date is optional.');
            $this->calendarEvent = $eventsModelEvent;
            return $this->edit();
        }

        //check to make sure end time is greater than start time
        if (
            isset($event['publish_down'])
            && $event['publish_down']
            && $event['publish_down'] != '0000-00-00 00:00:00'
        ) {
            $up     = strtotime($event['publish_up']);
            $down   = strtotime($event['publish_down']);

            // make sure up greater than down when not all day
            // when all day event up can equal down
            if (($up >= $down && !$allday) || ($allday && $up > $down)) {
                $this->setError('You must an event end date greater than the start date.');
                $this->calendarEvent = $eventsModelEvent;
                return $this->edit();
            }
        }

        //make sure registration email is valid
        if (
            $registration
            && isset($event['email'])
            && $event['email'] != ''
            && !filter_var($event['email'], FILTER_VALIDATE_EMAIL)
        ) {
            $this->setError('You must enter a valid email address for the events registration admin email.');
            $this->calendarEvent = $eventsModelEvent;
            return $this->edit();
        }

        //make sure registration email is valid
        if ($registration && (!isset($event['registerby']) || $event['registerby'] == '')) {
            $this->setError('You must enter a valid event registration deadline to require registration.');
            Request::setVar('includeRegistration', 1);
            $this->calendarEvent = $eventsModelEvent;
            return $this->edit();
        }

        //check to make sure we have valid info
        if (!$eventsModelEvent->store(true)) {
            $this->setError('An error occurred when trying to edit the event. Please try again.');
            $this->calendarEvent = $eventsModelEvent;
            return $this->edit();
        }

        //get the year and month for this event
        //so we can jump to that spot
        $year  = Date::of(strtotime($event['publish_up']))->format("Y");
        $month = Date::of(strtotime($event['publish_up']))->format("m");

        //build message
        $message = Lang::txt('You have successfully created a new group event.');
        if (isset($event['id']) && $event['id'] != 0) {
            $message = Lang::txt('You have successfully edited the group event.');
        }

        //inform user and redirect
        App::redirect(
            Route::url(
                'index.php?option='
                    . $this->option
                    . '&cn='
                    . $this->group->get('cn')
                    . '&active=calendar&action=details&event_id='
                    . $eventsModelEvent->get('id'),
            ),
            $message,
            'passed',
        );
    }

    /**
     * Delete an event
     *
     * @return  void
     */
    private function delete()
    {
        //get the passed in event id
        $eventId = Request::getInt('event_id', 0, 'get');

        //load event data
        $eventsModelEvent = new \Components\Events\Models\Event($eventId);

        // As _registrantEvent(): the id names any row of #__events, so without
        // this a manager of any group could soft-delete another group's event,
        // or a site-wide com_events one.
        if (
            !$eventsModelEvent->get('id')
            || $eventsModelEvent->get('scope') != 'group'
            || $eventsModelEvent->get('scope_id') != $this->group->get('gidNumber')
        ) {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }

        //for rediction purposes
        $publish_up = strtotime($eventsModelEvent->get('publish_up'));
        $year  = date('Y', $publish_up);
        $month = date('m', $publish_up);

        // check to see if user has the right permissions to delete
        if ($this->user->get('id') != $eventsModelEvent->get('created_by') && $this->authorized != 'manager') {
            // do not have permission to delete the event
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&year='
                        . $year
                        . '&month='
                        . $month,
                ),
                Lang::txt('You do not have the correct permissions to delete this event.'),
                'error',
            );
        }

        // make sure this event is editable
        $eventCalendar = $eventsModelEvent->calendar();
        if ($eventCalendar->isSubscription()) {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&action=details&event_id='
                        . $eventsModelEvent->get('id'),
                ),
                Lang::txt('You cannot delete imported events from remote calendar subscriptions.'),
                'error',
            );
        }

        // Check for request forgeries
        Request::checkToken();

        //make as disabled
        $eventsModelEvent->set('state', 0);

        //save changes
        if (!$eventsModelEvent->store(true)) {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&year='
                        . $year
                        . '&month='
                        . $month,
                ),
                Lang::txt('An error occurred while trying to delete the event. Please try again.'),
                'error',
            );
        }

        //inform user and return
        App::redirect(
            Route::url(
                'index.php?option='
                    . $this->option
                    . '&cn='
                    . $this->group->get('cn')
                    . '&active=calendar&year='
                    . $year
                    . '&month='
                    . $month,
            ),
            Lang::txt('You have successfully deleted the event.'),
            'passed',
        );
    }

    /**
     * Details View for Event
     *
     * @return  string
     */
    private function details()
    {
        //create the view
        $view = $this->view('details', 'calendar');

        //get request varse
        $eventId = Request::getInt('event_id', 0, 'get');

        //load event data
        $view->set('event', new \Components\Events\Models\Event($eventId));

        // make sure we have event, and that it is this group's. Deleting an
        // event sets its state to 0, and its address still showed it.
        if (
            !$view->get('event')->get('id')
            || !$view->get('event')->get('state')
            || $view->get('event')->get('scope') != 'group'
            || $view->get('event')->get('scope_id') != $this->group->get('gidNumber')
        ) {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&year='
                        . $this->year
                        . '&month='
                        . $this->month,
                ),
                Lang::txt('Event not found.'),
                'error',
            );
        }

        //get registrants count
        $eventsRespondent = new \Components\Events\Tables\Respondent(['id' => $eventId]);
        $view->set('registrants', $eventsRespondent->getCount());

        //get calendar
        $view->set(
            'calendar',
            \Components\Events\Models\Calendar::getInstance($view->get('event')->get('calendar_id')),
        );

        //push some vars to the view
        $view->set('month', $this->month);
        $view->set('year', $this->year);
        $view->set('group', $this->group);
        $view->set('option', $this->option);
        $view->set('authorized', $this->authorized);
        $view->set('user', $this->user);

        //get any errors if there are any
        foreach ($this->getErrors() as $error) {
            $view->setError($error);
        }

        //load the view
        return $view->loadTemplate();
    }

    /**
     * Export Event Details
     *
     * @return  null
     */
    private function export()
    {
        // get request varse
        $eventId = Request::getInt('event_id', 0, 'get');

        // load & export event
        $eventsModelEvent = new \Components\Events\Models\Event($eventId);

        // The id names any event on the hub; only this group's are served here
        if (
            !$eventsModelEvent->get('id')
            || $eventsModelEvent->get('scope') != 'group'
            || $eventsModelEvent->get('scope_id') != $this->group->get('gidNumber')
        ) {
            App::abort(404, Lang::txt('Event not found.'));
        }

        $eventsModelEvent->export();

        return null;
    }

    /**
     * Subscribe to a calendar
     *
     * @return  null
     */
    private function subscribe()
    {
        //check to see if subscriptions are on
        if (!$this->params->get('allow_subscriptions', 1)) {
            header('HTTP/1.1 404 Not Found');
            die(Lang::txt('Calendar subsciptions are currently turned off.'));
        }

        //force https protocol
        if (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] == 'off') {
            App::redirect('https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
        }

        //get the calendar plugin access
        $plugin_access = $this->access['calendar'];

        //is the plugin off
        if ($plugin_access == 'nobody') {
            header('HTTP/1.1 404 Not Found');
            die(Lang::txt('GROUPS_PLUGIN_OFF', 'Calendar'));
        }

        //is the plugin for registered or members only?
        if ($plugin_access == 'registered' || $plugin_access == 'members') {
            // Authenticate the user; anyone who cannot is turned away there,
            // which is all registered-only access asks
            $auth = $this->authenticateSubscriptionRequest();

            //make sure we are a member (authenticateSubscriptionRequest() always
            //returns a user object, so the membership test has to run on it)
            if (
                $plugin_access == 'members'
                && !in_array($auth->id, $this->group->get('members'))
            ) {
                header('HTTP/1.1 403 Unauthorized');
                die(Lang::txt('GROUPS_PLUGIN_REQUIRES_MEMBER', 'Calendar'));
            }
        }

        // load & subscribe to the calendar archive
        $eventsCalendarArchive = \Components\Events\Models\Calendar\Archive::getInstance();
        $subscriptionName = '[' . Config::get('sitename') . '] Group Calendar: ' . $this->group->get('description');
        $eventsCalendarArchive->subscribe($subscriptionName, 'group', $this->group->get('gidNumber'));

        return null;
    }

    /**
     * Authenticate Subscription Requests
     *
     * @return  \stdClass
     */
    private function authenticateSubscriptionRequest()
    {
        $realm = '[' . Config::get('sitename') . '] Group Calendar: ' . $this->group->get('description');
        if (empty($_SERVER['PHP_AUTH_USER'])) {
            header('HTTP/1.1 401 Unauthorized');
            header('WWW-Authenticate: Basic realm="' . $realm . '"');
            echo Lang::txt('You are not authorized to view this calendar.');
            exit();
        }

        //get the username and password
        $httpBasicUsername = $_SERVER['PHP_AUTH_USER'];
        $httpBasicPassword = $_SERVER['PHP_AUTH_PW'];

        //make sure we have a username and password
        if (
            !isset($httpBasicPassword)
            || $httpBasicUsername == ''
            || $httpBasicPassword == ''
        ) {
            header('HTTP/1.1 401 Unauthorized');
            header('WWW-Authenticate: Basic realm="' . $realm . '"');
            die(Lang::txt('You must enter a valid username and password.'));
        }

        //get the user based on username
        $sql = "SELECT u.id, u.username, up.passhash
		        FROM `#__users` AS u, `#__users_password` AS up
		        WHERE u.id=up.user_id
		        AND u.username=" . $this->database->quote($httpBasicUsername);
        $this->database->setQuery($sql);
        $user = $this->database->loadObject();

        //make sure we found a user
        if (!is_object($user) || $user->id == '' || $user->id == 0) {
            App::get('log')
                ->logger('auth')
                ->info(
                    $httpBasicUsername
                        . ' '
                        . $_SERVER['REMOTE_ADDR']
                        . ' invalid group calendar subscription auth for '
                        . $this->group->get('cn'),
                );

            header('HTTP/1.1 401 Unauthorized');
            header('WWW-Authenticate: Basic realm="' . $realm . '"');
            die(Lang::txt('You must enter a valid username and password.'));
        }

        //make sure password matches stored password
        if (!\Hubzero\User\Password::comparePasswords($user->passhash, $httpBasicPassword)) {
            App::get('log')
                ->logger('auth')
                ->info(
                    $httpBasicUsername
                        . ' '
                        . $_SERVER['REMOTE_ADDR']
                        . ' invalid group calendar subscription auth for '
                        . $this->group->get('cn'),
                );

            header('HTTP/1.1 401 Unauthorized');
            header('WWW-Authenticate: Basic realm="' . $realm . '"');
            die(Lang::txt('You must enter a valid username and password.'));
        }

        return $user;
    }

    /**
     * Import iCal File
     *
     * @return  mixed
     */
    private function import()
    {
        //include icalendar file reader

        //get incoming
        $file = Request::getArray('import', [], 'files');
        if (empty($file['tmp_name'])) {
            App::abort(400, Lang::txt('PLG_GROUPS_CALENDAR_IMPORT_NO_FILE'));
        }

        // parse file & get first event
        $icalparser = new IcalParser($file['tmp_name']);
        $icalEvent = $icalparser->getFirstEvent();

        // get values from ical File
        $title       = (isset($icalEvent['SUMMARY'])) ? $icalEvent['SUMMARY'] : '';
        $description = (isset($icalEvent['DESCRIPTION'])) ? $icalEvent['DESCRIPTION'] : '';
        $location    = (isset($icalEvent['LOCATION'])) ? $icalEvent['LOCATION'] : '';
        $website     = (isset($icalEvent['URL'])) ? $icalEvent['URL'] : '';
        $start       = (isset($icalEvent['DTSTART']) && ($icalEvent['DTSTART'] instanceof \DateTime))
            ? $icalEvent['DTSTART']
            : new \DateTime();
        $end         = (isset($icalEvent['DTEND']) && ($icalEvent['DTEND'] instanceof \DateTime))
            ? $icalEvent['DTEND']
            : new \DateTime();
        $recurrence  = (isset($icalEvent['RRULE'])) ? $icalEvent['RRULE'] : [];

        // The form takes times in the event's time zone, the hub's by default;
        // the file's are absolute (UTC, or converted from its TZID), so 15:00Z
        // came out as 3:00 pm. A date-only value (all day) stays on its date.
        $hubZone = new \DateTimeZone(Config::get('offset') ?: 'UTC');
        foreach ([$start, $end] as $moment) {
            if ($moment->getTimestamp() % 86400 !== 0) {
                $moment->setTimezone($hubZone);
            }
        }

        // normalize until date
        if (isset($recurrence['UNTIL'])) {
            $tz = Config::get('offset');
            $until = new \DateTime($recurrence['UNTIL']);
            $until->setTimezone(new \DateTimezone($tz));
            $recurrence['UNTIL'] = $until->format('m/d/Y');
        }

        //object to hold event data
        $event             = new \stdClass();
        $event->title      = $title;
        $event->content    = stripslashes(str_replace('\n', "\n", $description));
        // Hubzero's Date formats in UTC unless told to use the zone it was given
        $inZone = function ($moment, $format) {
            if ($moment instanceof \Hubzero\Utility\Date) {
                return $moment->format($format, true);
            }
            return $moment->format($format);
        };

        $event->start      = $inZone($start, "m/d/Y");
        $event->start_time = $inZone($start, "g:i a");
        $event->end        = $inZone($end, "m/d/Y");
        $event->end_time   = $inZone($end, "g:i a");
        $event->location   = $location;
        $event->website    = $website;
        $event->recurrence = $recurrence;

        //return event details
        echo json_encode(['event' => $event]);
        exit();
    }

    /**
     * Register View for Event
     *
     * @return  string
     */
    private function register()
    {
        //create the view
        $view = $this->view('register', 'calendar');

        //get request varse
        $eventId = Request::getInt('event_id', 0);

        //load event data
        $view->set('event', new \Components\Events\Models\Event($eventId));

        // The id names any event on the hub; only this group's take registrations here
        if (
            !$view->get('event')->get('id')
            || $view->get('event')->get('scope') != 'group'
            || $view->get('event')->get('scope_id') != $this->group->get('gidNumber')
        ) {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&year='
                        . $this->year
                        . '&month='
                        . $this->month,
                ),
                Lang::txt('Event not found.'),
                'error',
            );
        }

        //get registrants count
        $eventsRespondent = new \Components\Events\Tables\Respondent(['id' => $eventId]);
        $view->set('registrants', $eventsRespondent->getCount());

        //do we have a registration deadline
        $registerBy = $view->get('event')->get('registerby');
        if (!$registerBy || $registerBy == '0000-00-00 00:00:00') {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&cn='
                        . $this->group->get('cn')
                        . '&active=calendar&action=details&event_id='
                        . $view->get('event')->get('id'),
                ),
                Lang::txt('This event does not have registration.'),
                'warning',
            );
        }

        //make sure registration is open
        $now        = Date::toUnix();
        $registerby = Date::of($view->get('event')->get('registerby'))->toUnix();

        if ($registerby >= $now) {
            //get the password
            $password = Request::getString('passwrd', '', 'post');

            //is the event restricted
            if (
                $view->get('event')->get('restricted') != ''
                && !hash_equals((string) $view->get('event')->get('restricted'), $password)
                && !isset($this->register)
            ) {
                //if we entered a password and it was bad lets tell the user
                if ($password != '') {
                    $this->setError('The password entered is incorrect.');
                }
                $view->setLayout('register_restricted');
            }
        } else {
            $view->setLayout('register_closed');
        }

        //push some vars to the view
        $view->set('month', $this->month);
        $view->set('year', $this->year);
        $view->set('group', $this->group);
        $view->set('option', $this->option);
        $view->set('authorized', $this->authorized);
        $view->set('user', $this->user);

        $view->set('register', (isset($this->register)) ? $this->register : null);
        $view->set('arrival', (isset($this->arrival)) ? $this->arrival : null);
        $view->set('departure', (isset($this->departure)) ? $this->departure : null);
        $view->set('dietary', (isset($this->dietary)) ? $this->dietary : null);
        $view->set('dinner', (isset($this->dinner)) ? $this->dinner : null);
        $view->set('disability', (isset($this->disability)) ? $this->disability : null);
        $view->set('race', (isset($this->race)) ? $this->race : null);

        //add params to view
        $view->set('params', new \Hubzero\Config\Registry($view->get('event')->get('params')));

        if (!$this->user->get('guest')) {
            $profile = \Hubzero\User\User::oneOrNew($this->user->get('id'));

            $viewRegister = $view->get('register');
            $viewRegister['first_name'] = $profile->get('givenName');
            $viewRegister['last_name'] = $profile->get('surname');
            $viewRegister['affiliation'] = $profile->get('organization');
            $viewRegister['email'] = $profile->get('email');
            $viewRegister['telephone'] = $profile->get('phone');
            $viewRegister['website'] = $profile->get('url');
            $view->set('register', $viewRegister);
        }

        //get any errors if there are any
        foreach ($this->getErrors() as $error) {
            $view->setError($error);
        }

        //load the view
        return $view->loadTemplate();
    }

    /**
     * Process Registration
     *
     * @return  string
     */
    private function doRegister()
    {
        //get request vars
        $register   = Request::getArray('register', null, 'post');
        $arrival    = Request::getArray('arrival', null, 'post');
        $departure  = Request::getArray('departure', null, 'post');
        $dietary    = Request::getArray('dietary', null, 'post');
        $dinner     = Request::getString('dinner', null, 'post');
        $disability = Request::getString('disability', 'no', 'post');
        $race       = Request::getArray('race', null, 'post');
        $event_id   = Request::getInt('event_id', null, 'post');

        //load event data
        $event = new \Components\Events\Models\Event($event_id);

        // The id names any event on the hub; only this group's take registrations here
        if (
            !$event->get('id')
            || $event->get('scope') != 'group'
            || $event->get('scope_id') != $this->group->get('gidNumber')
        ) {
            App::abort(404, Lang::txt('Event not found.'));
        }

        // get event params
        $params = new \Hubzero\Config\Registry($event->get('params'));

        //array to hold any errors
        $errors = [];

        //check for first name
        if (!isset($register['first_name']) || $register['first_name'] == '') {
            $errors[] = Lang::txt('Missing first name.');
        }

        //check for last name
        if (!isset($register['last_name']) || $register['last_name'] == '') {
            $errors[] = Lang::txt('Missing last name.');
        }

        //check for affiliation
        if (isset($register['affiliation']) && $register['affiliation'] == '') {
            $errors[] = Lang::txt('Missing affiliation.');
        }

        //check for email if email is supposed to be on
        if ($params->get('show_email', 1) == 1) {
            if (
                !isset($register['email'])
                || $register['email'] == ''
                || !filter_var($register['email'], FILTER_VALIDATE_EMAIL)
            ) {
                $errors[] = Lang::txt('Missing email address or email is not valid.');
            }

            // check to make sure this is the only time registering
            if (\Components\Events\Tables\Respondent::checkUniqueEmailForEvent($register['email'], $event_id) > 0) {
                $errors[] = Lang::txt('You have previously registered for this event.');
            }
        }

        //if we have any errors we must return
        if (count($errors) > 0) {
            $this->register = $register;
            $this->arrival = $arrival;
            $this->departure = $departure;
            $this->dietary = $dietary;
            $this->dinner = $dinner;
            $this->disability = $disability;
            $this->race = $race;
            $this->setError(implode('<br />', $errors));
            return $this->register();
        }

        //set data for saving
        $eventsRespondent = new \Components\Events\Tables\Respondent([]);
        $eventsRespondent->event_id   = $event_id;
        $eventsRespondent->registered = Date::toSql();
        $eventsRespondent->arrival    = $arrival['day'] . ' ' . $arrival['time'];
        $eventsRespondent->departure  = $departure['day'] . ' ' . $departure['time'];

        $eventsRespondent->position_description = '';
        if (isset($register['position_other']) && $register['position_other'] != '') {
            $eventsRespondent->position_description = $register['position_other'];
        } elseif (isset($register['position'])) {
            $eventsRespondent->position_description = $register['position'];
        }

        $eventsRespondent->highest_degree   = (isset($register['degree'])) ? $register['degree'] : '';
        $eventsRespondent->gender           = (isset($register['sex'])) ? $register['sex'] : '';
        $eventsRespondent->disability_needs = (strtolower($disability) == 'yes') ? 1 : null;
        $eventsRespondent->dietary_needs    = (isset($dietary['needs']) && strtolower($dietary['needs']) == 'yes')
            ? $dietary['specific']
            : null;
        $eventsRespondent->attending_dinner = ($dinner == 'yes') ? 1 : 0;
        $eventsRespondent->bind($register);

        //did we save properly
        if (!$eventsRespondent->save($eventsRespondent)) {
            $this->setError($eventsRespondent->getError());
            return $this->register();
        }

        $r = $race;
        unset($r['nativetribe']);
        $r = (empty($r)) ? [] : $r;
        $sql = "INSERT INTO `#__events_respondent_race_rel` (respondent_id, race, tribal_affiliation)
		        VALUES (" . $this->database->quote($eventsRespondent->id) . ", "
            . $this->database->quote(implode(',', $r))
            . ", " . $this->database->quote($race['nativetribe']) . ")";
        $this->database->setQuery($sql);
        $this->database->query();

        //load event we are registering for
        $eventsEvent = new \Components\Events\Tables\Event($this->database);
        $eventsEvent->load($event_id);

        // send a copy to event admin
        if ($eventsEvent->email != '') {
            //build message to send to event admin
            $email = new \Hubzero\Plugin\View([
                'folder'  => 'groups',
                'element' => 'calendar',
                'name'    => 'calendar',
                'layout'  => 'register_email_admin',
            ]);
            $email->set('option', $this->option);
            $email->set('group', $this->group);
            $email->set('params', $params);
            $email->set('event', $eventsEvent);
            $email->set('sitename', Config::get('sitename'));
            $email->set('register', $register);
            $email->set('race', $race);
            $email->set('dietary', $dietary);
            $email->set('disability', $disability);
            $email->set('arrival', $arrival);
            $email->set('departure', $departure);
            $email->set('dinner', $dinner);
            $message           = str_replace("\n", "\r\n", $email->loadTemplate());

            //declare subject
            $subject = Lang::txt(
                "["
                    . $email->get('sitename')
                    . "] Group \"{$this->group->get('description')}\" Event Registration: "
                    . $eventsEvent->title,
            );

            //make from array
            $from = [
                'email' => 'group-event-registration@' . $_SERVER['HTTP_HOST'],
                'name'  => $register['first_name'] . ' ' . $register['last_name'],
            ];

            // email from person
            if ($params->get('show_email', 1) == 1) {
                $from['email'] = $register['email'];
            }

            //send email
            $this->sendEmail($eventsEvent->email, $from, $subject, $message);
        }

        // build message to send to event registerer
        // only send if show email is on
        if ($params->get('show_email', 1) == 1) {
            $email = $this->view('register_email_user', 'calendar');
            $email->set('option', $this->option);
            $email->set('group', $this->group);
            $email->set('params', $params);
            $email->set('event', $eventsEvent);
            $email->set('sitename', Config::get('sitename'));
            $email->set('siteurl', Config::get('live_site'));
            $email->set('register', $register);
            $email->set('race', $race);
            $email->set('dietary', $dietary);
            $email->set('disability', $disability);
            $email->set('arrival', $arrival);
            $email->set('departure', $departure);
            $email->set('dinner', $dinner);
            $message           = str_replace("\n", "\r\n", $email->loadTemplate());

            // build to, from, & subject
            $to      = User::get('email');
            $from    = [
                'email' => 'groups@' . $_SERVER['HTTP_HOST'],
                'name'  => $email->get('sitename') . ' Group Calendar: ' . $this->group->get('description'),
            ];
            $subject = Lang::txt('Thank you for Registering for the "%s" event', $eventsEvent->title);

            // send mail to user registering
            $this->sendEmail($to, $from, $subject, $message);
        }

        // redirect back to the event
        App::redirect(
            Route::url(
                'index.php?option='
                    . $this->option
                    . '&cn='
                    . $this->group->get('cn')
                    . '&active=calendar&action=details&event_id='
                    . $event_id,
            ),
            Lang::txt('You have successfully registered for the event.'),
            'passed',
        );
    }

    /**
     * Load an event of this group and check who may see its registrant list
     *
     * The event page offers the registrant list to the event's creator as well as
     * to a group manager, so admit both here. The list is personal data, so the
     * event also has to belong to the group being viewed.
     *
     * @param   integer  $eventId  Event to load
     * @return  \Components\Events\Tables\Event
     */
    private function registrantEvent($eventId)
    {
        $event = new \Components\Events\Tables\Event($this->database);
        $event->load((int) $eventId);

        if (
            !$event->id
            || $event->scope != 'group'
            || $event->scope_id != $this->group->get('gidNumber')
        ) {
            App::abort(404, Lang::txt('Event not found.'));
        }

        if ($this->user->get('id') != $event->created_by && $this->authorized != 'manager') {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }

        return $event;
    }

    /**
     * View Event Registrants
     *
     * @return  string
     */
    private function registrants()
    {
        //create the view
        $view = $this->view('registrants', 'calendar');

        //get request varse
        $eventId = Request::getInt('event_id', 0, 'get');

        //load event data, and check who is asking
        $view->set('event', $this->registrantEvent($eventId));

        //get registrants count
        $eventsRespondent = new \Components\Events\Tables\Respondent(['id' => $eventId]);
        $view->set('registrants', $eventsRespondent->getRecords());

        //push some vars to the view
        $view->set('month', $this->month);
        $view->set('year', $this->year);
        $view->set('group', $this->group);
        $view->set('option', $this->option);
        $view->set('authorized', $this->authorized);
        $view->set('user', $this->user);

        //get any errors if there are any
        foreach ($this->getErrors() as $error) {
            $view->setError($error);
        }

        //load the view
        return $view->loadTemplate();
    }

    /**
     * Download Registrants CSV
     *
     * @return  string
     */
    private function download()
    {
        //get request varse
        $eventId = Request::getInt('event_id', 0, 'get');

        //check who is asking, on the same rule as the registrant list
        $this->registrantEvent($eventId);

        //get registrants count
        $eventsRespondent = new \Components\Events\Tables\Respondent(['id' => $eventId]);
        $registrants = $eventsRespondent->getRecords();

        //var to hold output
        $output = 'First Name,Last Name,Title,Affiliation,Email,Website,Telephone,Fax,City,State,Zip,Country,Current '
            . 'Position,Highest Degree Earned,Gender,Race,Arrival Info,Departure Info,Disability Needs,Dietary '
            . 'Needs,Attending Dinner,Abstract,Comments,Register Date'
            . "\n";

        $fields = [
            'first_name',
            'last_name',
            'title',
            'affiliation',
            'email',
            'website',
            'telephone',
            'fax',
            'city',
            'state',
            'zip',
            'country',
            'position_description',
            'highest_degree',
            'gender',
            'race',
            'arrival',
            'departure',
            'disability_needs',
            'dietary_needs',
            'attending_dinner',
            'abstract',
            'comment',
            'registered',
        ];

        foreach ($registrants as $registrant) {
            $sql = "SELECT CONCAT(race, ',', tribal_affiliation) as race
			        FROM `#__events_respondent_race_rel`
			        WHERE respondent_id=" . $this->database->quote($registrant->id);
            $this->database->setQuery($sql);
            $race = $this->database->loadResult();

            foreach ($fields as $field) {
                switch ($field) {
                    case 'disability_needs':
                        $output .= ($registrant->disability_needs == 1) ? 'Yes,' : 'No,';
                        break;
                    case 'attending_dinner':
                        $output .= ($registrant->attending_dinner == 1) ? 'Yes,' : 'No,';
                        break;
                    case 'race':
                        $output .= $this->escapeCsv((string) $race) . ',';
                        break;
                    case 'registered':
                        $output .= $this->escapeCsv(Date::of($registrant->registered)->toLocal('Y-m-d H:i:s'));
                        break;
                    default:
                        $output .= $this->escapeCsv($registrant->$field) . ',';
                        break;
                }
            }
            $output .= "\n";
        }

        //set the headers for output
        header("Content-type: text/csv");
        header("Content-Disposition: attachment; filename=event_rsvp.csv");
        header("Pragma: no-cache");
        header("Expires: 0");
        echo $output;
        exit();
    }

    /**
     * Escape string for csv output
     *
     * @param   string  $value  Escape quotations, commas, and new lines
     * @return  string  Escaped $value
     */
    private function escapeCsv($value)
    {
        // First off escape all " and make them ""
        $value = str_replace('"', '""', $value);

        // Check if I have any commas or new lines
        if (preg_match('/,/', $value) || preg_match("/\n/", $value) || preg_match('/"/', $value)) {
            // If I have new lines or commas escape them
            return '"' . $value . '"';
        } else {
            // If no new lines or commas just return the value
            return $value;
        }
    }

    /**
     * View Group Calendars
     *
     * @return  string
     */
    private function calendars()
    {
        //get calendars
        $eventsCalendarArchive = \Components\Events\Models\Calendar\Archive::getInstance();
        $calendars = $eventsCalendarArchive->calendars('list', [
            'scope'     => 'group',
            'scope_id'  => $this->group->get('gidNumber'),
        ]);

        //create the view
        $view = $this->view('display', 'calendars');

        //push some vars to the view
        $view->set('month', $this->month);
        $view->set('year', $this->year);
        $view->set('group', $this->group);
        $view->set('option', $this->option);
        $view->set('authorized', $this->authorized);
        $view->set('user', $this->user);
        $view->set('calendars', $calendars);

        //get any errors if there are any
        foreach ($this->getErrors() as $error) {
            $view->setError($error);
        }

        //load the view
        return $view->loadTemplate();
    }

    /**
     * Add Group Calendar
     *
     * @return  string
     */
    private function addCalendar()
    {
        return $this->editCalendar();
    }

    /**
     * Edit Group Calendar
     *
     * @return  string
     */
    private function editCalendar()
    {
        //get request vars
        $calendarId = Request::getInt('calendar_id', 0);

        //create the view
        $view = $this->view('edit', 'calendars');

        // get the calendar
        // As saveCalendar/deleteCalendar: manager-only, and the calendar has to
        // belong to this group -- getInstance() resolves any row.
        if ($this->authorized != 'manager') {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }

        $view->set('calendar', \Components\Events\Models\Calendar::getInstance($calendarId));

        // A new calendar (calendar_id=0, the Add calendar form) has no row to
        // belong to anything yet; only an existing one has to be this group's.
        if (
            $calendarId
            && (!$view->get('calendar')->get('id')
            || (string) $view->get('calendar')->get('scope') !== 'group'
            || (int) $view->get('calendar')->get('scope_id') !== (int) $this->group->get('gidNumber'))
        ) {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }


        //push some vars to the view
        $view->set('month', $this->month);
        $view->set('year', $this->year);
        $view->set('group', $this->group);
        $view->set('option', $this->option);
        $view->set('authorized', $this->authorized);
        $view->set('user', $this->user);

        //get any errors if there are any
        foreach ($this->getErrors() as $error) {
            $view->setError($error);
        }

        //load the view
        return $view->loadTemplate();
    }

    /**
     * Save Group Calendar
     *
     * @return  string
     */
    private function saveCalendar()
    {
        Request::checkToken();

        // Manager-only, as deleteCalendar is: the view offers "Manage Calendars"
        // on $this->authorized == 'manager'.
        if ($this->authorized != 'manager') {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }

        //get request vars
        $calendarInput = Request::getArray('calendar', []);

        // get the calendar
        $calendar = \Components\Events\Models\Calendar::getInstance($calendarInput['id']);
        // An EXISTING calendar must already belong to THIS group.
        // Calendar::getInstance() resolves any row on the hub and the scope and
        // scope_id are overwritten with this group's below, so without this a
        // caller could name another group's calendar and have it moved into
        // theirs. A new one has no row yet -- it gets this group's scope below --
        // creation stays open to managers.
        if (
            $calendar->get('id')
            && ((string) $calendar->get('scope') !== 'group'
            || (int) $calendar->get('scope_id') !== (int) $this->group->get('gidNumber'))
        ) {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }


        //add scope and scope id to calendar array
        $calendarInput['scope']    = 'group';
        $calendarInput['scope_id'] = $this->group->get('gidNumber');
        $calendarInput['url']      = trim($calendarInput['url']);

        $colors = ['red', 'orange', 'yellow', 'green', 'blue', 'purple', 'brown'];
        if (!in_array($calendarInput['color'], $colors)) {
            $calendarInput['color'] = '';
        }

        //is this a remote calendar url
        if ($calendarInput['url'] != '' && filter_var($calendarInput['url'], FILTER_VALIDATE_URL)) {
            $calendarInput['readonly'] = 1;
            $needsRefresh = true;
        } else {
            $calendarInput['url'] = '';
            $calendarInput['readonly'] = 0;
            $needsRefresh = false;
        }

        // bind input
        if (!$calendar->bind($calendarInput)) {
            $this->setError($calendar->getError());
            return $this->editCalendar();
        }

        // attempt to save
        if (!$calendar->store(true)) {
            $this->setError($calendar->getError());
            return $this->editCalendar();
        }

        // should we refresh?
        if ($needsRefresh) {
            $calendar->refresh();
        }

        //inform and redirect
        App::redirect(
            Route::url(
                'index.php?option='
                    . $this->option
                    . '&cn='
                    . $this->group->get('cn')
                    . '&active=calendar&action=calendars',
            ),
            Lang::txt('You have successfully added a new calendar.'),
            'passed',
        );
    }

    /**
     * Delete Group Calendar
     *
     * @return  void
     */
    private function deleteCalendar()
    {
        // Manager-only action
        if ($this->authorized != 'manager') {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }
        Request::checkToken();

        //get the passed in event id
        $calendarId   = Request::getInt('calendar_id', 0);
        $events       = Request::getWord('events', 'delete');
        $deleteEvents = ($events == 'delete') ? true : false;

        // get the calendar
        $calendar = \Components\Events\Models\Calendar::getInstance($calendarId);
        // ...and it must already belong to THIS group. Calendar::getInstance()
        // resolves any row on the hub, so without this a manager of any group --
        // which anyone becomes by creating one -- could name another group's
        // calendar by id and delete it.
        if (
            !$calendar->get('id')
            || (string) $calendar->get('scope') !== 'group'
            || (int) $calendar->get('scope_id') !== (int) $this->group->get('gidNumber')
        ) {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }

        //delete the calendar
        $calendar->delete($deleteEvents);

        //inform and redirect
        App::redirect(
            Route::url(
                'index.php?option='
                    . $this->option
                    . '&cn='
                    . $this->group->get('cn')
                    . '&active=calendar&action=calendars',
            ),
            Lang::txt('You have successfully deleted the calendar.'),
            'passed',
        );
    }

    /**
     * Method to refresh Group Calendar
     *
     * @return  string
     */
    private function refreshCalendar()
    {
        // As saveCalendar/deleteCalendar: manager-only, and the calendar has to
        // belong to this group -- getInstance() resolves any row.
        if ($this->authorized != 'manager') {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }

        //get the passed in event id
        $calendarId = Request::getInt('calendar_id', 0);

        // get the calendar
        $calendar = \Components\Events\Models\Calendar::getInstance($calendarId);

        if (
            !$calendar->get('id')
            || (string) $calendar->get('scope') !== 'group'
            || (int) $calendar->get('scope_id') !== (int) $this->group->get('gidNumber')
        ) {
            App::abort(403, Lang::txt('You are not authorized to perform this action.'));
        }

        // refresh Calendar (force refresh even if we dont need to yet)
        if (!$calendar->refresh(true)) {
            $this->setError(
                Lang::txt(
                    'Unable to sync the group calendar "%s". Please verify the calendar subscription URL is valid.',
                    $calendar->getError(),
                ),
            );
            return $this->calendars();
        }

        //inform and redirect
        App::redirect(
            Route::url(
                'index.php?option='
                    . $this->option
                    . '&cn='
                    . $this->group->get('cn')
                    . '&active=calendar&action=calendars',
            ),
            Lang::txt('You have successfully refreshed the calendar.'),
            'passed',
        );
    }

    /**
     * Refresh all Calendars
     *
     * Should only be called via ajax
     *
     * @return  string
     */
    private function refreshCalendars()
    {
        //get calendars
        $eventsCalendarArchive = \Components\Events\Models\Calendar\Archive::getInstance();
        $calendars = $eventsCalendarArchive->calendars('list', [
            'scope'    => 'group',
            'scope_id' => $this->group->get('gidNumber'),
        ]);

        // array to hold refreshed cals
        $refreshed = [];

        // refresh each calendar
        // dont force refresh if we havent made it to the next refresh interval
        $calendars->map(function ($calendar) use (&$refreshed) {
            // if we refreshed lets add it
            // to our array of refreshed
            if ($calendar->refresh(false)) {
                $refreshed[] = $calendar->get('id');
            }
        });

        // return refreshed count
        echo json_encode(['refreshed' => count($refreshed)]);
        exit();
    }

    /**
     * Build Repeating rule from input
     *
     * @return  string
     */
    private function buildRepeatingRule()
    {
        $rule = [];
        $rules = [];

        // get reccurrance
        $reccurance = Request::getArray('reccurance', [], 'post');

        // valid frequencies
        $validFreq = ['daily', 'weekly', 'monthly', 'yearly'];

        // make sure we have a frequency and its a valid type
        if (!isset($reccurance['freq']) || !in_array($reccurance['freq'], $validFreq)) {
            return '';
        }

        // frequency & interval
        $freq     = $reccurance['freq'];
        $interval = (isset($reccurance['interval'][$freq])) ? $reccurance['interval'][$freq] : 1;

        // add the frequency rule
        $rule[] = 'FREQ=' . strtoupper($freq);

        // make sure we have a valid interval
        if ($interval < 1 || $interval > 30) {
            $interval = 1;
        }

        // add interval rule
        $rule[] = 'INTERVAL=' . $interval;

        // valid end
        $validEnd = ['never','count','until'];

        // do we need to add end rules?
        if (isset($reccurance['ends']['when']) && in_array($reccurance['ends']['when'], $validEnd)) {
            // get the end type
            $end = $reccurance['ends']['when'];

            // if end is after a count or after date
            if ($end == 'count') {
                $count = (isset($reccurance['ends']['count'])) ? $reccurance['ends']['count'] : 1;
                $rule[] = 'COUNT=' . $count;
            } elseif ($end == 'until') {
                // create date object in local timezone
                $until = (isset($reccurance['ends']['until'])) ? $reccurance['ends']['until'] : 1;
                $endTime = Request::getString('event[publish_down_time]', '11:59 pm', 'post');

                // create date time object where timezoen is configured value
                // let php convert to UTC when formatting
                $timezone = new \DateTimezone(Config::get('offset'));
                $date = Date::of($until . ' ' . $endTime, $timezone);

                //set the rule
                $rule[] = 'UNTIL=' . $date->format('Ymd\THis\Z');
            }
        }

        // return the full rule
        return implode(';', $rule);
    }

    /**
     * Get all future events for this group cal
     *
     * @return  string|null  how many there are
     */
    private function getAllFutureEvents()
    {
        $db = App::get('db');
        $sql = "SELECT COUNT(*)
				FROM `#__events`
				WHERE scope=" . $db->quote('group') . "
				AND scope_id=" . $this->group->get('gidNumber') . "
				AND state=1
				AND (publish_up >=" . $db->quote(Date::of()->toSql()) . " OR publish_down >= "
            . $db->quote(Date::of()->toSql())
            . ")";
        $db->setQuery($sql);
        return $db->loadResult();
    }

    /**
     * Get all future events that start or finish this month
     *
     * @return  string|null  how many there are
     */
    private function getFutureEventsThisMonth()
    {
        $db = App::get('db');
        $sql = "SELECT COUNT(*)
				FROM `#__events`
				WHERE scope=" . $db->quote('group') . "
				AND scope_id=" . $this->group->get('gidNumber') . "
				AND state=1
				AND (publish_up >= " . $db->quote(Date::of()->toSql()) . " OR publish_down >= "
            . $db->quote(Date::of()->toSql())
            . ") AND publish_up <= " . $db->quote(Date::of()->format("Y-m-t 23:59:59"));
        $db->setQuery($sql);
        return $db->loadResult();
    }

    /**
     * Send an email
     *
     * @param   string   $to
     * @param   array<mixed>    $from
     * @param   string   $subject
     * @param   string   $body
     * @return  boolean
     */
    private function sendEmail($to, $from, $subject, $body)
    {
        // create message object
        $message = new \Hubzero\Mail\Message();

        // set message details and send
        $message
            ->setSubject($subject)
            ->addFrom($from['email'], $from['name'])
            ->setTo($to)
            ->addPart($body, 'text/plain')
            ->addHeader('X-Component', 'com_groups')
            ->addHeader('X-Component-Object', 'Group Calendar Event Registration')
            ->send();

        // add good
        return true;
    }
}
