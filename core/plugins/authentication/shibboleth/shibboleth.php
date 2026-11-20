<?php

namespace Plugins\Authentication\Shibboleth;

use Hubzero\Plugin\Plugin;
use Hubzero\Utility\Cookie;
use Hubzero\Facades\App;
use Hubzero\Facades\Component;
use Hubzero\Facades\Log;
use Hubzero\Facades\Request;
use Hubzero\Facades\Route;
use Hubzero\Facades\User;

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

/**
 * Authentication Plugin class for Shibboleth/InCommon
 */
class Shibboleth extends Plugin
{
    /**
     * Logs data to the shibboleth debug log
     *
     * @param   string         $msg   the message to log
     * @param   string|array<mixed>|object  $data  additional data to log
     * @return  void
     **/
    private static function log($msg, $data = '')
    {
        static $params;

        if (!isset($params)) {
            $params = \Plugin::params('authentication', 'shibboleth');
        }

        if ($params->get('debug_enabled', true)) {
            if (!Log::has('shib')) {
                $location = $params->get('debug_location', '/var/log/apache2/php/shibboleth.log');
                $location = explode(DS, $location);
                $file     = array_pop($location);

                Log::register('shib', [
                    'path'   => implode(DS, $location),
                    'file'   => $file,
                    'level'  => 'info',
                    'format' => "%datetime% %message%\n",
                ]);
            }

            // Create a token to identify related log entries
            if (!$cookie = Cookie::eat('shib-dbg-token')) {
                $token = base64_encode(uniqid());
                Cookie::bake('shib-dbg-token', time() + 60 * 60 * 24, ['shib-dbg-token' => $token]);
            } else {
                $token = $cookie->{'shib-dbg-token'};
            }

            $toBeLogged = "{$token} - {$msg}";

            if (!empty($data)) {
                $toBeLogged .= ":\t" . (is_string($data) ? $data : json_encode($data));
            }

            Log::logger('shib')->info("$toBeLogged");
        }
    }

    /**
     * Gets the link domain name
     *
     * @param   int  $adid  The auth domain ID
     * @return  string
     **/
    public static function getLinkIndicator($adid)
    {
        \Hubzero\Document\Assets::addPluginStylesheet('authentication', 'shibboleth', 'shibboleth.css');
        $dbh = App::get('db');
        $dbh->setQuery('SELECT domain FROM `#__auth_domain` WHERE id = ' . (int) $adid);

        // oops ... hopefully not reachable
        if (!($idp = $dbh->loadResult()) || !($label = self::getInstitutionByEntityId($idp, 'label'))) {
            return 'InCommon';
        }

        return $label;
    }

    /**
     * The address to guess the user's institution from
     *
     * Request::ip(), unless the plugin is set as behind a proxy: then the
     * first valid address in X-Forwarded-For, which such a proxy sets to the
     * client's. Without a proxy any client can set that header, and have the
     * hub look up an address of its choosing at every sign-in page view.
     *
     * @param   bool    $behindProxy  The plugin's behind_proxy option
     * @return  string
     */
    private static function clientAddress($behindProxy)
    {
        if ($behindProxy && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            foreach (explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']) as $address) {
                $address = \Hubzero\Utility\Ip::normalize($address);

                if ($address !== '') {
                    return $address;
                }
            }
        }

        return (string) Request::ip();
    }

    /**
     * Looks up a hostname by ip address to see if we can infer and institution
     *
     * We use this instead of standard php function gethostbyaddr because we need
     * the timeout to prevent load issues.
     *
     * @param   string        $ip       the ip address to look up
     * @param   string|array<mixed>  $dns      the dns server to use
     * @param   int           $timeout  the timeout after which requests should expire
     * @return  string
     **/
    private static function getHostByAddress($ip, $dns, $timeout = 2)
    {
        try {
            $resolver = new \NetDNS2\Resolver(['nameservers' => (array) $dns, 'timeout' => $timeout]);
            $result   = $resolver->query($ip, 'PTR');
        } catch (\NetDNS2\Exception $e) {
            return $ip;
        }

        if (
            count($result->answer) > 0
            && isset($result->answer[0]->ptrdname)
        ) {
            return (string) $result->answer[0]->ptrdname;
        }

        return $ip;
    }

    /**
     * Summary (if any) ...
     *
     * @return mixed
     */
    private static function getInstitutions()
    {
        static $inst = null;
        if ($inst === null) {
            // Params, whether the plugin row still holds them as JSON or a
            // Registry already; the institutions are JSON of their own
            $params = \Plugin::params('authentication', 'shibboleth');
            $inst = json_decode((string) $params->get('institutions'), true);
            $inst = isset($inst['activeIdps']) ? $inst['activeIdps'] : [];
        }
        return $inst;
    }

    /**
     * Summary
     *
     * @param   mixed  $eid ID compared to entity_id
     * @param   mixed  $key
     * @return  mixed
     */
    public static function getInstitutionByEntityId($eid, $key = null)
    {
        foreach (self::getInstitutions() as $inst) {
            if ($inst['entity_id'] == $eid) {
                self::log('getInstitutionByEntityId', [
                    'eid' => $eid,
                    'key' => $key,
                    'rv'  => $key ? $inst[$key] : $inst,
                ]);
                return $key ? $inst[$key] : $inst;
            }
        }
        self::log('getInstitutionByEntityId', ['eid' => $eid, 'key' => $key, 'rv' => null]);
        return null;
    }

    /**
     * When linking an account, by default a parameter of the plugin is used to
     * determine the text "link your <something> account", and failing that the
     * plugin name is used (EX: "link your Shibboleth account").
     *
     * Neither is appropriate here because we want to vary the text based on the
     * ID provider used. I don't think the average user knows what InCommon or
     * Shibboleth mean in this context.
     *
     * @return  string
     */
    public static function onGetLinkDescription()
    {
        $sess = App::get('session')->get('shibboleth.session', null);
        if ($sess && $sess['idp'] && ($rv = self::getInstitutionByEntityId($sess['idp'], 'label'))) {
            return $rv;
        }
        // Probably only possible if the user abruptly deletes their cookies
        return 'InCommon';
    }

    /**
     * Summary (if any) ...
     *
     * @return  array<int, mixed>  Array of service, user, and task
     */
    private static function getLoginParams()
    {
        $service = rtrim(Request::base(), '/');

        if (empty($service)) {
            $service = $_SERVER['HTTP_HOST'];
        }

        // In the administrator, com_users is the user manager; logins go through com_login
        $com_user = App::isAdmin() ? 'com_login' : 'com_users';
        $task     = (User::isGuest()) ? 'user.login' : 'user.link';

        self::log('getLoginParams', [$service, $com_user, $task]);
        return [$service, $com_user, $task];
    }

    /**
     * Similar justification to that for onGetLinkDescription.
     *
     * We want to show a button with the name of the previously-used ID
     * provider on it instead of something generic like "Shibboleth"
     *
     * @param   mixed  $return
     * @return  string|void
     */
    public static function onGetSubsequentLoginDescription($return)
    {
        // look up id provider
        if (isset($_COOKIE['shib-entity-id']) && ($idp = self::getInstitutionByEntityId($_COOKIE['shib-entity-id']))) {
            self::log('found eid context', $idp);
            return '<input type="hidden" name="idp" value="'
                . $idp['entity_id']
                . '" />Sign in with '
                . htmlentities($idp['label']);
        }

        // if we couldn't figure out where they want to go to log in, we can't really help,
        // so we redirect them with ?reset to get the full log-in provider list
        list($service, $com_user, $task) = self::getLoginParams();
        $return = self::returnQuery(isset($_COOKIE['shib-return']) ? $_COOKIE['shib-return'] : $return);
        $redirectUrl = $service . '/index.php?reset=1&option=' . $com_user . '&view=login' . $return;
        self::log('no eid context, redirect', $redirectUrl);
        App::redirect($redirectUrl);
    }

    /**
     * The base64 return value in $value, or '' if it is not one
     *
     * @param   mixed   $value  Base64, or "&return=<base64>" as the login views pass it
     * @return  string
     */
    private static function returnValue($value)
    {
        if (!is_string($value)) {
            return '';
        }
        if (str_starts_with($value, '&return=')) {
            $value = substr($value, strlen('&return='));
        }
        if (!preg_match('#^[A-Za-z0-9+/=]+$#', $value)) {
            return '';
        }
        return $value;
    }

    /**
     * "&return=<base64>" for a query string, or '' if $value is not a return value.
     * Encoded, because a raw "+" in base64 would be read back as a space.
     *
     * @param   mixed   $value  Base64, or "&return=<base64>"
     * @return  string
     */
    private static function returnQuery($value)
    {
        $value = self::returnValue($value);
        if ($value === '') {
            return '';
        }
        return '&return=' . rawurlencode($value);
    }

    /**
     * Cookie path of the administrator, e.g. "/administrator"
     *
     * @return  string
     */
    private static function adminCookiePath()
    {
        $path = rtrim((string) Request::base(true), '/');
        if ($path === '') {
            return '/';
        }
        return $path;
    }

    /**
     * @return  array<int, mixed>
     */
    private static function htmlify()
    {
        return [
            function ($str) {
                return str_replace('"', '&quot;', $str);
            },
            function ($str) {
                return htmlentities($str);
            },
        ];
    }

    /**
     * @param   mixed  $return
     * @param   string  $title
     * @return  string|array<string>
     */
    public static function onRenderOption($return = null, $title = 'With Institutional Credentials')
    {
        // Hide the login box if the plugin is in "debug mode" and the special key is not set in the request
        $params = \Plugin::params('authentication', 'shibboleth');
        if (($testKey = $params->get('testkey', null)) && !array_key_exists($testKey, $_GET)) {
            return '<span />';
        }
        // Saved id provider? Use it as the default
        $prefill = isset($_COOKIE['shib-entity-id']) ? $_COOKIE['shib-entity-id'] : null;
        $ma = [];
        if (
            !$prefill // no cookie
                && ($host = self::getHostByAddress(
                    self::clientAddress((bool) $params->get('behind_proxy', 0)),
                    $params->get('dns', '8.8.8.8'),
                )) // can get a host
                && preg_match('/[.]([^.]*?[.][a-z0-9]+?)$/', $host, $ma)
        ) { // Hostname lookup seems php jsonrational (not an ip address, has a few dots in it)
            // Try to look up a provider to pre-select based on the user's hostname
            foreach (self::getInstitutions() as $inst) {
                if (fnmatch('*' . $ma[1], $inst['host'])) {
                    $prefill = $inst['entity_id'];
                    break;
                }
            }
        }

        $admin = App::isAdmin();

        // Attach style and scripts
        $assets = [
            'bootstrap-select.min.js',
            'shibboleth.js',
            'bootstrap-select.min.css',
            'bootstrap-theme.min.css',
            'shibboleth.css',
        ];
        if ($admin) {
            // The admin template lacks the Bootstrap dropdown CSS that bootstrap-select relies on
            $assets[] = 'adminlogin.css';
        }
        foreach ($assets as $asset) {
            $mtd = 'addPlugin' . (preg_match('/[.]js$/', $asset) ? 'script' : 'stylesheet');
            \Hubzero\Document\Assets::$mtd('authentication', 'shibboleth', $asset);
        }

        list($a, $h) = self::htmlify();

        // In the administrator, a selection must log in through com_login so that the
        // session it creates is an administrator one. shibboleth.js appends the entityID
        // to data-login-url; without it, it uses the frontend /login route.
        $loginAttr = '';
        $loginUrl  = '';
        if ($admin) {
            // mod_adminlogin passes $return as "&return=<base64 URL>". Carry it so that
            // display() can send the admin back to that page after the login.
            $loginUrl  = Route::url('index.php?option=com_login&task=display&authenticator=shibboleth', false)
                . self::returnQuery($return) . '&idp=';
            $loginAttr = ' data-login-url="' . htmlspecialchars($loginUrl, ENT_QUOTES) . '"';
        }

        // Make a dropdown/button combo that (hopefully) gets prettied up client-side into a bootstrap dropdown
        $html = [
            '<div class="shibboleth account incommon-color" data-placeholder="' . $a($title) . '"'
                . $loginAttr . '>',
        ];
        $html[] = '<h3>Select Institutional Credentials</h3>';
        $html[] = '<ol>';
        $html = array_merge($html, array_map(function ($idp) use ($h, $a, $admin, $loginUrl) {
            if ($admin) {
                $url = htmlspecialchars($loginUrl . rawurlencode($idp['entity_id']), ENT_QUOTES);
            } else {
                $url = Route::url('index.php?option=com_users&view=login&authenticator=shibboleth&idp='
                    . $a($idp['entity_id']));
            }
            $logo = isset($idp['logo_data']) ? $a($idp['logo_data']) : '';
            $label = $h($idp['label']);
            return '<li data-entityid="' . $a($idp['entity_id']) . '" data-content="'
                . $logo . ' ' . $label . '">'
                . '<a href="' . $url . '">' . $label . '</a></li>';
        }, self::getInstitutions()));
        $html[] = '</ol></div>';
        $html[] = '<div class="noorg" ><a href="/support/ticket/new">If your US institution is not listed in '
            . 'the dropdown but is part of InCommon, ask us to add it! Otherwise, use one of the other options below.'
            . '</a></div>';
        return $html;
    }

    /**
     * Actions to perform when logging out a user session
     *
     * @return  void
     */
    public function logout()
    {
        /**
         * Placeholder if Shibboleth needs to perform any cleanup.
         * CMS handles redirection.
         **/
    }

    /**
     * Check login status
     *
     * @access  public
     * @return  array<mixed>  The stored session, or empty when there is none
     */
    public function status()
    {
        self::log('status');
        $sess = null;
        $key = trim(isset($_COOKIE['shib-session'])
            ? $_COOKIE['shib-session']
            : (isset($_GET['shib-session']) ? $_GET['shib-session'] : ''));
        if ($key) {
            self::log('status', $key);
            $sess = self::storedSession($key);
        }

        if ($sess) {
            self::log('found resumable session:', $sess);
            return $sess;
        }
        self::log('no shib session', $_GET);
        self::log('no shib session', $_COOKIE);
        return [];
    }

    /**
     * The attributes login() stored under a key, optionally deleting them
     *
     * @param   string  $key      Session key
     * @param   bool    $consume  Delete the stored attributes once read
     * @return  array<string, mixed>  Attributes, or an empty array
     */
    private static function storedSession($key, $consume = false)
    {
        $dbh = App::get('db');
        $dbh->setQuery('SELECT data FROM `#__shibboleth_sessions` WHERE session_key = ' . $dbh->quote($key));
        $data = $dbh->loadResult();

        if ($consume) {
            $dbh->setQuery('DELETE FROM `#__shibboleth_sessions` WHERE session_key = ' . $dbh->quote($key));
            $dbh->execute();
        }

        if (!$data) {
            return [];
        }
        $data = json_decode($data, true);
        if (!is_array($data)) {
            return [];
        }
        return $data;
    }

    /**
     * Actions to perform when logging in a user session
     *
     * @param   mixed &$credentials Parameter description (if any) ...
     * @param   array<mixed> &$options Parameter description (if any) ...
     * @return  void
     */
    public function login(&$credentials, &$options)
    {
        $return = Request::getString('return', '');

        // In the administrator, display() sent the browser to mod_shib without a query
        // string and kept the page to return to in a cookie. Use it once.
        if (App::isAdmin() && isset($_COOKIE['shib-return'])) {
            if (!$return) {
                $return = (string) $_COOKIE['shib-return'];
            }
            setcookie('shib-return', '', time() - 3600, self::adminCookiePath());
        }

        if ($return) {
            $return = base64_decode($return);
            if (!\Hubzero\Utility\Uri::isInternal($return)) {
                $return = '';
            }
        }
        $options['return'] = $return;

        // Already logged in to the administrator: there is nothing to link here (account
        // linking is a frontend com_users task), so go back to the administrator
        if (!User::get('guest') && App::isAdmin()) {
            self::log('already logged in to the administrator, redirect');
            list($service) = self::getLoginParams();
            App::redirect($return ? $return : $service . '/index.php');
        }

        $sid = isset($_SERVER['REDIRECT_Shib-Session-ID'])
            ? $_SERVER['REDIRECT_Shib-Session-ID']
            : (isset($_SERVER['Shib-Session-ID']) ? $_SERVER['Shib-Session-ID'] : null);

        // If someone is logged in already, then we're linking an account.
        //
        // Coming back from the IdP (mod_shib set a session), fall through: the
        // attributes it just set are stored below and the link uses them.
        // Without one, nothing in this request says whose identity to link. A
        // sign-in stored earlier in this browser may be someone else's (a shared
        // computer), so it is not reused: link() reports the failure.
        if (!User::get('guest') && !$sid) {
            self::log('already logged in without an IdP session, redirect for link');
            App::get('session')->clear('shibboleth.link');
            list($service, $com_user, $task) = self::getLoginParams();
            App::redirect(
                $service . '/index.php?option=' . $com_user . '&task=' . $task . '&authenticator=shibboleth',
            );
        }

        // Extract variables set by mod_shib, if any
        // https://www.incommon.org/federation/attributesummary.html
        if ($sid) {
            $attrs = [
                'id' => $sid,
                'idp' => isset($_SERVER['REDIRECT_Shib-Identity-Provider'])
                    ? $_SERVER['REDIRECT_Shib-Identity-Provider']
                    : $_SERVER['Shib-Identity-Provider'],
            ];
            $keys = [
                'email',
                'eppn',
                'displayName',
                'givenName',
                'sn',
                'mail',
                'middleName',
                'lastName',
                'userPrincipalName',
                'eduPersonPrincipalName',
                'eduPersonUniqueId',
            ];
            foreach ($keys as $key) {
                if (isset($_SERVER[$key])) {
                    $attrs[$key] = $_SERVER[$key];
                } elseif (isset($_SERVER['REDIRECT_' . $key])) {
                    $attrs[$key] = $_SERVER['REDIRECT_' . $key];
                }
            }
            if (isset($attrs['mail']) && strpos($attrs['mail'], '@')) {
                $attrs['email'] = $attrs['mail'];
                unset($attrs['mail']);
            }
            // Normalize things a bit
            if (!isset($attrs['eppn'])) {
                if (isset($attrs['userPrincipalName'])) {
                    $attrs['eppn'] = $attrs['userPrincipalName'];
                } elseif (isset($attrs['eduPersonUniqueId'])) {
                    $attrs['eppn'] = $attrs['eduPersonUniqueId'];
                } else {
                    $attrs['eppn'] = $attrs['eduPersonPrincipalName'] ?? null;
                }
            }
            $attrs['username'] = preg_replace('/@.*$/', '', $attrs['eppn']);
            // Eppn is sometimes or maybe always in practice an email address
            if (!isset($attrs['email']) && strpos($attrs['eppn'], '@')) {
                $attrs['email'] = $attrs['eppn'];
            }
            if (!isset($attrs['displayName']) && isset($attrs['givenName'], $attrs['sn'])) {
                $attrs['displayName'] = $attrs['givenName'] . ' ' . $attrs['sn'];
            }
            if (!isset($attrs['displayName']) && isset($attrs['givenName'], $attrs['lastName'])) {
                if (isset($attrs['middleName'])) {
                    $attrs['displayName'] = $attrs['givenName'] . ' ' . $attrs['middleName'] . ' ' . $attrs['lastName'];
                } else {
                    $attrs['displayName'] = $attrs['givenName'] . ' ' . $attrs['lastName'];
                }
            }
            if (!isset($attrs['sn']) && isset($attrs['lastName'])) {
                $attrs['sn'] = $attrs['lastName'];
            }
            $options['shibboleth'] = $attrs;
            self::log('session attributes: ', $attrs);
            self::log('cookie', $_COOKIE);
            self::log('server attributes: ', $_SERVER);

            $key = trim(base64_encode(openssl_random_pseudo_bytes(128)));
            setcookie('shib-session', $key);
            $dbh = App::get('db');
            $sql = 'INSERT INTO `#__shibboleth_sessions` (session_key, data) VALUES('
                . $dbh->quote($key) . ', '
                . $dbh->quote(json_encode($attrs)) . ')';
            $dbh->setQuery($sql);
            $dbh->execute();

            // Signed in and back from the IdP (see above): link the sign-in just
            // stored. Returning instead would let com_users log this identity in
            // over the signed-in account, as a new placeholder account when it is
            // not linked yet.
            //
            // The key stays on the server, in this member's session, for link()
            // to use once. In the URL it would be a credential: anyone could sign
            // in, take their own key, and hand a signed-in member a link that
            // ties the attacker's identity to the member's account.
            if (!User::get('guest')) {
                App::get('session')->set('shibboleth.link', $key);
                self::log('already logged in, redirect for link');
                list($service, $com_user, $task) = self::getLoginParams();
                App::redirect(
                    $service . '/index.php?option=' . $com_user . '&task=' . $task . '&authenticator=shibboleth',
                );
            }
        }
    }

    /**
     * Method to display login prompt
     *
     * @access  public
     * @param   \Hubzero\Component\View  $view  View object
     * @param   object|null  $tpl   Template object (com_login passes none)
     * @return  void
     */
    public function display($view, $tpl)
    {
        list($service, $com_user, $task) = self::getLoginParams();
        $return = self::returnQuery($view->get('return'));

        // Discovery service for mod_shib to feed back the appropriate id provider
        // entityID. See below for more info
        if (array_key_exists('wayf', $_GET)) {
            if (
                isset($_GET['return'], $_COOKIE['shib-entity-id'])
                && str_starts_with($_GET['return'], 'https://' . $_SERVER['HTTP_HOST'] . '/Shibboleth.sso/')
            ) {
                self::log('wayf passthru', $_COOKIE['shib-entity-id']);
                App::redirect($_GET['return'] . '&entityID=' . $_COOKIE['shib-entity-id']);
            }
            if (isset($_COOKIE['shib-return'])) {
                $return = self::returnQuery($_COOKIE['shib-return']);
            }
            self::log('failed wayf', $service . '/index.php?option=' . $com_user . '&view=login' . $return);
            // Invalid request, back to the login page with you
            App::redirect($service . '/index.php?option=' . $com_user . '&view=login' . $return);
        }

        // Invalid idp in request, send back to login landing
        $eid = isset($_GET['idp'])
            ? $_GET['idp']
            : (isset($_COOKIE['shib-entity-id']) ? $_COOKIE['shib-entity-id'] : null);
        if (!isset($eid) || !self::getInstitutionByEntityId($eid)) {
            self::log('failed to look up entity id, redirect', [
                'eid' => $eid,
                'url' => $service . '/index.php?option=' . $com_user . '&view=login' . $return,
            ]);
            App::redirect(
                $service . '/index.php?option=' . $com_user . '&view=login' . $return,
            );
        }

        // We're about to do at least a few redirects, some of which are out of our
        // control, so save a bit of state for when we get back
        //
        // We don't use the session store because we'd like it to outlive the
        // session so we can suggest this idp next time
        if (isset($_GET['idp'])) {
            setcookie('shib-entity-id', $_GET['idp'], time() + 60 * 60 * 24, '/');
        }
        // The redirect below carries no query string, so the administrator's login() reads
        // the return page from this cookie. Scoped to the administrator's path. Without a
        // return page, drop the cookie of an earlier, unfinished attempt.
        if (App::isAdmin()) {
            if (($returnValue = self::returnValue($view->get('return'))) !== '') {
                setcookie('shib-return', $returnValue, 0, self::adminCookiePath(), '', false, true);
            } elseif (isset($_COOKIE['shib-return'])) {
                setcookie('shib-return', '', time() - 3600, self::adminCookiePath());
            }
        }
        // Send the request to mod_shib.
        //
        // This path should be set up in your configuration something like this:
        //
        // <Location /login/shibboleth>
        //  AuthType shibboleth
        //  ShibRequestSetting requireSession 1
        //  Require valid-user
        //  RewriteRule (.*) /index.php?option=com_users&authenticator=shibboleth&task=user.login [L]
        // </Location>
        //
        // mod_shib protects the path, and in doing so it looks at your SessionInitiators.
        // in shibobleth2.xml. ithis is what we use:
        //
        // <SessionInitiator type="Chaining" Location="/login/shibboleth" isDefault="true" id="Login">
        //  <SessionInitiator type="SAML2" template="bindingTemplate.html"/>
        //  <SessionInitiator type="Shib1"/>
        //  <SessionInitiator type="SAMLDS" URL="https://dev06.hubzero.org/login?authenticator=shibboleth&amp;wayf"/>
        // </SessionInitiator>
        //
        // The important part here is the SAMLDS line pointing mod_shib right back
        // here, but with &wayf in the query string. We look for that a little bit
        // above here and feed the appropriate entity-id back to mod_shib with
        // another redirect. I wouldn't be at all surprised if there is a cleaner
        // way to communicate this that avoids the network hop. Pull request, pls
        //
        // (if you are only using one ID provider you can avoid configuring
        // SessionInitiators at all and just define that service like:
        //
        //  <SSO entityID="https://idp.testshib.org/idp/shibboleth">
        //  SAML2 SAML1
        // </SSO>
        //
        // in which case mod_shib will not need to do discovery, having only one
        // option.
        //
        // Either way, the rewrite directs us back here to our login() method
        // where we can extract info about the authn from mod_shib
        self::log('passing through to shibd');
        self::log('session', $_SESSION);
        App::redirect($service . '/login/shibboleth');
    }

    /**
     * This method should handle any authentication and report back to the subject
     *
     * @access  public
     * @param   array<mixed>    $credentials  Array holding the user credentials
     * @param   array<mixed>    $options      Array of extra options
     * @param   \Hubzero\Auth\Response   $response     Authentication response object
     *
     * @return  void
     */
    public function onAuthenticate($credentials, $options, &$response)
    {
        $this->onUserAuthenticate($credentials, $options, $response);
    }

    /**
     * This method should handle any authentication and report back to the subject
     *
     * @access  public
     * @param   array<mixed>    $credentials  Array holding the user credentials
     * @param   array<mixed>    $options      Array of extra options
     * @param   \Hubzero\Auth\Response   $response     Authentication response object
     * @since   1.5
     *
     * @return  void
     */
    public function onUserAuthenticate($credentials, $options, &$response)
    {
        // eppn is eduPersonPrincipalName and is the absolute lowest common
        // denominator for InCommon attribute exchanges. We can't really do
        // anything without it
        if (isset($options['shibboleth']['eppn'])) {
            self::log('auth with', $options['shibboleth']);
            // Only create a link when the caller allows registration: the administrator's
            // com_login passes autoregister=false, and the frontend does not set it
            $autoregister = !isset($options['autoregister']) || $options['autoregister'];
            $method = ($autoregister && Component::params('com_members')->get('allowUserRegistration', false))
                ? 'findOrCreate'
                : 'find';
            $hzal = \Hubzero\Auth\Link::$method(
                'authentication',
                'shibboleth',
                $options['shibboleth']['idp'],
                $options['shibboleth']['eppn'],
            );

            if ($hzal === false) {
                $response->status = \Hubzero\Auth\Status::FAILURE;
                $response->error_message = 'Unknown user and new user registration is not permitted.';
                return;
            }

            $hzal->email = isset($options['shibboleth']['email']) ? $options['shibboleth']['email'] : null;

            self::log('hzal', $hzal);
            $response->auth_link = $hzal;
            $response->type = 'shibboleth';
            $response->status = \Hubzero\Auth\Status::SUCCESS;
            $response->fullname = isset($options['shibboleth']['displayName'])
                ? ucwords(strtolower($options['shibboleth']['displayName']))
                : $options['shibboleth']['username'];

            if ($hzal->user_id) {
                // @TODO: try to detect invalid links before getting here, so some meaningful message
                // can be presented to the user
                // These values could be undefined if the account link setup in table jos_auth_link points
                // to a deleted or inexistent account
                // Possible causes:  ldap failure causing an account to be incompletely setup, Shibboleth missing
                // attributes needed for account creation, or interrupted account creation
                $user = User::getInstance($hzal->user_id); // Bring this in line with the rest of the system
                if ($user->username == '') {
                    self::log(
                        'INTEGRITY ERROR username not set;  account link setup in table jos_auth_link could '
                        . 'point to an invalid account',
                    );
                    $response->username = $options['shibboleth']['username'];
                } else {
                    self::log('username', $user->username);
                    $response->username = $user->username;
                }
                if ($user->email == '') {
                    self::log(
                        'INTEGRITY ERROR email not set;  account link setup in table jos_auth_link'
                        . ' could point to an invalid account',
                    );
                    $response->email    = $options['shibboleth']['email'];
                } else {
                    self::log('email', $user->email);
                    $response->email    = $user->email;
                }
                if ($user->name == '') {
                    self::log(
                        'INTEGRITY ERROR name not set;  account link setup in table jos_auth_link'
                        . ' could point to an invalid account',
                    );
                    $response->fullname = $options['shibboleth']['displayName'];
                } else {
                    self::log('name', $user->name);
                    $response->fullname = $user->name;
                }
            } else {
                $response->username = '-' . $hzal->id; // The Open Group Base Specifications Issue 6, Section 3.426
                $response->email    = $response->username . '@invalid'; // RFC2606, section 2

                // Also set a suggested username for their hub account
                App::get('session')->set('auth_link.tmp_username', $options['shibboleth']['username']);
            }

            $hzal->update();

            // If we have a real user, drop the authenticator cookie
            if (isset($user) && $user->get('id')) {
                // Set cookie with login preference info
                $prefs = [
                    'user_id'       => $user->get('id'),
                    'user_img'      => $user->picture(0, false),
                    'authenticator' => 'shibboleth',
                ];
                self::log('auth cookie', $prefs);

                $namespace = 'authenticator';
                $lifetime  = time() + 365 * 24 * 60 * 60;

                \Hubzero\Utility\Cookie::bake($namespace, $lifetime, $prefs);
            }
        } else {
            self::log('missing eppn in options, return failure', $options);
            $response->status = \Hubzero\Auth\Status::FAILURE;
            $response->error_message = 'An error occurred verifying your credentials.';
        }
    }

    /**
     * @access  public
     * @param   array<mixed>  $options
     * @return  void
     */
    public function link($options = [])
    {
        self::log('do link', $options);

        $account = Route::url('index.php?option=com_members&id=' . User::get('id') . '&active=account');
        $failed  = 'There was an error linking your account, please try again later.';

        // Only the sign-in login() put in this member's session when they came
        // back from the IdP, and only once. Never one named in the request or by
        // the shib-session cookie: either can be another person's.
        $session = App::get('session');
        $key     = $session->get('shibboleth.link');
        $session->clear('shibboleth.link');

        $status = [];
        if ($key) {
            $status = self::storedSession($key, true);
        }

        if (empty($status['eppn']) || empty($status['idp'])) {
            self::log('link failed, no sign-in from the IdP, redir');
            App::redirect($account, $failed, 'error');
        }

        self::log('link', $status);
        $username = $status['eppn'];

        $hzal = \Hubzero\Auth\Link::findOrCreate('authentication', 'shibboleth', $status['idp'], $username);

        // findOrCreate() is false when the domain cannot be found or created,
        // or the link row cannot be saved
        if (!$hzal) {
            Log::error(sprintf(
                'Hubzero\Auth\Link::findOrCreate("authentication", "shibboleth", %s, %s) returned false',
                $status['idp'],
                $username,
            ));
            App::redirect($account, $failed, 'error');
        }

        // A row with no account behind it (an earlier login that never finished
        // registering) belongs to nobody, and the IdP has just vouched for this
        // member, so it is claimed. A row another account owns is refused.
        $owner = (int) $hzal->get('user_id');

        if ($owner && $owner != (int) User::get('id')) {
            self::log('already linked', [
                'domain'   => $hzal->get('auth_domain_id'),
                'username' => $username,
                'owner'    => $owner,
            ]);
            App::redirect($account, 'This account appears to already be linked to a hub account', 'error');
        }

        if (!$owner) {
            $hzal->set('user_id', User::get('id'));
            $hzal->set('email', $status['email'] ?? null);
            self::log('setting link', $hzal);

            if (!$hzal->update()) {
                Log::error(sprintf('Saving the link of %s to user %d failed', $username, User::get('id')));
                App::redirect($account, $failed, 'error');
            }
        }
    }
}
