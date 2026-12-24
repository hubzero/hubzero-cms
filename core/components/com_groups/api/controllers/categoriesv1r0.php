<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Api\Controllers;

use Components\Groups\Models\Page\Category;
use Exception;
use Hubzero\Facades\Lang;
use stdClass;

/**
 * API controller for a group's page categories
 *
 * For whoever may open the group's page manager on the site (see Base).
 */
class Categoriesv1r0 extends Base
{
    /**
     * Display a list of a group's page categories
     *
     * @apiMethod GET
     * @apiUri    /groups/{id}/categories/list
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
        $archive  = new Category\Archive();
        $response = new stdClass();
        $response->categories = [];

        foreach (
            $archive->categories('list', [
                'gidNumber' => $this->group->get('gidNumber'),
                'orderby'   => 'title',
            ]) as $category
        ) {
            $response->categories[] = $this->record($category);
        }

        $response->total = count($response->categories);

        $this->send($response);
    }

    /**
     * Create a page category
     *
     * @apiMethod POST
     * @apiUri    /groups/{id}/categories
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "title",
     *      "description":   "Category title, up to 255 characters",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "color",
     *      "description":   "Color the page list marks its pages with: 3 to 6 hexadecimal digits, or empty for none",
     *      "type":          "string",
     *      "required":      false,
     *      "default":       ""
     * }
     * @return  void
     */
    public function createTask()
    {
        $category = new Category();
        $category->set('gidNumber', $this->group->get('gidNumber'));

        $this->store($category, 'CREATED');

        $this->send($this->record($category), 201);
    }

    /**
     * Retrieve a page category
     *
     * @apiMethod GET
     * @apiUri    /groups/{id}/categories/{record_id}
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Category ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function readTask()
    {
        $this->send($this->record($this->category()));
    }

    /**
     * Update a page category
     *
     * Only the fields the request has are changed.
     *
     * @apiMethod PUT
     * @apiUri    /groups/{id}/categories/{record_id}
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Category ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "title",
     *      "description":   "Category title, up to 255 characters",
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "color",
     *      "description":   "Color the page list marks its pages with: 3 to 6 hexadecimal digits, or empty for none",
     *      "type":          "string",
     *      "required":      false,
     *      "default":       null
     * }
     * @return  void
     */
    public function updateTask()
    {
        $category = $this->category();

        $this->store($category, 'UPDATED');

        $this->send($this->record($category));
    }

    /**
     * Delete a page category
     *
     * The pages in it are kept, and are then in no category.
     *
     * @apiMethod DELETE
     * @apiUri    /groups/{id}/categories/{record_id}
     * @apiParameter {
     *      "name":          "id",
     *      "description":   "Group ID or alias",
     *      "type":          "string",
     *      "required":      true,
     *      "default":       null
     * }
     * @apiParameter {
     *      "name":          "record_id",
     *      "description":   "Category ID",
     *      "type":          "integer",
     *      "required":      true,
     *      "default":       null
     * }
     * @return  void
     */
    public function deleteTask()
    {
        $category = $this->category();

        if (!$category->delete()) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
        }

        $this->logActivity('category', $category, 'DELETED');

        $this->send(null, 204);
    }

    /**
     * Get the category in the URL
     *
     * @return  \Components\Groups\Models\Page\Category
     * @throws  Exception  404 when the group has no such category
     */
    private function category()
    {
        $id       = (int) ($this->route['record_id'] ?? 0);
        $category = new Category($id);

        if (
            !$id
            || !$category->get('id')
            || $category->get('gidNumber') != $this->group->get('gidNumber')
        ) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_CATEGORY_NOT_FOUND'), 404);
        }

        return $category;
    }

    /**
     * Set the fields the request has on a category, check them, and save them
     *
     * @param   \Components\Groups\Models\Page\Category  $category
     * @param   string  $what  For the activity log: CREATED or UPDATED
     * @return  void
     * @throws  Exception
     */
    private function store($category, $what)
    {
        $title = $this->text('title');
        if ($title !== null || !$category->get('id')) {
            $title = trim((string) $title);
            if ($title === '' || mb_strlen($title) > 255) {
                throw $this->invalid('title');
            }
            $category->set('title', $title);
        }

        $color = $this->text('color');
        if ($color !== null) {
            // The way colors are usually written; stored without the #
            $color = str_starts_with($color, '#') ? substr($color, 1) : $color;
            if ($color !== '' && !Category::isColor($color)) {
                throw $this->invalid('color');
            }
            $category->set('color', $color);
        }

        if (!$category->store(true)) {
            throw new Exception($category->getError() ?: Lang::txt('COM_GROUPS_API_ERROR_SAVING'), 500);
        }

        $this->logActivity('category', $category, $what);
    }

    /**
     * What the API says about a category
     *
     * @param   \Components\Groups\Models\Page\Category  $category
     * @return  stdClass
     */
    private function record($category)
    {
        $record = new stdClass();
        $record->id        = (int) $category->get('id');
        $record->gidNumber = (int) $category->get('gidNumber');
        $record->title     = (string) $category->get('title');
        $record->color     = (string) $category->get('color');
        $record->pages     = $category->getPages('count');

        return $record;
    }
}
