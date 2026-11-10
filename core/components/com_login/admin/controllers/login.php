<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Login\Admin\Controllers;

use Components\Login\Models\Login as Model;
use Hubzero\Component\AdminController;
use Hubzero\Notification\Handler;
use Hubzero\Notification\Storage\Cookie;
use Exception;
use Hubzero\Facades\Request;
use Hubzero\Facades\Plugin;
use Hubzero\Facades\Notify;
use Hubzero\Facades\App;
use Hubzero\Facades\Event;
use Hubzero\Facades\Session;
use Hubzero\Facades\User;

/**
 * Login Controller
 */
class Login extends AdminController
{
    /**
     * Default task
     *
     * @return  mixed
     */
    public function displayTask()
    {
        // If authenticator is specified, call the plugin display method,
        // otherwise (or if method does not exist) use default
        $authenticator = Request::getString('authenticator', '');

        Plugin::import('authentication');

        $plugins = Plugin::byType('authentication');

        foreach ($plugins as $plugin) {
            $className = 'plg' . $plugin->type . $plugin->name;
            $params    = Plugin::params('authentication', $plugin->name);

            if (class_exists($className) && $params->get('admin_login')) {
                $myplugin = new $className($this, (array) $plugin);

                if ($plugin->name != $authenticator) {
                    continue;
                }

                if (method_exists($myplugin, 'display')) {
                    $this->view->set('return', Request::getString('return', null));

                    return $myplugin->display($this->view, null);
                }
            }
        }

        // Special treatment is required for this plugin, as this view may be called
        // after a session timeout. We must reset the view and layout prior to display
        // otherwise an error will occur.
        Request::setVar('view', 'login');
        Request::setVar('tmpl', 'login');

        // See if we have any messages available by cookie
        $handler = new Handler(new Cookie(1));

        if ($handler->any()) {
            foreach ($handler->messages() as $message) {
                Notify::{$message['type']}($message['message']);
            }
        }

        $this->view
            ->setLayout('default')
            ->display();

        return null;
    }

    /**
     * Method to log in a user.
     *
     * @return  void
     */
    public function loginTask()
    {
        $model = new Model();
        $model->setState('task', $this->task);

        $credentials = $model->getState('credentials');
        $return      = $model->getState('return');
        // An authentication plugin's login() may fill these in
        /** @var array<string, mixed> $options */
        $options     = [];

        // If a specific authenticator is specified try to call the login method for that plugin
        if ($authenticator = Request::getString('authenticator', false, 'method')) {
            Plugin::import('authentication');

            $plugins = Plugin::byType('authentication');

            foreach ($plugins as $plugin) {
                $className = 'plg' . $plugin->type . $plugin->name;

                if ($plugin->name != $authenticator) {
                    continue;
                }

                if (class_exists($className)) {
                    // Same check as displayTask(): a plugin not enabled for the administrator
                    // gets no say here (the Guard refuses its logins anyway)
                    $params = Plugin::params('authentication', $plugin->name);

                    if (method_exists($className, 'login') && $params->get('admin_login')) {
                        $myplugin = new $className($this, (array) $plugin);

                        $myplugin->login($credentials, $options);

                        if (!empty($options['return'])) {
                            $return = $options['return'];
                        }
                    }

                    break;
                }
            }
        }

        // Keep what the plugin's login() put in $options (e.g. the shibboleth
        // attributes that its onUserAuthenticate() needs); these keys take precedence
        $options = array_merge($options, [
            'authenticator' => $authenticator,
            // The minimum group
            'group'         => 'Public Backend',
            // Make sure users are not autoregistered
            'autoregister'  => false,
            // Set the access control action to check.
            'action'        => 'core.login.admin',
        ]);

        // Set the application login entry point
        if (!array_key_exists('entry_url', $options)) {
            $options['entry_url'] = Request::base() . 'index.php?option=com_login&task=login';
        }

        $result = App::get('auth')->login($credentials, $options);

        if (!($result instanceof Exception)) {
            $lang = preg_replace('/[^A-Z-]/i', '', Request::getCmd('lang'));

            User::setState('application.lang', $lang);
        } else {
            Notify::error($result->getMessage());
        }

        App::redirect($return);
    }

    /**
     * Multifactor authentication page
     *
     * @return  void
     **/
    public function factorsTask()
    {
        $factors = Event::trigger('authfactors.onRenderChallenge');

        $this->view
            ->set('factors', $factors)
            ->display();
    }

    /**
     * User consent form
     *
     * @return  void
     **/
    public function consentTask()
    {
        $this->view->display();
    }

    /**
     * Grant user consent
     *
     * @return  void
     **/
    public function grantConsentTask()
    {
        // Check for request forgeries
        Request::checkToken();

        Session::set('user_consent', true);

        // getString() defaults to null, and base64_decode(null) is a PHP 8
        // deprecation whose output would precede the Location header. A value
        // that is not base64 at all decodes to binary, which isInternal()
        // happily accepts because it parses no host -- so require real base64.
        //
        // The com_users and com_login site siblings of this task gate on their
        // own isBase64(), which is a character-class test rather than a
        // round-trip: it accepts any string of base64 characters, including one
        // whose length makes it undecodable. This is the stricter of the two.
        $return = (string) Request::getString('return', '');
        $decoded = ($return !== '') ? base64_decode($return, true) : false;

        if ($decoded === false || base64_encode($decoded) !== $return) {
            $decoded = '';
        }

        $return = $decoded;

        if (!$return || !\Hubzero\Utility\Uri::isInternal($return)) {
            $return = '/';
        }
        App::redirect($return);
    }

    /**
     * Method to log out a user.
     *
     * @return  void
     */
    public function logoutTask()
    {
        $userid = Request::getInt('uid', null);

        $result = App::get('auth')->logout($userid, [
            'clientid' => ($userid ? 0 : 1),
        ]);

        if (!($result instanceof Exception)) {
            $model = new Model();
            $model->setState('task', $this->task);

            $return = $model->getState('return');

            App::redirect($return);
        }

        $this->displayTask();
    }

    /**
     * Unused method.
     *
     * @return  void
     */
    public function attach() {}
}
