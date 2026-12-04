<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Migrations;

use Hubzero\Content\Migration\Base;

/**
 * Merge the old "default" menu into "components" when both exist
 *
 * Migration20260914180000MenuTypes renames the "default" menu to "components",
 * but leaves it alone, only retyped, when a "components" menu already exists.
 * On a hub upgraded from 2.4 one always does: com_massmail's first migration
 * (Migration20260707000000ComMassmail) adds a component entry, and adding one
 * makes the "components" menu, so by the time MenuTypes runs the name is taken.
 * The hub is then left with two component menus, and the old one still holds
 * pages that are not component routes - /login/remind, /register, the front
 * page - which the router ranks as component routes. Links for com_members,
 * with no menu item named, then went to /login/remind, where a signed-in
 * member is redirected to the same address again.
 *
 * This finishes what MenuTypes meant to do: the routes - items whose alias is
 * their own component's name - join "components", the rest move, hidden, to
 * the first display menu as MenuTypes moves them, and the "default" menu is
 * removed. Paths do not change. Dated just after MenuTypes so an upgrade runs
 * it in that order; a hub that already ran MenuTypes runs it as pending.
 **/
class Migration20260914183000MenuDefaultMerge extends Base
{
    /**
     * Up
     **/
    public function up()
    {
        if (!$this->db->tableExists('#__menu_types') || !$this->db->tableHasField('#__menu_types', 'type')) {
            return;
        }

        $default = $this->db
            ->getQuery()
            ->select('id')
            ->from('#__menu_types')
            ->whereEquals('menutype', 'default')
            ->value('id');

        $components = $this->db
            ->getQuery()
            ->select('id')
            ->from('#__menu_types')
            ->whereEquals('menutype', 'components')
            ->value('id');

        // Nothing to merge: MenuTypes renamed it, or there never was one
        if (!$default || !$components) {
            return;
        }

        // A route is an item whose alias is its own component's name, as in
        // MenuTypes; anything else is a page, and a page does not belong in a
        // generated menu
        $strays = [];

        $rows = $this->db
            ->getQuery()
            ->select('id')
            ->select('alias')
            ->select('link')
            ->from('#__menu')
            ->whereEquals('menutype', 'default')
            ->fetch();

        $m = null;
        foreach ($rows as $row) {
            $id    = (int) ((array) $row)['id'];
            $alias = ((array) $row)['alias'];
            $link  = (string) ((array) $row)['link'];

            if (preg_match('/option=com_(\w+)/', $link, $m) && $m[1] === $alias) {
                continue;
            }

            $strays[$id] = $alias;
        }

        // Pages go where MenuTypes puts them: the first display menu, hidden.
        // Their level and parent do not change, so neither do their paths.
        $display = $this->db
            ->getQuery()
            ->select('menutype')
            ->from('#__menu_types')
            ->whereEquals('type', 'display')
            ->order('id', 'asc')
            ->value('menutype');

        if ($strays && !$display) {
            $this->log(
                'Nowhere to move ' . count($strays) . ' pages from the "default" menu to; left it as it is',
                'warning',
            );
            return;
        }

        foreach ($strays as $id => $alias) {
            $params = $this->db
                ->getQuery()
                ->select('params')
                ->from('#__menu')
                ->whereEquals('id', $id)
                ->value('params');

            $params = json_decode((string) $params, true);
            $params = is_array($params) ? $params : [];
            $params['menu_show'] = 0;

            $this->db
                ->getQuery()
                ->update('#__menu')
                ->set([
                    'menutype' => $display,
                    'params'   => json_encode($params),
                ])
                ->whereEquals('id', $id)
                ->execute();

            $this->log('Moved /' . $alias . ' to ' . $display . ', hidden: it is a page, not a route');
        }

        $this->db->setQuery(
            "UPDATE `#__menu` SET `menutype` = 'components' WHERE `menutype` = 'default'",
        );
        $this->db->query();

        $this->db->setQuery("DELETE FROM `#__menu_types` WHERE `id` = " . (int) $default);
        $this->db->query();

        $this->log('Merged the "default" menu into "components"');
    }

    /**
     * Down
     *
     * Which items came from "default" is not recorded, so they stay where they
     * are. No down().
     **/
    public function down()
    {
        $this->log('The "default" menu is not restored: which items came from it is not recorded', 'warning');
    }
}
