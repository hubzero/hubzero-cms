<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Installer\Commands;

use Hubzero\Console\Command\Base;
use Hubzero\Console\Command\CommandInterface;
use Components\Installer\Admin\Models\Supergroup as Model;
use Hubzero\Facades\Lang;

/**
 * Installs and updates the code of super groups registered in the installer
 *
 * The admin screen runs these through muse so that git works as the hub's
 * system user. Only the registration is named on the command line; the access
 * token is read from the database and never shows up in the process list.
 **/
class Supergroup extends Base implements CommandInterface
{
    /**
     * Default (required) command
     *
     * @return  void
     **/
    public function execute()
    {
        $this->help();
    }

    /**
     * List what an update would bring in
     *
     * @museDescription  Lists what an update would bring in, without changing the group
     *
     * @return  void
     **/
    public function check()
    {
        $this->run('check');
    }

    /**
     * Install or update the group's code
     *
     * @museDescription  Installs the code of the group, or updates it when already installed. Does not run migrations
     *
     * @return  void
     **/
    public function update()
    {
        $this->run('update');
    }

    /**
     * Output help documentation
     *
     * @return  void
     **/
    public function help()
    {
        $this
            ->helpOutput()
            ->addOverview('Install and update the code of super groups registered in the Extension Manager.')
            ->addTasks($this)
            ->addArgument('--group: super group', 'The alias or ID of the super group', 'Example: --group=mygroup')
            ->addArgument('--id: registration', 'The ID of the registration, instead of --group', 'Example: --id=1');
    }

    /**
     * Run a method of the checkout and output what it returns
     *
     * @param   string  $method
     * @return  void
     **/
    private function run($method)
    {
        Lang::load('com_installer', dirname(__DIR__) . DS . 'admin');

        $row = $this->registration();

        try {
            $result = $row->repository()->$method();
        } catch (\RuntimeException $e) {
            $this->output->error(mb_scrub($e->getMessage(), 'UTF-8'));
        }

        Model::reconnect();

        if ($method == 'update') {
            $row->saveInstalled($result['commit']);
        }

        // Found out here and not by the admin screen, as the migrations are run
        // by this user too
        $result['migrations'] = $row->migratable();

        // File names and commit messages need not be UTF-8, but json does
        array_walk_recursive($result, function (&$value) {
            $value = is_string($value) ? mb_scrub($value, 'UTF-8') : $value;
        });

        foreach ($result as $key => $value) {
            if ($this->output->getMode() == 'minimal') {
                $this->output->addLine([$key => $value]);
            } elseif (!is_array($value)) {
                $this->output->addLine($key . ': ' . $value);
            } elseif ($value) {
                $this->output->addLine($key . ':');
                foreach ($value as $line) {
                    $this->output->addLine($line, ['indentation' => 2]);
                }
            }
        }
    }

    /**
     * Load the registration named by the arguments
     *
     * @return  \Components\Installer\Admin\Models\Supergroup
     **/
    private function registration()
    {
        $row = false;

        if ($id = (int) $this->arguments->getOpt('id')) {
            $row = Model::oneOrNew($id);
        } elseif ($cn = $this->arguments->getOpt('group')) {
            if ($group = \Hubzero\User\Group::getInstance($cn)) {
                $row = Model::all()->whereEquals('gidNumber', (int) $group->get('gidNumber'))->row();
            }
        }

        if (!$row || !$row->get('id')) {
            $this->output->error(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_REGISTERED'));
        }

        if (!$row->supergroup() || !$row->supergroup()->isSuperGroup()) {
            $this->output->error(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_GROUP'));
        }

        return $row;
    }
}
