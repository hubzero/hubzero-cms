<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Api\Controllers;

use Components\Groups\Helpers;
use Components\Groups\Models\Page;
use Exception;
use Hubzero\Config\Registry;
use Hubzero\Facades\Component;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Request;
use Hubzero\Facades\User;
use stdClass;

/**
 * API controller for a group's pages
 *
 * For whoever may open the group's page manager on the site (see Base), and
 * with its rules: the same filtering, versions and approval of content.
 */
class Pagesv1r0 extends Base
{
    /**
     * Display a list of a group's pages
     *
     * All of them but the deleted ones, in the order the group's menu has
     * them, without their content.
     *
     * @apiMethod GET
     * @apiUri    /groups/{id}/pages/list
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function listTask()
    {
        $this->send($this->pages());
    }

    /**
     * Create a page
     *
     * @apiMethod POST
     * @apiUri    /groups/{id}/pages
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "title",
     *      "description":   "Page title, up to 100 characters. The home page keeps its own.",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "content",
     *      "description":   [
     *          "Page content, as HTML. It is filtered as on the site; in a super group, content with PHP or scripts",
     *          "is saved but not shown until a page approver has approved it."
     *      ],
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "alias",
     *      "description":   [
     *          "Last part of the page's address. Cleaned, and changed when it is taken; made from the title when",
     *          "empty."
     *      ],
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "parent",
     *      "description":   "ID of the page to put this one under, last among its pages; 0 for the top level.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       0
     * }
     * @apiParameter {
     *      "name":          "category",
     *      "description":   "ID of one of the group's page categories; 0 for none.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       0
     * }
     * @apiParameter {
     *      "name":          "state",
     *      "description":   "Whether the page is published.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       1,
     *      "allowedValues": "0, 1"
     * }
     * @apiParameter {
     *      "name":          "privacy",
     *      "description":   [
     *          "Who may read the page: whoever may see the group's overview, or members only. A new page in a group",
     *          "that is not open and visible starts as members only."
     *      ],
     *      "type":          "string",
     *      "required":      false,
     *      "default":       "default",
     *      "allowedValues": "default, members"
     * }
     * @apiParameter {
     *      "name":          "comments",
     *      "description":   "Comments: 0 for none, 1 to allow them, 2 to lock them, 3 to follow the group's setting.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       3,
     *      "allowedValues": "0, 1, 2, 3"
     * }
     * @apiParameter {
     *      "name":          "template",
     *      "description":   "Super groups only: name of one of the group's page templates, without .php.",
     *      "type":          "string",
     *      "required":      false,
     *      "default":       ""
     * }
     * @return  void
     */
    public function createTask()
    {
        $page = new Page();
        $page
            ->set('gidNumber', $this->group->get('gidNumber'))
            ->set('alias', '')
            ->set('state', Page::APP_STATE_PUBLISHED)
            ->set('privacy', Helpers\Pages::defaultPrivacy($this->group))
            ->set('comments', 3)
            ->set('home', 0)
            ->set('parent', 0)
            ->set('depth', 0);

        $this->store($page, 'CREATED');

        $this->sendPage($page->get('id'), 201);
    }

    /**
     * Retrieve a page
     *
     * With the content of its newest version, whether or not that is the one
     * the group shows.
     *
     * @apiMethod GET
     * @apiUri    /groups/{id}/pages/{record_id}
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function readTask()
    {
        $this->sendPage($this->page()->get('id'));
    }

    /**
     * Update a page
     *
     * Only the fields the request has are changed. New content is saved as a
     * new version; the older ones are kept.
     *
     * @apiMethod PUT
     * @apiUri    /groups/{id}/pages/{record_id}
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "title",
     *      "description":   "Page title, up to 100 characters. The home page keeps its own.",
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "content",
     *      "description":   [
     *          "Page content, as HTML. It is filtered as on the site; in a super group, content with PHP or scripts",
     *          "is saved but not shown until a page approver has approved it."
     *      ],
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "alias",
     *      "description":   [
     *          "Last part of the page's address. Cleaned, and changed when it is taken; made from the title when",
     *          "empty."
     *      ],
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "parent",
     *      "description":   "ID of the page to put this one under, last among its pages; 0 for the top level.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "category",
     *      "description":   "ID of one of the group's page categories; 0 for none.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "state",
     *      "description":   "Whether the page is published.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       null,
     *      "allowedValues": "0, 1"
     * }
     * @apiParameter {
     *      "name":          "privacy",
     *      "description":   [
     *          "Who may read the page: whoever may see the group's overview, or members only. A new page in a group",
     *          "that is not open and visible starts as members only."
     *      ],
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null,
     *      "allowedValues": "default, members"
     * }
     * @apiParameter {
     *      "name":          "comments",
     *      "description":   "Comments: 0 for none, 1 to allow them, 2 to lock them, 3 to follow the group's setting.",
     *      "type":          "integer",
     *      "required":      false,
     *      "default":       null,
     *      "allowedValues": "0, 1, 2, 3"
     * }
     * @apiParameter {
     *      "name":          "template",
     *      "description":   "Super groups only: name of one of the group's page templates, without .php.",
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null
     * }
     * @return  void
     */
    public function updateTask()
    {
        $page = $this->page();

        $this->store($page, 'UPDATED');

        $this->sendPage($page->get('id'));
    }

    /**
     * Delete a page
     *
     * The pages under it move up to where it was. The home page cannot be
     * deleted.
     *
     * @apiMethod DELETE
     * @apiUri    /groups/{id}/pages/{record_id}
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function deleteTask()
    {
        $page = $this->page();
        $this->refuseHomePage($page);

        $tree    = $this->tree();
        $parents = Page\Tree::remove($tree->parents(), (int) $page->get('id'));

        $page->set('state', Page::APP_STATE_DELETED);

        if (!$page->store(false) || !$tree->save($parents)) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
        }

        $this->logActivity('page', $page, 'DELETED');

        $this->send(null, 204);
    }

    /**
     * Put a group's pages in order
     *
     * Takes every page of the group once, as the list has them: each with its
     * ID and that of the page it goes under, and those under the same page in
     * the order they are to be shown. A page may be given the parent it has.
     *
     * @apiMethod PUT
     * @apiUri    /groups/{id}/pages/order
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "order",
     *      "description":   [
     *          "The pages in order, each an object with an id and a parent (0 for the top level). In a form:",
     *          "order[0][id]=4&order[0][parent]=0&order[1][id]=7&order[1][parent]=4"
     *      ],
     *      "type":          "array",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function orderTask()
    {
        $tree    = $this->tree();
        $current = $tree->parents();
        $order   = Request::getVar('order', null);
        $parents = [];

        if (!is_array($order) || !$order) {
            throw $this->invalid('order');
        }

        foreach ($order as $item) {
            $id     = is_array($item) ? filter_var($item['id'] ?? null, FILTER_VALIDATE_INT) : false;
            $parent = is_array($item) ? filter_var($item['parent'] ?? 0, FILTER_VALIDATE_INT) : false;

            if ($id === false || $parent === false || isset($parents[$id])) {
                throw $this->invalid('order');
            }
            if (!$tree->page($id) || ($parent && !$tree->page($parent))) {
                throw new Exception(Lang::txt('COM_GROUPS_PAGES_PAGE_NOT_FOUND'), 404);
            }
            if ($parent && $tree->page($id)->get('home')) {
                throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_HOME_PAGE'), 409);
            }

            $parents[$id] = $parent;
        }

        // A page left out would have to be put somewhere nobody asked for
        if (count($parents) != count($current)) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_ORDER_INCOMPLETE'), 422);
        }

        if (Page\Tree::hasLoop($parents)) {
            throw new Exception(Lang::txt('COM_GROUPS_PAGES_PARENT_IS_DESCENDANT'), 409);
        }

        $moved = array_keys(array_diff_assoc($parents, $current));
        $this->checkDepth($parents, $moved);
        $this->checkAliases($tree, $parents, $moved);

        if (!$tree->save($parents)) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
        }

        $this->send($this->pages());
    }

    /**
     * Publish a page
     *
     * And the pages under it.
     *
     * @apiMethod POST
     * @apiUri    /groups/{id}/pages/{record_id}/publish
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function publishTask()
    {
        $this->setState(Page::APP_STATE_PUBLISHED);
    }

    /**
     * Unpublish a page
     *
     * And the pages under it. The home page cannot be unpublished.
     *
     * @apiMethod POST
     * @apiUri    /groups/{id}/pages/{record_id}/unpublish
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function unpublishTask()
    {
        $this->setState(Page::APP_STATE_UNPUBLISHED);
    }

    /**
     * Make a page the group's home page
     *
     * In place of the one it has. It has to be a published page at the top
     * level, with an approved version.
     *
     * @apiMethod POST
     * @apiUri    /groups/{id}/pages/{record_id}/home
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function sethomeTask()
    {
        $page = $this->page();

        if (!$page->get('home')) {
            // Anything else would leave the group's address showing an error
            if (
                $page->approvedVersion() === null
                || !$page->isPublished()
                || $this->parentOf($page)
            ) {
                throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_HOME_PAGE_UNFIT'), 409);
            }

            $this->replaceHomePage($page);
        }

        $this->sendPage($page->get('id'));
    }

    /**
     * Make a page an ordinary one again
     *
     * The group goes back to the home page every group starts with.
     *
     * @apiMethod DELETE
     * @apiUri    /groups/{id}/pages/{record_id}/home
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function unsethomeTask()
    {
        $page = $this->page();

        if ($page->get('home')) {
            $this->replaceHomePage(null);
        }

        $this->sendPage($page->get('id'));
    }

    /**
     * Display a list of a page's versions
     *
     * Newest first, without their content.
     *
     * @apiMethod GET
     * @apiUri    /groups/{id}/pages/{record_id}/versions
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function versionsTask()
    {
        $response = new stdClass();
        $response->versions = [];

        foreach ($this->page()->versions() as $version) {
            $response->versions[] = $this->versionRecord($version);
        }

        $response->total = count($response->versions);

        $this->send($response);
    }

    /**
     * Retrieve a version of a page
     *
     * With its content.
     *
     * @apiMethod GET
     * @apiUri    /groups/{id}/pages/{record_id}/versions/{revision}
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "revision",
     *      "description":   "Version number",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function versionTask()
    {
        $version = $this->version($this->page());

        $record = $this->versionRecord($version);
        $record->content = (string) $version->get('content');

        $this->send($record);
    }

    /**
     * Restore a version of a page
     *
     * Saves a copy of it as the page's newest version. A version that is not
     * approved is not approved by restoring it.
     *
     * @apiMethod POST
     * @apiUri    /groups/{id}/pages/{record_id}/versions/{revision}/restore
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Page ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "revision",
     *      "description":   "Version number",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function restoreTask()
    {
        $page    = $this->page();
        $version = $this->version($page);
        $number  = (int) $version->get('version');

        if (!Helpers\Pages::restoreVersion($this->group, $page, $version)) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
        }

        $this->logActivity('page', $page, 'RESTORED', $number);

        $this->sendPage($page->get('id'));
    }

    /**
     * Get the pages of the group, in order
     *
     * @return  \Components\Groups\Models\Page\Tree
     */
    private function tree()
    {
        return new Page\Tree((int) $this->group->get('gidNumber'));
    }

    /**
     * Get the page in the URL
     *
     * @return  \Components\Groups\Models\Page
     * @throws  Exception  404 when the group has no such page, or no longer
     */
    private function page()
    {
        $id   = (int) ($this->route['record_id'] ?? 0);
        $page = new Page($id);

        if (
            !$id
            || !$page->get('id')
            || !$page->belongsToGroup($this->group)
            || $page->isDeleted()
        ) {
            throw new Exception(Lang::txt('COM_GROUPS_PAGES_PAGE_NOT_FOUND'), 404);
        }

        return $page;
    }

    /**
     * Get the version of a page in the URL
     *
     * @param   \Components\Groups\Models\Page  $page
     * @return  \Components\Groups\Models\Page\Version
     * @throws  Exception  404 when the page has no such version
     */
    private function version($page)
    {
        // For 0, Page::version() gives the newest one
        $number  = (int) ($this->route['revision'] ?? 0);
        $version = $number > 0 ? $page->version($number) : null;

        if (!$version || !$version->get('id')) {
            throw new Exception(Lang::txt('COM_GROUPS_PAGES_PAGE_VERSION_NOT_FOUND'), 404);
        }

        return $version;
    }

    /**
     * Get the ID of the page another one is under
     *
     * @param   \Components\Groups\Models\Page  $page
     * @return  int  0 when it is at the top level, or its parent was deleted
     */
    private function parentOf($page)
    {
        $parent = $page->get('parent') ? $page->getParent() : null;

        return $parent && $parent->get('id') && !$parent->isDeleted() ? (int) $parent->get('id') : 0;
    }

    /**
     * Refuse to do something to the home page
     *
     * @param   \Components\Groups\Models\Page  $page
     * @return  void
     * @throws  Exception
     */
    private function refuseHomePage($page)
    {
        if ($page->get('home')) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_HOME_PAGE'), 409);
        }
    }

    /**
     * Set the fields the request has on a page, check them, and save them
     *
     * @param   \Components\Groups\Models\Page  $page  An existing page, or one filled with the defaults for a new one
     * @param   string  $what  For the activity log: CREATED or UPDATED
     * @return  void
     * @throws  Exception
     */
    private function store($page, $what)
    {
        $id      = (int) $page->get('id');
        $content = $this->content(!$id);
        $parent  = $this->number('parent');

        // Compared with what is stored, so that giving 0 rescues a page whose
        // parent was deleted
        $moves = $parent !== null && $parent != (int) $page->get('parent');

        if ($page->get('home')) {
            $this->refuseHomePageFields($page);
        }

        $this->setFields($page);

        if ($moves || !$id) {
            $this->setParent($page, (int) $parent);
        }

        // An older page can have an alias that would not be given out now; it
        // stays unless there is a reason to look at it
        if (!$page->get('home') && (!$id || $moves || $this->text('alias') !== null)) {
            $this->setAlias($page);
        }

        if (!$page->check()) {
            throw new Exception($page->getError(), 422);
        }

        if (!$page->store(false)) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
        }

        // The page now has an ID, and its parent; its place comes from them
        if ($moves || !$id) {
            $tree = $this->tree();
            $tree->save(Page\Tree::move($tree->parents(), (int) $page->get('id'), (int) $parent));
        }

        if ($content !== null) {
            // Only the content: who wrote it and whether it is approved are not
            // the caller's to say
            $version = new Page\Version(['content' => $content]);

            if (!Helpers\Pages::saveVersion($this->group, $page, $version)) {
                throw new Exception($version->getError() ?: Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
            }
        }

        $this->logActivity('page', $page, $what);
    }

    /**
     * Get the content the request has for a page
     *
     * @param   bool  $required
     * @return  string|null  Null when it has none
     * @throws  Exception
     */
    private function content($required)
    {
        $content = $this->text('content');

        if ($content === null && !$required) {
            return null;
        }

        // What will be stored has to be something: in an ordinary group, content
        // that is nothing but a script is nothing once it has been filtered
        $params = new Registry($this->group->params);
        $stored = $params->get('page_trusted', 0)
            ? (string) $content
            : Page\Version::filter((string) $content, $this->group->isSuperGroup());

        if (trim($stored) === '') {
            throw $this->invalid('content');
        }

        return $content;
    }

    /**
     * Refuse the changes the site's form does not offer for the home page
     *
     * @param   \Components\Groups\Models\Page  $page
     * @return  void
     * @throws  Exception
     */
    private function refuseHomePageFields($page)
    {
        $kept = [
            'title'  => $page->get('title'),
            'alias'  => $page->get('alias'),
            'parent' => $this->parentOf($page),
            'state'  => $page->get('state'),
        ];

        foreach ($kept as $field => $was) {
            $value = $this->text($field);

            if ($value !== null && $value !== (string) $was) {
                $this->refuseHomePage($page);
            }
        }
    }

    /**
     * Set the fields the request has on a page, but for its parent
     *
     * @param   \Components\Groups\Models\Page  $page
     * @return  void
     * @throws  Exception
     */
    private function setFields($page)
    {
        $title = $this->text('title');
        if ($title !== null || !$page->get('id')) {
            $title = trim((string) $title);
            if ($title === '' || mb_strlen($title) > 100) {
                throw $this->invalid('title');
            }
            $page->set('title', $title);
        }

        $alias = $this->text('alias');
        if ($alias !== null) {
            $page->set('alias', $alias);
        }

        $category = $this->number('category');
        if ($category !== null) {
            if ($category && !in_array($category, $this->categoryIds(), true)) {
                throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_CATEGORY_NOT_FOUND'), 404);
            }
            // 0, not null: storing a page leaves the fields that are null as they were
            $page->set('category', $category);
        }

        $privacy = $this->text('privacy');
        if ($privacy !== null) {
            if (!in_array($privacy, ['default', 'members'], true)) {
                throw $this->invalid('privacy');
            }
            $page->set('privacy', $privacy);
        }

        $template = $this->text('template');
        if ($template !== null) {
            // It becomes part of the path of a file to include
            $templates = str_replace('.php', '', Helpers\View::getPageTemplates($this->group));
            if ($template !== '' && !in_array($template, $templates, true)) {
                throw $this->invalid('template');
            }
            $page->set('template', $template);
        }

        foreach (['state' => [0, 1], 'comments' => [0, 1, 2, 3]] as $field => $allowed) {
            $value = $this->number($field, $allowed);
            if ($value !== null) {
                $page->set($field, $value);
            }
        }
    }

    /**
     * Put a page under another one of the group's
     *
     * @param   \Components\Groups\Models\Page  $page
     * @param   int  $parent  0 for the top level
     * @return  void
     * @throws  Exception
     */
    private function setParent($page, $parent)
    {
        // A new page has no ID yet; 0 would be the top level
        $id   = (int) $page->get('id') ?: -1;
        $tree = $this->tree();

        if ($parent && !$tree->page($parent)) {
            throw new Exception(Lang::txt('COM_GROUPS_PAGES_PAGE_NOT_FOUND'), 404);
        }

        $parents = Page\Tree::move($tree->parents(), $id, $parent);

        if (Page\Tree::hasLoop($parents)) {
            throw new Exception(Lang::txt('COM_GROUPS_PAGES_PARENT_IS_DESCENDANT'), 409);
        }

        $this->checkDepth($parents, [$id]);

        $page->set('parent', $parent);
        $page->set('depth', $parent ? $tree->page($parent)->get('depth') + 1 : 0);
    }

    /**
     * Give a page an alias no page beside it has
     *
     * @param   \Components\Groups\Models\Page  $page
     * @return  void
     * @throws  Exception
     */
    private function setAlias($page)
    {
        // uniqueAlias() compares with the list its archive holds, which may be
        // from before a change made in this request; have it read them all again
        Page\Archive::getInstance()->pages('list', [
            'gidNumber' => $this->group->get('gidNumber'),
            'state'     => [Page::APP_STATE_UNPUBLISHED, Page::APP_STATE_PUBLISHED],
        ], true);

        // It cleans the alias but compares it as it was given, so a clash with
        // the clean one shows the second time
        $page->set('alias', $page->uniqueAlias());
        $page->set('alias', $page->uniqueAlias());

        if (strlen($page->get('alias')) > 100) {
            throw $this->invalid('alias');
        }
    }

    /**
     * Refuse to nest pages deeper than the hub allows
     *
     * @param   array<int, int>  $parents  The pages in order, as Page\Tree has them
     * @param   array<int, int>  $moved    IDs of the pages that go somewhere else
     * @return  void
     * @throws  Exception
     */
    private function checkDepth($parents, $moved)
    {
        $limit  = (int) Component::params('com_groups')->get('page_depth', 5);
        $places = Page\Tree::arrange($parents);

        foreach ($moved as $id) {
            foreach (array_merge([$id], Page\Tree::descendants($parents, $id)) as $page) {
                if ($places[$page]['depth'] > $limit) {
                    throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_DEPTH', $limit), 422);
                }
            }
        }
    }

    /**
     * Refuse to move a page beside another one with its alias
     *
     * @param   \Components\Groups\Models\Page\Tree  $tree
     * @param   array<int, int>  $parents  The pages in order, as the tree has them
     * @param   array<int, int>  $moved    IDs of the pages that go somewhere else
     * @return  void
     * @throws  Exception
     */
    private function checkAliases($tree, $parents, $moved)
    {
        foreach ($moved as $id) {
            $alias = $tree->page($id)->get('alias');

            foreach (array_keys($parents, $parents[$id], true) as $sibling) {
                if ($sibling != $id && $tree->page($sibling)->get('alias') === $alias) {
                    throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_ALIAS_TAKEN', $alias), 409);
                }
            }
        }
    }

    /**
     * Publish or unpublish the page in the URL, and the pages under it
     *
     * @param   int  $state
     * @return  void
     * @throws  Exception
     */
    private function setState($state)
    {
        $page = $this->page();

        if ($state != Page::APP_STATE_PUBLISHED) {
            $this->refuseHomePage($page);
        }

        // The pages under it by their parents. Page::getChildren() goes by the
        // left and right numbers, and finds deleted pages by their old ones.
        $tree = $this->tree();
        $id   = (int) $page->get('id');

        foreach (array_merge([$id], Page\Tree::descendants($tree->parents(), $id)) as $each) {
            if (!$tree->page($each)->set('state', $state)->store(false)) {
                throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
            }
        }

        $this->logActivity('page', $page, $state == Page::APP_STATE_PUBLISHED ? 'PUBLISHED' : 'UNPUBLISHED');

        $this->sendPage($id);
    }

    /**
     * Change which page is the home page
     *
     * @param   \Components\Groups\Models\Page|null  $page  Null for none of them
     * @return  void
     * @throws  Exception
     */
    private function replaceHomePage($page)
    {
        foreach ($this->tree()->pages() as $id => $each) {
            $home = ($page && $id == $page->get('id')) ? 1 : 0;

            if ((int) $each->get('home') === $home) {
                continue;
            }

            $each->set('home', $home);
            if (!$home) {
                // "overview", which a home page is usually called, is not an
                // address an ordinary page can have
                $this->setAlias($each);
            }

            if (!$each->store(false)) {
                throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
            }
        }
    }

    /**
     * Send a page, read again so that it is what was stored
     *
     * @param   int  $id
     * @param   int  $status
     * @return  void
     */
    private function sendPage($id, $status = 200)
    {
        $page   = new Page($id);
        $newest = (new Page\Version\Archive())->newest([(int) $id]);

        $record = $this->record($page, $newest[$id] ?? null, $this->categoryIds());
        $record->content = (string) $page->version()->get('content', '');

        $this->send($record, $status);
    }

    /**
     * Get the records of the group's pages
     *
     * @return  stdClass
     */
    private function pages()
    {
        $pages      = $this->tree()->pages();
        $newest     = (new Page\Version\Archive())->newest(array_keys($pages));
        $categories = $this->categoryIds();

        $response = new stdClass();
        $response->pages = [];
        $response->total = count($pages);

        foreach ($pages as $id => $page) {
            $response->pages[] = $this->record($page, $newest[$id] ?? null, $categories);
        }

        return $response;
    }

    /**
     * Get the IDs of the group's page categories
     *
     * @return  array<int, int>
     */
    private function categoryIds()
    {
        $ids = [];
        foreach (
            (new Page\Category\Archive())->categories('list', [
                'gidNumber' => $this->group->get('gidNumber'),
            ]) as $category
        ) {
            $ids[] = (int) $category->get('id');
        }

        return $ids;
    }

    /**
     * What the API says about a page
     *
     * @param   \Components\Groups\Models\Page  $page
     * @param   stdClass|null  $newest  Its newest version numbers, from Page\Version\Archive::newest()
     * @param   array<int, int>  $categories  IDs of the group's page categories
     * @return  stdClass
     */
    private function record($page, $newest, $categories)
    {
        $category = (int) $page->get('category');
        $checkout = Helpers\Pages::getCheckout($page->get('id'));

        $record = new stdClass();
        $record->id        = (int) $page->get('id');
        $record->gidNumber = (int) $page->get('gidNumber');
        $record->title     = (string) $page->get('title');
        $record->alias     = (string) $page->get('alias');
        $record->url       = $page->url();
        $record->parent    = $this->parentOf($page);
        $record->depth     = (int) $page->get('depth');
        $record->home      = (bool) $page->get('home');
        $record->state     = (int) $page->get('state');
        $record->privacy   = (string) $page->get('privacy', 'default');
        // Deleting a category leaves its ID on its pages
        $record->category  = in_array($category, $categories, true) ? $category : 0;
        $record->comments  = (int) $page->get('comments', 3);
        $record->template  = (string) $page->get('template');

        // Not "version": sent back in a form, that would ask for another
        // version of the API
        $record->newest_version   = $newest ? (int) $newest->newest : null;
        $record->approved_version = $newest && $newest->approved ? (int) $newest->approved : null;
        $record->pending_approval = $newest && $newest->newest > $newest->approved;

        // Who else has the page open in the site's editor. As there, it is for
        // the caller to know, and does not keep anybody from saving.
        $record->checked_out = $checkout ? [
            'user_id' => (int) $checkout->userid,
            'name'    => User::getInstance($checkout->userid)->get('name'),
            'since'   => $checkout->when,
        ] : null;

        return $record;
    }

    /**
     * What the API says about a version of a page
     *
     * @param   \Components\Groups\Models\Page\Version  $version
     * @return  stdClass
     */
    private function versionRecord($version)
    {
        $record = new stdClass();
        $record->version     = (int) $version->get('version');
        $record->created     = $version->get('created');
        $record->created_by  = (int) $version->get('created_by');
        $record->approved    = $version->get('approved') == 1;
        $record->approved_on = $version->get('approved_on');
        $record->approved_by = $version->get('approved_by') ? (int) $version->get('approved_by') : null;

        return $record;
    }
}
