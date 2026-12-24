<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Site\Controllers;

use Hubzero\Component\SiteController;
use Hubzero\User\Group;
use Components\Groups\Helpers\Permissions;
use Components\Groups\Helpers\View;
use Hubzero\Facades\Pathway;
use Hubzero\Facades\Request;
use Hubzero\Facades\Notify;
use Hubzero\Facades\Route;
use Hubzero\Facades\Lang;
use Hubzero\Facades\App;
use Hubzero\Facades\Document;

/**
 * Groups controller class
 *
 * @property  string  $cn        The group cname from the request, read by the subclasses' execute()
 * @property  string  $active    The active group tab from the request
 * @property  string  $action    The plugin action from the request
 * @property  string  $_title    The page title, built by buildTitle()
 * @property  array<mixed>   $messages  The queued notifications, read by getNotifications()
 */
class Base extends SiteController
{
    /**
     * Set a notification
     *
     * @param   string  $message  Message to set
     * @param   string|null  $type     Type [error, passed, warning]
     * @return  void
     */
    public function setNotification($message, $type = null)
    {
        $type = $type ?: 'error';

        if ($message != '') {
            Notify::message($message, $type, 'groups');
        }
    }


    /**
     * Get notifications
     *
     * @return  array<mixed>  Any messages
     */
    public function getNotifications()
    {
        // Get messages in queue
        if (!isset($this->messages)) {
            $this->messages = Notify::messages('groups');
        }

        return $this->messages;
    }


    /**
     *  Redirect to Login form with return URL
     *
     * @param   string  $message       User notification message
     * @param   string|null  $customReturn  Do we want to redirect someplace specific after login
     * @return   never
     */
    public function loginTask($message = '', $customReturn = null)
    {
        $return = 'index.php?option=' . $this->option . '&cn=' . $this->cn;

        // append controller
        if (isset($this->controller) && $this->controller != 'groups' && $this->controller != 'membership') {
            $return .= '&controller=' . $this->controller;
        }

        // append task, unless it was posted: the GET that follows login can't replay it
        if (isset($this->task) && Request::method() != 'POST') {
            $return .= '&task=' . $this->task;
        }

        // do we have a custom return?
        if ($customReturn) {
            $return = $customReturn;
        }

        App::redirect(
            Route::url('index.php?option=com_users&view=login&return=' . base64_encode(Route::url($return))),
            $message,
            'warning',
        );
    }


    /**
     * Override Default Build Pathway Method
     *
     * @param       \Hubzero\Base\Model\ItemList|array{} $pages  The group's pages, if any
     * @return      void
     */
    public function buildPathway($pages = [])
    {
        //add 'groups' item to pathway
        if (Pathway::count() <= 0) {
            Pathway::append(
                Lang::txt(strtoupper($this->option)),
                'index.php?option=' . $this->option,
            );
        }

        // add group to pathway
        if ($this->cn) {
            //load group
            $group = Group::getInstance($this->cn);
            if ($group) {
                Pathway::append(
                    stripslashes((string) $group->get('description')),
                    'index.php?option=' . $this->option . '&cn=' . $this->cn,
                );
            }
        }

        //add task to pathway
        $pageControllers = ['pages', 'modules', 'categories'];
        if ($this->task && $this->task != 'view' && !in_array($this->controller, $pageControllers)) {
            // if we browsing or creating a new group
            if (in_array($this->task, ['new', 'browse'])) {
                Pathway::append(
                    Lang::txt(strtoupper($this->option) . '_' . strtoupper($this->task)),
                    'index.php?option=' . $this->option . '&task=' . $this->task,
                );
            } else {
                Pathway::append(
                    Lang::txt(strtoupper($this->option) . '_' . strtoupper($this->task)),
                    'index.php?option=' . $this->option . '&cn=' . $this->cn . '&task=' . $this->task,
                );
            }
        }

        //add active
        $this->active = strtolower($this->active);
        if ($this->active) {
            // fetch the active page
            $page = null;
            if ($pages) {
                $page = $pages->fetch('alias', $this->active);
            }

            if ($page !== null) {
                Pathway::append(
                    Lang::txt($page->get('title')),
                    'index.php?option=' . $this->option . '&cn=' . $this->cn . '&active=' . $this->active,
                );
            } elseif ($this->active != 'overview') {
                Pathway::append(
                    Lang::txt(strtoupper($this->option) . '_' . strtoupper($this->active)),
                    'index.php?option=' . $this->option . '&cn=' . $this->cn . '&active=' . $this->active,
                );
            }
        }

        if (in_array($this->controller, ['pages', 'modules', 'categories'])) {
            Pathway::append(
                Lang::txt('COM_GROUPS_PAGES'),
                'index.php?option=' . $this->option . '&cn=' . $this->cn . '&controller=' . $this->controller,
            );

            if ($this->task && $this->task != 'view') {
                $taskUrl = 'index.php?option=' . $this->option
                    . '&cn=' . $this->cn
                    . '&controller=' . $this->controller
                    . '&task=' . $this->task;
                Pathway::append(
                    Lang::txt('COM_GROUPS_PAGES_' . strtoupper($this->task)),
                    $taskUrl,
                );
            }
        }
    }

    /**
     * Override default build title
     *
     * @param   \Hubzero\Base\Model\ItemList|array{}  $pages  The group's pages, if any
     * @return  void
     */
    public function buildTitle($pages = [])
    {
        $this->_title = Lang::txt(strtoupper($this->option));

        if ($this->task) {
            $this->_title = Lang::txt(strtoupper($this->option . '_' . $this->task));
        }

        if ($this->cn) {
            $group = Group::getInstance($this->cn);
            if (is_object($group)) {
                $this->_title = Lang::txt('COM_GROUPS_GROUP') . ': '
                    . stripslashes((string) $group->get('description'));
            }
        }

        $this->active = strtolower($this->active ? $this->active : '');
        if ($this->active) {
            // fetch the active page
            $page = null;
            if ($pages) {
                $page = $pages->fetch('alias', $this->active);
            }

            if ($page !== null) {
                $this->_title .= ' ~ ' . Lang::txt($page->get('title'));
            } elseif ($this->active != 'overview') {
                $this->_title .= ' ~ ' . Lang::txt('COM_GROUPS_' . $this->active);
            }
        }

        Document::setTitle($this->_title);
    }

    /**
     *  Error Handler
     *
     * @param   integer  $errorCode     Error code number
     * @param   string   $errorMessage  Error message
     * @return  never
     */
    public function errorHandler($errorCode, $errorMessage)
    {
        $no_html = Request::getInt('no_html', 0);

        if ($no_html) {
            $error = ['error' => [
                'code'    => $errorCode,
                'message' => $errorMessage,
            ]];
            echo json_encode($error);
            exit();
        }

        App::abort($errorCode, $errorMessage);
    }

    /**
     * Check if a path in a super group's folder may be served to visitors
     *
     * Besides the template and other public assets, that folder holds config/
     * and the group's git checkout, whose .git/config can contain the GitLab
     * access token.
     *
     * @param   string   $path  Decoded path, relative to the super group's folder
     * @return  boolean  True if it may be served, false if not
     */
    protected function isPublicSuperGroupPath($path)
    {
        $segments = [];

        // Resolve empty, ./ and ../ segments, so the checks below
        // look at the file that would actually be opened
        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                // Climbs out of the super group's folder
                if (!$segments) {
                    return false;
                }

                array_pop($segments);
                continue;
            }

            $segments[] = $segment;
        }

        // Nothing hidden, at any depth: .git, .gitignore, .env, .htaccess ...
        foreach ($segments as $segment) {
            if ($segment[0] === '.') {
                return false;
            }
        }

        // Ignore case, as the file system may do so too
        return $segments && strtolower($segments[0]) !== 'config';
    }

    /**
     * Check if user is authorized in groups
     *
     * @param   boolean  $checkOnlyMembership  Do we want to check admin
     * @return  boolean  True if authorized, false if not
     */
    protected function authorize($checkOnlyMembership = true)
    {
        $group = Group::getInstance($this->cn);
        if (!is_object($group)) {
            return false;
        }

        return View::authorize($group, $checkOnlyMembership);
    }

    /**
     * Check if user has role with permission to perform task
     *
     * @param   string   $task  Task to be performed
     * @return  boolean
     */
    public function authorizedForTask($task)
    {
        $group = Group::getInstance($this->cn);
        if (!is_object($group)) {
            return false;
        }

        // check if user has permissions
        return Permissions::userHasPermissionForGroupAction($group, $task);
    }
}
