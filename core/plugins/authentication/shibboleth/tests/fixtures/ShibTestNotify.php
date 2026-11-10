<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

/**
 * Records what Notify:: would have shown
 */
class ShibTestNotify
{
    /**
     * @var  array<int, string>
     */
    public $warnings = [];

    /**
     * @var  array<int, string>
     */
    public $errors = [];

    /**
     * @param   string  $message
     * @return  void
     */
    public function warning($message)
    {
        $this->warnings[] = $message;
    }

    /**
     * @param   string  $message
     * @return  void
     */
    public function error($message)
    {
        $this->errors[] = $message;
    }

    /**
     * @param   string        $name
     * @param   array<mixed>  $arguments
     * @return  void
     */
    public function __call($name, $arguments) {}
}
