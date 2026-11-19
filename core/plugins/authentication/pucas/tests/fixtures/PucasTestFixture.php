<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Pucas\Tests\Fixtures;

use Hubzero\Base\Application;
use Hubzero\Base\Client\Administrator;
use Hubzero\Base\Client\Site;
use Hubzero\Config\Registry;
use Hubzero\Database\Relational;
use Hubzero\Events\Dispatcher;
use Hubzero\Facades\Facade;
use Hubzero\Test\Stubs\TranslatorStub;

/**
 * The application, with the database below and the stand-ins
 */
class PucasTestFixture
{
    /**
     * @param   string  $client  'administrator' or 'site'
     * @return  Application
     */
    public static function boot($client = 'administrator')
    {
        $app = new Application();
        if ($client == 'site') {
            $app['client'] = new Site();
        } else {
            $app['client'] = new Administrator();
        }
        $app['config']     = new Registry(['secret' => 'test', 'cachetime' => 0]);
        $app['dispatcher'] = new Dispatcher();
        $app['language']   = new TranslatorStub();
        $app['component']  = new PucasTestComponents([
            'com_members' => ['allowUserRegistration' => 1],
        ]);
        $app['db'] = PucasTestSchema::create();
        Relational::setDefaultConnection($app['db']);

        Facade::setApplication($app);

        return $app;
    }

    /**
     * The plugin as the Guard constructs it
     *
     * @param   Application  $app
     * @return  PucasTestPlugin
     */
    public static function plugin($app)
    {
        return new PucasTestPlugin($app['dispatcher'], [
            'type'   => 'authentication',
            'name'   => 'pucas',
            'params' => '{"admin_login":1,"site_login":1}',
        ]);
    }
}
