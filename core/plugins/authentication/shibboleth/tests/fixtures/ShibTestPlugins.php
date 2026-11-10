<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

use Hubzero\Config\Registry;

/**
 * The enabled plugins and their params, as rows of jos_extensions
 */
class ShibTestPlugins
{
    /**
     * @var  array<string, array<string, array<string, mixed>>>
     */
    private $plugins;

    /**
     * @param   array<string, array<string, array<string, mixed>>>  $plugins  Params by type and name
     */
    public function __construct(array $plugins)
    {
        $this->plugins = $plugins;
    }

    /**
     * Gives each plugin of the type the legacy name (plgAuthenticationShibboleth)
     * the Guard instantiates, as the plugin loader does
     *
     * @param   string  $type
     * @param   string  $plugin
     * @param   bool    $autocreate
     * @param   mixed   $dispatcher
     * @return  bool
     */
    public function import($type, $plugin = null, $autocreate = true, $dispatcher = null)
    {
        foreach (array_keys($this->plugins[$type] ?? []) as $name) {
            $namespaced = 'Plugins\\' . ucfirst($type) . '\\' . ucfirst($name) . '\\' . ucfirst($name);
            $legacy     = 'plg' . $type . $name;
            if (class_exists($namespaced) && !class_exists($legacy, false)) {
                class_alias($namespaced, $legacy);
            }
        }
        return true;
    }

    /**
     * @param   string  $type
     * @param   string  $plugin
     * @return  mixed   The plugin's row, or every row of the type
     */
    public function byType($type, $plugin = null)
    {
        $rows = [];
        foreach ($this->plugins[$type] ?? [] as $name => $params) {
            if ($plugin && $plugin != $name) {
                continue;
            }
            $rows[] = (object) [
                'type'      => $type,
                'name'      => $name,
                'params'    => json_encode((object) $params),
                'protected' => 0,
            ];
        }
        if ($plugin) {
            return $rows[0] ?? null;
        }
        return $rows;
    }

    /**
     * @param   string  $type
     * @param   string  $name
     * @return  Registry
     */
    public function params($type, $name)
    {
        return new Registry($this->plugins[$type][$name] ?? []);
    }

    /**
     * @param   string  $type
     * @param   string  $plugin
     * @return  bool
     */
    public function isEnabled($type, $plugin = null)
    {
        if ($plugin) {
            return isset($this->plugins[$type][$plugin]);
        }
        return isset($this->plugins[$type]);
    }

    /**
     * @param   string        $name
     * @param   array<mixed>  $arguments
     * @return  null
     */
    public function __call($name, $arguments)
    {
        return null;
    }
}
