<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Api\Controllers;

use Components\Groups\Api\Router;
use Components\Groups\Helpers;
use Exception;
use Hubzero\Component\ApiController;
use Hubzero\Facades\App;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Request;
use Hubzero\Facades\Route;
use Hubzero\User\Group;

/**
 * What the API controllers for a group's pages and page categories share
 *
 * Both are for the people who may open the group's page manager on the site,
 * and nobody else: what they answer with (unpublished pages, versions waiting
 * for approval, the PHP in a super group's page) is not what a visitor sees.
 */
abstract class Base extends ApiController
{
    /**
     * The group in the URL
     *
     * @var  \Hubzero\User\Group
     */
    protected $group;

    /**
     * What the path of the URL says: the group's id, the task, record_id and revision
     *
     * @var  array<string, string>
     */
    protected $route = [];

    /**
     * Load the group and check the caller, then run the task
     *
     * @return  void
     * @throws  Exception
     */
    public function execute()
    {
        // The messages shared with the site
        Lang::load('com_groups', dirname(dirname(__DIR__)) . '/site');

        $this->payload();

        // Only the path decides what is done, and to which group and record, and
        // not a variable of the same name in the query string or the body
        $this->route = App::get('request')->attributes->get(Router::PAGE_ROUTE, []);
        $task = $this->route['task'] ?? 'unknown';
        Request::setVar('task', $task);

        if ($task === '') {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_METHOD'), 405);
        }

        // The index is this controller's documentation, which is public
        if ($task != 'index') {
            $this->requiresPageManager();
        }

        parent::execute();
    }

    /**
     * Load the group, and check that the caller may manage its pages
     *
     * @return  void
     * @throws  Exception
     */
    private function requiresPageManager()
    {
        $this->requiresAuthentication();

        // A browser sends its session cookie along with a request another site
        // made it send. The site's forms carry a token against that; here, a
        // change has to come with an access token.
        if (!in_array(Request::method(), ['GET', 'HEAD']) && !App::get('auth')->token()) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_TOKEN'), 403);
        }

        $cn    = $this->route['id'] ?? '';
        $group = $cn ? Group::getInstance($cn) : false;

        // The kinds of group that have pages on the site: hub and super groups
        if (!$group || !$group->get('gidNumber') || !in_array($group->get('type'), [1, 3])) {
            throw new Exception(Lang::txt('COM_GROUPS_ERROR_MISSING_RECORD'), 404);
        }

        if (!Helpers\Permissions::canManagePages($group)) {
            throw new Exception(Lang::txt('COM_GROUPS_ERROR_NOT_AUTH'), 403);
        }

        $this->group = $group;
    }

    /**
     * Take a JSON body's fields as if they had been posted as a form
     *
     * @return  void
     * @throws  Exception
     */
    private function payload()
    {
        if (!preg_match('#^application/([^+]+\+)?json#i', (string) Request::header('content-type', ''))) {
            return;
        }

        $body = trim((string) file_get_contents('php://input'));
        if ($body === '') {
            return;
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new Exception(Lang::txt('COM_GROUPS_API_ERROR_JSON'), 400);
        }

        foreach ($data as $key => $value) {
            Request::setVar($key, $value, 'post');
        }
    }

    /**
     * Get a text field
     *
     * @param   string  $field
     * @return  string|null  Null when it was not sent
     * @throws  Exception
     */
    protected function text($field)
    {
        $value = Request::getVar($field, null);

        if ($value !== null && !is_scalar($value)) {
            throw $this->invalid($field);
        }

        return $value === null ? null : (string) $value;
    }

    /**
     * Get a whole number field
     *
     * @param   string  $field
     * @param   array<int, int>  $allowed  The values it may have; any, when empty
     * @return  int|null  Null when it was not sent
     * @throws  Exception
     */
    protected function number($field, $allowed = [])
    {
        $value = $this->text($field);

        if ($value === null) {
            return null;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false || $number < 0 || ($allowed && !in_array($number, $allowed, true))) {
            throw $this->invalid($field);
        }

        return $number;
    }

    /**
     * What to throw for a field whose value cannot be used
     *
     * @param   string  $field
     * @return  Exception
     */
    protected function invalid($field)
    {
        return new Exception(Lang::txt('COM_GROUPS_API_ERROR_INVALID_FIELD', $field), 422);
    }

    /**
     * Log something done to one of the group's pages or categories
     *
     * As the site words it, but with the title escaped: activity feeds print
     * the description as HTML.
     *
     * @param   string  $scope   page or category
     * @param   \Hubzero\Base\Model  $item
     * @param   string  $what    What was done, as the language keys have it: CREATED, UPDATED, ...
     * @param   int|null  $version  For RESTORED, the number of the version
     * @return  void
     */
    protected function logActivity($scope, $item, $what, $version = null)
    {
        $url = Route::url('index.php?option=com_groups&cn=' . $this->group->get('cn') . '&controller=pages')
            . ($scope == 'category' ? '#categories' : '');

        $link = '<a href="' . $url . '">'
            . htmlspecialchars((string) $this->group->get('description'), ENT_QUOTES, 'UTF-8') . '</a>';

        $title = htmlspecialchars((string) $item->get('title'), ENT_QUOTES, 'UTF-8');
        $words = $version === null ? [$title, $link] : [$title, $version, $link];

        Helpers\Pages::logActivity($this->group, [
            'action'      => match ($what) {
                'CREATED' => 'created',
                'DELETED' => 'deleted',
                default   => 'updated',
            },
            'scope'       => 'group.' . $scope,
            'scope_id'    => $item->get('id'),
            'description' => Lang::txt('COM_GROUPS_ACTIVITY_' . strtoupper($scope) . '_' . $what, ...$words),
            'details'     => [
                'title'     => $item->get('title'),
                'url'       => $url,
                'gidNumber' => $this->group->get('gidNumber'),
            ],
        ]);
    }
}
