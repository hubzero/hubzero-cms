<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Users\Site;

use Hubzero\Component\AbstractComponent;
use Hubzero\Facades\App;
use Hubzero\Facades\Request;

/**
 * Component entry point
 */
class Users extends AbstractComponent
{
    /**
     * Entry point
     *
     * @return  void
     */
    protected function execute(): void
    {
        // Maintain backwards compatibility
        if ($view = Request::getCmd('view')) {
            if ($view == 'logout' && Request::getCmd('task')) {
                // The logout page redirects to the logout task. Where a menu
                // item sits at the logout page, the router builds that
                // redirect onto the item, whose view=logout would show the
                // page again, and again. A task in the address is the logout
                // itself, so the item's view gives way to it.
                Request::setVar('view', '');
            } elseif ($view != 'login') {
                Request::setVar('task', $view);
            }
        }

        $task = Request::getCmd('task');

        if (strstr($task, '.')) {
            $task = explode('.', $task);
            $task = end($task);
        }

        $uri = new \Hubzero\Utility\Uri(Request::current());
        $uri->setQuery(Request::query());

        switch ($task) {
            case 'reset':
            case 'remind':
            case 'unapproved':
                $uri->setUriVar('option', 'com_members');

                $url = $uri->toString();

                $redirect = new \Hubzero\Http\RedirectResponse($url, 301);
                $redirect->setRequest(App::get('request'));
                $redirect->send();
                break;

            case 'logout':
            case 'factors':
            case 'userconsent':
            case 'consent':
            case 'link':
            case 'endsinglesignon':
            case 'spamjail':
            case 'login':
                Request::setVar('task', $task);
                break;

            default:
                Request::setVar('task', '');
                break;
        }

        $controller = new Controllers\Auth();
        $controller->execute();
    }
}
