<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Tests;

use Components\Groups\Helpers\Pages;
use Components\Groups\Models\Page\Category;
use Hubzero\Test\Basic;
use Hubzero\User\Group;

/**
 * Tests for the rules the site and the API share for a group's pages
 */
class PageRulesTest extends Basic
{
    /**
     * PHP and scripts wait for a page approver
     *
     * @return  void
     */
    public function testContentThatNeedsApproval()
    {
        $this->assertTrue(Pages::needsApproval('<p>Hi</p><?php echo 1; ?>'));
        $this->assertTrue(Pages::needsApproval('<?= 1 ?>'));
        $this->assertTrue(Pages::needsApproval('<script src="/a.js"></script>'));

        $this->assertFalse(Pages::needsApproval(''));
        $this->assertFalse(Pages::needsApproval('<p>A script, and 1 < 2 ?</p>'));
    }

    /**
     * A new page is members only unless anybody may join and see the group
     *
     * @return  void
     */
    public function testDefaultPrivacy()
    {
        $this->assertSame('default', Pages::defaultPrivacy($this->group(0, 0)));
        $this->assertSame('members', Pages::defaultPrivacy($this->group(1, 0)));
        $this->assertSame('members', Pages::defaultPrivacy($this->group(3, 0)));
        $this->assertSame('members', Pages::defaultPrivacy($this->group(0, 1)));
    }

    /**
     * Only hexadecimal digits are stored as a color, which goes into <style> blocks
     *
     * @return  void
     */
    public function testCategoryColor()
    {
        foreach (['fff', 'FF8800', '1a2b3c'] as $color) {
            $this->assertTrue(Category::isColor($color), $color);
        }

        foreach (['', '#fff', 'ff', '1234567', 'red', "fff\n", 'fff;}', null, ['fff']] as $color) {
            $this->assertFalse(Category::isColor($color), var_export($color, true));
        }
    }

    /**
     * Make a group that is not in the database
     *
     * @param   int  $joinPolicy
     * @param   int  $discoverability
     * @return  \Hubzero\User\Group
     */
    private function group($joinPolicy, $discoverability)
    {
        $group = new Group();
        $group->set('join_policy', $joinPolicy);
        $group->set('discoverability', $discoverability);

        return $group;
    }
}
