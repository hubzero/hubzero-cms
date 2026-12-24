<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Installer\Admin\Models;

use Hubzero\Database\Relational;
use Hubzero\User\Group\Helper;
use Components\Installer\Admin\Helpers\Checkout;
use Hubzero\Facades\App;
use Hubzero\Facades\Component;
use Hubzero\Facades\Date;
use Hubzero\Facades\Lang;
use Hubzero\Facades\User;

/**
 * The git repository a super group's code is installed from
 */
class Supergroup extends Relational
{
    /**
     * The table name, non-standard naming
     *
     * @var  string
     */
    protected $table = '#__installer_supergroups';

    /**
     * Default order by for model
     *
     * @var  string
     */
    public $orderBy = 'id';

    /**
     * Default order direction for select queries
     *
     * @var  string
     */
    public $orderDir = 'asc';

    /**
     * Fields to fill in on every save
     *
     * @var  array<int, string>
     **/
    public $always = [
        'modified',
        'modified_by',
    ];

    /**
     * Fields to fill in on creation
     *
     * @var  array<int, string>
     **/
    public $initiate = [
        'created',
        'created_by',
    ];

    /**
     * Sets up validation rules
     *
     * The URL and branch are handed to git by the system user, so they are
     * checked here and not only in the form.
     *
     * @return  void
     */
    public function setup()
    {
        $this->addRule('gidNumber', function ($data) {
            $group = empty($data['gidNumber']) ? false : \Hubzero\User\Group::getInstance((int) $data['gidNumber']);

            if (!$group || !$group->isSuperGroup()) {
                return Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_GROUP');
            }

            $taken = self::all()
                ->whereEquals('gidNumber', (int) $data['gidNumber'])
                ->where('id', '!=', isset($data['id']) ? (int) $data['id'] : 0)
                ->total();

            return $taken ? Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_GROUP_TAKEN') : false;
        });

        $this->addRule('url', function ($data) {
            // HTTPS only, with no credentials in it: the token has its own field
            if (preg_match('#^https://[^\s/@\\\\]+/[^\s@\\\\]+$#', (string) $data['url'])) {
                return false;
            }
            return Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_URL');
        });

        $this->addRule('git_branch', function ($data) {
            $branch = (string) $data['git_branch'];

            if (
                $branch === ''
                || (preg_match('#^[A-Za-z0-9_][A-Za-z0-9_./\-]*$#', $branch) && !str_contains($branch, '..'))
            ) {
                return false;
            }
            return Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_BRANCH');
        });
    }

    /**
     * Get the super group
     *
     * @return  \Hubzero\User\Group|false  False if it no longer exists
     */
    public function supergroup()
    {
        return \Hubzero\User\Group::getInstance((int) $this->get('gidNumber'));
    }

    /**
     * Get the path to the group's folder
     *
     * @return  string
     */
    public function path()
    {
        $base = Component::params('com_groups')->get('uploadpath', '/site/groups');

        return PATH_APP . DS . trim($base, DS) . DS . (int) $this->get('gidNumber');
    }

    /**
     * Get the checkout of the repository in the group's folder
     *
     * @return  \Components\Installer\Admin\Helpers\Checkout
     */
    public function repository()
    {
        return new Checkout(
            $this->path(),
            (string) $this->get('url'),
            (string) $this->get('git_branch'),
            (string) $this->get('apikey'),
            (string) Component::params('com_groups')->get('super_group_file_owner', 'access-content'),
        );
    }

    /**
     * Save which commit is installed, and nothing else
     *
     * An update takes a while. By now the rest of the registration may have been
     * changed, and save() would write back what it was when the update started.
     *
     * @param   string  $commit
     * @return  bool
     */
    public function saveInstalled($commit)
    {
        $data = [
            'installed_version' => $commit,
            'modified'          => Date::of('now')->toSql(),
        ];

        foreach ($data as $key => $value) {
            $this->set($key, $value);
        }

        return (bool) $this->getQuery()->alter($this->getTableName(), $this->getPrimaryKey(), $this->get('id'), $data);
    }

    /**
     * Can the group's migrations be run?
     *
     * Without a database of the group's own, Helper::getDbo() hands back the
     * hub's, and that is where they would be run. So this asks the same, and is
     * to be called by the user that runs them.
     *
     * @return  string  none, ready or no database
     */
    public function migratable()
    {
        if (!glob($this->path() . DS . 'migrations' . DS . 'Migration*.php')) {
            return 'none';
        }

        try {
            $db = Helper::getDbo([], $this->supergroup()->get('cn'));
        } catch (\Throwable $e) {
            // There are settings, but wrong. Running the migrations says how.
            return 'ready';
        }

        return $db === App::get('db') ? 'no database' : 'ready';
    }

    /**
     * Connect to the database again
     *
     * It hangs up on a connection that is not used for a while, like when git is
     * getting a large repository. There is no asking first: connected() also
     * says yes when MySQL did so.
     *
     * @return  void
     */
    public static function reconnect()
    {
        $db = App::get('db');

        $db->disconnect();
        $db->connect();
    }

    /**
     * Generates automatic modified field value
     *
     * @param   array<mixed>   $data  the data being saved
     * @return  string
     */
    public function automaticModified($data)
    {
        return Date::of('now')->toSql();
    }

    /**
     * Generates automatic modified by field value
     *
     * @param   array<mixed>  $data  the data being saved
     * @return  int
     */
    public function automaticModifiedBy($data)
    {
        return (int) User::get('id');
    }
}
