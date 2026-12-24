<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Admin\Controllers;

use Hubzero\Component\AdminController;
use Hubzero\Config\Registry;
use Hubzero\User\Group;
use Components\Groups\Helpers\Permissions;
use Components\Groups\Models\Page;
use Components\Groups\Models\Log;
use Components\Groups\Helpers\Gitlab;
use Components\Groups\Models\Orm\Field;
use Hubzero\Facades\Filesystem;
use Hubzero\Facades\Request;
use Hubzero\Facades\Config;
use Hubzero\Facades\Event;
use Hubzero\Facades\Route;
use Hubzero\Facades\Lang;
use Hubzero\Facades\User;
use Hubzero\Facades\Date;
use Hubzero\Facades\App;
use Hubzero\Facades\Component;
use Hubzero\Facades\Notify;

/**
 * Groups controller class for managing membership and group info
 */
class Manage extends AdminController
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

        $this->registerTask('publish', 'state');
        $this->registerTask('unpublish', 'state');
        $this->registerTask('archive', 'state');

        parent::execute();
    }

    /**
     * Displays a list of groups
     *
     * @return  void
     */
    public function displayTask()
    {
        $filters = [
            // Filters for getting a result count
            'limit'      => 'all',
            'fields'     => ['COUNT(*)'],
            'authorized' => 'admin',
            // Incoming
            'type'       => [Request::getState(
                $this->option . '.browse.type',
                'type',
                'all',
            )],
            'search'     => urldecode(Request::getState(
                $this->option . '.browse.search',
                'search',
                '',
            )),
            'discoverability' => Request::getState(
                $this->option . '.browse.discoverability',
                'discoverability',
                '',
            ),
            'policy'     => Request::getState(
                $this->option . '.browse.policy',
                'policy',
                '',
            ),
            'state'     => Request::getState(
                $this->option . '.browse.state',
                'state',
                -1,
            ),
            'sort'       => Request::getState(
                $this->option . '.browse.sort',
                'filter_order',
                'cn',
            ),
            'sort_Dir'   => Request::getState(
                $this->option . '.browse.sortdir',
                'filter_order_Dir',
                'ASC',
            ),
            'approved'   => Request::getString('approved'),
            //'published'  => Request::getInt('published', 1),
            'created'    => Request::getString('created', ''),
        ];
        $filters['sortby'] = $filters['sort'] . ' ' . $filters['sort_Dir'];

        $canDo = \Components\Groups\Helpers\Permissions::getActions('group');
        if (!$canDo->get('core.admin')) {
            if (
                $filters['type'][0] == 'system'
                || $filters['type'][0] == "0"
                || $filters['type'][0] == null
            ) {
                $filters['type'] = ['all'];
            }

            if ($filters['type'][0] == 'all') {
                $filters['type'] = [
                    //0,  No system groups
                    1,  // hub
                    2,  // project
                    3,   // super
                ];
            }
        }

        if ($filters['state'] >= 0) {
            $filters['published'] = $filters['state'];
        }

        // Get a record count
        $this->view->set('total', Group::find($filters));

        // Filters for returning results
        $filters['limit']  = Request::getState(
            $this->option . '.browse.limit',
            'limit',
            Config::get('list_limit'),
            'int',
        );
        $filters['start']  = Request::getState(
            $this->option . '.browse.limitstart',
            'limitstart',
            0,
            'int',
        );
        // In case limit has been changed, adjust limitstart accordingly
        $filters['start']  = ($filters['limit'] != 0 ? (floor(
            $filters['start'] / $filters['limit'],
        ) * $filters['limit']) : 0);
        $filters['fields'] = ['cn', 'description', 'published', 'gidNumber', 'type'];

        // Get a list of all groups
        $this->view->set('rows', []);
        if ($this->view->get('total') > 0) {
            if ($rows = Group::find($filters)) {
                $this->view->set('rows', $rows);
            }
        }
        $this->view->set('filters', $filters);

        // Set any errors
        foreach ($this->getErrors() as $error) {
            $this->view->setError($error);
        }

        // pass config to view
        $this->view->set('config', $this->config);

        // Output the HTML
        $this->view->display();
    }

    /**
     * Displays an edit form
     *
     * @return  void
     */
    public function editTask()
    {
        Request::setVar('hidemainmenu', 1);

        // Incoming
        $id = Request::getArray('id', []);

        // Get the single ID we're working with
        $id = (!empty($id)) ? $id[0] : 0;

        // determine task
        $task = (!$id ? 'create' : 'edit');

        $group = new Group();
        $group->read($id);

        // Make sure we are authorized
        if (!$this->canPerform($task, $group)) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Get custom fields and their values
        $customFields = Field::all()
            ->order('ordering', 'asc')
            ->rows();

        $customAnswers = [];
        foreach ($customFields as $field) {
            $fieldName = $field->get('name');
            $customAnswers[$fieldName] = $field->collectGroupAnswers($group->get('gidNumber'));
        }

        // Output the HTML
        $this->view
            ->setErrors($this->getErrors())
            ->setLayout('edit')
            ->set('group', $group)
            ->set('customFields', $customFields)
            ->set('customAnswers', $customAnswers)
            ->display();
    }

    /**
     * Recursive array_map
     *
     * @param   callable  $func  Function to map
     * @param   array<mixed>   $arr   Array to process
     * @return  array<mixed>
     */
    protected function multiArrayMap($func, $arr)
    {
        $newArr = [];

        foreach ($arr as $key => $value) {
            $newArr[$key] = (is_array($value) ? $this->multiArrayMap($func, $value) : $func($value));
        }

        return $newArr;
    }

    /**
     * Saves changes to a group or saves a new entry if creating
     *
     * @return  void
     */
    public function saveTask()
    {
        // Check for request forgeries
        Request::checkToken();

        // Incoming
        $g = Request::getArray('group', [], 'post');
        $g = $this->multiArrayMap('trim', $g);

        $customFields = Field::all()->rows();
        $customFieldForm = Request::getArray('customfields', []);

        // Instantiate a Group object
        $group = new Group();

        // Is this a new entry or updating?
        $isNew = false;
        if (!$g['gidNumber']) {
            $isNew = true;

            // Set the task - if anything fails and we re-enter edit mode
            // we need to know if we were creating new or editing existing
            //$this->_task = 'new';
            $before = new Group();
        } else {
            //$this->_task = 'edit';

            // Load the group
            $group->read($g['gidNumber']);
            $before = clone($group);
        }

        $task = ($this->task == 'edit') ? 'edit' : 'create';

        if (!$this->canPerform($task, $group)) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Check for any missing info
        if (!$g['cn']) {
            $this->setError(Lang::txt('COM_GROUPS_ERROR_MISSING_INFORMATION') . ': ' . Lang::txt('COM_GROUPS_CN'));
        }
        if (!$g['description']) {
            //$this->setError(Lang::txt('COM_GROUPS_ERROR_MISSING_INFORMATION') . ': ' . Lang::txt('COM_GROUPS_TITLE'));
            $g['description'] = $g['cn'];
        }

        // Push back into edit mode if any errors
        if ($this->getError()) {
            foreach ($g as $k => $v) {
                $group->set($k, $v);
            }
            // Output the HTML
            $this->view
                ->setErrors($this->getErrors())
                ->setLayout('edit')
                ->set('group', $group)
                ->set('customFields', $customFields)
                ->set('customAnswers', $customFieldForm)
                ->display();
            return;
        }

        $g['cn'] = strtolower($g['cn']);

        // Ensure the data passed is valid
        if (!$this->validCn($g['cn'], true)) {
            $this->setError(Lang::txt('COM_GROUPS_ERROR_INVALID_ID'));
        }

        //only check if cn exists if we are creating or have changed the cn
        if ($this->task == 'new' || $group->get('cn') != $g['cn']) {
            if (Group::exists($g['cn'], true)) {
                $this->setError(Lang::txt('COM_GROUPS_ERROR_GROUP_ALREADY_EXIST'));
            }
        }

        foreach ($customFields as $field) {
            $field->setFormAnswers($customFieldForm);
            if (!$field->validate()) {
                $this->setError($field->getError());
            }
        }

        // Push back into edit mode if any errors
        if ($this->getError()) {
            foreach ($g as $k => $v) {
                $group->set($k, $v);
            }
            // Output the HTML
            $this->view
                ->setErrors($this->getErrors())
                ->setLayout('edit')
                ->set('group', $group)
                ->set('customFields', $customFields)
                ->set('customAnswers', $customFieldForm)
                ->display();
            return;
        }

        // group params
        $gparams = new Registry($group->get('params'));
        $gparams->merge(new Registry($g['params']));

        // set membership control param
        $membership_control = (isset($g['params']['membership_control'])) ? 1 : 0;
        $gparams->set('membership_control', $membership_control);
        $params = $gparams->toString();

        // Set the group changes and save
        $group->set('cn', $g['cn']);
        $group->set('type', $g['type']);
        $group->set('approved', $g['approved']);
        $group->set('published', $g['published']);
        if ($isNew) {
            $group->create();

            $group->set('published', 1);
            $group->set('approved', 1);
            $group->set('created', Date::toSql());
            $group->set('created_by', User::get('id'));

            $group->add('managers', [User::get('id')]);
            $group->add('members', [User::get('id')]);
        }
        $group->set('description', $g['description']);
        $group->set('discoverability', $g['discoverability']);
        $group->set('join_policy', $g['join_policy']);
        if (isset($g['public_desc'])) {
            $group->set('public_desc', $g['public_desc']);
        }
        if (isset($g['private_desc'])) {
            $group->set('private_desc', $g['private_desc']);
        }
        $group->set('restrict_msg', $g['restrict_msg']);
        $group->set('logo', $g['logo']);
        $group->set('plugins', $g['plugins']);
        // Integer column: '' is rejected by strict SQL mode, so cast (unset means 0)
        $group->set(
            'discussion_email_autosubscribe',
            isset($g['discussion_email_autosubscribe']) ? (int) $g['discussion_email_autosubscribe'] : 0,
        );
        $group->set('params', $params);
        $group->update();

        foreach ($customFields as $field) {
            $field->saveGroupAnswers($group->get('gidNumber'));
        }

        // create home page
        if ($isNew) {
            // create page
            $page = new Page([
                'gidNumber' => $group->get('gidNumber'),
                'parent'    => 0,
                'lft'       => 1,
                'rgt'       => 2,
                'depth'     => 0,
                'alias'     => 'overview',
                'title'     => 'Overview',
                'state'     => 1,
                'privacy'   => 'default',
                'home'      => 1,
            ]);
            $page->store(false);

            // create page version
            $version = new Page\Version([
                'pageid'     => $page->get('id'),
                'version'    => 1,
                'content'    => "<!-- {FORMAT:HTML} -->\n<p>[[Group.DefaultHomePage()]]</p>",
                'created'    => Date::of('now')->toSql(),
                'created_by' => User::get('id'),
                'approved'   => 1,
            ]);
            $version->store(false);
        }

        // Get plugins
        Event::trigger('groups.onGroupAfterSave', [$before, $group]);

        // log edit
        Log::log([
            'gidNumber' => $group->get('gidNumber'),
            'action'    => 'group_edited',
            'comments'  => 'edited by administrator',
        ]);

        // handle special groups
        if ($group->isSuperGroup()) {
            $this->handleSuperGroup($group);

            // git lab stuff
            $this->handSuperGroupGitlab($group);
        }

        // Output messsage and redirect
        Notify::success(Lang::txt('COM_GROUPS_SAVED'));

        if ($this->getTask() == 'apply') {
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&controller='
                        . $this->controller
                        . '&task=edit&id='
                        . $group->get('gidNumber'),
                    false,
                ),
            );
        }

        $this->cancelTask();
    }

    /**
     * Generate default template files for special groups
     *
     * @param   \Hubzero\User\Group  $group  \Hubzero\User\Group
     * @return  void
     */
    private function handleSuperGroup($group)
    {
        // get the upload path for groups
        $uploadPath = PATH_APP
            . DS
            . trim($this->config->get('uploadpath', '/site/groups'), DS)
            . DS
            . $group->get('gidNumber');

        // get the source path
        $srcTplPath = null;

        $db = App::get('db');
        $query = $db->getQuery();
        $query->select('s.id, s.home, s.template, s.params, e.protected');
        $query->from('#__template_styles', 's');
        $query->where('s.client_id', '=', 0);
        $query->where('e.enabled', '=', 1);
        $query->where('s.home', '=', 1);
        $query->leftJoin('#__extensions as e', 'e.element', 's.template');
        $query->where('e.type', '=', 'template');
        // A column-to-column condition: where() would bind 's.client_id' as a string
        $query->whereRaw('e.client_id = s.client_id');
        $db->setQuery($query);
        $template = $db->loadObject();
        if ($template) {
            foreach ([PATH_APP, PATH_CORE] as $path) {
                if (is_dir($path . DS . 'templates' . DS . $template->template . DS . 'super')) {
                    $srcTplPath = $path . DS . 'templates' . DS . $template->template . DS . 'super';
                    break;
                }
            }
        }

        $srcPath = dirname(dirname(__DIR__)) . DS . 'super' . DS . 'default' . DS . '.';

        // create group folder if one doesnt exist
        if (!is_dir($uploadPath)) {
            if (!Filesystem::makeDirectory($uploadPath)) {
                Notify::error(Lang::txt('COM_GROUPS_SUPER_UNABLE_TO_CREATE'));
            }
        }

        // make sure folder is writable
        if (!is_writable($uploadPath)) {
            Notify::error(Lang::txt('COM_GROUPS_SUPER_FOLDER_NOT_WRITABLE', $uploadPath));
            return;
        }

        // We need to handle templates a little differently
        if ($srcTplPath) {
            $uploadTplPath = $uploadPath . DS . 'template';
            shell_exec("cp -rf " . escapeshellarg($srcTplPath) . " " . escapeshellarg($uploadTplPath) . " 2>&1");
        }

        // copy over default template recursively
        // must have  /. at the end of source path to get all items in that directory
        // also doesnt overwrite already existing files/folders
        shell_exec("cp -rn " . escapeshellarg($srcPath) . " " . escapeshellarg($uploadPath) . " 2>&1");

        // make sure files are group read and writable
        // make sure files are all group owned properly
        shell_exec("chmod -R 2770 " . escapeshellarg($uploadPath) . " 2>&1");
        shell_exec(
            "chgrp -R "
                . escapeshellarg($this->config->get('super_group_file_owner', 'access-content'))
                . " "
                . escapeshellarg($uploadPath)
                . " 2>&1",
        );

        // get all current users granted permissionss
        $this->database->setQuery("SHOW GRANTS FOR CURRENT_USER();");
        $grants = $this->database->loadColumn() ?? [];

        // look at all current users granted permissions
        $canCreateSuperGroupDB = false;

        if (count($grants) > 0) {
            foreach ($grants as $grant) {
                if (preg_match('/sg\\\\_%/', $grant)) {
                    $canCreateSuperGroupDB = true;
                }
            }
        }

        // create super group DB if doesnt already exist
        if ($canCreateSuperGroupDB) {
            $this->database->setQuery("CREATE DATABASE IF NOT EXISTS `sg_{$group->get('cn')}`;");
            $this->database->query();
        } else {
            Notify::warning(Lang::txt('COM_GROUPS_SUPER_UNABLE_TO_CREATE_DB_PERMISSIONS'));
        }

        // check to see if we have a super group db config
        $supergroupDbConfigFile = '/etc/supergroup.conf';
        if (!file_exists($supergroupDbConfigFile)) {
            Notify::warning(Lang::txt('COM_GROUPS_SUPER_UNABLE_TO_LOAD_CONFIG'));
        } else {
            // get hub super group database config file
            $supergroupDbConfig = include $supergroupDbConfigFile;

            // define username, password, and database to be written in config
            $username = (isset($supergroupDbConfig['username'])) ? $supergroupDbConfig['username'] : '';
            $password = (isset($supergroupDbConfig['password'])) ? $supergroupDbConfig['password'] : '';
            $database = 'sg_' . $group->get('cn');

            //write db config in super group
            $dbConfigFile     = $uploadPath . DS . 'config' . DS . 'db.php';
            $dbConfigContents = "<?php\n\treturn array(\n\t\t'host'     => 'localhost',\n\t\t'port'     => "
                . "'',\n\t\t'user' => '{$username}',\n\t\t'password' => '{$password}',\n\t\t'database' => "
                . "'{$database}',\n\t\t'prefix'   => ''\n\t);";

            // write db config file
            if (!file_exists($dbConfigFile)) {
                if (!file_put_contents($dbConfigFile, $dbConfigContents)) {
                    Notify::error(Lang::txt('COM_GROUPS_SUPER_UNABLE_TO_WRITE_CONFIG'));
                }
            }
        }

        // log super group change
        Log::log([
            'gidNumber' => $group->get('gidNumber'),
            'action'    => 'super_group_created',
            'comments'  => '',
        ]);
    }

    /**
     * Create necessary super groups files
     *
     * @param   \Hubzero\User\Group  $group
     * @return  void
     */
    private function handSuperGroupGitlab($group)
    {
        $client = new Gitlab();
        if (!$client->validate()) {
            return;
        }

        // make sure this is production hub
        $environment = strtolower(Config::get('application_env', 'development'));
        if (substr($environment, 0, 10) != 'production') {
            return;
        }

        // build group & project names
        $host        = explode('.', $_SERVER['HTTP_HOST']);
        $groupName   = 'hub-' . strtolower($host[0]);
        $projectName = 'sg_' . $group->get('cn');

        // Search for group in Gitlab
        $gitLabGroup = $client->groups($groupName);

        // create group if doesnt exist
        if (array_key_exists('message', $gitLabGroup)) {
            Notify::error("Error requesting groups: " . $gitLabGroup['message']);
            return;
        } elseif (empty($gitLabGroup)) {
            $gitLabGroup = $client->createGroup([
                'name' => $groupName,
                'path' => $groupName,
            ]);
            // Possible error check here
        } elseif (count($gitLabGroup) > 1) {  // If search returns more than one match, return with error.
            Notify::error(Lang::txt('COM_GROUPS_GITLAB_GET_GROUPS_MORE_THAN_ONE') . $groupName);
            return;
        } else {
            // Exactly one: grab first element of array
            $gitLabGroup = $gitLabGroup[0];
        }

        //Search for project in Gitlab
        $gitLabProject = $client->projects($projectName);

        // create project if doesnt exist
        if (array_key_exists('message', $gitLabProject)) {
            Notify::error("Error requesting projects: " . $gitLabProject['message']);
            return;
        } elseif (empty($gitLabProject)) {
            $gitLabProject = $client->createProject([
                'namespace_id'           => $gitLabGroup['id'],
                'name'                   => $projectName,
                'description'            => $group->get('description'),
                'issues_enabled'         => true,
                'merge_requests_enabled' => true,
                'wiki_enabled'           => true,
                'snippets_enabled'       => true,
            ]);
            // Possible error check here
        } else {
            // search result must match hub group name to gitlab project name exactly or create new gitlab project
            foreach ($gitLabProject as $glproj) {
                if ($glproj['name'] == $projectName) {
                    $gitLabProject = $glproj;
                    break;
                } else {
                    $gitLabProject = null;
                }
            }
            // create project if doesnt exist
            if (empty($gitLabProject)) {
                $gitLabProject = $client->createProject([
                    'namespace_id'           => $gitLabGroup['id'],
                    'name'                   => $projectName,
                    'description'            => $group->get('description'),
                    'issues_enabled'         => true,
                    'merge_requests_enabled' => true,
                    'wiki_enabled'           => true,
                    'snippets_enabled'       => true,
                ]);
                // Possible error checking here
            }
        }

        // path to group folder
        $uploadPath = PATH_APP
            . DS
            . trim($this->config->get('uploadpath', '/site/groups'), DS)
            . DS
            . $group->get('gidNumber');

        // build author info for making first commit
        $authorInfo = escapeshellarg(Config::get('sitename') . ' Groups <groups@' . $_SERVER['HTTP_HOST'] . '>');

        // check to see if we already have git repo
        // only run gitlab setup once.
        if (is_dir($uploadPath . DS . '.git')) {
            return;
        }

        // url
        $url_bits = parse_url($gitLabProject['http_url_to_repo']) ?: [];
        $gitLabUrl = ($url_bits["scheme"] ?? '')
            . '://oauth2:'
            . $client->get('token')
            . '@'
            . ($url_bits["host"] ?? '')
            . ($url_bits["path"] ?? '');

        // build command to run via shell
        // this will init the git repo, make the initial commit and push to the repo management machine
        $cmd  = 'sh '
            . dirname(dirname(__DIR__))
            . DS
            . 'admin'
            . DS
            . 'assets'
            . DS
            . 'scripts'
            . DS
            . 'gitlab_setup.sh ';
        $cmd .= escapeshellarg($uploadPath) . ' ' . $authorInfo . ' ' . escapeshellarg($gitLabUrl) . ' 2>&1';

        // execute command
        $output = shell_exec($cmd);
        // Possible error checking here if git push fails (likely will have failed before this)

        // protect master branch
        // allows only admins to accept Merge Requests
        $protected = $client->protectBranch([
            'id'     => $gitLabProject['id'],
            'branch' => 'master',
        ]);
        if (array_key_exists('message', $protected)) {
            Notify::error("Error on branch protection: " . $protected['message']);
            return;
        }
    }

    /**
     * Fetch from Gitlab
     *
     * @return  void
     */
    public function updateTask()
    {
        // Check for request forgeries
        Request::checkToken();

        // Incoming
        $ids = Request::getArray('id', []);

        // Get the single ID we're working with

        // empty list?
        if (empty($ids)) {
            $this->cancelTask();

            return;
        }

        // Get GitLab client
        $client = new Gitlab();
        if (!$client->validate()) {
            return;
        }

        // vars to hold results of pull
        $success = [];
        $failed  = [];

        // loop through each group and pull code from repos
        foreach ($ids as $id) {
            // Load the group page
            $group = Group::getInstance($id);

            // Ensure we found the group info
            if (!$group) {
                continue;
            }

            // make sure its a super group
            if (!$group->isSuperGroup()) {
                $failed[] = ['group' => $group->get('cn'), 'message' => Lang::txt('COM_GROUPS_GITLAB_NOT_SUPER_GROUP')];
                continue;
            }

            // path to group folder
            $uploadPath = PATH_APP
                . DS
                . trim($this->config->get('uploadpath', '/site/groups'), DS)
                . DS
                . $group->get('gidNumber');

            // make sure we have an upload path
            if (!is_dir($uploadPath)) {
                if (!Filesystem::makeDirectory($uploadPath)) {
                    $failed[] = [
                        'group' => $group->get('cn'),
                        'message' => Lang::txt('COM_GROUPS_GITLAB_UPLOAD_PATH_DOESNT_EXIST'),
                    ];
                    continue;
                }
            }

            // make sure we have a git repo
            if (!is_dir($uploadPath . DS . '.git')) {
                // only do stage setup on stage
                $environment = strtolower(Config::get('application_env', 'development'));
                if (substr($environment, 0, 7) != 'staging') {
                    $failed[] = [
                        'group' => $group->get('cn'),
                        'message' => Lang::txt('COM_GROUPS_GITLAB_NOT_MANAGED_BY_GIT'),
                    ];
                    continue;
                }

                // build group & project names
                $host        = explode('.', $_SERVER['HTTP_HOST']);
                $tld         = array_pop($host);
                $groupName   = 'hub-' . strtolower((string) end($host));
                $projectName = 'sg_' . $group->get('cn');

                // get gitlab config
                $gitlabUrl = $this->config->get('super_gitlab_url', '');
                $gitlabKey = $this->config->get('super_gitlab_key', '');

                // instantiate new gitlab client
                $gitlabGroup   = $client->group($groupName);
                $gitlabProject = $client->project($projectName);

                // if we didnt get both a matching project & group continue
                if (!$gitlabGroup || !$gitlabProject) {
                    $failed[] = [
                        'group' => $group->get('cn'),
                        'message' => Lang::txt('COM_GROUPS_GITLAB_NOT_MANAGED_BY_GIT'),
                    ];
                    continue;
                }

                // url
                $url_bits = parse_url($gitlabProject['http_url_to_repo']) ?: [];
                $gitLabUrl = ($url_bits["scheme"] ?? '')
                    . '://oauth2:'
                    . $gitlabKey
                    . '@'
                    . ($url_bits["host"] ?? '')
                    . ($url_bits["path"] ?? '');

                // setup stage environment
                $cmd  = 'sh '
                    . dirname(dirname(__DIR__))
                    . DS
                    . 'admin'
                    . DS
                    . 'assets'
                    . DS
                    . 'scripts'
                    . DS
                    . 'gitlab_setup_stage.sh ';
                // as _handleSuperGroup/_handSuperGroupGitlab above
                $cmd .= escapeshellarg(str_replace('/' . $group->get('gidNumber'), '', $uploadPath))
                    . ' '
                    . escapeshellarg((string) $group->get('gidNumber'))
                    . ' '
                    . escapeshellarg((string) $group->get('cn'))
                    . ' '
                    . escapeshellarg((string) $gitLabUrl)
                    . ' 2>&1';

                // execute command
                $output = shell_exec($cmd);
            }

            // build command to run via shell
            $cmd = "cd {$uploadPath} && ";

            if (!isset($user)) {
                $user = Component::params('com_update')->get('system_user', 'hubadmin');
            }

            // Check to make sure using correct token
            $output = shell_exec($cmd . "git remote -v");
            // A repo with no remote yet prints nothing; indexing that is a
            // PHP 8 warning (500) on Fetch. parse_url() leaves 'pass' out
            // when the URL carries no credentials.
            $remote   = explode(" ", (string) $output);
            $remote   = isset($remote[1]) ? explode("\t", $remote[1]) : [];
            $url_bits = isset($remote[1]) ? parse_url($remote[1]) : false;
            $gitLabKey = $client->get('token');
            if (
                is_array($url_bits)
                    && isset($url_bits['scheme'], $url_bits['user'], $url_bits['host'], $url_bits['path'])
                && (!isset($url_bits['pass']) || $url_bits['pass'] !== $gitLabKey)
            ) {
                $gitLabUrl = $url_bits["scheme"]
                    . '://'
                    . $url_bits["user"]
                    . ':'
                    . $gitLabKey
                    . '@'
                    . $url_bits["host"]
                    . $url_bits["path"];
                $rcmd  = 'sh '
                    . dirname(dirname(__DIR__))
                    . DS
                    . 'admin'
                    . DS
                    . 'assets'
                    . DS
                    . 'scripts'
                    . DS
                    . 'gitlab_reset_remote.sh ';
                $rcmd .= escapeshellarg((string) $uploadPath) . ' ' . escapeshellarg((string) $gitLabUrl) . ' 2>&1';
                $output = shell_exec($rcmd);
            }

            // The tasks and command to be performed
            $task = 'group';
            $museCmd = 'update';

            // Run as (hubadmin)
            $sudo =  '/usr/bin/sudo -u ' . escapeshellarg((string) $user) . ' ';

            // Determines the path to muse and run the group update muse command
            $cmd .= $sudo . PATH_CORE . '/bin/muse ' . $task . ' ' . $museCmd . ' --format=json';

            // Execute and format the output. Muse prints nothing when there is
            // nothing new, so only the exit status tells that from not having run.
            $lines  = [];
            $status = 1;
            exec($cmd, $lines, $status);

            $response = trim(implode("\n", $lines));
            $output   = json_decode($response, true);

            // Did we fail? Muse lists what git said where the incoming changes would
            // be when it could not reach or log in to the remote, or has no such
            // branch. A change starts with its author, so it does not match.
            if (
                $status !== 0
                || ($response !== '' && !is_array($output))
                || preg_grep('/^(fetch failed|fatal):/i', (array) $output)
            ) {
                if (!is_array($output)) {
                    $output = [
                        $response !== '' ? $response : Lang::txt('COM_GROUPS_GITLAB_MUSE_FAILED', $status),
                    ];
                }

                // add failed message
                $failed[] = ['group' => $group->get('cn'), 'message' => $output];
            } else {
                // code is up to date
                $output = $output ?: [Lang::txt('COM_GROUPS_FETCH_CODE_UP_TO_DATE')];

                // add success message
                $success[] = ['group' => $group->get('cn'), 'message' => $output];
            }
        }

        // display view
        $this->view
            ->set('success', $success)
            ->set('failed', $failed)
            ->set('config', $this->config)
            ->setLayout('fetched')
            ->display();
    }

    /**
     * Merge From from Gitlab
     *
     * @return  void
     */
    public function doUpdateTask()
    {
        // Check for request forgeries
        Request::checkToken();

        // Incoming
        $ids = Request::getArray('id', []);

        // Get the single ID we're working with

        // empty list?
        if (empty($ids)) {
            Notify::warning(Lang::txt('There are no eligible merge requests.'));
            $this->cancelTask();

            return;
        }

        // vars to hold results of pull
        $success = [];
        $failed  = [];

        // loop through each group and pull code from repos
        foreach ($ids as $id) {
            // Load the group page
            $group = Group::getInstance($id);

            // Ensure we found the group info
            if (!$group) {
                continue;
            }

            // make sure its a super group
            if (!$group->isSuperGroup()) {
                $failed[] = [
                    'group'   => $group->get('cn'),
                    'message' => Lang::txt('COM_GROUPS_GITLAB_NOT_SUPER_GROUP'),
                ];
                continue;
            }

            // path to group folder
            $uploadPath = PATH_APP
                . DS
                . trim($this->config->get('uploadpath', '/site/groups'), DS)
                . DS
                . $group->get('gidNumber');

            // make sure we have an upload path
            if (!is_dir($uploadPath)) {
                if (!Filesystem::makeDirectory($uploadPath)) {
                    $failed[] = [
                        'group'   => $group->get('cn'),
                        'message' => Lang::txt('COM_GROUPS_GITLAB_UPLOAD_PATH_DOESNT_EXIST'),
                    ];
                    continue;
                }
            }

            // build command to run via shell
            $cmd = "cd {$uploadPath} && ";

            if (!isset($user)) {
                $user = Component::params('com_update')->get('system_user', 'hubadmin');
            }

            // The tasks and command to be perofmred
            $task = 'group';
            $museCmd = 'update';

            // Run as (hubadmin)
            $sudo =  '/usr/bin/sudo -u ' . escapeshellarg((string) $user) . ' ';

            // Determines the path to muse and run the group update muse command
            $cmd .= $sudo . PATH_CORE . '/bin/muse ' . $task . ' ' . $museCmd . ' -f --no-colors';

            // this will fetch and merge the branch the checkout follows
            $lines  = [];
            $status = 1;
            exec($cmd, $lines, $status);

            $output = implode("\n", $lines);

            // Muse announces the update before it tries, and ends that line with
            // "complete" only if it worked. Otherwise git's message is there.
            $updated = $status === 0 && preg_match('/Updating the repository\.\.\.\s*complete/i', $output);

            if ($updated) {
                $museCmd = 'migrate';
                $cmd = "cd {$uploadPath} && ";
                $cmd .= $sudo . PATH_CORE . '/bin/muse ' . $task . ' ' . $museCmd . ' -f --no-colors';

                $output .= "\n" . shell_exec($cmd);
            } elseif (trim($output) === '') {
                $output = Lang::txt('COM_GROUPS_GITLAB_MUSE_FAILED', $status);
            }

            // did we succeed
            if ($updated) {
                // add success message
                $success[] = [
                    'group'   => $group->get('cn'),
                    'message' => $output,
                ];
            } else {
                // add failed message
                $failed[] = [
                    'group'   => $group->get('cn'),
                    'message' => $output,
                ];
            }
        }

        // display view
        $this->view
            ->setLayout('merged')
            ->set('success', $success)
            ->set('failed', $failed)
            ->set('config', $this->config)
            ->display();
    }

    /**
     * Removes a group and all associated information
     *
     * @return  void
     */
    public function deleteTask()
    {
        // Check for request forgeries
        Request::checkToken();

        if (!User::authorise('core.delete', $this->option)) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Incoming
        $ids = Request::getArray('id', []);

        // Get the single ID we're working with

        // Do we have any IDs?
        if (!empty($ids)) {
            foreach ($ids as $id) {
                // Load the group page
                $group = Group::getInstance($id);

                // Ensure we found the group info
                if (!$group) {
                    continue;
                }
                if (!$this->canPerform('delete', $group)) {
                    continue;
                }

                // Get number of group members
                $groupusers    = $group->get('members');
                $groupmanagers = $group->get('managers');
                $members = array_merge($groupusers, $groupmanagers);

                // Start log
                $log  = Lang::txt('COM_GROUPS_SUBJECT_GROUP_DELETED');
                $log .= Lang::txt('COM_GROUPS_TITLE') . ': ' . $group->get('description') . "\n";
                $log .= Lang::txt('COM_GROUPS_ID') . ': ' . $group->get('cn') . "\n";
                $log .= Lang::txt('COM_GROUPS_PUBLIC_TEXT') . ': ' . stripslashes($group->get('public_desc')) . "\n";
                $log .= Lang::txt('COM_GROUPS_PRIVATE_TEXT') . ': ' . stripslashes($group->get('private_desc')) . "\n";
                $log .= Lang::txt('COM_GROUPS_RESTRICTED_MESSAGE')
                    . ': '
                    . stripslashes($group->get('restrict_msg'))
                    . "\n";

                // Log ids of group members
                if ($groupusers) {
                    $log .= Lang::txt('COM_GROUPS_MEMBERS') . ': ';
                    foreach ($groupusers as $gu) {
                        $log .= $gu . ' ';
                    }
                    $log .=  "\n";
                }
                $log .= Lang::txt('COM_GROUPS_MANAGERS') . ': ';
                foreach ($groupmanagers as $gm) {
                    $log .= $gm . ' ';
                }
                $log .= "\n";

                // Trigger the functions that delete associated content
                // Should return logs of what was deleted
                $logs = Event::trigger('groups.onGroupDelete', [$group]);
                if (count($logs) > 0) {
                    $log .= implode('', $logs);
                }

                // Delete group
                if (!$group->delete()) {
                    App::abort(500, 'Unable to delete group');
                }

                // log publishing
                Log::log([
                    'gidNumber' => $group->get('gidNumber'),
                    'action'    => 'group_deleted',
                    'comments'  => $log,
                ]);
            }

            Notify::success(Lang::txt('COM_GROUPS_REMOVED'));
        }

        // Redirect back to the groups page
        $this->cancelTask();
    }

    /**
     * Change the state of one or more groups
     *
     * @return  void
     */
    public function stateTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        if (
            !User::authorise('core.manage', $this->option)
            && !User::authorise('core.admin', $this->option)
            && !User::authorise('core.edit', $this->option)
            && !User::authorise('core.edit.state', $this->option)
        ) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Incoming
        $ids = Request::getArray('id', []);

        // Do we have any IDs?
        if (!empty($ids)) {
            switch ($this->getTask()) {
                case 'publish':
                    $state = 1;
                    $action = 'published';
                    break;

                case 'archive':
                    $state = 2;
                    $action = 'archived';
                    break;

                case 'unpublish':
                default:
                    $state = 0;
                    $action = 'unpublished';
                    break;
            }

            $success = 0;

            //foreach group id passed in
            foreach ($ids as $id) {
                // Load the group page
                $group = new Group();
                // Ensure we found the group info
                if (!$group->read($id)) {
                    continue;
                }

                // Group already has the desired state
                if ($group->get('published') == $state) {
                    continue;
                }

                $before = clone($group);

                // Set the group to be archived
                $group->set('published', $state);
                $group->update();

                // log publishing
                Log::log([
                    'gidNumber' => $group->get('gidNumber'),
                    'action'    => 'group_' . $action,
                    'comments'  => $action . ' by administrator',
                ]);

                // Get plugins
                Event::trigger('groups.onGroupAfterSave', [$before, $group]);

                $success++;
            }

            // Output messsage and redirect
            if ($success) {
                Notify::success(Lang::txt('COM_GROUPS_SUCCESS_' . strtoupper($action), $success));
            }
        }

        $this->cancelTask();
    }

    /**
     * Approve a group
     *
     * @return  void
     */
    public function approveTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        if (
            !User::authorise('core.manage', $this->option)
            && !User::authorise('core.admin', $this->option)
            && !User::authorise('core.edit', $this->option)
            && !User::authorise('core.edit.state', $this->option)
        ) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Incoming
        $ids = Request::getArray('id', []);

        // Get the single ID we're working with

        $i = 0;

        // Do we have any IDs?
        if (!empty($ids)) {
            // foreach group id passed in
            foreach ($ids as $id) {
                // Load the group page
                $group = new Group();
                // Ensure we found the group info
                if (!$group->read($id)) {
                    continue;
                }

                // Set the group to be published and update
                $group->set('approved', 1);
                $group->update();

                // log publishing
                Log::log([
                    'gidNumber' => $group->get('gidNumber'),
                    'action'    => 'group_approved',
                    'comments'  => 'approved by administrator',
                ]);

                $i++;
            }

            if ($i) {
                Notify::success(Lang::txt('COM_GROUPS_APPROVED'));
            }
        }

        // Output messsage and redirect
        $this->cancelTask();
    }

    /**
     * Unapprove a group
     *
     * @return  void
     */
    public function unapproveTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        if (
            !User::authorise('core.manage', $this->option)
            && !User::authorise('core.admin', $this->option)
            && !User::authorise('core.edit', $this->option)
            && !User::authorise('core.edit.state', $this->option)
        ) {
            App::abort(403, Lang::txt('JERROR_ALERTNOAUTHOR'));
        }

        // Incoming
        $ids = Request::getArray('id', []);

        // Get the single ID we're working with

        $i = 0;

        // Do we have any IDs?
        if (!empty($ids)) {
            // foreach group id passed in
            foreach ($ids as $id) {
                // Load the group page
                $group = new Group();
                // Ensure we found the group info
                if (!$group->read($id)) {
                    continue;
                }

                // Set the group to be published and update
                $group->set('approved', 0);
                $group->update();

                // log publishing
                Log::log([
                    'gidNumber' => $group->get('gidNumber'),
                    'action'    => 'group_unapproved',
                    'comments'  => 'unapproved by administrator',
                ]);

                $i++;
            }

            if ($i) {
                Notify::success(Lang::txt('COM_GROUPS_UNAPPROVED'));
            }
        }

        // Output messsage and redirect
        $this->cancelTask();
    }

    /**
     * Check if a group alias is valid
     *
     * @param   integer|mixed  $cn        Group alias
     * @param   boolean  $allowDashes  Allow dashes in cn
     * @return  boolean  True if valid, false if not
     */
    private function validCn($cn, $allowDashes = false)
    {
        $regex = '/^[0-9a-zA-Z]+[_0-9a-zA-Z]*$/i';
        if ($allowDashes) {
            $regex = '/^[0-9a-zA-Z]+[-_0-9a-zA-Z]*$/i';
        }

        if (\Hubzero\Utility\Validate::reserved('group', $cn)) {
            return false;
        }

        if (preg_match($regex, $cn)) {
            if (is_numeric($cn) && intval($cn) == $cn && $cn >= 0) {
                return false;
            } else {
                return true;
            }
        }

        return false;
    }

    /**
     * Authorization check
     * Checks if the group is a system group and the user has super admin access
     *
     * @param   string  $task
     * @param   \Hubzero\User\Group|null   $group  \Hubzero\User\Group
     * @return  boolean  True if authorized, false if not.
     */
    protected function canPerform($task, $group = null)
    {
        // get users actions
        $canDo = Permissions::getActions('group');

        // build task name
        $taskName = 'core.' . $task;

        // can user perform task
        if (!$canDo->get($taskName) || (!$canDo->get('core.admin') && $task == 'edit' && $group?->get('type') == 0)) {
            // No access
            return false;
        }

        return true;
    }
}
