<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Forum\Site\Controllers;

use Hubzero\Component\SiteController;
use Hubzero\Utility\Str;
use Components\Forum\Models\Manager;
use Components\Forum\Models\Section;
use Components\Forum\Models\Category;
use Components\Forum\Models\Post;
use Components\Forum\Models\Attachment;
use Hubzero\Facades\Document;
use Hubzero\Facades\Pathway;
use Hubzero\Facades\Request;
use Hubzero\Facades\Notify;
use Hubzero\Facades\Config;
use Hubzero\Facades\Route;
use Hubzero\Facades\User;
use Hubzero\Facades\Lang;
use Hubzero\Facades\App;
use DOMDocument;
use Hubzero\Facades\Component;
use Hubzero\Facades\Date;
use Hubzero\Facades\Event;
use Hubzero\Facades\Filesystem;

/**
 * Forum controller class for threads
 *
 * @property  \Components\Forum\Models\Manager  $forum   The site forum, set by execute()
 * @property  string                            $_title  The page title, built by buildTitle()
 */
class Threads extends SiteController
{
    /**
     * Execute a task
     *
     * @return  void
     */
    public function execute()
    {
        // Allow anonymous posts by default
        $this->config->def('allow_anonymous', 1);

        $this->forum = new Manager('site', 0);

        $this->registerTask('latest', 'feed');
        $this->registerTask('latest', 'feed.rss');
        $this->registerTask('latest', 'latest.rss');

        parent::execute();
    }

    /**
     * Method to set the document path
     *
     * @param   \Components\Forum\Models\Section|null  $section
     * @param   \Components\Forum\Models\Category|null  $category
     * @param   \Components\Forum\Models\Post|null  $thread
     * @return  void
     */
    protected function buildPathway($section = null, $category = null, $thread = null)
    {
        if (Pathway::count() <= 0) {
            Pathway::append(
                Lang::txt(strtoupper($this->option)),
                'index.php?option=' . $this->option,
            );
        }
        if (isset($section)) {
            Pathway::append(
                Str::truncate(stripslashes($section->get('title')), 100, ['exact' => true]),
                'index.php?option=' . $this->option . '&section=' . $section->get('alias'),
            );
        }
        if (isset($category)) {
            Pathway::append(
                Str::truncate(stripslashes($category->get('title')), 100, ['exact' => true]),
                'index.php?option='
                    . $this->option
                    . '&section='
                    . $section?->get('alias')
                    . '&category='
                    . $category->get('alias'),
            );
        }
        if (isset($thread) && $thread->get('id')) {
            Pathway::append(
                '#'
                    . $thread->get('id')
                    . ' - '
                    . Str::truncate(stripslashes($thread->get('title')), 100, ['exact' => true]),
                'index.php?option='
                    . $this->option
                    . '&section='
                    . $section?->get('alias')
                    . '&category='
                    . $category?->get('alias')
                    . '&thread='
                    . $thread->get('id'),
            );
        }
    }

    /**
     * Method to build and set the document title
     *
     * @param   \Components\Forum\Models\Section|null  $section
     * @param   \Components\Forum\Models\Category|null  $category
     * @param   \Components\Forum\Models\Post|null  $thread
     * @return  void
     */
    protected function buildTitle($section = null, $category = null, $thread = null)
    {
        $this->_title = Lang::txt(strtoupper($this->option));
        if (isset($section)) {
            $this->_title .= ': ' . Str::truncate(stripslashes($section->get('title')), 100, ['exact' => true]);
        }
        if (isset($category)) {
            $this->_title .= ': ' . Str::truncate(stripslashes($category->get('title')), 100, ['exact' => true]);
        }
        if (isset($thread) && $thread->get('id')) {
            $this->_title .= ': #'
                . $thread->get('id')
                . ' - '
                . Str::truncate(stripslashes($thread->get('title')), 100, ['exact' => true]);
        }

        Document::setTitle($this->_title);
    }

    /**
     * Display a thread
     *
     * @return  void
     */
    public function displayTask()
    {
        // Incoming
        $filters = [
            'limit'    => Request::getInt('limit', 25),
            'start'    => Request::getInt('limitstart', 0),
            'section'  => Request::getCmd('section', ''),
            'category' => Request::getCmd('category', ''),
            'parent'   => Request::getInt('parent', ''),
            'thread'   => Request::getInt('thread', 0),
            'state'    => Post::STATE_PUBLISHED,
            'access'   => User::getAuthorisedViewLevels(),
        ];

        // Section
        $section = Section::all()
            ->whereEquals('alias', $filters['section'])
            ->whereEquals('scope', $this->forum->get('scope'))
            ->whereEquals('scope_id', $this->forum->get('scope_id'))
            ->where('state', '!=', Section::STATE_DELETED)
            ->row();
        if (!$section->get('id')) {
            App::abort(404, Lang::txt('COM_FORUM_SECTION_NOT_FOUND'));
        }

        // Get the category
        $category = Category::all()
            ->whereEquals('alias', $filters['category'])
            ->whereEquals('scope', $this->forum->get('scope'))
            ->whereEquals('scope_id', $this->forum->get('scope_id'))
            ->where('state', '!=', Category::STATE_DELETED)
            ->row();
        if (!$category->get('id')) {
            App::abort(404, Lang::txt('COM_FORUM_CATEGORY_NOT_FOUND'));
        }

        $filters['category_id'] = $category->get('id');

        // Load the topic
        $thread = Post::oneOrFail($filters['thread']);

        // As editTask(): oneOrFail() resolves any row of #__forum_posts, and the
        // section and category above are resolved by alias within this forum's
        // scope but were never tied to the post. Without this, any thread on the
        // hub -- including one in a private group or project forum -- renders
        // through the site route, title, post tree and attachment list, for any
        // visitor holding its access level. Closing the edit form alone was not
        // enough; this is the read path for the same rows.
        if ($thread->get('category_id') != $category->get('id')) {
            App::abort(404, Lang::txt('COM_FORUM_CATEGORY_NOT_FOUND'));
        }

        // A deleted discussion is gone, as a deleted section or category is: its
        // address still showed the title, "No replies found." and a form to
        // post in it
        if ($thread->get('state') == Post::STATE_DELETED) {
            App::abort(404, Lang::txt('COM_FORUM_THREAD_NOT_FOUND'));
        }

        // Check logged in status
        if (!in_array($thread->get('access'), User::getAuthorisedViewLevels())) {
            $return = base64_encode(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&controller='
                        . $this->controller
                        . '&section='
                        . $filters['section']
                        . '&category='
                        . $filters['category']
                        . '&thread='
                        . $filters['thread'],
                    false,
                    true,
                ),
            );
            App::redirect(
                Route::url('index.php?option=com_users&view=login&return=' . $return),
            );
        }

        $filters['state'] = [1, 3];

        // Get authorization
        $this->authorize('category', $category->get('id'));
        $this->authorize('thread', $thread->get('id'));
        $this->authorize('post');

        // Set the page title
        $this->buildTitle($section, $category, $thread);

        // Set the pathway
        $this->buildPathway($section, $category, $thread);

        // Get all the likes of this thread
        $db = App::get('db');
        $queryLikes = "SELECT LIKES.threadId as 'threadId', LIKES.postId as 'postId', 
		  LIKES.userId as 'userId', USERS.name as 'userName', USERS.email as 'userEmail' 
		  FROM #__forum_posts_like as LIKES, #__users AS USERS
		  WHERE LIKES.userId = USERS.id AND LIKES.threadId = " . $thread->get('id');

        $db->setQuery($queryLikes);
        $initialLikesList = $db->loadObjectList();

        // Output the view
        $this->view
            ->set('config', $this->config)
            ->set('forum', $this->forum)
            ->set('section', $section)
            ->set('category', $category)
            ->set('thread', $thread)
            ->set('filters', $filters)
            ->set('likes', $initialLikesList)
            ->setErrors($this->getErrors())
            ->display();
    }

    /**
     * Show a form for creating a new entry
     *
     * @return  void
     */
    public function newTask()
    {
        $this->editTask();
    }

    /**
     * Show a form for editing an entry
     *
     * @param   Post|null  $post
     *
     * @return  void
     */
    public function editTask($post = null)
    {
        $id       = Request::getInt('thread', 0);
        $category = Request::getCmd('category', '');
        $section  = Request::getCmd('section', '');

        if (User::isGuest()) {
            $return = Route::url(
                'index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category . '&task=new',
            );
            if ($id) {
                $return = Route::url(
                    'index.php?option='
                        . $this->option
                        . '&section='
                        . $section
                        . '&category='
                        . $category
                        . '&thread='
                        . $id
                        . '&task=edit',
                );
            }
            App::redirect(
                Route::url('index.php?option=com_users&view=login&return=' . base64_encode($return)),
                Lang::txt('COM_FORUM_LOGIN_NOTICE'),
                'warning',
            );
        }

        // Section
        $section = Section::all()
            ->whereEquals('alias', $section)
            ->whereEquals('scope', $this->forum->get('scope'))
            ->whereEquals('scope_id', $this->forum->get('scope_id'))
            ->where('state', '!=', Section::STATE_DELETED)
            ->row();
        if (!$section->get('id')) {
            App::abort(404, Lang::txt('COM_FORUM_SECTION_NOT_FOUND'));
        }

        // Get the category
        $category = Category::all()
            ->whereEquals('alias', $category)
            ->whereEquals('scope', $this->forum->get('scope'))
            ->whereEquals('scope_id', $this->forum->get('scope_id'))
            ->where('state', '!=', Category::STATE_DELETED)
            ->row();
        if (!$category->get('id')) {
            App::abort(404, Lang::txt('COM_FORUM_CATEGORY_NOT_FOUND'));
        }

        // Incoming
        $loaded = !is_object($post);

        if ($loaded) {
            $post = Post::oneOrNew($id);

            // A thread that is not there drew the new-thread form, whose save
            // started a thread
            if ($id && $post->isNew()) {
                App::abort(404, Lang::txt('COM_FORUM_THREAD_NOT_FOUND'));
            }
        }

        $this->authorize('thread', $id);

        // Post::oneOrNew() resolves any row of #__forum_posts, so a post reached
        // by id has to sit in the category this request resolved -- that one was
        // looked up by this forum's scope above, so a post from a private group
        // or project forum can no longer be rendered into the site edit form.
        // Only applied when the id came from the request: saveTask() hands back
        // an already bound model on its error paths, whose category_id is the
        // one the author just picked, and refusing that would discard a draft
        // mid-move.
        if ($loaded && !$post->isNew() && $post->get('category_id') != $category->get('id')) {
            App::abort(404, Lang::txt('COM_FORUM_CATEGORY_NOT_FOUND'));
        }

        if ($post->isNew()) {
            $post->set('scope', $this->forum->get('scope'));
            $post->set('created_by', User::get('id'));
        } elseif (
            $post->get('created_by') != User::get('id')
            && !$this->moderates('core.edit', 'thread', $id)
        ) {
            // access-edit-thread cannot carry this check: authorize() sets it
            // true for every logged-in user and only overrides it when
            // User::authorise('core.edit.thread', 'com_forum.thread.<id>') is
            // non-null. That asset name is never created -- Asset::getAssetName()
            // builds com_{namespace}.{modelName}.{pk} and the model is Post, so
            // the row would be com_forum.post.<id> -- so the override never fired
            // and this refusal could not happen at all. saveTask() and
            // deleteTask() use _moderates() for the same reason.
            //
            // $section and $category are model objects by this point, so the
            // original concatenation raised "could not be converted to string"
            // and the refusal came back as a fatal rather than a redirect.
            App::redirect(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&section='
                        . $section->get('alias')
                        . '&category='
                        . $category->get('alias'),
                ),
                Lang::txt('COM_FORUM_NOT_AUTHORIZED'),
                'warning',
            );
        }

        // Set the page title
        $this->buildTitle($section, $category, $post);

        // Set the pathway
        $this->buildPathway($section, $category, $post);

        $this->view
            ->set('config', $this->config)
            ->set('forum', $this->forum)
            ->set('section', $section)
            ->set('category', $category)
            ->set('post', $post)
            ->setErrors($this->getErrors())
            ->setLayout('edit')
            ->display();
    }

    /**
     * Save an entry
     *
     * @return  void
     */
    public function saveTask()
    {
        if (User::isGuest()) {
            $return = Route::url('index.php?option=' . $this->option, false, true);
            App::redirect(
                Route::url('index.php?option=com_users&view=login&return=' . base64_encode($return)),
            );
        }

        // Check for request forgeries
        Request::checkToken();

        // Incoming
        $section = Request::getString('section', '');
        $fields  = Request::getArray('fields', [], 'post');
        $fields  = array_map('trim', $fields);

        // Only the columns the edit form offers are bindable; set() copies every
        // key it is handed, and lft/rgt/hits/last_activity/asset_id are the
        // model's to maintain (a posted lft/rgt corrupts the nested set).
        $fields = array_intersect_key($fields, array_flip([
            'id',
            'title',
            'comment',
            'category_id',
            'access',
            'anonymous',
            'parent',
            'thread',
            'state',
            'sticky',
            'closed',
            'scope',
            'scope_id',
            'scope_sub_id',
            'object_id',
        ]));

        $fields['sticky']    = (isset($fields['sticky'])) ? $fields['sticky'] : 0;
        $fields['closed']    = (isset($fields['closed'])) ? $fields['closed'] : 0;
        $fields['anonymous'] = (isset($fields['anonymous'])) ? $fields['anonymous'] : 0;

        // Instantiate a Post record
        $post = Post::oneOrNew($fields['id']);
        $isNew = !$post->get('id');

        // Set authorization if the current user is the creator
        // of an existing post.
        $assetType = $fields['parent'] ? 'post' : 'thread';

        if ($post->get('id')) {
            if ($post->get('created_by') == User::get('id')) {
                $this->config->set('access-edit-' . $assetType, true);
            }
            $fields['modified'] = Date::toSql();
            $fields['modified_by'] = User::get('id');
        }

        // Extracting emails from the new post submitted
        // loadHTML('') throws a ValueError on PHP 8, so an empty comment must
        // reach the model's own "comment cannot be empty" check instead. Only
        // anchors the mention editor wrote carry a numeric data-user-id; an
        // ordinary hyperlink has none and must not become a blank Bcc entry.
        $mentionEmailList = [];
        if (isset($fields['comment']) && trim($fields['comment']) !== '') {
            $domComment = new DOMDocument();
            $domComment->loadHTML($fields['comment'], LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ($domComment->getElementsByTagName('a') as $item) {
                $userId = $item->getAttribute('data-user-id');
                if (!ctype_digit((string) $userId)) {
                    continue;
                }
                $user = User::getInstance((int) $userId);
                $email = $user->get('email');
                if ($email && !in_array($email, $mentionEmailList)) {
                    $mentionEmailList[] = $email;
                }
            }
        }

        // Authorization check
        $this->authorize($assetType, intval($fields['id']));

        // Editing an existing post requires ownership or moderator rights
        if (
            !$isNew
            && $post->get('created_by') != User::get('id')
            && !$this->moderates('core.edit', $assetType, intval($fields['id']))
        ) {
            App::redirect(
                Route::url('index.php?option=' . $this->option),
            );
        }

        if (
            !$this->config->get('access-edit-' . $assetType)
            && !$this->config->get('access-create-' . $assetType)
        ) {
            App::redirect(
                Route::url('index.php?option=' . $this->option),
            );
        }

        // Bind data
        if (!$fields['id']) {
            $fields['id'] = null;
        }
        // created_by is not on the edit form, but $fields comes from
        // Request::getArray('fields'), so an added fields[created_by] rides in
        // through set() and modify() writes every set column. The guard above
        // reads the STORED author and passes, and the write then re-attributes
        // the post to whoever the caller named. Pin it either way: to the caller
        // on create, to the row's own value on edit.
        $owner    = $isNew ? User::get('id') : $post->get('created_by');
        $__sticky = $post->get('sticky');
        $__closed = $post->get('closed');
        $__state  = $post->get('state');

        $post->set($fields);
        $post->set('created_by', $owner);

        // sticky and closed are manager controls: views/threads/tmpl/edit.php
        // renders the checkboxes only on access-manage-thread and otherwise
        // round-trips the stored values as hidden inputs.
        if (!$this->config->get('access-manage-thread')) {
            $post->set('sticky', $isNew ? 0 : $__sticky);
            $post->set('closed', $isNew ? 0 : $__closed);
            // The form always sends fields[state]=1; only a manager may change
            // the publication state of a post.
            $post->set('state', $isNew ? Post::STATE_PUBLISHED : $__state);
        }

        // scope and scope_id ride in from the form as hidden fields and decide
        // which forum the row belongs to, so pin them to the forum this
        // controller is actually serving. Post::automaticScope() keeps whatever
        // the request supplies and only defaults to 'site' when it is absent, so
        // fields[scope]=group with a group's id would otherwise file the post
        // inside that group's forum.
        $post->set('scope', $this->forum->get('scope'));
        $post->set('scope_id', $this->forum->get('scope_id'));

        // Make sure the thread exists and is accepting new posts
        if ($post->get('parent') && isset($fields['thread'])) {
            $thread = Post::oneOrFail($fields['thread']);

            if (!$thread->get('id') || $thread->get('closed')) {
                Notify::error(Lang::txt('COM_FORUM_ERROR_THREAD_CLOSED'));
                $this->editTask($post);

                return;
            }

            // fields[thread] and fields[parent] name any rows on the hub. A
            // reply goes into a thread starter of the category it is posted
            // to (the category is scoped to this forum below), under a post
            // of that same thread -- otherwise a reply is filed into any
            // thread, a private group's included.
            if (
                $thread->get('parent')
                || (int) $thread->get('category_id') !== (int) $post->get('category_id')
            ) {
                Notify::error(Lang::txt('COM_FORUM_POST_NOT_FOUND'));
                $this->editTask($post);

                return;
            }

            if ((int) $post->get('parent') !== (int) $thread->get('id')) {
                $parentPost = Post::oneOrNew((int) $post->get('parent'));
                if ($parentPost->isNew() || (int) $parentPost->get('thread') !== (int) $thread->get('id')) {
                    Notify::error(Lang::txt('COM_FORUM_POST_NOT_FOUND'));
                    $this->editTask($post);

                    return;
                }
            }
        } elseif (!$post->get('parent') && $isNew) {
            // A new thread starter is its own thread; save() fills that in.
            $post->set('thread', 0);
        }

        // Make sure the category exists and is accepting new posts
        $category = Category::oneOrFail($post->get('category_id'));

        // category_id also rides in through set(), and oneOrFail() resolves any
        // row of #__forum_categories, so this is what decides which forum the
        // post lands in. The edit form only offers categories from this forum
        // (views/threads/tmpl/edit.php builds the select from
        // $this->forum->sections()), so requiring the same scope refuses nothing
        // it offers -- but without it a caller could create a thread inside a
        // private group's forum, or move their own post into one.
        if (
            $category->get('scope') != $this->forum->get('scope')
            || $category->get('scope_id') != $this->forum->get('scope_id')
        ) {
            Notify::error(Lang::txt('COM_FORUM_ERROR_CATEGORY_NOT_FOUND'));
            $this->editTask($post);

            return;
        }

        if ($category->get('closed')) {
            Notify::error(Lang::txt('COM_FORUM_ERROR_CATEGORY_CLOSED'));
            $this->editTask($post);

            return;
        }

        // Store new content
        if (!$post->save()) {
            Notify::error($post->getError());
            $this->editTask($post);

            return;
        }

        // Upload files
        if (!$this->uploadTask($post->get('thread', $post->get('id')), $post->get('id'))) {
            Notify::error($this->getError());
            $this->editTask($post);

            return;
        }

        // Save tags
        $post->tag(Request::getString('tags', '', 'post'), User::get('id'));

        // Determine message
        if (!$fields['id']) {
            $message = Lang::txt('COM_FORUM_POST_ADDED');

            if (!$fields['parent']) {
                $message = Lang::txt('COM_FORUM_THREAD_STARTED');
            }
        } else {
            $message = ($post->get('modified_by'))
                ? Lang::txt('COM_FORUM_POST_EDITED')
                : Lang::txt('COM_FORUM_POST_ADDED');
        }

        $url = 'index.php?option='
            . $this->option
            . '&section='
            . $section
            . '&category='
            . $category->get('alias')
            . '&thread='
            . $post->get('thread')
            . '#c'
            . $post->get('id');

        // Record the activity
        $recipients = [
            ['forum.site', 1],
            ['forum.section', $category->get('section_id')],
            ['user', $post->get('created_by')],
        ];
        $type = 'thread';
        $desc = Lang::txt(
            'COM_FORUM_ACTIVITY_' . strtoupper($type) . '_' . ($fields['id'] ? 'UPDATED' : 'CREATED'),
            '<a href="'
                . Route::url($url)
                . '">'
                . htmlspecialchars((string) $post->get('title'), ENT_QUOTES, 'UTF-8')
                . '</a>',
        );
        // If this is a post in a thread and not the thread starter...
        if ($post->get('parent')) {
            $thread = isset($thread) ? $thread : Post::oneOrFail($post->get('thread'));

            // Only bump the thread's last-activity timestamp for NEW replies.
            // Editing an existing post must not make the thread appear as
            // though a new reply was made -- doing so re-sorts the thread to
            // the top of the activity-ordered listing and misrepresents the
            // most recent post (see support ticket #2145).
            if (!$fields['id']) {
                $thread->set('last_activity', $post->get('created'));
                $thread->save();
            }

            $type = 'post';
            $desc = Lang::txt(
                'COM_FORUM_ACTIVITY_' . strtoupper($type) . '_' . ($fields['id'] ? 'UPDATED' : 'CREATED'),
                $post->get('id'),
                '<a href="'
                    . Route::url($url)
                    . '">'
                    . htmlspecialchars((string) $thread->get('title'), ENT_QUOTES, 'UTF-8')
                    . '</a>',
            );

            // If the parent post is not the same as the
            // thread starter (i.e., this is a reply)
            if ($post->get('parent') != $post->get('thread')) {
                $parent = Post::oneOrFail($post->get('parent'));
                $recipients[] = ['user', $parent->get('created_by')];
            }
        }

        // Email to Users that were mentioned in the post
        if ($mentionEmailList) {
            $comment = $fields['comment'];
            $createdByUserId = $post->get('created_by');
            $createdByUser = User::getInstance($createdByUserId);
            $createdUserName = $createdByUser->get('name');

            $urlExt = 'forum/'
                . $section
                . '/'
                . $category->get('alias')
                . '/'
                . $post->get('thread')
                . '#c'
                . $post->get('id');
            $host = $_SERVER['HTTP_HOST'];
            $externalUrl = 'https://' . $host . '/' . $urlExt;

            $this->emailToAllMentionedUsers($mentionEmailList, $comment, $externalUrl, $createdUserName);
        }

        Event::trigger('system.logActivity', [
            'activity' => [
                'action'      => ($fields['id'] ? 'updated' : 'created'),
                'scope'       => 'forum.' . $type,
                'scope_id'    => $post->get('id'),
                'anonymous'   => $post->get('anonymous', 0),
                'description' => $desc,
                'details'     => [
                    'thread' => $post->get('thread'),
                    'url'    => Route::url($url),
                ],
            ],
            'recipients' => $recipients,
        ]);

        // Set the redirect
        App::redirect(
            Route::url($url),
            $message,
            'message',
        );
    }

    /**
     * Email the mentioned user with a PHP mail template
     *
     * @param   array<int, mixed>  $emails
     * @param   mixed  $comment
     * @param   string  $url
     * @param   mixed  $postAuthor
     * @return  bool
     */
    public function emailToAllMentionedUsers($emails, $comment, $url, $postAuthor)
    {
        $from = [];
        $from['name']  = Config::get('sitename') . ' ' . Lang::txt(strtoupper($this->name));
        $from['email'] = Config::get('mailfrom');

        $subject = $postAuthor . " mentioned you on forum thread";

        // BUILDING THE EMAIL TEMPLATE
        $dirTemplate = dirname(dirname(__DIR__));
        $eView = new \Hubzero\Mail\View([
            'base_path' => $dirTemplate . DS . 'site',
            'name'   => 'emails',
            'layout' => 'mentions_html',
        ]);

        $eView->set('comment', $comment);
        $eView->set('commentNoTags', strip_tags($comment));
        $eView->set('postLink', $url);
        $eView->set('postAuthor', $postAuthor);

        $html = $eView->loadTemplate(false);
        $html = str_replace("\n", "\r\n", $html);

        // Create NEW message object and send
        $message = new \Hubzero\Mail\Message();

        $message
            ->setSubject($subject)
            ->addFrom($from['email'], $from['name'])
            ->setTo($from['email'])
            ->setBcc($emails)
            ->addHeader('X-Mailer', 'PHP/' . phpversion())
            ->addHeader('X-Component', 'com_forum')
            ->addHeader('X-Component-Object', 'com_forum_mentions_email')
            ->addPart($html, 'text/html')
            ->send();

        return true;
    }

    /**
     * Delete an entry
     *
     * @return  void
     */
    public function deleteTask()
    {
        $section  = Request::getString('section', '');
        $category = Request::getString('category', '');

        // Is the user logged in?
        if (User::isGuest()) {
            App::redirect(
                Route::url('index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category),
                Lang::txt('COM_FORUM_LOGIN_NOTICE'),
                'warning',
            );
        }

        // Require POST to prevent accidental deletion by crawlers
        if (Request::method() !== 'POST') {
            App::abort(405, Lang::txt('COM_FORUM_ERROR_METHOD_NOT_ALLOWED'));
        }

        // Check for request forgeries
        Request::checkToken();

        // Incoming
        $id = Request::getInt('thread', 0);

        // Load the post
        $post = Post::oneOrFail($id);

        // Make the sure the category exist
        if (!$post->get('id')) {
            App::redirect(
                Route::url('index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category),
                Lang::txt('COM_FORUM_MISSING_ID'),
                'error',
            );
        }

        // Check if user is authorized to delete entries
        $this->authorize('thread', $id);

        // Deleting requires ownership or moderator rights
        if (
            $post->get('created_by') != User::get('id')
            && !$this->moderates('core.delete', 'thread', $id)
        ) {
            App::redirect(
                Route::url('index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category),
                Lang::txt('COM_FORUM_NOT_AUTHORIZED'),
                'warning',
            );
        }

        if (!$this->config->get('access-delete-thread')) {
            App::redirect(
                Route::url('index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category),
                Lang::txt('COM_FORUM_NOT_AUTHORIZED'),
                'warning',
            );
        }

        // Trash the post
        // Note: this will carry through to all replies
        //       and attachments
        $post->set('state', $post::STATE_DELETED);

        if (!$post->save()) {
            App::redirect(
                Route::url('index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category),
                $post->getError(),
                'error',
            );
        }

        // Record the activity
        $url  = $post->link();
        $type = 'thread';
        $desc = Lang::txt(
            'COM_FORUM_ACTIVITY_' . strtoupper($type) . '_DELETED',
            '<a href="'
                . Route::url($url)
                . '">'
                . htmlspecialchars((string) $post->get('title'), ENT_QUOTES, 'UTF-8')
                . '</a>',
        );
        if ($post->get('parent')) {
            $thread = Post::oneOrFail($post->get('thread'));

            $type = 'post';
            $desc = Lang::txt(
                'COM_FORUM_ACTIVITY_' . strtoupper($type) . '_DELETED',
                $post->get('id'),
                '<a href="'
                    . Route::url($url)
                    . '">'
                    . htmlspecialchars((string) $thread->get('title'), ENT_QUOTES, 'UTF-8')
                    . '</a>',
            );
        }

        Event::trigger('system.logActivity', [
            'activity' => [
                'action'      => 'deleted',
                'scope'       => 'forum.' . $type,
                'scope_id'    => $post->get('id'),
                'description' => $desc,
                'details'     => [
                    'thread' => $post->get('thread'),
                    'url'    => Route::url($url),
                ],
            ],
            'recipients' => [
                ['forum.site', 1],
                ['user', $post->get('created_by')],
            ],
        ]);

        // A reply removed is a comment gone from a discussion that is still
        // there: back to it. Taking the reader to the category saying "deleted
        // the forum discussion" read as though the whole thread had gone.
        if ($post->get('parent')) {
            App::redirect(
                Route::url(
                    'index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category
                        . '&thread=' . $post->get('thread'),
                ),
                Lang::txt('COM_FORUM_TOPIC_DELETED'),
                'message',
            );
        }

        // Redirect to main listing
        App::redirect(
            Route::url('index.php?option=' . $this->option . '&section=' . $section . '&category=' . $category),
            Lang::txt('COM_FORUM_THREAD_DELETED'),
            'message',
        );
    }

    /**
     * Serves up files only after passing access checks
     *
     * @return  void
     */
    public function downloadTask()
    {
        // Incoming
        $section   = Request::getString('section', '');
        $category  = Request::getString('category', '');
        $thread_id = Request::getInt('thread', 0);
        $post_id   = Request::getInt('post', 0);
        $file      = Request::getString('file', '');

        // Instantiate an attachment object
        if (!$post_id) {
            $attach = Attachment::oneByThread($thread_id, $file);
        } else {
            $attach = Attachment::oneByPost($post_id);
        }

        if (!$attach->get('filename')) {
            App::abort(404, Lang::txt('COM_FORUM_FILE_NOT_FOUND'));
        }

        // Get the parent ticket the file is attached to
        $post = $attach->post();

        if (!$post->get('id') || $post->get('state') == $post::STATE_DELETED) {
            App::abort(404, Lang::txt('COM_FORUM_POST_NOT_FOUND'));
        }

        // Check logged in status
        if (User::isGuest() && !in_array($post->get('access'), User::getAuthorisedViewLevels())) {
            $return = base64_encode(
                Route::url(
                    'index.php?option='
                        . $this->option
                        . '&controller='
                        . $this->controller
                        . '&section='
                        . $section
                        . '&category='
                        . $category
                        . '&thread='
                        . $thread_id
                        . '&post='
                        . $post_id
                        . '&file='
                        . $file,
                ),
            );
            App::redirect(
                Route::url('index.php?option=com_users&view=login&return=' . $return),
            );
        }

        // Load ACL
        $this->authorize('thread', $post->get('thread'));

        // Ensure the user is authorized to view this file
        if (!$this->config->get('access-view-thread')) {
            App::abort(403, Lang::txt('COM_FORUM_NOT_AUTH_FILE'));
        }

        // Get the configured upload path
        $filename = $attach->path();

        // Ensure the file exist
        if (!file_exists($filename)) {
            App::abort(404, Lang::txt('COM_FORUM_FILE_NOT_FOUND') . ' ' . substr($filename, strlen(PATH_ROOT)));
        }

        // Initiate a new content server and serve up the file
        $server = new \Hubzero\Content\Server();
        $server->filename($filename);
        $server->disposition('inline');
        $server->acceptranges(false); // @TODO fix byte range support

        if (!$server->serve()) {
            // Should only get here on error
            App::abort(500, Lang::txt('COM_FORUM_SERVER_ERROR'));
        }

        exit();
    }

    /**
     * Uploads a file to a given directory and returns an attachment string
     * that is appended to report/comment bodies
     *
     * @param   integer  $thread_id  Directory to upload files to
     * @param   integer  $post_id    Post ID
     * @return  boolean
     */
    public function uploadTask($thread_id, $post_id)
    {
        // Check if they are logged in
        if (User::isGuest()) {
            return false;
        }

        if (!$thread_id) {
            $this->setError(Lang::txt('COM_FORUM_NO_UPLOAD_DIRECTORY'));
            return false;
        }

        // Instantiate an attachment record
        $attachment = Attachment::oneOrNew(Request::getInt('attachment', 0));
        $attachment->set('description', trim(Request::getString('description', '')));
        $attachment->set('parent', $thread_id);
        $attachment->set('post_id', $post_id);
        if ($attachment->isNew()) {
            $attachment->set('state', Attachment::STATE_PUBLISHED);
        }

        // Incoming file
        $file = Request::getArray('upload', [], 'files');
        if (!$file || !isset($file['name']) || !$file['name']) {
            if ($attachment->get('id')) {
                // Only updating the description
                if (!$attachment->save()) {
                    $this->setError($attachment->getError());
                    return false;
                }
            }
            return true;
        }

        // Get media config
        $mediaConfig = Component::params('com_media');

        // Size limit is in MB, so we need to turn it into just B
        $sizeLimit = $mediaConfig->get('upload_maxsize', 10);
        $sizeLimit = $sizeLimit * 1024 * 1024;

        if ($file['size'] > $sizeLimit) {
            $max = preg_replace(
                '/<abbr \w+=\\"\w+\\">(\w{1,3})<\\/abbr>/',
                '$1',
                \Hubzero\Utility\Number::formatBytes($sizeLimit),
            );

            $this->setError(Lang::txt('COM_FORUM_ERROR_UPLOADING_FILE_TOO_BIG', $max));
            return false;
        }

        // Ensure file names fit.
        $ext = Filesystem::extension($file['name']);

        // Check that the file type is allowed
        $allowed = array_values(array_filter(explode(',', $mediaConfig->get('upload_extensions'))));

        if (!empty($allowed) && !in_array(strtolower($ext), $allowed)) {
            $this->setError(Lang::txt('COM_FORUM_ERROR_UPLOADING_INVALID_FILE', implode(', ', $allowed)));
            return false;
        }

        // Upload file
        if (!$attachment->upload($file['name'], $file['tmp_name'])) {
            $this->setError($attachment->getError());
        } else {
            // Save entry
            if (!$attachment->save()) {
                $this->setError($attachment->getError());
            }
        }

        return true;
    }

    /**
     * Set access permissions for a user
     *
     * @param   string   $assetType
     * @param   integer  $assetId
     * @return  void
     */
    /**
     * Whether the current user moderates the given forum asset.
     *
     * In practice this is core.admin or core.manage on com_forum: the per-asset
     * test below is inert as it is called.
     *
     * The ACTION name is fine -- config/access.xml declares core.edit.thread and
     * core.delete.thread under <section name="component">, so a hub can grant
     * them on the com_forum asset. What misses is the ASSET: every call site
     * passes a non-zero id, so the name built here is 'com_forum.thread.<id>',
     * while Asset::getAssetName() composes com_{namespace}.{modelName}.{pk} from
     * the model, which is Post -- the row that would have to exist is
     * 'com_forum.post.<id>'. With the named asset absent, getAssetRules() falls
     * back to the ROOT asset's rules (not to nothing), and core.edit.thread is
     * not among them, so authorise() returns NULL and `=== true` is false.
     *
     * That fallback is worth knowing: a core.edit.thread rule set on the global
     * root would make this branch fire for every thread on the hub.
     *
     * Kept rather than reduced to the two component checks, because it is the
     * shape a working per-thread grant would take, and because collapsing it
     * would invite someone to restore it as `!== false`, which accepts the NULL
     * and admits every logged-in user. Making the intended configuration work --
     * a Moderators group holding Thread::Edit without Access Administration
     * Interface -- needs a fall back to the component asset when the per-asset
     * lookup finds no rule. That is a widening, so it is not being done days
     * before a push; today such a hub needs core.manage on com_forum.
     *
     * The `=== true` is therefore deliberate: User::authorise() returns NULL
     * when no rule applies, and authorize() treats that NULL as "allowed" for
     * its display defaults. Accepting NULL here would undo the ownership check
     * this predicate guards.
     *
     * @param   string   $action     'core.edit' or 'core.delete'
     * @param   string   $assetType  component, section, category or thread
     * @param   integer|null  $assetId    Asset id, if any
     * @return  boolean
     */
    protected function moderates($action, $assetType = 'component', $assetId = null)
    {
        if (
            User::authorise('core.admin', $this->option)
            || User::authorise('core.manage', $this->option)
        ) {
            return true;
        }

        $at    = ($assetType != 'component') ? '.' . $assetType : '';
        $asset = $this->option . ($assetId ? $at . '.' . $assetId : '');

        return User::authorise($action . $at, $asset) === true;
    }

    /**
     * Set the access permissions the views read from the configuration
     *
     * @param   string   $assetType
     * @param   integer|null|mixed  $assetId
     * @return  void
     */
    protected function authorize($assetType = 'component', $assetId = null)
    {
        $this->config->set('access-view-' . $assetType, true);
        if (!User::isGuest()) {
            $asset  = $this->option;
            if ($assetId) {
                $asset .= ($assetType != 'component') ? '.' . $assetType : '';
                $asset .= '.' . $assetId;
            }

            $at = '';
            if ($assetType != 'component') {
                $at .= '.' . $assetType;
            }

            // Admin
            $this->config->set('access-admin-' . $assetType, User::authorise('core.admin', $asset));
            $this->config->set('access-manage-' . $assetType, User::authorise('core.manage', $asset));
            // Permissions
            if ($assetType == 'post' || $assetType == 'thread') {
                $this->config->set('access-create-' . $assetType, true);
                $val = User::authorise('core.create' . $at, $asset);
                if ($val !== null) {
                    $this->config->set('access-create-' . $assetType, $val);
                }

                $this->config->set('access-edit-' . $assetType, true);
                $val = User::authorise('core.edit' . $at, $asset);
                if ($val !== null) {
                    $this->config->set('access-edit-' . $assetType, $val);
                }

                $this->config->set('access-edit-own-' . $assetType, true);
                $val = User::authorise('core.edit.own' . $at, $asset);
                if ($val !== null) {
                    $this->config->set('access-edit-own-' . $assetType, $val);
                }

                $this->config->set('access-delete-' . $assetType, true);
                $val = User::authorise('core.delete' . $at, $asset);
                if ($val !== null) {
                    $this->config->set('access-delete-' . $assetType, $val);
                }
            } else {
                $this->config->set('access-create-' . $assetType, User::authorise('core.create' . $at, $asset));
                $this->config->set('access-edit-' . $assetType, User::authorise('core.edit' . $at, $asset));
                $this->config->set('access-edit-own-' . $assetType, User::authorise('core.edit.own' . $at, $asset));
                $this->config->set('access-delete-' . $assetType, User::authorise('core.delete' . $at, $asset));
            }

            //$this->config->set('access-delete-' . $assetType, User::authorise('core.delete' . $at, $asset));
            $this->config->set('access-edit-state-' . $assetType, User::authorise('core.edit.state' . $at, $asset));
        }
    }
}
