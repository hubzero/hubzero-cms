<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Pucas\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Plugins\Authentication\Pucas\Tests\Fixtures\PucasTestComponents;
use Plugins\Authentication\Pucas\Tests\Fixtures\PucasTestFixture;
use Plugins\Authentication\Pucas\Tests\Fixtures\PucasTestPlugin;

/**
 * How PUCAS logins and account linking find, create and claim auth_link rows
 *
 * A row with no user_id used to block linking its career account for good:
 * link() refused it as "already linked", and administrator logins kept making
 * such rows. Runs the plugin's lookups against an SQLite database; phpCAS is
 * not involved.
 *
 * Separate processes, because each test replaces the application the facades use.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PucasLinkTest extends TestCase
{
    /**
     * @var  \Hubzero\Database\Driver
     */
    private $db;

    /**
     * Login options the administrator's com_login passes
     *
     * @var  array<string, mixed>
     */
    private $admin = ['authenticator' => 'pucas', 'autoregister' => false, 'action' => 'core.login.admin'];

    /**
     * Login options the frontend passes
     *
     * @var  array<string, mixed>
     */
    private $site = ['authenticator' => 'pucas', 'action' => 'core.login.site'];

    /**
     * @return  void
     */
    protected function setUp(): void
    {
        foreach (glob(__DIR__ . '/fixtures/*.php') ?: [] as $file) {
            require_once $file;
        }
    }

    /**
     * @param   string  $client  'administrator' or 'site'
     * @return  PucasTestPlugin
     */
    private function plugin($client = 'administrator')
    {
        $app = PucasTestFixture::boot($client);
        $this->db = $app['db'];
        return PucasTestFixture::plugin($app);
    }

    /**
     * @return  int
     */
    private function linkCount()
    {
        $this->db->setQuery('SELECT COUNT(*) FROM jos_auth_link');
        return (int) $this->db->loadResult();
    }

    /**
     * @param   string  $username
     * @return  int|null
     */
    private function owner($username)
    {
        $this->db->setQuery("SELECT user_id FROM jos_auth_link WHERE username = '" . $username . "'");
        $owner = $this->db->loadResult();
        if ($owner === null) {
            return null;
        }
        return (int) $owner;
    }

    /**
     * @return  void
     */
    public function testAdminLoginFindsAnOwnedLink(): void
    {
        $hzal = $this->plugin()->findLink('owned', $this->admin);

        $this->assertNotFalse($hzal);
        $this->assertSame(100, (int) $hzal->get('user_id'));
    }

    /**
     * The case that left row after row behind: registration is allowed on the
     * frontend, but an administrator login must not create a row
     *
     * @return  void
     */
    public function testAdminLoginOfAnUnknownCareerAccountCreatesNoLink(): void
    {
        $plugin = $this->plugin();
        $before = $this->linkCount();

        $this->assertFalse($plugin->findLink('stranger', $this->admin));
        $this->assertSame($before, $this->linkCount());
    }

    /**
     * @return  void
     */
    public function testAdminLoginFindsAnOrphanLinkWithoutAddingOne(): void
    {
        $plugin = $this->plugin();
        $before = $this->linkCount();

        $hzal = $plugin->findLink('orphan', $this->admin);

        $this->assertNotFalse($hzal);
        $this->assertSame(2, (int) $hzal->get('id'));
        $this->assertSame($before, $this->linkCount());
    }

    /**
     * With registration on, an account named after its career account, with
     * its purdue.edu address, could already log in to the administrator
     * without a link
     *
     * @return  void
     */
    public function testAdminLoginStillCreatesALinkForAMatchingAccount(): void
    {
        $plugin = $this->plugin();
        $before = $this->linkCount();

        $hzal = $plugin->findLink('match1', $this->admin);

        $this->assertNotFalse($hzal);
        $this->assertSame($before + 1, $this->linkCount());
    }

    /**
     * @return  void
     */
    public function testConfirmedAccountMatchesItsCareerAccount(): void
    {
        $this->plugin();

        $user = PucasTestPlugin::matchingAccount('match1');

        $this->assertNotNull($user);
        $this->assertSame(102, (int) $user->get('id'));
    }

    /**
     * Anyone can register a career account's name with its purdue.edu address;
     * until the address is confirmed, the CAS login must not land there
     *
     * @return  void
     */
    public function testUnconfirmedAccountDoesNotMatchItsCareerAccount(): void
    {
        $this->plugin();

        $this->assertNull(PucasTestPlugin::matchingAccount('squat1'));
    }

    /**
     * @return  void
     */
    public function testAdminLoginCreatesNoLinkForAnUnconfirmedAccount(): void
    {
        $plugin = $this->plugin();
        $before = $this->linkCount();

        $this->assertFalse($plugin->findLink('squat1', $this->admin));
        $this->assertSame($before, $this->linkCount());
    }

    /**
     * @return  void
     */
    public function testSiteLoginStillCreatesALink(): void
    {
        $plugin = $this->plugin('site');
        $before = $this->linkCount();

        $hzal = $plugin->findLink('stranger', $this->site);

        $this->assertNotFalse($hzal);
        $this->assertSame($before + 1, $this->linkCount());
    }

    /**
     * @return  void
     */
    public function testSiteLoginCreatesNoLinkWhenRegistrationIsOff(): void
    {
        $app = PucasTestFixture::boot('site');
        $app['component'] = new PucasTestComponents(['com_members' => ['allowUserRegistration' => 0]]);
        $this->db = $app['db'];
        $before = $this->linkCount();

        $this->assertFalse(PucasTestFixture::plugin($app)->findLink('stranger', $this->site));
        $this->assertSame($before, $this->linkCount());
    }

    /**
     * With registration off, a matching account without a link was never let
     * in, on either side
     *
     * @return  void
     */
    public function testMatchingAccountGetsNoLinkWhenRegistrationIsOff(): void
    {
        foreach (['administrator' => $this->admin, 'site' => $this->site] as $client => $options) {
            $app = PucasTestFixture::boot($client);
            $app['component'] = new PucasTestComponents(['com_members' => ['allowUserRegistration' => 0]]);
            $this->db = $app['db'];
            $before = $this->linkCount();

            $this->assertFalse(PucasTestFixture::plugin($app)->findLink('match1', $options), $client);
            $this->assertSame($before, $this->linkCount(), $client);
        }
    }

    /**
     * @return  void
     */
    public function testLinkingClaimsAnOrphanLink(): void
    {
        $plugin = $this->plugin('site');

        $this->assertSame('linked', $plugin->claimLink('orphan', 101, 'orphan@purdue.edu'));
        $this->assertSame(101, $this->owner('orphan'));
    }

    /**
     * Rows written while user_id defaulted to 0 belong to nobody as well
     *
     * @return  void
     */
    public function testLinkingClaimsALinkOwnedByUserZero(): void
    {
        $plugin = $this->plugin('site');

        $this->assertSame('linked', $plugin->claimLink('orphan0', 101, null));
        $this->assertSame(101, $this->owner('orphan0'));
    }

    /**
     * @return  void
     */
    public function testRelinkingYourOwnCareerAccountIsNotAnError(): void
    {
        $plugin = $this->plugin('site');
        $before = $this->linkCount();

        $this->assertSame('linked', $plugin->claimLink('owned', 100, 'owned@purdue.edu'));
        $this->assertSame(100, $this->owner('owned'));
        $this->assertSame($before, $this->linkCount());
    }

    /**
     * @return  void
     */
    public function testLinkingSomeoneElsesCareerAccountIsRefused(): void
    {
        $plugin = $this->plugin('site');

        $this->assertSame('taken', $plugin->claimLink('members', 100, 'members@purdue.edu'));
        $this->assertSame(101, $this->owner('members'));
    }

    /**
     * @return  void
     */
    public function testLinkingANewCareerAccountCreatesTheLink(): void
    {
        $plugin = $this->plugin('site');
        $before = $this->linkCount();

        $this->assertSame('linked', $plugin->claimLink('newcomer', 101, 'newcomer@purdue.edu'));
        $this->assertSame(101, $this->owner('newcomer'));
        $this->assertSame($before + 1, $this->linkCount());
    }
}
