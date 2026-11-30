<?php

/**
 * @package    framework
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Console\Command\Scaffolding;

use Hubzero\Console\Command\Scaffolding;
use Hubzero\Content\Migration;

/**
 * Scaffolding class for components
 *
 * @museIgnoreHelp
 **/
class Component extends Scaffolding
{
    /**
     * Construct new component
     *
     * @return  void
     **/
    public function construct()
    {
        // Get component name from user input
        $name = null;
        if ($this->arguments->getOpt('n') || $this->arguments->getOpt('name') || $this->arguments->getOpt(4)) {
            // Set name, according to priority of inputs
            $name = ($this->arguments->getOpt(4)) ? $this->arguments->getOpt(4) : $name;
            $name = ($this->arguments->getOpt('n')) ? $this->arguments->getOpt('n') : $name;
            $name = ($this->arguments->getOpt('name')) ? $this->arguments->getOpt('name') : $name;
            $name = strtolower($name);
        } else {
            // If name wasn't provided, and we're in interactive mode...ask for it
            if ($this->output->isInteractive()) {
                $name = $this->output->getResponse('What do you want the component name to be?');
            } else {
                $this->output->error("Error: a component name should be provided.");
            }
        }

        if (substr((string) $name, 0, 4) == 'com_') {
            $name = substr((string) $name, 4);
        }

        // The name is the component's directory (com_name) and, capitalised,
        // its namespace (Components\Name), which the class loader only maps
        // back to the directory for letters and digits
        if (!preg_match('/^[a-z][a-z0-9]*$/', (string) $name)) {
            $this->output->error(
                "Error: a component name must be lower-case letters and digits, starting with a letter.",
            );
        }

        // Components go in the components directory of the base: core, the
        // hub's app directory with --app, or --install-dir
        $install_dir = $this->baseDirectory() . DS . 'components';

        // Make sure component doesn't already exist
        if (is_dir($install_dir . DS . 'com_' . $name)) {
            $this->output->error("Error: the component name provided ({$name}) seems to already exists.");
        }

        // The migration that installs it, named as the migration runner expects
        $migration = 'Migration' . gmdate('YmdHis') . Migration::extensionSuffix('com_' . $name);

        // Make component
        $this
            ->addTemplateFile("{$this->getType()}.tmpl", $install_dir . DS . 'com_' . $name)
            ->addReplacement('component_name', $name)
            ->addReplacement('option', 'com_' . $name)
            ->addReplacement('migration_class', $migration)
            ->make();

        $this->output
            ->addSpacer()
            ->addLine('Install it with:')
            ->addLine('muse migration -e=com_' . $name . ' -f', ['indentation' => '2', 'color' => 'blue']);
    }

    /**
     * Help doc for component scaffolding class
     *
     * @return  void
     **/
    public function help()
    {
        $this->helpOutput()
            ->addOverview(
                'Create a new component.',
            )
            ->addArgument(
                '-n, --name: component name',
                'Give the component name. The component name can also be provided
				as the next word following the command as shown here:
				"muse scaffolding create component awesome"',
                'Example: -n=awesome, --name=awesomer',
            )
            ->addArgument(
                '--app: install in the hub\'s app directory',
                'Write the component to app/components instead of core/components,
				which is where a hub keeps its own components.',
                'Example: --app',
            )
            ->addArgument(
                '--install-dir: installation directory',
                'Directory whose components directory the component is written to.
				A relative path is taken from core (or app, with --app); an absolute
				path is used as it is.',
                'Example: --install-dir=site/groups/1987',
            );
    }
}
