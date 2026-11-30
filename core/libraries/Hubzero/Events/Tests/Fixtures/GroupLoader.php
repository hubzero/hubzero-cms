<?php

/**
 * @package    framework
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Events\Tests\Fixtures;

use Hubzero\Events\LoaderInterface;

/**
 * Loads the group "pings" as the plugin loader does: a new object every time
 */
class GroupLoader implements LoaderInterface
{
    /**
     * @return  string
     */
    public function getName()
    {
        return 'test';
    }

    /**
     * @param   string  $group
     * @return  array<int, object>
     */
    public function loadListeners($group)
    {
        if ($group !== 'pings') {
            return [];
        }
        return [new CountingListener()];
    }
}
