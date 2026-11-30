<?php

/**
 * @package    framework
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Console\Command\Scaffolding;

use Hubzero\Console\Command\Scaffolding;

/**
 * Scaffolding class for unit tests
 *
 * @museIgnoreHelp
 **/
class Test extends Scaffolding
{
    /**
     * Construct new test
     *
     * @return  void
     **/
    public function construct()
    {
        // Extension
        $extension = null;
        if ($this->arguments->getOpt('e') || $this->arguments->getOpt('extension') || $this->arguments->getOpt(4)) {
            // Set extension, according to priority of inputs
            $extension = ($this->arguments->getOpt(4)) ? $this->arguments->getOpt(4) : $extension;
            $extension = ($this->arguments->getOpt('e')) ? $this->arguments->getOpt('e') : $extension;
            $extension = ($this->arguments->getOpt('extension')) ? $this->arguments->getOpt('extension') : $extension;
            $extension = strtolower($extension);
        } else {
            // If extension wasn't provided, and we're in interactive mode...ask for it
            if ($this->output->isInteractive()) {
                $extension = $this->output->getResponse('What extension do you the test to pertain to?');
            } else {
                $this->output->error("Error: an extension should be provided.");
            }
        }

        // Parse the extension and build a real path
        $path  = PATH_CORE . DS;
        $parts = explode('_', $extension);
        switch ($parts[0]) {
            case 'lib':
                unset($parts[0]);
                // Hubzero\Console\Command\Scaffolding = __DIR__
                // Hubzero                             = dirname(dirname(dirname(__DIR__)))
                // Each part names a directory below it, whatever its case:
                // lib_utility is Hubzero/Utility, lib_console_command Hubzero/Console/Command
                $path = dirname(dirname(dirname(__DIR__)));
                $namespace = 'Hubzero';
                foreach ($parts as $part) {
                    $found = null;
                    foreach (glob($path . DS . '*', GLOB_ONLYDIR) ?: [] as $dir) {
                        if (strtolower(basename($dir)) === strtolower($part)) {
                            $found = basename($dir);
                            break;
                        }
                    }
                    if ($found === null) {
                        $this->output->error('Sorry, we couldn\'t find an extension by that name');
                    }
                    $path      .= DS . $found;
                    $namespace .= '\\' . $found;
                }
                $path .= DS;

                $this->addReplacement('namespace', $namespace . '\\Tests');
                break;

            default:
                $this->output->error('Sorry, that extension type is not currently supported');
        }

        // Make sure the extension exists
        if (!is_dir($path)) {
            $this->output->error('Sorry, we couldn\'t find an extension by that name');
        }

        // Add tests dir to path and create it if it's not there
        $path .= 'Tests';
        if (!is_dir($path)) {
            mkdir($path);
        }

        // Type of test
        $type = strtolower($this->arguments->getOpt('type', 'basic'));

        if (!in_array($type, ['basic', 'database'])) {
            $this->output->error('Sorry, test type should be one of either "basic" or "database"');
        }

        // Make test
        $this
            ->addTemplateFile("{$this->getType()}.{$type}.tmpl", $path . DS . 'Example' . ucfirst($type) . 'Test.php')
            ->make();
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
                'Scaffolding for PHPUnit tests',
            );
    }
}
