<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

use Hubzero\Base\Client\Administrator;
use Hubzero\Base\Client\Site;
use Hubzero\Config\Registry;
use Hubzero\Database\Relational;
use Hubzero\Events\Dispatcher;
use Hubzero\Facades\Facade;
use Hubzero\Test\Stubs\TranslatorStub;
use Plugins\User\Hubzero\Hubzero as UserHubzero;

/**
 * The administrator application, with the database below and the stand-ins
 */
class ShibTestFixture
{
    public const IDP = 'https://idp.example.edu/idp/shibboleth';

    /**
     * @param   string  $client      'administrator' or 'site'
     * @param   array<string, mixed>  $shibboleth  Shibboleth plugin params that override the defaults
     * @return  ShibTestApplication
     */
    public static function boot($client = 'administrator', array $shibboleth = [])
    {
        $app = new ShibTestApplication();
        if ($client == 'site') {
            $app['client'] = new Site();
        } else {
            $app['client'] = new Administrator();
        }
        $app['config'] = new Registry([
            'secret'          => 'test',
            'root_user'       => '',
            'session_handler' => 'none',
            'cachetime'       => 0,
        ]);
        $app['dispatcher']   = new Dispatcher();
        $app['language']     = new TranslatorStub();
        $app['session']      = new ShibTestSession();
        $app['notification'] = new ShibTestNotify();
        $app['router']       = new ShibTestRouter();
        $app['document']     = new ShibTestDocument();
        // Log::error() and friends: accepts any call, records nothing
        $app['log']          = new ShibTestDocument();
        $app['template']     = (object) [
            'template'  => 'kameleon',
            'path'      => PATH_CORE . '/templates/kameleon',
            'protected' => 1,
        ];
        $app['component'] = new ShibTestComponents([
            'com_members' => ['allowUserRegistration' => 1, 'guest_usergroup' => 1, 'new_usertype' => 2],
        ]);
        $app['plugin'] = new ShibTestPlugins([
            'authentication' => [
                'shibboleth' => array_merge([
                    'admin_login'   => 1,
                    'site_login'    => 1,
                    'debug_enabled' => 0,
                    // Stored JSON-encoded inside the params, as the plugin's admin form saves it
                    'institutions'  => json_encode(['activeIdps' => [
                        ['entity_id' => self::IDP, 'label' => 'Example University', 'host' => 'example.edu'],
                    ]]),
                ], $shibboleth),
            ],
            'user' => [
                'hubzero' => [],
            ],
        ]);
        $app['db']   = ShibTestSchema::create();
        Relational::setDefaultConnection($app['db']);
        $app['user'] = function ($app) {
            return new \Hubzero\User\Manager($app);
        };
        $app['auth'] = function ($app) {
            return new \Hubzero\Auth\Manager($app);
        };

        Facade::setApplication($app);
        // The administrator has this alias; core/bootstrap/Cli/aliases.php does not
        Facade::createAliases(['Notify' => \Hubzero\Facades\Notify::class]);

        // What Plugin::import('user') does in the application
        $app['dispatcher']->addListener(
            new UserHubzero($app['dispatcher'], ['type' => 'user', 'name' => 'hubzero', 'params' => '{}']),
        );

        return $app;
    }
}
