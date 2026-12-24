<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Installer\Admin\Controllers;

use Hubzero\Component\AdminController;
use Components\Installer\Admin\Helpers\Cli;
use Components\Installer\Admin\Models\Supergroup;
use Hubzero\Facades\App;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Notify;
use Hubzero\Facades\Request;
use Hubzero\Facades\User;

/**
 * Super groups controller
 *
 * Installs and updates the code of super groups from their git repositories
 */
class Supergroups extends AdminController
{
    /**
     * Execute a task
     *
     * @return  void
     */
    public function execute()
    {
        $this->registerTask('add', 'edit');
        $this->registerTask('apply', 'save');

        parent::execute();
    }

    /**
     * Display a list of registered super groups
     *
     * @return  void
     */
    public function displayTask()
    {
        $prefix = $this->option . '.' . $this->controller;

        $filters = [
            'search'   => urldecode(Request::getState($prefix . '.search', 'filter_search', '')),
            'sort'     => Request::getState($prefix . '.sort', 'filter_order', 'title'),
            'sort_Dir' => Request::getState($prefix . '.sortdir', 'filter_order_Dir', 'ASC'),
        ];

        $rows   = Supergroup::all();
        $table  = $rows->getTableName();
        $groups = '#__xgroups';

        // The columns that can be sorted by
        $columns = [
            'title'    => $groups . '.description',
            'url'      => $table . '.url',
            'modified' => $table . '.modified',
            'id'       => $table . '.id',
        ];

        $filters['sort']     = isset($columns[$filters['sort']]) ? $filters['sort'] : 'title';
        $filters['sort_Dir'] = strtoupper($filters['sort_Dir']) == 'DESC' ? 'DESC' : 'ASC';

        // A left join, so that one whose group was deleted can still be removed
        $rows->select($table . '.*')
            ->select($groups . '.cn', 'cn')
            ->select($groups . '.description', 'title')
            ->join($groups, $groups . '.gidNumber', $table . '.gidNumber', 'left');

        if ($filters['search']) {
            $rows->whereLike($groups . '.description', $filters['search'], 1)
                ->orWhereLike($groups . '.cn', $filters['search'], 1)
                ->orWhereLike($table . '.url', $filters['search'], 1)
                ->resetDepth();
        }

        $rows = $rows
            ->order($columns[$filters['sort']], $filters['sort_Dir'])
            ->paginated('limitstart', 'limit')
            ->rows();

        $this->view
            ->set('rows', $rows)
            ->set('filters', $filters)
            ->display();
    }

    /**
     * Show a form for registering a super group's repository
     *
     * @param   \Components\Installer\Admin\Models\Supergroup|null  $row
     * @param   bool  $clearToken  Whether the saved token was to be deleted
     * @return  void
     */
    public function editTask($row = null, $clearToken = false)
    {
        if (
            !User::authorise('core.edit', $this->option)
            && !User::authorise('core.create', $this->option)
        ) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        Request::setVar('hidemainmenu', 1);

        if (!is_object($row)) {
            $ids = Request::getArray('id', [0]);

            $row = Supergroup::oneOrNew($ids ? (int) reset($ids) : 0);
        }

        // Only super groups that are not registered yet
        $db = App::get('db');
        $db->setQuery(
            "SELECT gidNumber, cn, description FROM `#__xgroups`
            WHERE type=3 AND gidNumber NOT IN (SELECT gidNumber FROM `#__installer_supergroups`)
            ORDER BY description, cn",
        );

        $this->view
            ->set('row', $row)
            ->set('clearToken', $clearToken)
            ->set('groups', $db->loadObjectList())
            ->setLayout('edit')
            ->display();
    }

    /**
     * Save a registration
     *
     * @return  void
     */
    public function saveTask()
    {
        // Check for request forgeries
        Request::checkToken();

        $fields = Request::getArray('fields', [], 'post');
        $id     = isset($fields['id']) ? (int) $fields['id'] : 0;

        if (!User::authorise($id ? 'core.edit' : 'core.create', $this->option)) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        $row = Supergroup::oneOrNew($id);

        if ($id && $row->isNew()) {
            Notify::error(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_REGISTERED'));
            $this->cancelTask();

            return;
        }

        // The group is settled once registered; another one is another registration
        if ($row->isNew()) {
            $row->set('gidNumber', isset($fields['gidNumber']) ? (int) $fields['gidNumber'] : 0);
        }

        $url    = isset($fields['url']) ? trim($fields['url']) : '';
        $branch = isset($fields['git_branch']) ? trim($fields['git_branch']) : '';
        $token  = isset($fields['apikey']) ? trim($fields['apikey']) : '';
        $clear  = !empty($fields['clear_apikey']);
        $saved  = (string) $row->get('apikey');

        if ($token !== '') {
            $row->set('apikey', $token);
        } elseif ($clear || $this->server($url) !== $this->server((string) $row->get('url'))) {
            // A token is for the server it was given for. Sending it to another
            // one because only the URL was edited would give it away.
            //
            // The form never shows the token, so blank otherwise means keep it
            $row->set('apikey', '');
        }

        $row->set('url', $url);
        // Custom extensions take "origin/branch" here
        $row->set('git_branch', preg_replace('#^origin/#', '', $branch));

        if (!$row->save()) {
            foreach ($row->getErrors() as $error) {
                Notify::error($error);
            }

            if ($token !== '') {
                Notify::warning(Lang::txt('COM_INSTALLER_SUPERGROUPS_TOKEN_AGAIN'));
            }

            // The form is about what is saved, and that has not changed
            $row->set('apikey', $saved);

            $this->editTask($row, $clear);

            return;
        }

        Notify::success(Lang::txt('COM_INSTALLER_SUPERGROUPS_SAVED'));

        if ($this->getTask() == 'apply') {
            $this->editTask($row);

            return;
        }

        $this->cancelTask();
    }

    /**
     * Get the server that a URL is on
     *
     * @param   string  $url
     * @return  string  Host and port
     */
    private function server($url)
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host ? strtolower($host) . ':' . (parse_url($url, PHP_URL_PORT) ?: 443) : '';
    }

    /**
     * Show what installing or updating would bring in
     *
     * @return  void
     */
    public function updateTask()
    {
        $this->run('check', 'fetched');
    }

    /**
     * Install or update
     *
     * @return  void
     */
    public function doupdateTask()
    {
        $this->run('update', 'merged');
    }

    /**
     * Run a muse command on the selected super groups and show how it went
     *
     * @param   string  $command
     * @param   string  $layout
     * @return  void
     */
    private function run($command, $layout)
    {
        // Check for request forgeries
        Request::checkToken();

        // This puts code on the site, so it needs what enabling an extension does
        if (
            !User::authorise('core.edit', $this->option)
            || !User::authorise('core.edit.state', $this->option)
        ) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        $ids = array_filter(array_map('intval', Request::getArray('id', [])));

        if (!$ids) {
            Notify::warning(Lang::txt('COM_INSTALLER_SUPERGROUPS_NONE_SELECTED'));
            $this->cancelTask();

            return;
        }

        $success = [];
        $failed  = [];

        foreach ($ids as $id) {
            $row = Supergroup::oneOrNew($id);

            if ($row->isNew()) {
                continue;
            }

            $group = $row->supergroup();

            $item = [
                'id'     => $id,
                'title'  => $group
                    ? $group->get('description') . ' (' . $group->get('cn') . ')'
                    : Lang::txt('COM_INSTALLER_SUPERGROUPS_GROUP_GONE', $row->get('gidNumber')),
                'result' => [],
                'errors' => [],
            ];

            $response = $this->muse($command, 'installer:supergroup', ['--id=' . $id]);

            $item['result'] = $response['result'];
            $item['errors'] = $response['errors'];

            if (!$item['errors']) {
                $item = $this->migrate($row, $item, $command == 'check');
            }

            if ($item['errors']) {
                $failed[] = $item;
            } else {
                $success[] = $item;
            }
        }

        $this->view
            ->set('success', $success)
            ->set('failed', $failed)
            ->setLayout($layout)
            ->display();
    }

    /**
     * Run the migrations of a super group, on the group's own database
     *
     * The ones already in the folder can be pending with no code to update, when
     * they failed before or were never run.
     *
     * @param   \Components\Installer\Admin\Models\Supergroup  $row
     * @param   array<mixed>   $item    What to show for the group
     * @param   bool    $dryRun  Only list the ones to run
     * @return  array<mixed>
     */
    private function migrate($row, $item, $dryRun)
    {
        $item['migrations'] = [];

        if ($item['result']['migrations'] == 'none') {
            return $item;
        }

        if ($item['result']['migrations'] == 'no database') {
            $item['notice'] = Lang::txt('COM_INSTALLER_SUPERGROUPS_MIGRATIONS_NO_DATABASE');
            return $item;
        }

        $arguments = ['--group=' . $row->supergroup()->get('cn'), '-i'];

        if (!$dryRun) {
            $arguments[] = '-f';
        }

        $response = $this->muse('migrate', 'group', $arguments);
        $list     = $dryRun ? 'pending' : 'complete';

        if ($response['errors'] && $dryRun) {
            // The code can still be updated, which may well be the fix
            $item['notice'] = Lang::txt('COM_INSTALLER_SUPERGROUPS_MIGRATIONS_UNKNOWN');
        } elseif ($response['errors']) {
            $item['errors'] = array_merge([
                Lang::txt('COM_INSTALLER_SUPERGROUPS_MIGRATIONS_FAILED'),
            ], $response['errors']);
        } elseif (!empty($response['result'][$list])) {
            $item['migrations'] = array_map('basename', (array) $response['result'][$list]);
        }

        return $item;
    }

    /**
     * Call muse and sort what it says into a result and errors
     *
     * @param   string  $command
     * @param   string  $task
     * @param   array<mixed>   $arguments
     * @return  array<mixed>   result, errors
     */
    private function muse($command, $task, $arguments)
    {
        $response = Cli::callWithStatus($command, $task, $arguments);

        Supergroup::reconnect();

        $output   = trim($response['output']);
        $result   = json_decode($output, true);

        if ($response['status'] === 0 && ($output === '' || is_array($result))) {
            return ['result' => (array) $result, 'errors' => []];
        }

        // What muse means to say is in the array; anything else is PHP or the shell
        $errors = is_array($result) ? array_filter($result, 'is_string') : [$output];
        $errors = array_filter($errors, static fn($value) => $value !== '');

        return [
            'result' => [],
            'errors' => $errors ?: [Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_MUSE', $response['status'])],
        ];
    }

    /**
     * Remove registrations
     *
     * This leaves the group's folder as it is. The group is still using it.
     *
     * @return  void
     */
    public function removeTask()
    {
        // Check for request forgeries
        Request::checkToken();

        if (!User::authorise('core.delete', $this->option)) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        $removed = 0;

        foreach (array_filter(array_map('intval', Request::getArray('id', []))) as $id) {
            $row = Supergroup::oneOrNew($id);

            if ($row->isNew()) {
                continue;
            }

            if (!$row->destroy()) {
                Notify::error($row->getError());
                continue;
            }

            $removed++;
        }

        if ($removed) {
            Notify::success(Lang::txt('COM_INSTALLER_SUPERGROUPS_REMOVED', $removed));
        }

        $this->cancelTask();
    }
}
