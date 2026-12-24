<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Models\Page;

use Components\Groups\Models\Page;

/**
 * The order and nesting of a group's pages
 *
 * A page's place is stored four times over: its parent, its depth, and the
 * left and right numbers its siblings are sorted by. On the site the page
 * manager's drag-and-drop script works all of them out in the browser and posts
 * them each time it opens. This does the same on the server from the one thing
 * a caller has to say: the pages in order, each with its parent.
 *
 * Only pages that are not deleted are in the tree.
 */
class Tree
{
    /**
     * The group's pages by ID, in the order they are shown
     *
     * @var  array<int, \Components\Groups\Models\Page>
     */
    private $pages = [];

    /**
     * Load a group's pages
     *
     * @param   int  $gidNumber
     * @return  void
     */
    public function __construct($gidNumber)
    {
        // an empty group ID must find no pages, not the pages of a group 0
        if (!$gidNumber) {
            return;
        }

        $pages = (new Archive())->pages('list', [
            'gidNumber' => $gidNumber,
            'state'     => [Page::APP_STATE_UNPUBLISHED, Page::APP_STATE_PUBLISHED],
            'orderby'   => 'lft ASC, id ASC',
        ]);

        foreach ($pages as $page) {
            $this->pages[(int) $page->get('id')] = $page;
        }
    }

    /**
     * Get the pages, in the order they are shown
     *
     * @return  array<int, \Components\Groups\Models\Page>  By page ID
     */
    public function pages()
    {
        return $this->pages;
    }

    /**
     * Get one of the group's pages
     *
     * @param   int  $id
     * @return  \Components\Groups\Models\Page|null  Null when it is not one, or is deleted
     */
    public function page($id)
    {
        return $this->pages[$id] ?? null;
    }

    /**
     * Get each page's parent, in the order the pages are shown
     *
     * @return  array<int, int>  Parent IDs by page ID; 0 for a top-level page
     */
    public function parents()
    {
        return array_map(static fn ($page) => (int) $page->get('parent'), $this->pages);
    }

    /**
     * Store a new order
     *
     * @param   array<int, int>  $parents  As parents() gives them
     * @return  bool
     */
    public function save($parents)
    {
        foreach (self::arrange($parents) as $id => $place) {
            $page    = $this->pages[$id];
            $changed = false;

            foreach ($place as $field => $value) {
                if ((string) $page->get($field) !== (string) $value) {
                    $page->set($field, $value);
                    $changed = true;
                }
            }

            if ($changed && !$page->store(false)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Work out where each page goes
     *
     * Siblings keep the order they are given in, wherever their parent is in
     * the list. A page whose parent is not in the list (it was deleted), or
     * that is caught in a loop, is placed as a top-level one so that it still
     * gets numbers of its own; what it has for a parent is left as it was.
     *
     * @param   array<int, int>  $parents  Parent IDs by page ID, in order
     * @return  array<int, array{parent: int, depth: int, lft: int, rgt: int}>  By page ID, parents before their pages
     */
    public static function arrange($parents)
    {
        $children = [];
        foreach ($parents as $id => $parent) {
            $children[isset($parents[$parent]) ? $parent : 0][] = $id;
        }

        $places = [];
        $next   = 1;

        $place = static function ($id, $depth) use (&$place, &$places, &$next, $children, $parents) {
            if (isset($places[$id])) {
                return;
            }

            $places[$id] = ['parent' => $parents[$id], 'depth' => $depth, 'lft' => $next++, 'rgt' => 0];
            foreach ($children[$id] ?? [] as $child) {
                $place($child, $depth + 1);
            }
            $places[$id]['rgt'] = $next++;
        };

        foreach ($children[0] ?? [] as $id) {
            $place($id, 0);
        }

        // whatever is left hangs from a loop
        foreach (array_keys($parents) as $id) {
            $place($id, 0);
        }

        return $places;
    }

    /**
     * Get the pages under a page, at any depth
     *
     * @param   array<int, int>  $parents  As parents() gives them
     * @param   int  $id
     * @return  array<int, int>  Page IDs, parents before their pages
     */
    public static function descendants($parents, $id)
    {
        $found = [];
        $queue = [$id];

        while ($queue) {
            foreach (array_keys($parents, array_shift($queue), true) as $child) {
                if ($child != $id && !in_array($child, $found, true)) {
                    $found[] = $child;
                    $queue[] = $child;
                }
            }
        }

        return $found;
    }

    /**
     * Whether any page is, through its parents, under itself
     *
     * @param   array<int, int>  $parents  As parents() gives them
     * @return  bool
     */
    public static function hasLoop($parents)
    {
        foreach (array_keys($parents) as $id) {
            $seen = [];
            for ($at = $id; isset($parents[$at]); $at = $parents[$at]) {
                if (isset($seen[$at])) {
                    return true;
                }
                $seen[$at] = true;
            }
        }

        return false;
    }

    /**
     * Get the parents once a page has been put last among another's pages
     *
     * @param   array<int, int>  $parents  As parents() gives them
     * @param   int  $id
     * @param   int  $parent  The new parent's ID; 0 for the top level
     * @return  array<int, int>
     */
    public static function move($parents, $id, $parent)
    {
        unset($parents[$id]);
        $parents[$id] = $parent;

        return $parents;
    }

    /**
     * Get the parents once a page is gone and its own pages have its place
     *
     * @param   array<int, int>  $parents  As parents() gives them
     * @param   int  $id
     * @return  array<int, int>
     */
    public static function remove($parents, $id)
    {
        $up   = $parents[$id] ?? 0;
        $left = [];

        foreach ($parents as $page => $parent) {
            if ($page == $id) {
                foreach (array_keys($parents, $id, true) as $child) {
                    $left[$child] = $up;
                }
            } elseif ($parent != $id) {
                $left[$page] = $parent;
            }
        }

        return $left;
    }
}
