<?php

/**
 * @package    framework
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Utility\Tests;

use Hubzero\Test\Basic;
use Hubzero\Utility\Date;

/**
 * Date utility test
 */
class DateTest extends Basic
{
    /**
     * Tests that ignoring daylight saving uses the zone's standard offset
     *
     * UTC and zones that are not whole hours from it used to throw
     * "DateTimeZone::__construct(): Unknown or bad timezone".
     *
     * @return  void
     **/
    public function testToTimeZoneIgnoringDst()
    {
        $tests = array(
            'UTC'              => '2026-07-01 12:00',
            'America/New_York' => '2026-07-01 07:00',
            'America/St_Johns' => '2026-07-01 08:30',
            'Europe/Paris'     => '2026-07-01 13:00',
            'Asia/Kolkata'     => '2026-07-01 17:30',
            'Asia/Kathmandu'   => '2026-07-01 17:45'
        );

        foreach ($tests as $zone => $expected) {
            $date = new Date('2026-07-01 12:00:00');

            $this->assertEquals($expected, $date->toTimeZone($zone, 'Y-m-d H:i', true), $zone);
        }
    }

    /**
     * Tests that daylight saving still applies when it is not ignored
     *
     * @return  void
     **/
    public function testToTimeZoneWithDst()
    {
        $date = new Date('2026-07-01 12:00:00');

        $this->assertEquals('2026-07-01 08:00', $date->toTimeZone('America/New_York', 'Y-m-d H:i'));
    }
}
