<?php

/**
 * @package    framework
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Console\Command\Scaffolding;

use Hubzero\Console\Command\Scaffolding;

/**
 * Scaffolding class for templates
 *
 * @museIgnoreHelp
 **/
class Template extends Scaffolding
{
    /**
     * Copy and rename template
     *
     * @return  void
     **/
    public function doCopy()
    {
        $from = null;
        $to   = null;

        if ($this->arguments->getOpt(4) && $this->arguments->getOpt(5) && $this->arguments->getOpt(6)) {
            if ($this->arguments->getOpt(5) == 'to') {
                $from = strtolower($this->arguments->getOpt(4));
                $to   = strtolower($this->arguments->getOpt(6));
            } elseif ($this->arguments->getOpt(5) == 'from') {
                $to   = strtolower($this->arguments->getOpt(4));
                $from = strtolower($this->arguments->getOpt(6));
            }
        } else {
            // If name wasn't provided, and we're in interactive mode...ask for it
            if ($this->output->isInteractive()) {
                $from = $this->output->getResponse('What template to you want to use as the source?');
                $to   = $this->output->getResponse('What do you want to call the new template?');
            } else {
                $this->output->error("Error: please provide the source template and destination template name");
            }
        }

        // Normalize source and destination
        $to       = trim((string) $to, DS);
        $from     = trim((string) $from, DS);
        // The copy goes to core, or to the hub's app directory with --app or an
        // "app/" prefix on its name
        $pathTo   = $this->arguments->getOpt('app') ? PATH_APP : PATH_CORE;
        $pathFrom = PATH_CORE;

        $matchesTo = [];
        preg_match('/(core|app)\/([[:alnum:]_-]*)/', $to, $matchesTo);
        $matchesFrom = [];
        preg_match('/(core|app)\/([[:alnum:]_-]*)/', $from, $matchesFrom);

        if (isset($matchesTo[0])) {
            $to = $matchesTo[2];

            if ($matchesTo[1] == 'app') {
                $pathTo = PATH_APP;
            }
        }
        if (isset($matchesFrom[0])) {
            $from = $matchesFrom[2];

            if ($matchesFrom[1] == 'app') {
                $pathFrom = PATH_APP;
            }
        }

        // Make sure template doesn't already exist
        if (is_dir($pathTo . DS . 'templates' . DS . $to)) {
            $this->output->error("Error: the template destination alread exists.");
        }
        if (!is_dir($pathFrom . DS . 'templates' . DS . $from)) {
            $this->output->error("Error: the template source does not appear to exist.");
        }

        // Copy the template, renaming it inside its files
        $this
            ->addTemplateFile($pathFrom . DS . 'templates' . DS . $from, $pathTo . DS . 'templates' . DS . $to, true)
            ->addReplacement(strtoupper($from), strtoupper($to))
            ->addReplacement(ucfirst($from), ucfirst($to))
            ->addReplacement($from, $to)
            ->doBlindReplacements()
            ->make();

        // ...and in the names of its files: the migration's file must match its
        // class, and the language file is tpl_{name}
        $this->renameFiles($pathTo . DS . 'templates' . DS . $to, $from, $to);
    }

    /**
     * Rename the files below a directory whose names contain the old template name
     *
     * @param   string  $dir   Directory to look in
     * @param   string  $from  The template's old name
     * @param   string  $to    Its new name
     * @return  void
     **/
    private function renameFiles($dir, $from, $to)
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            $name    = $file->getFilename();
            $newName = str_replace([ucfirst($from), $from], [ucfirst($to), $to], $name);

            if ($newName !== $name) {
                rename($file->getPathname(), $file->getPath() . DS . $newName);
                $this->output->addLine('Renamed ' . $file->getPathname() . ' to ' . $newName, 'success');
            }
        }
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
                'Copy a template under a new name: "muse scaffolding copy template meridian to northgate".
				Name the source or the copy as core/name or app/name to choose where it is read
				from or written to; --app writes the copy to the hub\'s app directory.',
            );
    }
}
