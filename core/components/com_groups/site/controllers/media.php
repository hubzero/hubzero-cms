<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Site\Controllers;

use Hubzero\User\Group;
use Hubzero\Facades\Filesystem;
use Hubzero\Facades\Request;
use Hubzero\Facades\Route;
use Hubzero\Facades\Event;
use Hubzero\Facades\User;
use Hubzero\Facades\Lang;
use Hubzero\Facades\App;
use Hubzero\Facades\Config;
use Hubzero\Facades\Component;

/**
 * Groups controller class
 *
 * @property  \Hubzero\User\Group  $group       The group, loaded by execute()
 * @property  bool                 $authorized  Whether the user may manage the group's files, set by execute()
 * @property  string               $path        The group's upload directory, set by execute()
 */
class Media extends Base
{
    /**
     * Plugin acccess
     *
     * @var  mixed
     */
    protected $pluginAccess;

    /**
     * Override Execute Method
     *
     * @return  void
     */
    public function execute()
    {
        // disable default task
        $this->disableDefaultTask();

        //get request vars
        $this->cn = Request::getString('cn', '');

        //check to make sure we have  cname
        if (!$this->cn) {
            $this->errorHandler(400, Lang::txt('COM_GROUPS_ERROR_NO_ID'));
        }

        // Load the group page
        $group = Group::getInstance($this->cn);

        // Ensure we found the group info
        if (!$group || !$group->get('gidNumber')) {
            $this->errorHandler(404, Lang::txt('COM_GROUPS_ERROR_NOT_FOUND'));
        }
        $this->group = $group;
        $this->authorized = false;

        // Load plugin access groups
        $this->pluginAccess = \Hubzero\User\Group\Helper::getPluginAccess($this->group);

        // Kick user out if not logged in and should be
        /*if (User::isGuest() && $this->pluginAccess['files'] == 'registered')
        {
            $this->errorHandler(403, Lang::txt('COM_GROUPS_ERROR_NOT_AUTH'));
        }*/

        // Check if they're logged in and not everyone can view files
        if (User::isGuest()) {
            // If not everyone can view files, kick them to the login page
            if ($this->pluginAccess['files'] != 'anyone') {
                $this->loginTask(Lang::txt('COM_GROUPS_MEDIA_MUST_BE_LOGGED_IN'));
            }
        }

        // Check authorization
        if (!in_array(User::get('id'), $this->group->get('members'))) {
            if ($this->pluginAccess['files'] == 'members') {
                $this->errorHandler(403, Lang::txt('COM_GROUPS_ERROR_NOT_AUTH'));
            }
        } else {
            $this->authorized = true;
        }

        // A site administrator is not necessarily a group member, and the write
        // gate below keys off $this->authorized. Helpers\View::authorize() already
        // treats core.admin on com_groups as 'admin' for this component, so admit
        // them here too rather than refusing them their own file manager.
        if (!$this->authorized && User::authorise('core.admin', 'com_groups')) {
            $this->authorized = true;
        }

        //build path to the group folder
        $this->path = PATH_APP
            . DS
            . trim($this->config->get('uploadpath', '/site/groups'), DS)
            . DS
            . $this->group->get('gidNumber');

        // Mutating file operations require group membership (authorized).
        // Resolve the task the way SiteController::execute() does -- it falls back
        // to the `layout` word when `task` is absent, so reading `task` alone lets
        // ?layout=deletefile reach deletefileTask() with this gate skipped.
        $mtask = strtolower(Request::getCmd('task', Request::getWord('layout', '')));
        $writeTasks = [
            'upload',
            'ajaxupload',
            'editorupload',
            'doupload',
            'domovefile',
            'dorenamefile',
            'deletefile',
            'savefolder',
            'dorenamefolder',
            'domovefolder',
            'deletefolder',
            'extractfile',
        ];
        if (in_array($mtask, $writeTasks) && !$this->authorized) {
            $this->errorHandler(403, Lang::txt('COM_GROUPS_ERROR_NOT_AUTH'));
        }

        //continue with parent execute method
        parent::execute();
    }

    /**
     * Show File Browser method
     *
     * @param   string  $rel
     * @return  string
     */
    protected function containRelativePath($rel)
    {
        // Deliberately not Util::normalizePath(): that substitutes PATH_ROOT for
        // anything empty() calls empty -- including the string "0", a perfectly
        // good folder name -- and the loop below would then rebuild the server's
        // document root as though the caller had asked for it. Every call site
        // here defaults its parameter to '', so that case is the common one.
        // Strip control characters, normalise separators, and drop any segment
        // that would climb out.
        $rel = (string) preg_replace('#\p{C}+#u', '', (string) $rel);
        $out = [];
        foreach (explode('/', str_replace('\\', '/', $rel)) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                continue;
            }
            $out[] = $seg;
        }
        return $out ? DS . implode(DS, $out) : '';
    }

    /**
     * Check if a path is in the group's uploads folder
     *
     * That is the only folder the file browser shows, to managers as well. The
     * rest of a super group's folder is its template, config/db.php with the
     * database password, and a git checkout whose .git/config can contain the
     * GitLab access token.
     *
     * @param   string   $path  Path from containRelativePath()
     * @return  boolean
     */
    private function isUploadsPath($path)
    {
        if ($path !== '/uploads' && !str_starts_with($path, '/uploads/')) {
            return false;
        }

        // Nothing hidden in there either
        if (!$this->isPublicSuperGroupPath($path)) {
            return false;
        }

        $uploads = realpath($this->path . DS . 'uploads');

        // Not created yet, so it can't hold a link to somewhere else
        if ($uploads === false) {
            return true;
        }

        // Follow links. The end of the path may be a folder still to be created.
        $existing = $this->path . $path;
        while (!file_exists($existing) && !is_link($existing)) {
            $existing = dirname($existing);
        }

        return str_starts_with(realpath($existing) . DS, $uploads . DS);
    }

    /**
     * Clean a requested path, and refuse the request if it is not in the uploads folder
     *
     * @param   string   $path    Requested path, relative to the group's folder
     * @param   boolean  $inside  Refuse the uploads folder itself too. For what gets
     *                            moved, renamed or deleted.
     * @return  string
     */
    private function requireUploadsPath($path, $inside = false)
    {
        $path = $this->containRelativePath($path);

        if (!$this->isUploadsPath($path) || ($inside && $path === '/uploads')) {
            // Not errorHandler(): with no_html in the request it answers 200,
            // which the file browser's scripts take for success
            App::abort(403, Lang::txt('COM_GROUPS_ERROR_NOT_AUTH'));
        }

        return $path;
    }

    /** @return void */
    public function filebrowserTask()
    {
        // set the neeced layout
        $this->view->setLayout('filebrowser');

        //get rel path to start
        $this->view->set('activeFolder', Request::getString('path', '/'));

        // make sure we have an active folder
        if ($this->view->get('activeFolder') == '') {
            $this->view->set('activeFolder', '/uploads');
        }

        $this->view->set('activeFolder', '/' . trim($this->view->get('activeFolder'), '/'));

        // regular groups can only access inside /uploads
        //if (!$this->group->isSuperGroup())
        //{
        $pathInfo = pathinfo($this->view->get('activeFolder'));
        if (($pathInfo['dirname'] ?? '') != '/uploads') {
            $this->view->set('activeFolder', '/uploads');
        }
        //}

        // make sure we have a path
        $this->createGroupFolder($this->path);

        // get list of folders
        $folders = Filesystem::directoryTree($this->path, '^[^.]', 10);
        foreach ($folders as $i => $folder) {
            if ($folder['parent'] || $folder['name'] == 'uploads') {
                continue;
            }
            unset($folders[$i]);
        }

        // build recursive folder trees
        $folderTree             = $this->buildFolderTree($folders);
        $this->view->set('folderTree', $this->buildFolderTreeHtml($folderTree));
        $this->view->set('folderList', $this->buildFolderTreeSelect($folderTree));

        // add base path if super group
        /*if ($this->group->isSuperGroup())
        {
            $this->view->folderTree = '<ul><li><a class="tree-folder-toggle" href="javascript:void(0);"></a>'
                . '<a data-folder="/" href="javascript:void(0);" class="tree-folder">/ (root)</a>'
                . $this->view->folderTree.'</li></ul>';
        }*/

        // get view notifications
        $this->view->set('notifications', ($this->getNotifications()) ? $this->getNotifications() : []);
        $this->view->set('group', $this->group);

        //display view
        $this->view
            ->set('authorized', $this->authorized)
            ->display();
    }

    /**
     * Create group folder id doesnt exist
     *
     * @param   string  $path
     * @return  void
     */
    private function createGroupFolder($path)
    {
        // create base group folder
        if (!Filesystem::exists($path)) {
            Filesystem::makeDirectory($path);
        }

        // create uploads file
        if (!Filesystem::exists($path . DS . 'uploads')) {
            Filesystem::makeDirectory($path . DS . 'uploads');
        }
    }

    /**
     * Build Folder tree based on path
     *
     * @param   array<mixed>    $folders
     * @param   integer  $parent_id
     * @return  array<int, mixed>
     */
    private function buildFolderTree($folders, $parent_id = 0)
    {
        $branch = [];
        foreach ($folders as $folder) {
            if ($folder['parent'] == $parent_id) {
                $children = $this->buildFolderTree($folders, $folder['id']);
                if ($children) {
                    $folder['children'] = $children;
                }
                $branch[] = $folder;
            }
        }
        return $branch;
    }

    /**
     * Build Folder tree in html <ul> list form
     *
     * @param   array<mixed>  $tree
     * @return  string
     */
    private function buildFolderTreeHtml($tree)
    {
        //load group object
        $hubzeroGroup = Group::getInstance($this->cn) ?: new Group();

        // Sort the tree by name
        $name = array_column($tree, 'name');
        array_multisort($name, SORT_ASC, $tree);

        $base = substr(PATH_APP, strlen(PATH_ROOT));

        $html = '<ul>';
        foreach ($tree as $treeLevel) {
            $folder       = str_replace(
                $base . '/site/groups/' . $hubzeroGroup->get('gidNumber'),
                '',
                $treeLevel['relname'],
            );
            $nodeToggle   = '<span class="tree-folder-toggle-spacer"></span>';
            $childrenHtml = '';

            if (isset($treeLevel['children']) && is_array($treeLevel['children'])) {
                $nodeToggle   = '<a class="tree-folder-toggle" href="javascript:void(0);" aria-label="Toggle '
                    . 'folder"></a>';
                $childrenHtml = $this->buildFolderTreeHtml($treeLevel['children']);
            }

            $html .= '<li>';
            $html .= $nodeToggle
                . '<a data-folder="'
                . $folder
                . '" href="javascript:void(0);" class="tree-folder">'
                . $treeLevel['name']
                . '</a>';
            $html .= $childrenHtml;
            $html .= '</li>';
        }
        $html .= '</ul>';
        return $html;
    }

    /**
     * Build Folder tree in select list form
     *
     * @param   array<mixed>  $tree
     * @return  string
     */
    private function buildFolderTreeSelect($tree)
    {
        // load group object
        $hubzeroGroup = Group::getInstance($this->cn) ?: new Group();

        $html  = '<select class="" name="folder">';
        /*
        if ($hubzeroGroup->get('type') == 3)
        {
            $html .= '<option value="/">(root)</option>';
        }
        */

        $html .= $this->buildFolderTreeSelectOptionList($tree);
        $html .= '</select>';
        return $html;
    }

    /**
     * Recursive function to create options for select list
     *
     * @param   array<mixed>  $tree
     * @return  string
     */
    private function buildFolderTreeSelectOptionList($tree)
    {
        // load group object
        $hubzeroGroup = Group::getInstance($this->cn) ?: new Group();

        $base = substr(PATH_APP, strlen(PATH_ROOT));

        $options = '';
        foreach ($tree as $treeLevel) {
            $value = str_replace($base . '/site/groups/' . $hubzeroGroup->get('gidNumber'), '', $treeLevel['relname']);
            $text  = str_repeat('&lfloor;', substr_count($value, '/'));
            $parts = explode('/', $value);
            $text .= ' ' . array_pop($parts);

            $options .= '<option value="' . $value . '">' . $text . '</option>';
            if (isset($treeLevel['children']) && is_array($treeLevel['children'])) {
                $options .= $this->buildFolderTreeSelectOptionList($treeLevel['children']);
            }
        }
        return $options;
    }

    /**
     * List all group files
     *
     * @return  void
     */
    public function listfilesTask()
    {
        // set the neeced layout
        $this->view->setLayout('filelist');

        //get request vars
        $this->view->set('folders', []);
        $this->view->set('files', []);
        $this->view->set('type', \Hubzero\Utility\Sanitize::paranoid(Request::getWord('type', '')));
        $this->view->set('relpath', Request::getString('path', '/'));

        // make sure we default to uploads folder
        if (!$this->view->get('relpath') || $this->view->get('relpath') == '/') {
            $this->view->set('relpath', '/uploads');
        }

        $this->view->set('relpath', \Hubzero\Filesystem\Util::normalizePath($this->view->get('relpath')));
        $this->view->set('relpath', explode('/', $this->view->get('relpath')));
        foreach ($this->view->get('relpath') as $i => $p) {
            $viewRelpath = $this->view->get('relpath');
            $viewRelpath[$i] = preg_replace('/[^a-zA-Z0-9_\-]/', '', $p);
            $this->view->set('relpath', $viewRelpath);
        }
        $this->view->set('relpath', $this->requireUploadsPath(implode(DS, $this->view->get('relpath'))));

        //build path to the group folder
        $this->path = rtrim($this->path, DS) . $this->view->get('relpath');

        // if we have a directory
        if (is_dir($this->path)) {
            //get list of files, without the hidden ones
            $folders = Filesystem::directories($this->path, '^[^.]', false);
            $files   = Filesystem::files($this->path, '^[^.]', false);

            // filter by type
            if (isset($this->view->type) && $this->view->type != '') {
                foreach ($files as $k => $file) {
                    $fileInfo = pathinfo($file);
                    $ext      = isset($fileInfo['extension']) ? strtolower($fileInfo['extension']) : '';
                    if ($this->view->type == 'images' && !in_array($ext, ['jpg','jpeg','png','gif','bmp','tiff'])) {
                        unset($files[$k]);
                    } elseif ($this->view->type == 'files' && in_array($ext, ['jpg','jpeg','png','gif','bmp','tiff'])) {
                        unset($files[$k]);
                    }
                }
            }

            $folders = array_values($folders);
            $files   = array_values($files);
            sort($folders);
            sort($files);

            //reset array keys
            $this->view->set('folders', $folders);
            $this->view->set('files', $files);
        }

        // pass vars to view
        //$this->view->config = $this->config;
        $this->view->set('group', $this->group);
        $this->view->set('path', $this->path);

        // get view notifications
        $this->view->set('notifications', ($this->getNotifications()) ? $this->getNotifications() : []);

        //display view
        $this->view
            ->set('authorized', $this->authorized)
            ->display();
    }

    /**
     * File upload - older browser support
     *
     * @return  void
     */
    public function uploadTask()
    {
        // vars for later
        $message     = '';
        $messageType = 'error';

        // Incoming
        $listdir = Request::getInt('listdir', 0, 'post');

        // make sure user is not guest
        if (User::isGuest()) {
            $message = Lang::txt('COM_GROUPS_MEDIA_MUST_BE_LOGGED_IN');
        }

        // make sure we have a directory to upload to
        if (!$listdir) {
            $message = Lang::txt('COM_GROUPS_ERROR_NO_ID');
        }

        // if dont have a message we are good to go
        if ($message == '') {
            // do upload
            $upload = $this->doUpload();

            // inform user
            $message     = $upload->message;
            $messageType = ($upload->error) ? 'error' : 'passed';
        }

        //push a success message
        $this->setNotification($message, $messageType);

        // Push through to the media view
        $this->filebrowserTask();
    }

    /**
     * File upload - for rich text editor file browser
     *
     * @return  void
     */
    public function editorUploadTask()
    {
        // vars for later
        $message = '';
        $url = '';

        // do upload
        $upload = $this->doUpload();

        if (!$upload->error) {
            // get file name
            $file     = $upload->file;
            $fileInfo = pathinfo($file);

            // build url to return to editor
            $url  = ($_SERVER['SERVER_PORT'] == 443) ? 'https://' : 'http://';
            $url .= $_SERVER['HTTP_HOST']
                . DS
                . 'groups'
                . DS
                . $this->group->get('cn')
                . DS
                . 'File:'
                . $fileInfo['basename'];
        } else {
            $message = $upload->message;
        }

        // return to editor
        echo json_encode([
            'uploaded' => ($message) ? 0 : 1,
            'url'      => ($message) ? '' : $url,
            'error'    => ['message' => $message],
        ]);
        die();
    }

    /**
     * Do basic file upload  (ajax upload in another function)
     *
     * @return  \stdClass
     */
    public function doUpload()
    {
        Request::checkToken(['get', 'post']);

        // var to hold potential error
        $returnObj          = new \stdClass();
        $returnObj->error   = false;
        $returnObj->message = '';
        $returnObj->file    = null;

        // get config
        $mediaConfig       = Component::params('com_media');
        $allowedExtensions = array_values(array_filter(explode(',', $mediaConfig->get('upload_extensions'))));
        $sizeLimit         = $mediaConfig->get('upload_maxsize');
        $sizeLimit         = $sizeLimit * 1024 * 1024;

        // if super group allow archives
        if ($this->group->get('type') == 3) {
            $allowedExtensions[] = 'zip';
            $allowedExtensions[] = 'tar';
            $allowedExtensions[] = 'gz';
        }

        // get request vars
        $file = Request::getArray('upload', [], 'files');

        // make sure we have file
        if (empty($file['name']) || empty($file['size'])) {
            $returnObj->error   = true;
            $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_NO_FILE');
            return $returnObj;
        }

        // file type is ok type
        $fileInfo = pathinfo($file['name']);
        $ext      = strtolower($fileInfo['extension'] ?? '');
        if ($allowedExtensions && !in_array($ext, $allowedExtensions)) {
            $these = implode(', ', $allowedExtensions);
            $returnObj->error   = true;
            $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_INVALID_FILE', $these);
            return $returnObj;
        }

        // Group uploads live under app/site/groups and are served inline from the
        // hub's own origin, so a file that the browser runs as code or as a
        // document is stored XSS/RCE. com_media's default extension list allows
        // svg (an XML document that executes script when opened directly), so
        // deny the active types here regardless of the configured allow-list.
        $blockedExtensions = [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
            'cgi', 'pl', 'asp', 'aspx', 'jsp', 'shtml', 'htaccess', 'htpasswd',
            'html', 'htm', 'xhtml', 'xml', 'svg', 'svgz', 'js', 'mhtml', 'xht',
        ];
        if (in_array($ext, $blockedExtensions)) {
            $returnObj->error   = true;
            $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_FILE_TYPE_NOT_ALLOWED', $ext);
            return $returnObj;
        }

        // file is under file size limit
        if ($file['size'] > $sizeLimit) {
            $max = preg_replace(
                '/<abbr \w+=\\"\w+\\">(\w{1,3})<\\/abbr>/',
                '$1',
                \Hubzero\Utility\Number::formatBytes($sizeLimit),
            );
            $returnObj->error   = true;
            $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_FILE_TOO_BIG', $max);
            return $returnObj;
        }

        // create parent directories
        $groupFolder        = $this->path;
        $groupUploadsFolder = $this->path . DS . 'uploads';
        if (!is_dir($groupFolder)) {
            if (!Filesystem::makeDirectory($groupFolder)) {
                $returnObj->error   = true;
                $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_UNABLE_TO_CREATE_UPLOAD_PATH');
                return $returnObj;
            }
        }
        if (!is_dir($groupUploadsFolder)) {
            if (!Filesystem::makeDirectory($groupUploadsFolder)) {
                $returnObj->error   = true;
                $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_UNABLE_TO_CREATE_UPLOAD_PATH');
                return $returnObj;
            }
        }

        // clean file name & make unique
        $file['name'] = urldecode($file['name']);
        $file['name'] = Filesystem::clean($file['name']);
        $file['name'] = str_replace(' ', '_', $file['name']);
        $fileInfo     = pathinfo($file['name']);
        $filename     = $fileInfo['filename'];
        $ext          = $fileInfo['extension'] ?? '';

        while (file_exists($groupUploadsFolder . DS . $filename . '.' . $ext)) {
            $filename .= rand(10, 99);
        }

        // final file name
        $finalFileName = $groupUploadsFolder . DS . $filename . '.' . $ext;

        // upload
        if (!Filesystem::upload($file['tmp_name'], $finalFileName)) {
            $returnObj->error   = true;
            $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_ERROR_UPLOADING');
            return $returnObj;
        }

        // change file perm
        chmod($finalFileName, 0o774);

        //scan file for virus if we have enabled scans
        if ($this->config->get('scan_uploads', 1)) {
            //run scan on file
            //scan failed
            if (!Filesystem::isSafe($finalFileName)) {
                //delete file
                unlink($finalFileName);

                //inform user
                $returnObj->error   = true;
                $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_FILE_CONTAINS_VIRUS');
                return $returnObj;
            }
        }

        $this->logActivity('uploaded', str_replace($this->path, '', $finalFileName));

        // return our final upload status
        $returnObj->file    = $finalFileName;
        $returnObj->message = Lang::txt('COM_GROUPS_MEDIA_UPLOAD_SUCCESS');
        return $returnObj;
    }

    /**
     * Streaming file upload
     * This is used by AJAX
     *
     * @return  void
     */
    public function ajaxuploadTask()
    {
        Request::checkToken(['get', 'post']);

        if (!$this->authorized) {
            $this->errorHandler(403, Lang::txt('COM_GROUPS_ERROR_NOT_AUTH'));
        }

        //get config
        $config = Component::params('com_media');

        //allowed extensions for uplaod
        $allowedExtensions = array_values(array_filter(explode(',', $config->get('upload_extensions'))));

        // if super group allow archives
        if ($this->group->get('type') == 3) {
            $allowedExtensions[] = 'zip';
            $allowedExtensions[] = 'tar';
            $allowedExtensions[] = 'gz';
        }

        //max upload size
        $sizeLimit = $config->get('upload_maxsize');
        $sizeLimit = $sizeLimit * 1024 * 1024;

        //get the file
        if (isset($_GET['qqfile'])) {
            $stream = true;
            $file = $_GET['qqfile'];
            $size = (int) $_SERVER["CONTENT_LENGTH"];
        } elseif (isset($_FILES['qqfile'])) {
            $stream = false;
            $file = $_FILES['qqfile']['name'];
            $size = (int) $_FILES['qqfile']['size'];
        } else {
            return;
        }

        //get folder
        $folder = $this->containRelativePath(Request::getString('folder', ''));

        // make sure we have an active folder
        if ($folder == '') {
            $folder = '/uploads';
        }

        $folder = $this->requireUploadsPath($folder);

        // Build the upload path if it doesn't exist
        $uploadDirectory = PATH_APP
            . DS
            . trim($this->config->get('uploadpath', '/site/groups'), DS)
            . DS
            . $this->group->get('gidNumber')
            . DS
            . ltrim($folder, DS);

        //make sure upload directory is writable
        if (!is_dir($uploadDirectory)) {
            if (!Filesystem::makeDirectory($uploadDirectory)) {
                echo json_encode(['error' => Lang::txt('COM_GROUPS_MEDIA_UNABLE_TO_CREATE_UPLOAD_PATH')]);
                return;
            }
        }
        if (!is_writable($uploadDirectory)) {
            echo json_encode(['error' => Lang::txt('COM_GROUPS_MEDIA_PATH_NOT_WRITABLE')]);
            return;
        }

        //check to make sure we have a file and its not too big
        if ($size == 0) {
            echo json_encode(['error' => Lang::txt('COM_GROUPS_MEDIA_FILE_EMPTY')]);
            return;
        }
        if ($size > $sizeLimit) {
            $max = preg_replace(
                '/<abbr \w+=\\"\w+\\">(\w{1,3})<\\/abbr>/',
                '$1',
                \Hubzero\Utility\Number::formatBytes($sizeLimit),
            );
            echo json_encode(['error' => Lang::txt('COM_GROUPS_MEDIA_FILE_TOO_BIG', $max)]);
            return;
        }

        //check to make sure we have an allowable extension
        $pathinfo = pathinfo($file);
        $filename = $pathinfo['filename'];
        $ext = $pathinfo['extension'] ?? '';
        if ($allowedExtensions && !in_array(strtolower($ext), $allowedExtensions)) {
            $these = implode(', ', $allowedExtensions);
            echo json_encode(['error' => Lang::txt('COM_GROUPS_MEDIA_INVALID_FILE', $these)]);
            return;
        }

        // clean file path
        $filename = urldecode($filename);
        $filename = Filesystem::clean($filename);
        $filename = str_replace(' ', '_', $filename);

        while (file_exists($uploadDirectory . DS . $filename . '.' . $ext)) {
            $filename .= rand(10, 99);
        }

        //final file
        $file = $uploadDirectory . DS . $filename . '.' . $ext;

        //save file
        if ($stream) {
            // Save the request body, the upload's contents, to the file
            if (!\Hubzero\Filesystem\Util::saveRequestBody($file)) {
                echo json_encode(['error' => Lang::txt('Unable to save the uploaded file.')]);
                return;
            }
        } else {
            move_uploaded_file($_FILES['qqfile']['tmp_name'], $file);
        }

        // change file perm
        chmod($file, 0o774);

        //scan file for virus if we have enabled scans
        if ($this->config->get('scan_uploads', 1)) {
            //run scan on file
            //scan failed
            if (!Filesystem::isSafe($file)) {
                //delete file
                unlink($file);

                //inform user
                echo json_encode(['error' => Lang::txt('COM_GROUPS_MEDIA_FILE_CONTAINS_VIRUS')]);
                return;
            }
        }

        $this->logActivity('uploaded', str_replace($this->path, '', $file));

        // Notify the configured reviewers when a file is uploaded to a group whose
        // file section is open to anyone (opt-in: only when reviewers are set)
        if ($this->pluginAccess['files'] == 'anyone') {
            $reviewers = Component::params('com_groups')->get('group_reviewer', '');
            $reviewers = array_unique(array_filter(array_map('trim', explode(',', $reviewers))));

            if (!empty($reviewers)) {
                $from = [
                    'name'  => Config::get('sitename') . ' ' . Lang::txt(strtoupper($this->name)),
                    'email' => Config::get('mailfrom'),
                ];

                $subject = Lang::txt('COM_GROUPS_ACTIVITY_UPLOAD_FILE_NOTICE', Config::get('sitename'));

                $link     = 'https://'
                    . trim($_SERVER['HTTP_HOST'], '/')
                    . '/groups/'
                    . $this->group->get('cn')
                    . '/files';
                // Escape the user-supplied filename and description for the HTML part
                $fileHtml = htmlspecialchars($filename . '.' . $ext, ENT_QUOTES, 'UTF-8');
                $descHtml = htmlspecialchars($this->group->get('description'), ENT_QUOTES, 'UTF-8');
                $html     = Lang::txt(
                    'COM_GROUPS_ACTIVITY_UPLOAD_FILE_NOTICE_HTML_DESC',
                    $fileHtml,
                    $this->group->get('cn'),
                    $descHtml,
                    $link,
                );
                $plain    = Lang::txt(
                    'COM_GROUPS_ACTIVITY_UPLOAD_FILE_NOTICE_DESC',
                    $filename . '.' . $ext,
                    $this->group->get('cn'),
                    $this->group->get('description'),
                    $link,
                );

                foreach ($reviewers as $reviewer) {
                    $message = new \Hubzero\Mail\Message();

                    $message
                        ->setSubject($subject)
                        ->addFrom($from['email'], $from['name'])
                        ->setTo($reviewer)
                        ->addHeader('X-Mailer', 'PHP/' . phpversion())
                        ->addHeader('X-Component', 'com_groups')
                        ->addHeader('X-Component-Object', 'file_uploaded_notice')
                        ->addHeader('X-Component-ObjectId', $this->group->get('gidNumber'))
                        ->addPart($plain, 'text/plain')
                        ->addPart($html, 'text/html')
                        ->send();
                }
            }
        }

        //return success
        echo json_encode(['success' => true]);
        return;
    }

    /**
     * Display Move group file Form
     *
     * @return  void
     */
    public function moveFileTask()
    {
        // set the neeced layout
        $this->view->setLayout('movefile');

        // get request vars
        $file = $this->requireUploadsPath(Request::getString('file', ''), true);

        // default folder to have open
        $this->view->set('activeFolder', '/uploads');
        //if ($this->group->get('type') == 3)
        //{
        //  $this->view->activeFolder = '/';
        //}

        // get list of folders
        $folders    = Filesystem::directoryTree($this->path, '^[^.]', 10);
        foreach ($folders as $i => $folder) {
            if ($folder['parent'] || $folder['name'] == 'uploads') {
                continue;
            }
            unset($folders[$i]);
        }
        $folderTree = $this->buildFolderTree($folders);
        $folderList = $this->buildFolderTreeSelect($folderTree);

        // pass vars to view
        $this->view->set('group', $this->group);
        $this->view->set('folderList', $folderList);
        $this->view->set('file', $file);

        //render layout
        $this->view
            ->set('authorized', $this->authorized)
            ->display();
    }

    /**
     * Move group file
     *
     * @return  void
     */
    public function doMoveFileTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        // get request vars
        $file   = $this->requireUploadsPath(Request::getString('file', ''), true);
        $folder = $this->requireUploadsPath(Request::getString('folder', ''));

        // build source and destination folder
        $source      = $this->path . $file;
        $destination = $this->path . $folder;

        // make sure we have a file
        if (!file_exists($source)) {
            App::abort(500, Lang::txt('COM_GROUPS_MEDIA_UNABLE_TO_LOCATE_SOURCE'));
        }

        // make sure we have a destination
        if (!is_dir($destination) || !is_writable($destination)) {
            App::abort(500, Lang::txt('COM_GROUPS_MEDIA_DESTINATION_UNAVAILABLE'));
        }

        // add file name to destination for rename
        $bits = explode('/', $source);
        $destination .= DS . array_pop($bits);

        // move file
        Filesystem::move($source, $destination);

        $this->logActivity('moved', [$file, $folder]);

        // return folder were moving to
        echo $folder;
        exit();
    }

    /**
     * Display Rename group file Form
     *
     * @return  void
     */
    public function renameFileTask()
    {
        // get request vars
        $file = $this->requireUploadsPath(Request::getString('file', ''), true);

        // pass vars to view
        $this->view->set('group', $this->group);
        $this->view->set('file', $file);

        //render layout
        $this->view
            ->set('authorized', $this->authorized)
            ->setLayout('renamefile')
            ->display();
    }

    /**
     * Rename group file
     *
     * @return  void
     */
    public function doRenameFileTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        // get request vars
        $file = $this->requireUploadsPath(Request::getString('file', ''), true);
        $name = basename(Request::getString('name', ''));

        // get parts of original file
        $fileInfo = pathinfo($file);

        // make sure we have a name
        if ($name == '') {
            echo $fileInfo['dirname'] ?? '';
            exit();
        }

        // A rename must not sidestep the upload extension allowlist: no
        // dot-files and only a type the uploader would have accepted.
        $allowedExtensions = array_values(
            array_filter(explode(',', \Component::params('com_media')->get('upload_extensions'))),
        );
        $newExt = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($name[0] == '.' || ($allowedExtensions && !in_array($newExt, $allowedExtensions))) {
            header('HTTP/1.1 500 ' . Lang::txt('COM_GROUPS_MEDIA_INVALID_FILE', implode(', ', $allowedExtensions)));
            exit();
        }

        // build new file
        $newFile = ($fileInfo['dirname'] ?? '') . DS . $name;

        // full path source and destination
        $source = $this->path . $file;
        $destination = $this->path . $newFile;

        // make sure file doesnt already exist
        if (file_exists($destination)) {
            header('HTTP/1.1 500 ' . Lang::txt('COM_GROUPS_MEDIA_NAME_CONFLICT'));
            exit();
        }

        // move file
        Filesystem::move($source, $destination);

        $this->logActivity('renamed', [$file, $name]);

        // return folder were moving to
        echo $fileInfo['dirname'] ?? '';
        exit();
    }

    /**
     * Extract group Archive
     *
     * @return  void
     */
    public function extractFileTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        // Incoming file
        $file = $this->requireUploadsPath(trim(Request::getString('file', '', 'get')), true);

        // Root the adapter at the uploads folder, so that no entry of the
        // archive can be written outside of it
        $adapter = \Hubzero\Filesystem\Manager::adapter('local', ['path' => $this->path . DS . 'uploads']);
        $archive = \Hubzero\Filesystem\File::fromPath(substr($file, strlen('/uploads')), $adapter);

        // Get base path
        $fileInfo = pathinfo($this->path . $file);
        $folder = str_replace($this->path, '', $fileInfo['dirname'] ?? '');

        // If file exists extract
        if ($archive instanceof \Hubzero\Filesystem\Type\Expandable) {
            if (!$archive->expand()) {
                $this->setError(Lang::txt('Failed to extract archive %s.', $file));
            }
        }

        // Return folder
        echo $folder;
        exit();
    }

    /**
     * Delete group file
     *
     * @return  void
     */
    public function deletefileTask()
    {
        Request::checkToken(['get', 'post']);

        // Incoming file
        $file = $this->requireUploadsPath(trim(Request::getString('file', '', 'get')), true);
        $file = $this->path . $file;

        // get folder to output to
        $fileInfo = pathinfo($file);
        $folder = str_replace($this->path, '', $fileInfo['dirname'] ?? '');

        // if file exists delete
        if (file_exists($file)) {
            Filesystem::delete($file);
        }

        $this->logActivity('deleted', str_replace($this->path, '', $file));

        // Are we deleting through the editor file browser?
        $listdir      = Request::getInt('listdir', $this->group->get('gidNumber'), 'get');
        $editorName   = Request::getString('editor', '', 'get');
        $editorFunc   = Request::getInt('editorFuncNum', 0, 'get');
        $type         = Request::getString('type', 'image', 'get');

        if ($editorName != '') {
            $base = ($_SERVER['SERVER_PORT'] == 443) ? 'https://' : 'http://';
            $base .= $_SERVER['HTTP_HOST'];
            $listFilesUrl = $base
                . DS
                . 'index.php?option=com_groups&controller=media&task=listfiles&listdir='
                . $folder
                . '&tmpl=component&type='
                . $type
                . '&editor='
                . $editorName
                . '&editorFuncNum='
                . $editorFunc;

            App::redirect($listFilesUrl);
        } else {
            echo $folder;
            exit();
        }
    }

    /**
     * Add group folder
     *
     * @return  void
     */
    public function addFolderTask()
    {
        // get list of folders
        $folders    = Filesystem::directoryTree($this->path, '^[^.]', 10);
        $folderTree = $this->buildFolderTree($folders);

        // Only offer the uploads directory
        $folderTree = array_filter($folderTree, static fn ($leaf) => $leaf['name'] == 'uploads');

        $folderList = $this->buildFolderTreeSelect($folderTree);

        // pass vars to view
        $this->view->set('group', $this->group);
        $this->view->set('folderList', $folderList);

        //render layout
        $this->view
            ->set('authorized', $this->authorized)
            ->setLayout('newfolder')
            ->display();
    }

    /**
     * Save group folder
     *
     * @return  void
     */
    public function saveFolderTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        //get request vars
        $name   = Request::getCmd('name', '');
        $folder = $this->requireUploadsPath(Request::getString('folder', ''));

        //create return folder
        $returnFolder = $folder;

        // make sure we have a name
        if ($name == '') {
            echo $returnFolder;
            exit();
        }

        // remove slashes and dots
        $name = str_replace('/', '', $name);
        $name = str_replace('.', '', $name);

        // create folder path
        $newFolder = $this->path . rtrim($folder, DS) . DS . $name;

        // make sure new folder doesnt already exist
        if (Filesystem::exists($newFolder)) {
            header('HTTP/1.1 500 ' . Lang::txt('COM_GROUPS_MEDIA_FOLDER_NAME_CONFLICT'));
            exit();
        }

        // create folder
        Filesystem::makeDirectory($newFolder);

        $this->logActivity('created', $name, false);

        // output return folder
        echo $returnFolder;
        exit();
    }

    /**
     * Display group folder rename form
     *
     * @return  void
     */
    public function renameFolderTask()
    {
        // get request vars
        $folder = $this->requireUploadsPath(Request::getString('folder', ''), true);

        // pass vars to view
        $this->view->set('group', $this->group);
        $this->view->set('folder', $folder);

        //render layout
        $this->view
            ->set('authorized', $this->authorized)
            ->setLayout('renamefolder')
            ->display();
    }

    /**
     * Rename Group Folder
     *
     * @return  void
     */
    public function doRenameFolderTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        // get request vars
        $folder = $this->requireUploadsPath(Request::getString('folder', ''), true);
        $name   = Request::getCmd('name', '');

        //get path info
        $folderInfo = pathinfo($folder);

        //create return folder
        $returnFolder = $folderInfo['dirname'] ?? '';

        // make sure we have a name
        if ($name == '') {
            echo $returnFolder;
            exit();
        }

        // remove slashes and dots
        $name = str_replace('/', '', $name);
        $name = str_replace('.', '', $name);

        // build paths
        $oldFolder = $this->path . $folder;
        $newFolder = $this->path . $returnFolder . DS . $name;

        // make sure old folder exists
        if (!Filesystem::exists($oldFolder)) {
            echo $returnFolder;
            exit();
        }

        // make sure new folder doesnt already exist
        if (Filesystem::exists($newFolder)) {
            header('HTTP/1.1 500 ' . Lang::txt('COM_GROUPS_MEDIA_FOLDER_NAME_CONFLICT'));
            exit();
        }

        // rename folder
        Filesystem::move($oldFolder, $newFolder);

        $this->logActivity('renamed', [$folder, $name], false);

        // output return folder
        echo $returnFolder;
        exit();
    }

    /**
     * Display Move group folder form
     *
     * @return  void
     */
    public function moveFolderTask()
    {
        // get request vars
        $folder = $this->requireUploadsPath(Request::getString('folder', ''), true);

        // default folder to have open
        $this->view->set('activeFolder', '/uploads');
        //if ($this->group->get('type') == 3)
        //{
        //  $this->view->activeFolder = '/';
        //}

        // get list of folders
        $folders    = Filesystem::directoryTree($this->path, '^[^.]', 10);
        foreach ($folders as $i => $leaf) {
            if ($leaf['parent'] || $leaf['name'] == 'uploads') {
                continue;
            }
            unset($folders[$i]);
        }

        $folderTree = $this->buildFolderTree($folders);
        $folderList = $this->buildFolderTreeSelect($folderTree);

        // pass vars to view
        $this->view->set('group', $this->group);
        $this->view->set('folderList', $folderList);
        $this->view->set('folder', $folder);

        //render layout
        $this->view
            ->set('authorized', $this->authorized)
            ->setLayout('movefolder')
            ->display();
    }

    /**
     * Move group folder
     *
     * @return  void
     */
    public function doMoveFolderTask()
    {
        // Check for request forgeries
        Request::checkToken(['get', 'post']);

        // get request vars
        $current = $this->requireUploadsPath(Request::getString('current', ''), true);
        $folder  = $this->requireUploadsPath(Request::getString('folder', ''));

        // return path
        $returnFolder = $folder;

        // get file info
        $info = pathinfo($current);

        // build paths
        $oldPath = $this->path . $current;
        $newPath = rtrim($this->path . $folder, DS) . DS . $info['basename'];

        // make sure old folder exists
        if (!Filesystem::exists($oldPath)) {
            echo $returnFolder;
            exit();
        }

        // make sure new folder doesnt already exist
        if (Filesystem::exists($newPath)) {
            header('HTTP/1.1 500 ' . Lang::txt('COM_GROUPS_MEDIA_FOLDER_NAME_CONFLICT'));
            exit();
        }

        // move folder
        Filesystem::move($oldPath, $newPath);

        $this->logActivity('moved', [$current, $folder], false);

        // output return folder
        echo $returnFolder;
        exit();
    }

    /**
     * Delete group folder
     *
     * @return  void
     */
    public function deleteFolderTask()
    {
        Request::checkToken(['get', 'post']);

        //get request vars
        $folder = $this->requireUploadsPath(Request::getString('folder', ''), true);

        // define where to return to
        $returnFolder = dirname($folder);

        // build path to folder
        $folder = $this->path . $folder;

        //delete folder
        if (is_dir($folder)) {
            Filesystem::deleteDirectory($folder);

            $this->logActivity('deleted', $folder, false);
        }

        echo $returnFolder;
        exit();
    }

    /**
     * Loag activity
     *
     * @param   string   $action
     * @param   mixed    $item
     * @param   boolean  $isFile  Is the action on a file or a directory?
     * @return  void
     */
    private function logActivity($action, $item, $isFile = true)
    {
        // Buld recipients list
        $recipients = [
            ['group', $this->group->get('gidNumber')],
            ['user', User::get('id')],
        ];
        foreach ($this->group->get('managers') as $recipient) {
            $recipients[] = ['user', $recipient];
        }

        // Gather details
        $url = Route::url('index.php?option=' . $this->option . '&cn=' . $this->group->get('cn'));

        $details = [
            'title'     => $this->group->get('description'),
            'url'       => $url,
            'cn'        => $this->group->get('cn'),
            'gidNumber' => $this->group->get('gidNumber'),
        ];
        $key = $isFile ? 'file' : 'folder';

        $details[$key] = $item;

        if (is_array($item)) {
            $description = Lang::txt(
                strtoupper('COM_GROUPS_ACTIVITY_' . $key . '_' . $action),
                trim($item[0], '/'),
                trim($item[1], '/'),
                '<a href="'
                    . $url
                    . '">'
                    . htmlspecialchars((string) $this->group->get('description'), ENT_QUOTES, 'UTF-8')
                    . '</a>',
            );
        } else {
            $description = Lang::txt(
                strtoupper('COM_GROUPS_ACTIVITY_' . $key . '_' . $action),
                trim($item, '/'),
                '<a href="'
                    . $url
                    . '">'
                    . htmlspecialchars((string) $this->group->get('description'), ENT_QUOTES, 'UTF-8')
                    . '</a>',
            );
        }

        // Log activity
        Event::trigger('system.logActivity', [
            'activity' => [
                'action'      => $action,
                'scope'       => 'group.file',
                'scope_id'    => $this->group->get('gidNumber'),
                'description' => $description,
                'details'     => $details,
            ],
            'recipients' => $recipients,
        ]);
    }
}
