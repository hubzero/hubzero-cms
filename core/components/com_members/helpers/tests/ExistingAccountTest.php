<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Members\Helpers\Tests;

use Components\Members\Helpers\ExistingAccount;
use Components\Members\Helpers\Tests\Fixtures\ExistingAccountTestComponents;
use Components\Members\Helpers\Tests\Fixtures\ExistingAccountTestGuest;
use Components\Members\Helpers\Tests\Fixtures\ExistingAccountTestPlugins;
use Components\Members\Helpers\Tests\Fixtures\ExistingAccountTestRouter;
use Components\Members\Site\Router;
use Hubzero\Base\Application;
use Hubzero\Base\Client\Site;
use Hubzero\Config\Registry;
use Hubzero\Database\Drivers\Sqlite\SqliteDriver;
use Hubzero\Database\Relational;
use Hubzero\Events\Dispatcher;
use Hubzero\Facades\Facade;
use Hubzero\Http\Request;
use Hubzero\Test\Stubs\TranslatorStub;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The Update Account form's pointer from a third-party login to the
 * account its owner already has
 *
 * Separate processes, because each test replaces the application the facades use.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ExistingAccountTest extends TestCase
{
    /**
     * The auth domain of the login in these tests
     */
    private const DOMAIN = 5;

    /**
     * @var  ExistingAccountTestRouter
     */
    private $router;

    /**
     * @return  void
     */
    protected function setUp(): void
    {
        foreach (glob(__DIR__ . '/fixtures/*.php') ?: [] as $file) {
            require_once $file;
        }

        $this->boot(0);
    }

    /**
     * @param   int  $allowDuplicateEmails  com_members' allow_duplicate_emails
     * @return  void
     */
    private function boot($allowDuplicateEmails)
    {
        $this->router = new ExistingAccountTestRouter();

        $app = new Application();
        $app['client']     = new Site();
        $app['config']     = new Registry(['secret' => 'test', 'cachetime' => 0]);
        $app['dispatcher'] = new Dispatcher();
        $app['language']   = new TranslatorStub();
        $app['router']     = $this->router;
        $app['user']       = new ExistingAccountTestGuest();
        $app['request']    = new Request();
        $app['component']  = new ExistingAccountTestComponents([
            'com_members' => ['allow_duplicate_emails' => $allowDuplicateEmails],
        ]);
        $app['plugin'] = new ExistingAccountTestPlugins([
            'named'   => ['display_name' => 'Example University'],
            'unnamed' => [],
        ]);
        $app['db'] = self::database();

        Facade::setApplication($app);
        Relational::setDefaultConnection($app['db']);
    }

    /**
     * @return  SqliteDriver
     */
    private static function database()
    {
        $db = new SqliteDriver([
            'database' => ':memory:',
            'prefix'   => 'jos_',
            'user'     => '',
            'password' => '',
        ]);

        $statements = [
            'CREATE TABLE jos_users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, email TEXT,
                block INTEGER DEFAULT 0, activation INTEGER DEFAULT 1)',
            'CREATE TABLE jos_auth_link (id INTEGER PRIMARY KEY, auth_domain_id INTEGER, username TEXT,
                email TEXT, password TEXT, params TEXT, user_id INTEGER DEFAULT NULL, linked_on TEXT)',
            // 300 is the session's placeholder account; 103 never confirmed its address;
            // 104 already has a link with this provider
            "INSERT INTO jos_users (id, name, username, email, block, activation) VALUES
                (100, 'A Member', 'member1', 'member1@example.edu', 0, 1),
                (101, 'A Blocked Member', 'blocked1', 'blocked1@example.edu', 1, 1),
                (103, 'Unconfirmed', 'unconf1', 'unconf1@example.edu', 0, -4242),
                (104, 'Linked', 'linked1', 'linked1@example.edu', 0, 1),
                (300, 'Someone New', '-12', '-12@invalid', 0, 1)",
            "INSERT INTO jos_auth_link (id, auth_domain_id, username, email, user_id) VALUES
                (7, " . self::DOMAIN . ", 'other-identity', 'linked1@example.edu', 104),
                (12, " . self::DOMAIN . ", 'new-identity', 'member1@example.edu', 300)",
        ];

        // A statement that fails throws
        foreach ($statements as $sql) {
            $db->setQuery($sql);
            $db->query();
        }

        return $db;
    }

    /**
     * @return  void
     */
    public function testTheProvidersAddressMatchesTheAccountThatHasIt(): void
    {
        $this->assertTrue(ExistingAccount::matches('member1@example.edu', 300, self::DOMAIN));
    }

    /**
     * @return  void
     */
    public function testTheAccountItselfIsNotAMatch(): void
    {
        $this->assertFalse(ExistingAccount::matches('member1@example.edu', 100, self::DOMAIN));
    }

    /**
     * @return  void
     */
    public function testABlockedAccountIsNotAMatch(): void
    {
        $this->assertFalse(ExistingAccount::matches('blocked1@example.edu', 300, self::DOMAIN));
    }

    /**
     * Anyone can register an address without confirming it; that account may
     * not belong to the person this login asserts the address for
     *
     * @return  void
     */
    public function testAnUnconfirmedAccountIsNotAMatch(): void
    {
        $this->assertFalse(ExistingAccount::matches('unconf1@example.edu', 300, self::DOMAIN));
    }

    /**
     * Account settings only offers providers the account has not linked, so
     * "link it there" would send the person to a choice that is not listed
     *
     * @return  void
     */
    public function testAnAccountAlreadyLinkedWithThisProviderIsNotAMatch(): void
    {
        $this->assertFalse(ExistingAccount::matches('linked1@example.edu', 300, self::DOMAIN));
        $this->assertTrue(ExistingAccount::matches('linked1@example.edu', 300, self::DOMAIN + 1));
    }

    /**
     * @return  void
     */
    public function testAnUnknownAddressIsNotAMatch(): void
    {
        $this->assertFalse(ExistingAccount::matches('stranger@example.edu', 300, self::DOMAIN));
    }

    /**
     * ORCID sends no address; placeholders carry "-N@invalid"
     *
     * @return  void
     */
    public function testNoAddressOrAPlaceholderAddressIsNotAMatch(): void
    {
        $this->assertFalse(ExistingAccount::matches('', 300, self::DOMAIN));
        $this->assertFalse(ExistingAccount::matches(null, 300, self::DOMAIN));
        $this->assertFalse(ExistingAccount::matches('-12@invalid', 100, self::DOMAIN));
    }

    /**
     * With duplicates allowed, the form does not say whether an address is in
     * use, and the notice must not say it either
     *
     * @return  void
     */
    public function testNothingMatchesWhenDuplicateAddressesAreAllowed(): void
    {
        $this->boot(1);
        $this->assertFalse(ExistingAccount::matches('member1@example.edu', 300, self::DOMAIN));

        $this->boot(2);
        $this->assertTrue(ExistingAccount::matches('member1@example.edu', 300, self::DOMAIN));
    }

    /**
     * Log out (naming the provider), sign in, then Account settings, and
     * nothing in between that the sign-in page would refuse as a return
     *
     * @return  void
     */
    public function testSignInUrlLogsOutThenSignsInThenOpensAccountSettings(): void
    {
        $logout = ExistingAccount::signInUrl('shibboleth');
        parse_str((string) parse_url($logout, PHP_URL_QUERY), $query);
        $this->assertSame('com_users', $query['option']);
        $this->assertSame('logout', $query['task']);
        $this->assertSame('shibboleth', $query['authenticator']);

        $login = (string) base64_decode((string) $query['return'], true);
        parse_str((string) parse_url($login, PHP_URL_QUERY), $query);
        $this->assertSame('com_users', $query['option']);
        $this->assertSame('login', $query['view']);

        $account = (string) base64_decode((string) $query['return'], true);
        parse_str((string) parse_url($account, PHP_URL_QUERY), $query);
        $this->assertSame('com_members', $query['option']);
        $this->assertSame('myaccount', $query['task']);
        $this->assertSame('account', $query['active']);

        // The rule com_users\Controllers\Auth::displayTask() drops returns by
        $path   = (string) parse_url($account, PHP_URL_PATH);
        $rquery = (string) parse_url($account, PHP_URL_QUERY);
        $this->assertDoesNotMatchRegularExpression('#^/?(login|register)/?$#i', $path);
        $namesLoginView = preg_match('#(^|&)view=(login|register)(&|$)#i', $rquery);
        $this->assertFalse($namesLoginView && !preg_match('#(^|&)task=#i', $rquery));
    }

    /**
     * Base64 "+" and "/" must survive the query string
     *
     * @return  void
     */
    public function testSignInUrlEncodesTheNestedReturns(): void
    {
        $logout = ExistingAccount::signInUrl('a+b');
        $this->assertStringContainsString('authenticator=a%2Bb', $logout);
        $this->assertDoesNotMatchRegularExpression('#return=[^&]*[+/=]#', $logout);
    }

    /**
     * What signInUrl() appends to the routed myaccount URL, checked against
     * the members router itself: task=myaccount&active=account would build
     * /members/account/myaccount, which parses as the member "account"
     *
     * @return  void
     */
    public function testTheMembersRouterReadsTheAccountSettingsPath(): void
    {
        $router = new Router();

        $query = ['task' => 'myaccount'];
        $this->assertSame(['myaccount'], $router->build($query));

        $query = ['task' => 'myaccount', 'active' => 'account'];
        $this->assertSame(['account', 'myaccount'], $router->build($query));

        $segments = ['myaccount', 'account'];
        $vars = $router->parse($segments);
        $this->assertSame('account', $vars['active']);
        $this->assertArrayNotHasKey('id', $vars);
    }

    /**
     * On a hub with SEF URLs the section is appended to /members/myaccount
     *
     * @return  void
     */
    public function testSignInUrlEndsAtTheAccountSettingsPathOnSefHubs(): void
    {
        $this->router->sef = [
            'index.php?option=com_members&task=myaccount' => '/members/myaccount',
        ];

        parse_str((string) parse_url(ExistingAccount::signInUrl('shibboleth'), PHP_URL_QUERY), $query);
        $login = (string) base64_decode((string) $query['return'], true);
        parse_str((string) parse_url($login, PHP_URL_QUERY), $query);

        $this->assertSame('/members/myaccount/account', base64_decode((string) $query['return'], true));
    }

    /**
     * @return  void
     */
    public function testProviderNameComesFromTheDisplayNameParam(): void
    {
        $this->assertSame('Example University', ExistingAccount::providerName('named'));
    }

    /**
     * @return  void
     */
    public function testProviderNameFallsBackToThePluginName(): void
    {
        $this->assertSame('Unnamed', ExistingAccount::providerName('unnamed'));
    }
}
