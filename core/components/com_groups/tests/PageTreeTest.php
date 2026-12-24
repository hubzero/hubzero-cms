<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Tests;

use Components\Groups\Models\Page\Tree;
use Hubzero\Test\Basic;

/**
 * Tests for the order and nesting of a group's pages
 */
class PageTreeTest extends Basic
{
    /**
     * Pages 1 (with 2, which has 3, and 4) and 5
     *
     * @var  array<int, int>
     */
    private const PARENTS = [1 => 0, 2 => 1, 3 => 2, 4 => 1, 5 => 0];

    /**
     * Every page gets a depth and a left and right number around its own pages'
     *
     * @return  void
     */
    public function testArrangeNumbersNestedPages()
    {
        $this->assertSame([
            1 => ['parent' => 0, 'depth' => 0, 'lft' => 1, 'rgt' => 8],
            2 => ['parent' => 1, 'depth' => 1, 'lft' => 2, 'rgt' => 5],
            3 => ['parent' => 2, 'depth' => 2, 'lft' => 3, 'rgt' => 4],
            4 => ['parent' => 1, 'depth' => 1, 'lft' => 6, 'rgt' => 7],
            5 => ['parent' => 0, 'depth' => 0, 'lft' => 9, 'rgt' => 10],
        ], Tree::arrange(self::PARENTS));
    }

    /**
     * Pages under the same one are in the order given, wherever it is itself
     *
     * @return  void
     */
    public function testArrangeKeepsOrderOfSiblings()
    {
        $this->assertSame([5, 1, 4, 2, 3], array_keys(Tree::arrange([3 => 2, 5 => 0, 4 => 1, 2 => 1, 1 => 0])));
    }

    /**
     * A page whose parent was deleted, or that is its own ancestor, still gets
     * a place of its own, and keeps the parent it says it has
     *
     * @return  void
     */
    public function testArrangePlacesPagesWithoutUsableParent()
    {
        $places = Tree::arrange([1 => 0, 2 => 99, 3 => 4, 4 => 3]);

        $this->assertSame([1, 2, 3, 4], array_keys($places));
        $this->assertSame(['parent' => 99, 'depth' => 0, 'lft' => 3, 'rgt' => 4], $places[2]);
        $this->assertSame(['parent' => 4, 'depth' => 0, 'lft' => 5, 'rgt' => 8], $places[3]);

        $numbers = array_merge(array_column($places, 'lft'), array_column($places, 'rgt'));
        sort($numbers);
        $this->assertSame(range(1, 8), $numbers);
    }

    /**
     * Descendants are found at any depth, and a loop does not keep it going
     *
     * @return  void
     */
    public function testDescendants()
    {
        $this->assertSame([2, 4, 3], Tree::descendants(self::PARENTS, 1));
        $this->assertSame([], Tree::descendants(self::PARENTS, 5));
        $this->assertSame([2], Tree::descendants([1 => 2, 2 => 1], 1));
    }

    /**
     * Loops are found wherever they are
     *
     * @return  void
     */
    public function testHasLoop()
    {
        $this->assertFalse(Tree::hasLoop([]));
        $this->assertFalse(Tree::hasLoop(self::PARENTS));
        $this->assertFalse(Tree::hasLoop([1 => 99]));
        $this->assertTrue(Tree::hasLoop([1 => 1]));
        $this->assertTrue(Tree::hasLoop([1 => 0, 2 => 3, 3 => 4, 4 => 2]));
    }

    /**
     * A page that moves goes last among its new siblings, with its own pages
     *
     * @return  void
     */
    public function testMove()
    {
        $places = Tree::arrange(Tree::move(self::PARENTS, 2, 5));

        $this->assertSame([1, 4, 5, 2, 3], array_keys($places));
        $this->assertSame(['parent' => 5, 'depth' => 1, 'lft' => 6, 'rgt' => 9], $places[2]);
        $this->assertSame(2, $places[3]['depth']);

        // Under one of its own pages it would be its own ancestor
        $this->assertTrue(Tree::hasLoop(Tree::move(self::PARENTS, 1, 3)));
    }

    /**
     * The pages under a deleted one take its place, all of them
     *
     * @return  void
     */
    public function testRemove()
    {
        $this->assertSame([2 => 0, 4 => 0, 3 => 2, 5 => 0], Tree::remove(self::PARENTS, 1));
        $this->assertSame([1 => 0, 3 => 1, 4 => 1, 5 => 0], Tree::remove(self::PARENTS, 2));
        $this->assertSame([1 => 0, 2 => 1, 3 => 2, 4 => 1], Tree::remove(self::PARENTS, 5));
    }
}
