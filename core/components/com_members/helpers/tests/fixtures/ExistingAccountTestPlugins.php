<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Members\Helpers\Tests\Fixtures;

/**
 * The authentication plugins and their params
 */
class ExistingAccountTestPlugins
{
    /**
     * @var  array<string, array<string, mixed>>
     */
    private $plugins;

    /**
     * @param   array<string, array<string, mixed>>  $plugins  Params by plugin name
     */
    public function __construct(array $plugins)
    {
        $this->plugins = $plugins;
    }

    /**
     * @param   string       $type
     * @param   string|null  $plugin
     * @return  object|null
     */
    public function byType($type, $plugin = null)
    {
        if ($plugin === null || !isset($this->plugins[$plugin])) {
            return null;
        }

        return (object) [
            'type'   => $type,
            'name'   => $plugin,
            'params' => json_encode((object) $this->plugins[$plugin]),
        ];
    }

    /**
     * @param   string  $type
     * @param   string  $plugin
     * @param   bool    $autocreate
     * @param   mixed   $dispatcher
     * @return  bool
     */
    public function import($type, $plugin = null, $autocreate = true, $dispatcher = null)
    {
        return true;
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
