<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Members\Site\Controllers;

use Hubzero\Component\SiteController;
use Components\Members\Models\Profile\Field;
use Components\Members\Models\Member;
use Components\Members\Models\Registration;
use Hubzero\Facades\Component;
use Hubzero\Facades\Pathway;
use Hubzero\Facades\Session;
use Hubzero\Facades\Request;
use Hubzero\Facades\Config;
use Hubzero\Facades\Route;
use Hubzero\Facades\Event;
use Hubzero\Facades\Lang;
use Hubzero\Facades\User;
use Hubzero\Facades\Date;
use Hubzero\Facades\App;
use Components\Members\Helpers\ReturnUrl;
use Components\Members\Helpers\ExistingAccount;
use Hubzero\Facades\Document;
use Hubzero\Facades\Notify;
use Hubzero\Facades\Plugin;
use Hubzero\Facades\Log;

/**
 * Controller class for member registration
 *
 * Set on the controller as it runs:
 *
 * @property  string  $baseURL  The site's base URL, set by execute()
 */
class Register extends SiteController
{
    /**
     * Determine task and execute it
     *
     * @return     void
     */
    public function execute()
    {
        // Make sure we're using a secure connection
        if (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] == 'off') {
            App::redirect('https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], '', 'message');
        }

        $this->baseURL = rtrim(Request::base(), '/');

        $this->registerTask('__default', 'create');

        parent::execute();
    }

    /**
     * Display a form for editing profile info
     *
     * @return  void
     */
    public function editTask()
    {
        if (User::isGuest()) {
            Notify::warning(Lang::txt('COM_MEMBERS_NOT_LOGGEDIN'));

            App::redirect(
                Route::url(
                    'index.php?option=com_users&view=login&return='
                        . base64_encode(
                            Route::url(
                                'index.php?option='
                                    . $this->option
                                    . '&controller='
                                    . $this->controller
                                    . '&task='
                                    . $this->task,
                                false,
                                true,
                            ),
                        ),
                    false,
                ),
            );
            //return App::abort(500, Lang::txt('COM_MEMBERS_REGISTER_ERROR_GUEST_SESSION_EDITING'));
        }

        $xprofile = User::getInstance();

        // Get the return URL
        $return = base64_decode(Request::getString('return', ''));
        if (!$return) {
            $return = Session::get('session.return');

            if (!$return) {
                $return = '/';
            }
        }

        $username = Request::getString('username', $xprofile->get('username'), 'get');

        $admin = User::authorise('core.manage', $this->option);
        $self  = ($xprofile->get('username') == $username);

        if (!$admin && !$self) {
            App::abort(500, Lang::txt('COM_MEMBERS_REGISTER_ERROR_INVALID_SESSION_EDITING'));
        }

        // Set the pathway
        $this->buildPathway();

        // Set the page title
        $this->buildTitle();

        // Instantiate a new registration object
        $xregistration = new \Components\Members\Models\Registration();

        if (Request::getString('edit', '', 'post')) {
            // Check for request forgeries
            Request::checkToken();

            // Load POSTed data
            $xregistration->loadPOST();
        } else {
            // Load data from the user object
            $xregistration->loadProfile($xprofile);
            $this->showRegistrationForm($xregistration, 'edit');

            return;
        }

        if ($username != $xregistration->get('login')) {
            App::abort(500, Lang::txt('COM_MEMBERS_REGISTER_ERROR_REGISTRATION_DATA_MISMATCH'));
        }

        if (!$xregistration->check('edit')) {
            $this->showRegistrationForm($xregistration, 'edit');

            return;
        }

        $params = Component::params('com_members');

        $hubHomeDir = rtrim($params->get('homedir'), '/');

        $updateEmail     = false;

        if ($xprofile->get('homeDirectory') == '') {
            $xprofile->set('homeDirectory', $hubHomeDir . '/' . $xprofile->get('username'));
        }

        if ($xprofile->get('registerIP') == '') {
            $xprofile->set('registerIP', (string) Request::ip());
        }

        if ($xprofile->get('registerDate') == '') {
            $xprofile->set('registerDate', Date::toSql());
        }

        if ($xregistration->get('email') != $xprofile->get('email')) {
            $code = \Components\Members\Helpers\Utility::genemailconfirm();
            $xprofile->set('activation', $code);
            $updateEmail = true;
        }

        // Copy the account's own fields from the form, as updateTask() does
        // (after the comparison above, which needs the address as it was)
        $keys = ['email', 'name', 'surname', 'givenName', 'middleName', 'usageAgreement', 'sendEmail'];
        foreach ($keys as $key) {
            if ($xregistration->get($key) !== null) {
                $xprofile->set($key, $xregistration->get($key));
            }
        }

        $xprofile->save();

        if ($self) {
            // Notify the user
            if ($updateEmail) {
                $subject  = Config::get('sitename') . ' ' . Lang::txt('COM_MEMBERS_REGISTER_EMAIL_CONFIRMATION');

                $eview = new \Hubzero\Component\View([
                    'name'   => 'emails',
                    'layout' => 'update',
                ]);
                $eview->set('option', $this->option);
                $eview->set('controller', $this->controller);
                $eview->set('sitename', Config::get('sitename'));
                $eview->set('xprofile', $xprofile);
                $eview->set('baseURL', $this->baseURL);
                $message = $eview->loadTemplate();
                $message = str_replace("\n", "\r\n", $message);

                $msg = new \Hubzero\Mail\Message();
                $msg
                    ->setSubject($subject)
                    ->addTo($xprofile->get('email'))
                    ->addFrom(Config::get('mailfrom'), Config::get('sitename') . ' Administrator')
                    ->addHeader('X-Component', $this->option)
                    ->setBody($message);

                if (!$msg->send()) {
                    $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_EMAILING_CONFIRMATION_PLAIN'));
                    // @FIXME: LOG ERROR CONDITION SOMEWHERE
                }
            }

            // Notify administration
            $subject = Config::get('sitename') . ' ' . Lang::txt('COM_MEMBERS_REGISTER_EMAIL_ACCOUNT_UPDATE');

            $eaview = new \Hubzero\Component\View([
                'name'   => 'emails',
                'layout' => 'adminupdate',
            ]);
            $eaview->set('option', $this->option);
            $eaview->set('controller', $this->controller);
            $eaview->set('sitename', Config::get('sitename'));
            $eaview->set('xprofile', $xprofile);
            $eaview->set('baseURL', $this->baseURL);
            $message = $eaview->loadTemplate();
            $message = str_replace("\n", "\r\n", $message);

            /*$msg = new \Hubzero\Mail\Message();
            $msg->setSubject($subject)
                ->addTo($hubMonitorEmail)
                ->addFrom(Config::get('mailfrom'), Config::get('sitename') . ' Administrator')
                ->addHeader('X-Component', $this->_option)
                ->setBody($message)
                ->send();*/
            // @FIXME: LOG ACCOUNT UPDATE ACTIVITY SOMEWHERE

            // Determine action based on if the user chaged their email or not
            if (!$updateEmail) {
                // Redirect
                Session::clear('session.return');

                App::redirect($return, '', 'message');
            }
        } else {
            if ($updateEmail) {
                // Send confirmation email
                // @TODO consolidate
                $subject  = Config::get('sitename') . ' ' . Lang::txt('COM_MEMBERS_REGISTER_EMAIL_CONFIRMATION');

                $eview = new \Hubzero\Component\View([
                    'name'   => 'emails',
                    'layout' => 'updateproxy',
                ]);
                $eview->set('option', $this->option);
                $eview->set('controller', $this->controller);
                $eview->set('sitename', Config::get('sitename'));
                $eview->set('xprofile', $xprofile);
                $eview->set('baseURL', $this->baseURL);
                $message = $eview->loadTemplate();
                $message = str_replace("\n", "\r\n", $message);

                $msg = new \Hubzero\Mail\Message();
                $msg
                    ->setSubject($subject)
                    ->addTo($xprofile->get('email'))
                    ->addFrom(Config::get('mailfrom'), Config::get('sitename') . ' Administrator')
                    ->addHeader('X-Component', $this->option)
                    ->setBody($message);

                if (!$msg->send()) {
                    $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_EMAILING_CONFIRMATION_PLAIN'));
                    // @FIXME: LOG ERROR CONDITION SOMEWHERE
                }
            }

            // Notify administration
            $subject = Config::get('sitename') . ' ' . Lang::txt('COM_MEMBERS_REGISTER_EMAIL_ACCOUNT_UPDATE');

            $eaview = new \Hubzero\Component\View([
                'name'   => 'emails',
                'layout' => 'adminupdateproxy',
            ]);
            $eaview->set('option', $this->option);
            $eaview->set('controller', $this->controller);
            $eaview->set('sitename', Config::get('sitename'));
            $eaview->set('xprofile', $xprofile);
            $eaview->set('baseURL', $this->baseURL);
            $message = $eaview->loadTemplate();
            $message = str_replace("\n", "\r\n", $message);

            // Determine action based on if the user chaged their email or not
            if (!$updateEmail) {
                // Redirect
                Session::clear('session.return');

                App::redirect($return, '', 'message');
            }
        }

        // Instantiate a new view
        $this->view
            ->set('title', Lang::txt('COM_MEMBERS_REGISTER_UPDATE'))
            ->set('sitename', Config::get('sitename'))
            ->set('xprofile', $xprofile)
            ->set('isSelf', $self)
            ->setLayout('update')
            ->setErrors($this->getErrors())
            ->display();
    }

    /**
     * Display a form for updating profile info
     *
     * @return  mixed
     */
    public function updateTask()
    {
        // Check if the user is logged in
        if (User::isGuest()) {
            Notify::warning(Lang::txt('COM_MEMBERS_NOT_LOGGEDIN'));

            App::redirect(
                Route::url(
                    'index.php?option=com_users&view=login&return='
                        . base64_encode(
                            Route::url(
                                'index.php?option='
                                    . $this->option
                                    . '&controller='
                                    . $this->controller
                                    . '&task='
                                    . $this->task,
                                false,
                                true,
                            ),
                        ),
                    false,
                ),
            );
            //return App::abort(500, Lang::txt('COM_MEMBERS_REGISTER_ERROR_SESSION_EXPIRED'));
        }

        $force = false;
        $updateEmail = false;

        // Snapshot whether this session's account is still a third-party-auth
        // auto-create placeholder ("-<hzal_id>"). We need to know this later,
        // after the save has overwritten the placeholder username with a real
        // one, so we can fire the admin new-account notification that was
        // deferred by plg_user_hubzero at auto-create time.
        Plugin::import('user', 'hubzero');
        $wasPlaceholder = \Plugins\User\Hubzero\Hubzero::isThirdPartyPlaceholder([
            'username' => (string) User::get('username'),
        ]);

        // Set the pathway
        $this->buildPathway();

        // Set the page title
        $this->buildTitle();

        // Instantiate a new registration object
        $xregistration = new \Components\Members\Models\Registration();

        $xprofile = Member::oneOrFail(User::get('id'));

        $hzal = \Hubzero\Auth\Link::findById(User::get('auth_link_id'));

        // Get users component config options, specifically whether or not 'simple' registration is enabled
        $method             = Request::getMethod();
        $usersConfig        = Component::params('com_members');
        $simpleRegistration = $usersConfig->get('simple_registration', false);

        if ($method == 'POST') {
            // Check for request forgeries
            Request::checkToken();

            // Load POSTed data
            $xregistration->loadPost();

            // Incoming profile edits
            $profile = Request::getArray('profile', [], 'post');

            // Compile profile data
            foreach ($profile as $key => $data) {
                if (isset($profile[$key]) && is_array($profile[$key])) {
                    $profile[$key] = array_filter($profile[$key]);
                }
                if (isset($profile[$key . '_other']) && trim($profile[$key . '_other'])) {
                    if (is_array($profile[$key])) {
                        $profile[$key][] = $profile[$key . '_other'];
                    } else {
                        $profile[$key] = $profile[$key . '_other'];
                    }

                    unset($profile[$key . '_other']);
                }
            }

            $emailState = Field::state('registrationEmail', 'RRRR', (string) $this->task);

            if ($emailState == \Components\Members\Models\Profile\Field::STATE_HIDDEN) {
                $username = User::get('username');

                if ($username[0] == '-' && is_object($hzal)) {
                    $xregistration->set('email', $hzal->email);
                }
            }
        } else {
            // Load data from the user object
            $xregistration->loadProfile($xprofile);

            $username = User::get('username');
            $email    = User::get('email');

            if ($username[0] == '-' && is_object($hzal)) {
                $sub_email    = explode('@', (string) $hzal->email, 2);
                $tmp_username = Session::get('auth_link.tmp_username', $sub_email[0]);
                $xregistration->set('login', $tmp_username);
                $xregistration->set('orcid', Session::get('auth_link.tmp_orcid', ''));
                $xregistration->set('email', $hzal->email);
                $xregistration->set('confirmEmail', $hzal->email);

                if ($simpleRegistration) {
                    $force  = false;
                    $method = 'POST';
                } else {
                    $force = true;
                }
            }

            // An "@invalid" placeholder email means the third-party authenticator
            // (e.g. ORCID) supplied no real address. Present an empty, required email
            // field so the user can provide and verify one; username and name remain
            // locked to the values from the identity provider.
            if (substr((string) $xregistration->get('email'), -8) === '@invalid') {
                $xregistration->set('email', '');
                $xregistration->set('confirmEmail', '');
                $force = true;
            }

            // Profile info
            $member = Member::oneOrNew(User::get('id'));
            $entries = $member->profiles();

            $p = $entries->getTableName();
            $f = \Components\Members\Models\Profile\Field::blank()->getTableName();
            $o = \Components\Members\Models\Profile\Option::blank()->getTableName();

            $profiles = $entries
                ->select($p . '.*,' . $o . '.label')
                ->join($f, $f . '.name', $p . '.profile_key', 'inner')
                ->joinRaw($o, $o . '.field_id=' . $f . '.id AND ' . $o . '.value=' . $p . '.profile_value', 'left')
                ->ordered()
                ->rows();

            // Gather data to pass to the form processor
            $profile = \Components\Members\Models\Profile::collect($profiles);

            $xregistration->registration['_profile'] = $profile;
        }

        $check = $xregistration->check('update');

        // Validate profile data
        $fields = \Components\Members\Models\Profile\Field::all()
            ->including(['options', function ($option) {
                $option
                    ->select('*');
            }])
            ->where('action_create', '!=', \Components\Members\Models\Profile\Field::STATE_HIDDEN)
            ->ordered()
            ->rows();

        // Validate profile fields
        if ($fields->count()) {
            $form = new \Hubzero\Form\Form('profile', ['control' => 'profile']);
            $form->load(\Components\Members\Models\Profile\Field::toXml($fields, 'create', $profile));
            $form->bind(new \Hubzero\Config\Registry($profile));

            if (!$form->validate($profile)) {
                $check = false;

                foreach ($form->getErrors() as $key => $error) {
                    if ($error instanceof \Hubzero\Form\Exception\MissingData) {
                        $xregistration->missing[$key] = $error;
                    }

                    $xregistration->invalid[$key] = $error;
                }
            }
        }

        if (!$force && $check && $method == 'GET') {
            Session::set('registration.incomplete', false);
            if (
                $_SERVER['REQUEST_URI'] == rtrim(Request::base(true), '/') . '/register/update'
                || $_SERVER['REQUEST_URI'] == rtrim(Request::base(true), '/') . '/members/register/update'
            ) {
                App::redirect(rtrim(Request::base(true), '/') . '/');
            } else {
                App::redirect($_SERVER['REQUEST_URI']);
            }
        }

        if (!$force && $check && $method == 'POST') {
            // Before going any further, we need to do a sanity check to make sure username isn't being changed.
            // This really only happens on a race condition where someone is creating the same account
            // using a 3rd party auth service in two different browsers. Yes, it's crazy!
            if ($xregistration->get('login') && substr(User::get('username'), 0, 1) == '-') {
                // Make sure the username hasn't since been set in the database
                if (substr(User::getInstance(User::get('id'))->get('username'), 0, 1) != '-') {
                    App::redirect(
                        Route::url('index.php?option=com_users&view=login&view=logout'),
                        Lang::txt('This account appears to already exist. Please try logging in again.'),
                        'warning',
                    );
                }
            }

            $hubHomeDir = rtrim($this->config->get('homedir'), DS);

            $updateEmail = false;

            if ($xprofile->get('homeDirectory') == '') {
                $xprofile->set('homeDirectory', $hubHomeDir . DS . $xprofile->get('username'));
            }

            if ($xprofile->get('registerIP') == '') {
                $xprofile->set('registerIP', (string) Request::ip());
            }

            if ($xprofile->get('registerDate') == '') {
                $xprofile->set('registerDate', Date::toSql());
            }

            if ($xregistration->get('email') != $xprofile->get('email')) {
                if (is_object($hzal) && $xregistration->get('email') == $hzal->email) {
                    $xprofile->set('activation', 3);
                } else {
                    $code = \Components\Members\Helpers\Utility::genemailconfirm();
                    $xprofile->set('activation', $code);
                    $updateEmail = true;
                }
            }

            if ($xregistration->get('login') != $xprofile->get('username')) {
                $xprofile->set('homeDirectory', $hubHomeDir . DS . $xregistration->get('login'));
            }

            $keys = ['email', 'name', 'surname', 'givenName', 'middleName', 'usageAgreement', 'sendEmail', 'password'];
            foreach ($keys as $key) {
                if ($xregistration->get($key) !== null) {
                    $xprofile->set($key, $xregistration->get($key));
                }
            }
            $xprofile->set('username', $xregistration->get('login'));

            if ($xprofile->save()) {
                $access = [];
                foreach ($fields as $field) {
                    $access[$field->get('name')] = $field->get('access');
                }

                $profile = $xregistration->registration['_profile'];

                // Save profile data
                $member = Member::oneOrNew($xprofile->get('id'));
                if (!$member->saveProfile($profile, $access)) {
                    Notify::error($member->getError());
                    // Don't stop the registration process!
                    // At this point, the account was successfully created.
                    // The profile info, however, may have issues. But, it's not crucial.
                    //$result = false;
                }

                // Sync scalar columns that live on the extended profile
                // (#__xprofiles) but not on the base user record, when a
                // third-party-auth account is completing registration.
                //
                //  - homeDirectory: auto-create stamped it with the
                //    "-<hzal_id>" placeholder username; the base user record
                //    was just recomputed above but plg_user_xusers does not
                //    propagate the home directory, so fix the profile copy too.
                //  - orcid: for ORCID logins the auth link's username column
                //    holds the canonical iD; it is never captured otherwise.
                //
                // Guarded by $wasPlaceholder so an existing member editing
                // their profile can never have a custom home directory
                // clobbered here.
                if ($wasPlaceholder) {
                    $profileRow = \Hubzero\User\Profile::getInstance($xprofile->get('id'));

                    if (is_object($profileRow) && $profileRow->get('uidNumber')) {
                        $profileUpdate = false;

                        $expectedHome = $hubHomeDir . DS . $xprofile->get('username');

                        if ($profileRow->get('homeDirectory') != $expectedHome) {
                            $profileRow->set('homeDirectory', $expectedHome);
                            $profileUpdate = true;
                        }

                        if (is_object($hzal) && !$profileRow->get('orcid')) {
                            $domain = \Hubzero\Auth\Domain::findById($hzal->auth_domain_id);

                            if ($domain && $domain->get('authenticator') == 'orcid') {
                                $profileRow->set('orcid', $hzal->username);
                                $profileUpdate = true;
                            }
                        }

                        if ($profileUpdate) {
                            $profileRow->update();
                        }
                    }
                }
            }

            // Update current session if appropriate
            // TODO: update all session of this user
            // TODO: only update if changed
            if ($xprofile->get('id') == User::get('id')) {
                $suser = Session::get('user');
                $suser->set('username', $xprofile->get('username'));
                $suser->set('email', $xprofile->get('email'));
                $suser->set('name', $xprofile->get('name'));
                // Keep the session's activation state in step with the DB. Changing
                // the email sets a new pending-confirmation token on the account;
                // if the session still held the old (confirmed) value, the
                // unconfirmed system plugin (which reads the DB) and
                // register::unconfirmedTask (which reads the session) would
                // disagree and bounce the user in a redirect loop.
                $suser->set('activation', $xprofile->get('activation'));
                // Third-party-auth accounts were auto-created without a home
                // directory. Later saves of the session user (e.g., resending the
                // confirmation email) would write that stale empty value back.
                $suser->set('homeDirectory', $xprofile->get('homeDirectory'));
                Session::set('user', $suser);

                // Update the session entry
                // @TODO: Use a model rather than direct query
                $database = App::get('db');
                $database->setQuery(
                    "UPDATE `#__session`
					SET `username`=" . $database->quote($xprofile->get('username')) . "
					WHERE `session_id`=" . $database->quote(Session::getId()),
                );
                $database->query();
            }

            Session::set('registration.incomplete', false);

            // If this registration is transitioning from a third-party-auth
            // placeholder (`-<hzal_id>` / `-<hzal_id>@invalid`) to a completed
            // account, fire the admin new-user notification now — at auto-
            // create time plg_user_hubzero deferred it so the email would
            // carry the user's real chosen values rather than the placeholder.
            if (
                $wasPlaceholder && !\Plugins\User\Hubzero\Hubzero::isThirdPartyPlaceholder([
                    'username' => (string) $xprofile->get('username'),
                ])
            ) {
                \Plugins\User\Hubzero\Hubzero::sendAdminNewUserNotification([
                    'id'       => $xprofile->get('id'),
                    'name'     => $xprofile->get('name'),
                    'email'    => $xprofile->get('email'),
                    'username' => $xprofile->get('username'),
                ]);
            }

            // Notify the user
            if ($updateEmail) {
                \Components\Members\Helpers\Utility::sendConfirmEmail($xprofile, $xregistration);
            }

            // Notify administration
            $subject = Config::get('sitename') . ' ' . Lang::txt('COM_MEMBERS_REGISTER_EMAIL_ACCOUNT_UPDATE');

            $eaview = new \Hubzero\Component\View([
                'name'   => 'emails',
                'layout' => 'adminupdate',
            ]);
            $eaview->set('option', $this->option);
            $eaview->set('controller', $this->controller);
            $eaview->set('sitename', Config::get('sitename'));
            $eaview->set('xprofile', $xprofile);
            $eaview->set('baseURL', $this->baseURL);
            $message = $eaview->loadTemplate();
            $message = str_replace("\n", "\r\n", $message);

            if (!$updateEmail) {
                $suri = urldecode(Request::getString('return', ''));
                if (!$suri) {
                    $suri = Request::getString('REQUEST_URI', '/', 'server');
                }

                if ($suri == '/register/update' || $suri == '/members/update' || $suri == '/members/register/update') {
                    $suri = Route::url('index.php?option=' . $this->option . '&task=myaccount');
                }

                if (!$suri) {
                    $suri = rtrim(Request::base(true), '/') . '/';
                }

                App::redirect(
                    $suri,
                );
            } else {
                // Instantiate a new view
                $this->view
                    ->set('title', Lang::txt('COM_MEMBERS_REGISTER_UPDATE'))
                    ->set('sitename', Config::get('sitename'))
                    ->set('xprofile', $xprofile)
                    ->set('isSelf', true)
                    ->set('updateEmail', $updateEmail)
                    ->setErrors($this->getErrors())
                    ->display();
            }

            return true;
        }

        $this->showRegistrationForm($xregistration, 'update');

        return null;
    }

    /**
     * Show a form for registering
     *
     * @return  void
     */
    public function createTask()
    {
        if (!User::isGuest() && !User::get('tmp_user')) {
            App::redirect(
                Route::url('index.php?option=' . $this->option . '&task=myaccount'),
                Lang::txt('COM_MEMBERS_REGISTER_ERROR_NONGUEST_SESSION_CREATION'),
                'warning',
            );
        }

        if (!isset($this->taskMap[$this->task])) {
            $this->task = 'create';
            Request::setVar('task', 'create');
        }

        // If user registration is not allowed, show 403 not authorized.
        $usersConfig = Component::params('com_members');
        if ($usersConfig->get('allowUserRegistration') == '0') {
            App::abort(404, Lang::txt('JGLOBAL_RESOURCE_NOT_FOUND'));
        }

        $hzal = null;
        if (User::get('auth_link_id')) {
            $hzal = \Hubzero\Auth\Link::findById(User::get('auth_link_id'));
        }

        // Instantiate a new registration object
        $xregistration = new \Components\Members\Models\Registration();

        if (Request::getMethod() == 'POST') {
            // Check for request forgeries
            Request::checkToken();

            // Load POSTed data
            $xregistration->loadPost();

            // Perform field validation
            $result = $xregistration->check('create');

            // Incoming profile edits
            $profile = Request::getArray('profile', [], 'post');

            // Querying the organization id on ror.org
            // If RoR Api is turned off because of failed API or if key doesn't exist, don't retrieve list from Api.
            $useRorApi = Component::params('com_members')->get('rorApi');
            if (isset($profile['organization']) && !empty($profile['organization']) && $useRorApi) {
                $profile['orgid'] = $this->getOrganizationId($profile['organization']);
            }

            // Compile profile data
            foreach ($profile as $key => $data) {
                if (isset($profile[$key]) && is_array($profile[$key])) {
                    $profile[$key] = array_filter($profile[$key]);
                }
                if (isset($profile[$key . '_other']) && trim($profile[$key . '_other'])) {
                    if (is_array($profile[$key])) {
                        $profile[$key][] = $profile[$key . '_other'];
                    } else {
                        $profile[$key] = $profile[$key . '_other'];
                    }

                    unset($profile[$key . '_other']);
                }
            }

            // Validate profile data
            $fields = \Components\Members\Models\Profile\Field::all()
                ->including(['options', function ($option) {
                    $option
                        ->select('*');
                }])
                ->where('action_create', '!=', \Components\Members\Models\Profile\Field::STATE_HIDDEN)
                ->ordered()
                ->rows();

            // Validate profile fields
            if ($fields->count()) {
                $form = new \Hubzero\Form\Form('profile', ['control' => 'profile']);
                $form->load(\Components\Members\Models\Profile\Field::toXml($fields, 'create', $profile));
                $form->bind(new \Hubzero\Config\Registry($profile));

                if (!$form->validate($profile)) {
                    $result = false;

                    foreach ($form->getErrors() as $key => $error) {
                        if ($error instanceof \Hubzero\Form\Exception\MissingData) {
                            $xregistration->missing[$key] = $error;
                        }

                        $xregistration->invalid[$key] = $error;
                    }
                }
            }

            // Passed validation?
            if ($result) {
                // Get required system objects
                $user = clone(User::getInstance());

                // Initialize new usertype setting
                $newUsertype = $usersConfig->get('new_usertype');
                if (!$newUsertype) {
                    $db = App::get('db');
                    $query = $db
                        ->getQuery()
                        ->select('id')
                        ->from('#__usergroups')
                        ->whereEquals('title', 'Registered');
                    $db->setQuery($query->toString());
                    $newUsertype = $db->loadResult();
                }

                $user->set('username', $xregistration->get('login'));
                $user->set('name', $xregistration->get('name'));
                $user->set('givenName', $xregistration->get('givenName'));
                $user->set('middleName', $xregistration->get('middleName'));
                $user->set('surname', $xregistration->get('surname'));
                $user->set('email', $xregistration->get('email'));
                $user->set('usageAgreement', (int) $xregistration->get('usageAgreement'));
                $user->set('sendEmail', -1);
                if ($xregistration->get('sendEmail') >= 0) {
                    $user->set('sendEmail', (int) $xregistration->get('sendEmail'));
                }

                // Set home directory
                $user->set('homeDirectory', \Hubzero\User\User::defaultHomeDirectory($user->get('username')));
                $user->set('loginShell', '/bin/bash');
                $user->set('ftpShell', '/usr/lib/sftp-server');

                // Set some initial user values
                $user->set('id', 0);
                $user->set('accessgroups', [$newUsertype]);
                $user->set('registerDate', Date::toSql());

                // Check user activation setting
                // 0 = automatically confirmed
                // 1 = require email confirmation (the norm)
                // 2 = require admin confirmation
                $useractivation = $usersConfig->get('useractivation', 1);

                // If requiring admin approval, set user to block
                if ($useractivation == 2) {
                    $user->set('approved', 0);
                }

                $user->set('access', 5);
                $user->set('activation', -rand(1, pow(2, 31) - 1));

                if (is_object($hzal) && isset($hzal->email)) {
                    if ($user->get('email') == $hzal->email) {
                        $user->set('activation', 3);
                    }
                } elseif ($useractivation == 0) {
                    $user->set('activation', 1);
                    $user->set('access', (int) $this->config->get('privacy', 1));
                }

                $password = $xregistration->get('password');

                if ($password != '') {
                    $user->set('password', \Hubzero\User\Password::getPasshash($xregistration->get('password')));
                }

                // Do we have a return URL? Sanitize to an internal target so it
                // can never be used as an open redirect at confirmation time.
                $regReturn = ReturnUrl::sanitize(Request::getString('return', ''));

                if ($regReturn) {
                    $user->setParam('return', $regReturn);
                }

                // setParam() only touches the in-memory registry; write it to the
                // column. #__users.params is NOT NULL with no default, so on a
                // strict-SQL server leaving it unset made every sign-up fail
                // ("Field 'params' doesn't have a default value")
                $user->set('params', $user->params->toString());

                // If we managed to create a user
                if ($user->save()) {
                    if (is_object($hzal)) {
                        $hzal->set('user_id', $user->get('id'));
                        $hzal->update();
                    }

                    $access = [];
                    foreach ($fields as $field) {
                        $access[$field->get('name')] = $field->get('access');
                    }

                    $profile = $xregistration->registration['_profile'];

                    // Save profile data
                    $member = Member::oneOrNew($user->get('id'));
                    $orcidID = Session::get('orcid');
                    if ($orcidID != null) {
                        $profile['orcid'] = $orcidID;
                    }
                    if (!$member->saveProfile($profile, $access)) {
                        Notify::error($member->getError());
                        // Don't stop the registration process!
                        // At this point, the account was successfully created.
                        // The profile info, however, may have issues. But, it's not crucial.
                        //$result = false;
                    }
                } else {
                    Notify::error($user->getError());
                    $result = false;
                }

                // If everything is OK so far...
                if ($result) {
                    $password = $xregistration->get('password');

                    if ($password) {
                        $result = \Hubzero\User\Password::changePassword(
                            $user->get('id'),
                            $xregistration->get('password'),
                        );

                        // Set password back here in case anything else down the line is looking for it
                        $user->set('password', $xregistration->get('password'));
                    }

                    // Did we successfully create/update an account?
                    if (!$result) {
                        App::abort(500, Lang::txt('COM_MEMBERS_REGISTER_ERROR_CREATING_ACCOUNT'));
                    }

                    // Send confirmation email
                    if ($user->get('activation') < 0) {
                        \Components\Members\Helpers\Utility::sendConfirmEmail($user, $xregistration);
                    }

                    // Instantiate a new view
                    $this->view
                        ->set('title', Lang::txt('COM_MEMBERS_REGISTER_CREATE_ACCOUNT'))
                        ->set('sitename', Config::get('sitename'))
                        ->set('xprofile', $user)
                        ->setErrors($this->getErrors())
                        ->setLayout('create')
                        ->display();

                    if (is_object($hzal)) {
                        $hzal->set('user_id', $user->get('id'));

                        if ($hzal->user_id > 0) {
                            $hzal->update();
                        }
                    }

                    User::set('auth_link_id', null);
                    User::set('tmp_user', null);
                    User::set('username', $xregistration->get('login'));
                    User::set('email', $xregistration->get('email'));
                    User::set('id', $user->get('id'));

                    return;
                }
            }
        }

        if (Request::method() == 'GET') {
            if (User::get('tmp_user')) {
                $xregistration->loadAccount(User::getInstance());

                $username = $xregistration->get('login');
                $email = $xregistration->get('email');
                if (is_object($hzal)) {
                    $xregistration->set('login', $hzal->username);
                    $xregistration->set('email', $hzal->email);
                    $xregistration->set('confirmEmail', $hzal->email);
                }
            }
        }

        // Set the pathway
        $this->buildPathway();

        // Set the page title
        $this->buildTitle();

        $this->showRegistrationForm($xregistration, 'create');
    }

    /**
     * Display the form for registering an account
     *
     * @param   \Components\Members\Models\Registration|null  &$xregistration
     * @param-out object  $xregistration
     * @param   string  $task
     *
     * @return  void
     */
    private function showRegistrationForm(&$xregistration = null, $task = 'create')
    {
        $username = Request::getString('username', User::get('username'), 'get');
        $isSelf = (User::get('username') == $username);

        // Get the registration object
        if (!is_object($xregistration)) {
            $xregistration = new \Components\Members\Models\Registration();
        }

        // Third-party-auth users carry an internal "-N@invalid" placeholder
        // address. Don't pre-fill the email field with it — blank it so the
        // user sees an empty box and supplies a real address.
        if (preg_match('/^-[0-9]+@invalid$/', (string) $xregistration->get('email'))) {
            $xregistration->set('email', '');
            $xregistration->set('confirmEmail', '');
        }

        // Push some values to the view
        $rules = \Hubzero\Password\Rule::all()
            ->whereEquals('enabled', 1)
            ->rows();

        $password_rules = [];

        foreach ($rules as $rule) {
            if (!empty($rule['description'])) {
                $password_rules[] = $rule['description'];
            }
        }

        $this->view->set('registrationUsername', Field::state('registrationUsername', 'RROO', $task));
        $this->view->set('registrationPassword', Field::state('registrationPassword', 'RRHH', $task));
        $this->view->set('registrationConfirmPassword', Field::state('registrationConfirmPassword', 'RRHH', $task));
        $this->view->set('registrationFullname', Field::state('registrationFullname', 'RRRR', $task));
        $this->view->set('registrationEmail', Field::state('registrationEmail', 'RRRR', $task));
        $this->view->set('registrationConfirmEmail', Field::state('registrationConfirmEmail', 'RRRR', $task));
        $this->view->set('registrationOptIn', Field::state('registrationOptIn', 'HHHH', $task));
        $this->view->set('registrationCAPTCHA', Field::state('registrationCAPTCHA', 'HHHH', $task));
        $this->view->set('registrationTOU', Field::state('registrationTOU', 'HHHH', $task));

        if ($task == 'update') {
            if (empty($this->view->xregistration->login)) {
                $this->view->set('registrationUsername', Field::STATE_REQUIRED);
            } else {
                $this->view->set('registrationUsername', Field::STATE_READONLY);
            }

            // Third-party-auth users (e.g. ORCID) arrive without a usable email
            // address — the configured 'update' state is read-only, which would
            // leave them stuck with a placeholder "-N@invalid" address they can't
            // change. When the address is missing or a placeholder, require them
            // to supply a real one; a user who already has a valid address keeps
            // the configured (read-only) behaviour.
            $email = $xregistration->get('email');

            if (empty($email) || substr($email, -8) == '@invalid') {
                $this->view->set('registrationEmail', Field::STATE_REQUIRED);
                $this->view->set('registrationConfirmEmail', Field::STATE_REQUIRED);
            }

            $this->view->set('registrationPassword', Field::STATE_HIDDEN);
            $this->view->set('registrationConfirmPassword', Field::STATE_HIDDEN);
        }

        if ($task == 'edit') {
            $this->view->set('registrationUsername', Field::STATE_READONLY);
            $this->view->set('registrationPassword', Field::STATE_HIDDEN);
            $this->view->set('registrationConfirmPassword', Field::STATE_HIDDEN);
        }

        if (User::get('auth_link_id') && $task == 'create') {
            $this->view->set('registrationPassword', Field::STATE_HIDDEN);
            $this->view->set('registrationConfirmPassword', Field::STATE_HIDDEN);
        }

        $fields = Field::all()
            ->including(['options', function ($option) {
                $option
                    ->select('*')
                    ->ordered();
            }])
            ->where('action_' . ($task == 'update' ? 'create' : $task), '!=', Field::STATE_HIDDEN)
            ->ordered()
            ->rows();

        // A third-party login with no account yet may belong to someone who has
        // one: point them at signing in and linking instead of a second account
        $linkHint        = null;
        $existingAccount = null;

        if ($task == 'update' && User::get('auth_link_id')) {
            Plugin::import('user', 'hubzero');

            $placeholder = ['username' => (string) User::get('username')];

            if (\Plugins\User\Hubzero\Hubzero::isThirdPartyPlaceholder($placeholder)) {
                $hzal = \Hubzero\Auth\Link::findById(User::get('auth_link_id'));
                $hzad = false;
                if ($hzal) {
                    $hzad = \Hubzero\Auth\Domain::findById($hzal->get('auth_domain_id'));
                }

                if ($hzad) {
                    $linkHint = [
                        'provider' => ExistingAccount::providerName($hzad->get('authenticator')),
                        'url'      => ExistingAccount::signInUrl($hzad->get('authenticator')),
                    ];

                    // Only the address the provider asserted is compared, never
                    // one typed into the form (see ExistingAccount::matches())
                    if (ExistingAccount::matches($hzal->get('email'), User::get('id'), $hzal->get('auth_domain_id'))) {
                        $existingAccount = ['email' => (string) $hzal->get('email')];
                    }
                }
            }
        }

        // Display the view
        $this->view
            ->set('linkHint', $linkHint)
            ->set('existingAccount', $existingAccount)
            ->set('title', Lang::txt('COM_MEMBERS_REGISTER'))
            ->set('sitename', Config::get('sitename'))
            ->set('config', $this->config)
            ->set('task', $task)
            ->set('fields', $fields)
            ->set('showMissing', true)
            ->set('isSelf', $isSelf)
            ->set('password_rules', $password_rules)
            ->set('xregistration', $xregistration)
            ->set('registration', $xregistration->registration)
            ->setLayout('default')
            ->setErrors($this->getErrors())
            ->display();
    }

    /**
     * Check the strength of a password
     *
     * @return  string
     */
    public function passwordstrengthTask()
    {
        // Incoming
        $no_html  = Request::getInt('no_html', 0);
        $password = Request::getString('pass', '', 'post');
        $username = Request::getString('user', '', 'post');

        // Instantiate a new registration object
        $xregistration = new \Components\Members\Models\Registration();

        // Score the password
        $score = $xregistration->scorePassword($password, $username);

        // Determine strength
        if ($score < Registration::PASS_SCORE_MEDIOCRE) {
            $cls = 'bad';
            $txt = Lang::txt('COM_MEMBERS_REGISTER_PASS_BAD');
        } elseif ($score < Registration::PASS_SCORE_GOOD) {
            $cls = 'mediocre';
            $txt = Lang::txt('COM_MEMBERS_REGISTER_PASS_MEDIOCRE');
        } elseif ($score < Registration::PASS_SCORE_STRONG) {
            $cls = 'good';
            $txt = Lang::txt('COM_MEMBERS_REGISTER_PASS_GOOD');
        } else {
            $cls = 'strong';
            $txt = Lang::txt('COM_MEMBERS_REGISTER_PASS_STRONG');
        }

        // Build the HTML
        $html = '<span id="passwd-meter" style="width:'
            . $score
            . '%;" class="'
            . $cls
            . '"><span>'
            . Lang::txt($txt)
            . '</span></span>';

        // Return the HTML
        if ($no_html) {
            echo $html;
        }

        return $html;
    }

    /**
     * Check if a username is available
     *
     * @return  string
     */
    public function checkusernameTask()
    {
        // Incoming
        $username = Request::getString('userlogin', '', 'get');

        // Instantiate a new registration object
        $xregistration = new \Components\Members\Models\Registration();

        // Check the username
        $usernamechecked = $xregistration->checkusername($username);

        echo json_encode($usernamechecked);
        die();
    }

    /**
     * Resend Email (account confirmation)
     *
     * @return  void
     */
    public function resendTask()
    {
        // Incoming (validated as internal)
        $return = ReturnUrl::sanitize(Request::getString('return', '')) ?: '/';

        // An unconfirmed user rarely has a live session (that is the whole
        // point of confirmation), so requiring login to re-request the
        // confirmation email is a catch-22: the people who need it most are
        // locked out. Let guests re-request it by entering their email/username.
        // Abuse is contained with a honeypot, the site CAPTCHA, and a light
        // per-session throttle, and the response is deliberately neutral so the
        // form can't be used to discover which addresses have accounts.
        if (User::isGuest()) {
            $this->buildPathway();
            $this->buildTitle();

            // First visit (or a bad token) -- just show the request form.
            if (Request::getMethod() != 'POST') {
                // Prefill from the email we (almost) always already know: the
                // confirmation link carries '&email=', and we may be bounced
                // here from the confirm flow. Only a bare guest who navigated
                // here with nothing in hand has to type it in.
                $prefill = trim(Request::getString('email', ''));

                $this->view
                    ->set('title', Lang::txt('COM_MEMBERS_REGISTER_RESEND'))
                    ->set('hubName', Config::get('sitename'))
                    ->set('identifier', $prefill)
                    ->setLayout('resend_request')
                    ->display();
                return;
            }

            // Check for request forgeries
            Request::checkToken();

            $identifier = trim(Request::getString('identifier', ''));
            $abuse      = false;

            // Honeypot -- hidden from real users; only bots fill it in.
            if (Request::getString('botcheck', '')) {
                $abuse = true;
            }

            // CAPTCHA (a no-op if no captcha plugin is enabled)
            $validcaptchas = Event::trigger('captcha.onCheckAnswer');
            foreach ((array) $validcaptchas as $validcaptcha) {
                if (!$validcaptcha) {
                    $abuse = true;
                }
            }

            // Light per-session throttle: at most 3 sends per 10 minutes.
            $now    = time();
            $recent = [];
            foreach ((array) Session::get('members.resend.times', []) as $t) {
                if (($now - $t) < 600) {
                    $recent[] = $t;
                }
            }
            if (count($recent) >= 3) {
                $abuse = true;
            }

            if ($abuse) {
                $this->view
                    ->set('title', Lang::txt('COM_MEMBERS_REGISTER_RESEND'))
                    ->set('hubName', Config::get('sitename'))
                    ->set('identifier', $identifier)
                    ->setLayout('resend_request')
                    ->setError(
                        'Sorry, we could not process that request. Please complete the check below and try again in a '
                            . 'few minutes.',
                    )
                    ->display();
                return;
            }

            $recent[] = $now;
            Session::set('members.resend.times', $recent);

            // Look up the account (matches email, falling back to username).
            // Only (re)send for a real account that is still unconfirmed and
            // not blocked.
            if ($identifier) {
                $user = User::oneByEmail($identifier);
                if (
                    $user->get('id')
                    && $user->get('activation') < 0
                    && !$user->get('block')
                ) {
                    $this->sendConfirmationEmail($user);
                }
            }

            // Neutral response -- never reveal whether the account exists.
            $this->view
                ->set('title', Lang::txt('COM_MEMBERS_REGISTER_RESEND'))
                ->set('hubName', Config::get('sitename'))
                ->set('identifier', $identifier)
                ->setLayout('resend_sent')
                ->display();
            return;
        }

        $xprofile = User::getInstance();
        $login = $xprofile->get('username');
        $email = $xprofile->get('email');
        // Authoritative activation from the DB. A stale session copy (e.g. after
        // an email change) can read as "confirmed" and make us silently skip the
        // resend and bounce the user back, so read the current value.
        $email_confirmed = User::oneOrNew($xprofile->get('id'))->get('activation');

        // If already confirmed?
        if ($email_confirmed == 1 || $email_confirmed == 3) {
            App::redirect($return);
        }

        if (!$this->sendConfirmationEmail($xprofile)) {
            $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_EMAILING_CONFIRMATION', $email));
        }

        // Set the pathway
        $this->buildPathway();

        // Set the page title
        $this->buildTitle();

        $this->view
            ->set('title', Lang::txt('COM_MEMBERS_REGISTER_RESEND'))
            ->set('login', $login)
            ->set('email', $email)
            ->set('return', $return)
            ->set('show_correction_faq', true)
            ->set('hubName', Config::get('sitename'))
            ->setLayout('send')
            ->setErrors($this->getErrors())
            ->display();
    }

    /**
     * Regenerate a user's email-confirmation token and send the confirmation
     * email. Shared by the logged-in and guest resend paths.
     *
     * @param   \Hubzero\User\User   $profile  The user to (re)send confirmation to
     * @return  boolean  True if the message was handed off to the mailer
     */
    protected function sendConfirmationEmail($profile)
    {
        $confirm = \Components\Members\Helpers\Utility::genemailconfirm();

        $profile->set('activation', $confirm);

        // A code that was not kept would make the link in the email invalid
        // from the start; send nothing rather than that
        if (!$profile->save()) {
            Log::error(
                'Confirmation not sent: saving a new code for user '
                    . $profile->get('id')
                    . ' failed: '
                    . $profile->getError(),
            );
            return false;
        }

        $subject = Config::get('sitename') . ' ' . Lang::txt('COM_MEMBERS_REGISTER_EMAIL_CONFIRMATION');

        $eview = new \Hubzero\Mail\View([
            'name'   => 'emails',
            'layout' => 'confirm',
        ]);
        $eview->set('option', $this->option);
        $eview->set('controller', $this->controller);
        $eview->set('sitename', Config::get('sitename'));
        $eview->set('login', $profile->get('username'));
        $eview->set('name', $profile->get('name'));
        $eview->set('registerDate', $profile->get('registerDate'));
        $eview->set('baseURL', $this->baseURL);
        $eview->set('confirm', $confirm);
        $eview->set('email', $profile->get('email'));

        $msg = new \Hubzero\Mail\Message();
        $msg
            ->setSubject($subject)
            ->addTo($profile->get('email'))
            ->addFrom(Config::get('mailfrom'), Config::get('sitename') . ' Administrator')
            ->addHeader('X-Component', $this->option);

        $message = $eview->loadTemplate(false);
        $message = str_replace("\n", "\r\n", $message);
        $msg->addPart($message, 'text/plain');

        $eview->setLayout('confirm_html');
        $message = $eview->loadTemplate();
        $message = str_replace("\n", "\r\n", $message);
        $msg->addPart($message, 'text/html');

        $sent = $msg->send();

        Event::trigger('onUserAfterConfirmResend', [$profile->toArray()]);

        return $sent;
    }

    /**
     * Change registered email
     *
     * @return  void
     */
    public function changeTask()
    {
        // Check if the user is logged in
        if (User::isGuest()) {
            $return = base64_encode(
                Route::url(
                    'index.php?option=' . $this->option . '&controller=' . $this->controller . '&task=' . $this->task,
                    false,
                    true,
                ),
            );
            App::redirect(
                Route::url('index.php?option=com_users&view=login&return=' . $return, false),
                Lang::txt('COM_MEMBERS_REGISTER_ERROR_LOGIN_TO_UPDATE'),
                'warning',
            );
        }

        $xprofile = User::getInstance();
        $login = $xprofile->get('username');
        $email = $xprofile->get('email');
        $email_confirmed = $xprofile->get('activation');

        $success = false;

        // Incoming (validated as internal)
        $return = ReturnUrl::sanitize(Request::getString('return', '')) ?: '/';

        // Check if a new email was submitted
        $pemail = Request::getString('email', '', 'post');
        $update = Request::getString('update', '', 'post');

        if ($update) {
            // Check for request forgeries
            Request::checkToken();

            if (!$pemail) {
                $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_INVALID_EMAIL'));
            }

            if ($pemail && \Components\Members\Helpers\Utility::validemail($pemail) /*&& ($newemail != $email)*/) {
                // Check if the email address was actually changed
                if ($pemail == $email) {
                    // Addresses are the same! Redirect
                    App::redirect($return, '', 'message');
                } else {
                    // New email submitted - attempt to save it
                    if ($xprofile->get('id')) {
                        $xprofile->set('email', $pemail);

                        if (!$xprofile->save()) {
                            $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_UPDATING_ACCOUNT'));
                        }
                    } else {
                        $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_UPDATING_ACCOUNT'));
                    }

                    // Any errors returned?
                    if (!$this->getError()) {
                        // No errors
                        // Attempt to send a new confirmation code
                        $confirm = \Components\Members\Helpers\Utility::genemailconfirm();

                        $xprofile = User::getInstance();
                        $xprofile->get('username');
                        $xprofile->get('email');
                        $xprofile->set('activation', $confirm);

                        if (!$xprofile->save()) {
                            $this->setError(
                                Lang::txt('COM_MEMBERS_REGISTER_ERROR_CONFIRMING') . ' ' . $xprofile->getError(),
                            );
                        }

                        // A code that was not kept would make the emailed link
                        // invalid from the start; send nothing rather than that
                        if (!$this->getError()) {
                            $subject  = Config::get('sitename')
                                . ' '
                                . Lang::txt('COM_MEMBERS_REGISTER_EMAIL_CONFIRMATION');

                            $eview = new \Hubzero\Mail\View([
                                'name'   => 'emails',
                                'layout' => 'confirm',
                            ]);
                            $eview->set('option', $this->option);
                            $eview->set('controller', $this->controller);
                            $eview->set('sitename', Config::get('sitename'));
                            $eview->set('login', $login);
                            $eview->set('name', $xprofile->get('name'));
                            $eview->set('registerDate', $xprofile->get('registerDate'));
                            $eview->set('baseURL', $this->baseURL);
                            $eview->set('confirm', $confirm);
                            $eview->set('email', $email);

                            $msg = new \Hubzero\Mail\Message();
                            $msg
                                ->setSubject($subject)
                                ->addTo($pemail)
                                ->addFrom(Config::get('mailfrom'), Config::get('sitename') . ' Administrator')
                                ->addHeader('X-Component', $this->option);

                            $message = $eview->loadTemplate(false);
                            $message = str_replace("\n", "\r\n", $message);

                            $msg->addPart($message, 'text/plain');

                            $eview->setLayout('confirm_html');
                            $message = $eview->loadTemplate();
                            $message = str_replace("\n", "\r\n", $message);

                            $msg->addPart($message, 'text/html');

                            if (!$msg->send()) {
                                $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_EMAILING_CONFIRMATION', $pemail));
                            }

                            // Show the success form
                            $success = true;

                            Event::trigger('onUserAfterChangeEmail', [$xprofile->toArray()]);
                        }
                    }
                }
            } else {
                $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_INVALID_EMAIL'));
            }
        }

        if ($this->getError()) {
            $email = $pemail;
        }

        // Set the pathway
        $this->buildPathway();

        // Set the page title
        $this->buildTitle();

        // Output the view
        $this->view
            ->set('title', Lang::txt('COM_MEMBERS_REGISTER_CHANGE'))
            ->set('login', $login)
            ->set('success', $success)
            ->set('email', $email)
            ->set('return', $return)
            ->set('email_confirmed', $email_confirmed)
            ->setErrors($this->getErrors())
            ->display();
    }

    /**
     * Confirm user's registration code
     *
     * @return  void
     */
    public function confirmTask()
    {
        // Incoming, some versions of the code used 'code' some use 'confirm'
        $code = Request::getString('confirm', false);
        if (!$code) {
            $code = Request::getString('code', false);
        }

        // The token is a positive integer; anything else is negated below,
        // which is a type error on a non-numeric string
        $code = ctype_digit((string) $code) ? (int) $code : false;

        // Get the return value if it was requested (validated as internal)
        $return = ReturnUrl::sanitize(Request::getString('return', false));

        // Check if the user is logged in
        if (User::isGuest()) {
            // A valid confirmation link is itself proof that the recipient
            // controls the email address, so confirm the account without a
            // login, once the recipient presses the button the link shows. Requiring a login here is a catch-22: an
            // unconfirmed user rarely has a working session, which is precisely
            // why they can get stuck never confirmed. We look the account up
            // strictly by its pending (negative) activation token and only
            // activate an account that is still unconfirmed and whose token
            // matches exactly.
            if ($code && \Components\Members\Helpers\Utility::isActiveCode($code)) {
                $pending = User::oneByActivationToken(-$code);

                if (
                    $pending->get('id')
                    && $pending->get('activation') < 0
                    && (int) $pending->get('activation') === -(int) $code
                ) {
                    // Opening the link only asks; the button confirms. Mail
                    // services such as Microsoft's Safe Links open every link
                    // in a message before its recipient does, and one opening
                    // it must not spend the code the recipient then clicks.
                    if (Request::getMethod() != 'POST') {
                        $this->buildPathway();
                        $this->buildTitle();

                        $this->view
                            ->set('title', Lang::txt('COM_MEMBERS_REGISTER_CONFIRM'))
                            ->set('email', $pending->get('email'))
                            ->set('code', $code)
                            ->set('return', Request::getString('return', ''))
                            ->setLayout('confirm_request')
                            ->display();
                        return;
                    }

                    Request::checkToken();

                    // Respect any post-registration return stored on the account
                    $dest    = '';
                    $cReturn = $this->config->get('ConfirmationReturn');
                    if ($cReturn) {
                        $dest = $cReturn;
                    }
                    $pReturn = ReturnUrl::sanitize($pending->getParam('return', ''));
                    if ($pReturn) {
                        $dest = $pReturn;
                        $pending->setParam('return', '');
                    }

                    // Activate the account
                    $pending->set('activation', 1);
                    $pending->set('access', $this->config->get('privacy', 1));

                    if (!$pending->save()) {
                        $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_CONFIRMING'));
                    } else {
                        Event::trigger('onUserAfterConfirmEmail', [$pending->toArray()]);
                    }

                    // Nothing left for the system/unconfirmed plugin to finish
                    Session::set('members.confirmcode', null);

                    // Send them on to log in, landing on their intended page
                    if (empty($dest)) {
                        $dest = Route::url('index.php?option=com_members&task=myaccount');
                    }
                    $loginUrl = Route::url(
                        'index.php?option=com_users&view=login&return=' . base64_encode($dest),
                        false,
                    );

                    $this->buildPathway();
                    $this->buildTitle();

                    $this->view
                        ->set('title', Lang::txt('COM_MEMBERS_REGISTER_CONFIRM'))
                        ->set('login', $pending->get('username'))
                        ->set('email', $pending->get('email'))
                        ->set('code', $code)
                        ->set('justConfirmed', !$this->getError())
                        ->set('loginUrl', $loginUrl)
                        ->set('redirect', $loginUrl)
                        ->set('sitename', Config::get('sitename'))
                        ->setErrors($this->getErrors())
                        ->setLayout('confirm')
                        ->display();
                    return;
                }
            }

            // Not a clean, still-pending token match (already confirmed, or a
            // bad/expired code) -- fall back to the login round-trip. Stash the
            // code so the URL 'return' being dropped/reset before the user gets
            // back here no longer strands them: the system/unconfirmed plugin
            // completes the confirmation from this once they log in.
            if ($code) {
                Session::set('members.confirmcode', $code);
            }

            // See if they've provided an email address as well
            // perhaps we can log them in with that and their token
            $email = Request::getString('email', false);

            if ($email != false && Plugin::isEnabled('authentication', 'emailtoken')) {
                // An email was provided
                // Get the Users controller

                $authController = new \Components\Login\Site\Controllers\Auth();

                // Return back here while resetting the return to here
                $return = base64_encode(
                    Route::url(
                        'index.php?option='
                            . $this->option
                            . '&controller='
                            . $this->controller
                            . '&task='
                            . $this->task
                            . '&confirm='
                            . $code
                            . '&return='
                            . $return,
                        false,
                        true,
                    ),
                );

                // Set up a request to send to the login method
                Request::setVar('return', $return);
                Request::setVar('authenticator', 'emailtoken');
                Request::setVar('email', $email);
                Request::setVar('task', 'login');
                Request::setVar('option', 'com_login');

                $authController->loginTask();
                // loginTask() always redirects, so we should never make it here
            } else {
                // Didn't provide enough information, warn about it
                // and let them log in to confirm their email address
                $return = base64_encode(
                    Route::url(
                        'index.php?option='
                            . $this->option
                            . '&controller='
                            . $this->controller
                            . '&task='
                            . $this->task
                            . '&confirm='
                            . $code
                            . '&return='
                            . $return,
                        false,
                        true,
                    ),
                );
                App::redirect(
                    Route::url('index.php?option=com_users&view=login&return=' . $return, false),
                    Lang::txt('Please login in to confirm your email address.'),
                    'warning',
                );
            }
        }

        // Grab the authenticator cookie, the user is logged in
        // Continue confirming the email address
        $cookie = \Hubzero\Utility\Cookie::eat('authenticator');

        $xprofile = $code ? User::oneByActivationToken(-$code) : User::blank();
        $user = User::getInstance();

        // No account holds this code: it has been used, by whoever opened the
        // link first (a mail service's link scanner can), or replaced by a newer
        // one. Say what is true of the signed-in account rather than reporting
        // on no account at all.
        if (!$xprofile->get('id')) {
            $current = User::oneOrNew($user->get('id'));

            if (!in_array((int) $current->get('activation'), [1, 3], true)) {
                $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_INVALID_CONFIRMATION'));
            }

            $this->buildPathway();
            $this->buildTitle();

            $this->view
                ->set('title', Lang::txt('COM_MEMBERS_REGISTER_CONFIRM'))
                ->set('login', $current->get('username'))
                ->set('email', $current->get('email'))
                ->set('code', $code)
                ->set('redirect', '')
                ->set('sitename', Config::get('sitename'))
                ->setErrors($this->getErrors())
                ->display();
            return;
        }

        if ($xprofile->get('id') != $user->get('id')) {
            // Profile and logged in user does not match
            $this->setError('login mismatch');

            // Build logout/login/confirm redirect flow
            $login_return  = base64_encode(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&controller='
                        . $this->controller
                        . '&task='
                        . $this->task
                        . '&confirm='
                        . $code,
                ),
            );
            $logout_return = base64_encode(Route::url('index.php?option=com_users&view=login&return=' . $login_return));

            $redirect = Route::url('index.php?option=com_users&view=login&task=logout&return=' . $logout_return);
        }

        $email_confirmed = $xprofile->get('activation');

        if ($email_confirmed == 1 || $email_confirmed == 3) {
            // The current user is confirmed - check to see if the incoming code is valid at all
            if (\Components\Members\Helpers\Utility::isActiveCode((int) $code)) {
                $this->setError('login mismatch');

                // Build logout/login/confirm redirect flow
                $login_return  = base64_encode(
                    Route::url(
                        'index.php?option='
                            . $this->option
                            . '&controller='
                            . $this->controller
                            . '&task='
                            . $this->task
                            . '&confirm='
                            . $code,
                    ),
                );
                $logout_return = base64_encode(
                    Route::url('index.php?option=com_users&view=login&return=' . $login_return),
                );

                $redirect = Route::url('index.php?option=com_users&view=login&task=logout&return=' . $logout_return);
            }
        } elseif ($email_confirmed < 0 && $email_confirmed == -$code) {
            // Where to send them after confirming: the return stored at
            // registration, else the configured default. Both are validated as
            // internal, so a stored value can never become an open redirect.
            $return = ReturnUrl::resolve('', $xprofile, $this->config->get('ConfirmationReturn'));

            // Consume the stored return
            if ($xprofile->getParam('return')) {
                $xprofile->setParam('return', '');
            }

            // make as confirmed
            $xprofile->set('activation', 1);

            // set public setting
            $xprofile->set('access', $this->config->get('privacy', 1));

            // update profile
            if (!$xprofile->save()) {
                $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_CONFIRMING'));
            }

            // if the user just changed their email & confirmed
            // reset 'userchangedemail' key
            if (Session::get('userchangedemail', 0) == 1) {
                Session::set('userchangedemail', 0);
            }

            Event::trigger('onUserAfterConfirmEmail', [$xprofile->toArray()]);

            // Fall back to a pre-registration action stored in a cookie, then to
            // the account page. The cookie value is validated as internal too.
            if (!$return && isset($_COOKIE['return'])) {
                $return = ReturnUrl::sanitize($_COOKIE['return']);
                setcookie('return', '', time() - 3600);
            }

            if (!$return) {
                $return = Route::url('index.php?option=com_members&task=myaccount');
            }

            App::redirect($return, '', 'message');
        } else {
            $this->setError(Lang::txt('COM_MEMBERS_REGISTER_ERROR_INVALID_CONFIRMATION'));
        }

        // Set the pathway
        $this->buildPathway();

        // Set the page title
        $this->buildTitle();

        // Instantiate a new view
        $this->view
            ->set('title', Lang::txt('COM_MEMBERS_REGISTER_CONFIRM'))
            ->set('login', $xprofile->get('username'))
            ->set('email', $xprofile->get('email'))
            ->set('code', $code)
            ->set('redirect', (isset($redirect) ? $redirect : $return))
            ->set('sitename', Config::get('sitename'))
            ->setErrors($this->getErrors())
            ->display();
    }

    /**
     * Show a "registration unconfirmed" message
     *
     * @return  void
     */
    public function unconfirmedTask()
    {
        $xprofile = User::getInstance();

        // Read the activation state from the database, not the (possibly stale)
        // session. The unconfirmed system plugin that routes the user here reads
        // the DB; if we trusted a session value that disagreed with it we would
        // redirect straight back into the plugin and loop forever.
        $email_confirmed = User::oneOrNew($xprofile->get('id'))->get('activation');

        // Incoming (validated as internal)
        $return = ReturnUrl::sanitize(Request::getString('return', '')) ?: '/';

        // Loop guard: even if some unforeseen state mismatch lines up to send us
        // back to this page over and over, never redirect off it more than a few
        // times in a row. Once the counter trips we fall through and render the
        // page so the user can never be trapped in an infinite redirect loop.
        $redirects = (int) Session::get('members.unconfirmed.redirects', 0);

        // Check if the email has been confirmed
        if (($email_confirmed == 1 || $email_confirmed == 3) && $redirects < 3) {
            Session::set('members.unconfirmed.redirects', $redirects + 1);
            App::redirect($return);
        }

        // We're rendering the page rather than redirecting — clear the guard.
        Session::set('members.unconfirmed.redirects', 0);

        // Check if the user is logged in
        if (User::isGuest()) {
            $return = base64_encode(
                Route::url(
                    'index.php?option=' . $this->option . '&controller=' . $this->controller . '&task=' . $this->task,
                    false,
                    true,
                ),
            );
            App::redirect(
                Route::url('index.php?option=com_users&view=login&return=' . $return, false),
                Lang::txt('COM_MEMBERS_REGISTER_ERROR_LOGIN_TO_CONFIRM'),
                'warning',
            );
        }

        // Set the pathway
        $this->buildPathway();

        // Set the page title
        $this->buildTitle();

        // Instantiate a new view
        $this->view
            ->set('title', Lang::txt('COM_MEMBERS_REGISTER_UNCONFIRMED'))
            ->set('email', $xprofile->get('email'))
            ->set('return', $return)
            ->set('sitename', Config::get('sitename'))
            ->setErrors($this->getErrors())
            ->display();
    }

    /**
     * Build pathway (breadcrumbs)
     *
     * @return  void
     */
    protected function buildPathway()
    {
        if (Pathway::count() <= 0) {
            Pathway::append(
                Lang::txt('COM_MEMBERS_REGISTER'),
                'index.php?option=' . $this->option,
            );
        }
        if ($this->task) {
            Pathway::append(
                Lang::txt('COM_MEMBERS_REGISTER_' . strtoupper($this->task)),
                'index.php?option=' . $this->option . '&task=' . $this->task,
            );
        }
    }

    /**
     * Set the document title
     *
     * @return  void
     */
    protected function buildTitle()
    {
        if ($this->task) {
            $title = Lang::txt('COM_MEMBERS_REGISTER_' . strtoupper($this->task));
        } else {
            $title = Lang::txt('COM_MEMBERS_REGISTER');
        }
        Document::setTitle($title);
    }

    /**
     * Perform querying of research organization id on ror.org
     * @param   string   $organization
     *
     * @return  string|false   organization id
     */
    public function getOrganizationId($organization)
    {
        $org = trim($organization);
        $orgQry = \Components\Members\Helpers\Utility::escapeSpecialChars($org);

        $verNum = Component::params('com_members')->get('rorApiVersion');

        if (!empty($verNum)) {
            $queryURL = "https://api.ror.org/$verNum/organizations?query.advanced=names.value:" . urlencode($orgQry);

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $queryURL);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

            $result = curl_exec($ch);

            if (!$result) {
                return false;
            }

            $info = curl_getinfo($ch);

            $code = $info['http_code'];

            if (($code != 201) && ($code != 200)) {
                return false;
            }

            $resultObj = json_decode((string) $result);

            foreach ($resultObj->items as $orgObj) {
                foreach ($orgObj->names as $nameObj) {
                    if (strcmp($nameObj->value, $org) == 0) {
                        curl_close($ch);
                        return $orgObj->id;
                    }
                }
            }

            curl_close($ch);
            return "";
        }

        return '';
    }
}
