<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Members\Helpers\Tests\Fixtures;

/**
 * A guest, for the members router's /members/myaccount branch
 */
class ExistingAccountTestGuest
{
    /**
     * @return  bool
     */
    public function isGuest()
    {
        return true;
    }

    /**
     * @param   string        $name
     * @param   array<mixed>  $arguments
     * @return  null
     */
    public function __call($name, $arguments)
    {
        return null;
    }
}
