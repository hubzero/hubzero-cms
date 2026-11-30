<?php

/**
 * @package    framework
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Events\Tests;

use Hubzero\Events\Dispatcher;
use Hubzero\Events\Tests\Fixtures\CountingListener;
use Hubzero\Events\Tests\Fixtures\GroupLoader;
use PHPUnit\Framework\TestCase;

/**
 * A grouped trigger loads the group's listeners, at most once, and not on top
 * of the same listeners registered on their own
 */
class DispatcherGroupTest extends TestCase
{
    /**
     * @return  Dispatcher
     */
    private function dispatcher()
    {
        $dispatcher = new Dispatcher();
        $dispatcher->addListenerLoader(new GroupLoader());

        return $dispatcher;
    }

    /**
     * @return  void
     */
    public function testAGroupedTriggerLoadsTheGroup(): void
    {
        $answers = $this->dispatcher()->trigger('pings.onPing');

        $this->assertCount(1, $answers);
    }

    /**
     * The group is loaded once, however often it is triggered
     *
     * @return  void
     */
    public function testTheGroupIsLoadedOnce(): void
    {
        $dispatcher = $this->dispatcher();
        $first = $dispatcher->trigger('pings.onPing');

        $this->assertSame($first, $dispatcher->trigger('pings.onPing'));
    }

    /**
     * What Plugin::import() followed by a grouped trigger does: the listener
     * registered on its own answers, and the group's fresh copy of it does not
     *
     * @return  void
     */
    public function testAListenerRegisteredOnItsOwnIsNotLoadedAgain(): void
    {
        $dispatcher = $this->dispatcher();
        $own = new CountingListener();
        $dispatcher->addListener($own);

        $answers = $dispatcher->trigger('pings.onPing');

        $this->assertSame([$own->onPing()], $answers);
    }
}
