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
 * Scaffolding class for search plugins
 *
 * @museIgnoreHelp
 **/
class SearchPlugin extends Scaffolding
{
    /**
     * Make a search plugin for a component's records
     *
     * @return  void
     **/
    public function construct()
    {
        $name = strtolower((string) $this->arguments->getOpt(4));

        if (substr($name, 0, 4) == 'com_') {
            $name = substr($name, 4);
        }

        // The name is the plugin's directory and, capitalised, its namespace
        // (Plugins\Search\Name), which the class loader only maps back to the
        // directory for letters and digits
        if (!preg_match('/^[a-z][a-z0-9]*$/', $name)) {
            $this->output->error(
                'Error: give the name of the component to search, in lower-case letters and digits: '
                    . '"muse scaffolding create searchplugin awesome".',
            );
        }

        // Search plugins go in plugins/search of the base: core, the hub's app
        // directory with --app, or --install-dir
        $installDir = $this->baseDirectory() . DS . 'plugins' . DS . 'search' . DS . $name;

        if (is_dir($installDir)) {
            $this->output->error("Error: {$installDir} already exists.");
        }

        // The migration that registers it, named as the migration runner expects
        $migration = 'Migration' . gmdate('YmdHis') . Migration::extensionSuffix('plg_search_' . $name);

        $this
            ->addTemplateFile("{$this->getType()}.tmpl", $installDir)
            ->addReplacement('extension', $name)
            ->addReplacement('migration_class', $migration)
            ->make();

        $this->output
            ->addSpacer()
            ->addLine('Register it with:')
            ->addLine('muse migration -e=plg_search_' . $name . ' -f', ['indentation' => '2', 'color' => 'blue']);
    }

    /**
     * Help doc for search plugin scaffolding class
     *
     * @return  void
     **/
    public function help()
    {
        $this->helpOutput()
            ->addOverview(
                'Create a search plugin for a component\'s records: "muse scaffolding create
				searchplugin awesome" makes plugins/search/awesome, which searches the table of
				a component made by "muse scaffolding create component awesome", for the site\'s
				basic search and for a search index such as Solr, and a migration that
				registers it.',
            )
            ->addArgument(
                '--app: install in the hub\'s app directory',
                'Write the plugin to app/plugins/search instead of core/plugins/search.',
                'Example: --app',
            )
            ->addArgument(
                '--install-dir: installation directory',
                'Directory whose plugins/search directory the plugin is written to. A
				relative path is taken from core (or app, with --app); an absolute path
				is used as it is.',
                'Example: --install-dir=/www/myhub/app',
            );
    }
}
