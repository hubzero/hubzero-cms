<?php

/**
 * @package    framework
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Events\Tests\Fixtures;

/**
 * A plugin-like listener that says which object answered
 */
class CountingListener
{
    /**
     * @var  int
     */
    private static $made = 0;

    /**
     * @var  int
     */
    private $number;

    public function __construct()
    {
        $this->number = ++self::$made;
    }

    /**
     * @return  int
     */
    public function onPing()
    {
        return $this->number;
    }
}
