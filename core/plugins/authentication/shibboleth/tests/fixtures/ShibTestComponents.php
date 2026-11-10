<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

use Hubzero\Config\Registry;

/**
 * Every component enabled, with the params given
 */
class ShibTestComponents
{
    /**
     * @var  array<string, array<string, mixed>>
     */
    private $params;

    /**
     * @param   array<string, array<string, mixed>>  $params  Params by component
     */
    public function __construct(array $params)
    {
        $this->params = $params;
    }

    /**
     * @param   string  $option
     * @param   bool    $strict
     * @return  Registry
     */
    public function params($option, $strict = false)
    {
        return new Registry($this->params[$option] ?? []);
    }

    /**
     * @param   string  $option
     * @param   bool    $strict
     * @return  bool
     */
    public function isEnabled($option, $strict = false)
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
