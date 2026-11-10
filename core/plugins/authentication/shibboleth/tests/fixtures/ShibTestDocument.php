<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

/**
 * Collects the assets onRenderOption() attaches
 */
class ShibTestDocument
{
    /**
     * @param   string        $name
     * @param   array<mixed>  $arguments
     * @return  self
     */
    public function __call($name, $arguments)
    {
        return $this;
    }
}
