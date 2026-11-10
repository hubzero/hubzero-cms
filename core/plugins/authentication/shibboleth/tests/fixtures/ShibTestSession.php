<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

/**
 * A session held in memory
 */
class ShibTestSession
{
    /**
     * @var  array<string, mixed>
     */
    private $data = [];

    /**
     * @param   string  $key
     * @param   mixed   $default
     * @return  mixed
     */
    public function get($key, $default = null)
    {
        if (array_key_exists($key, $this->data)) {
            return $this->data[$key];
        }
        return $default;
    }

    /**
     * @param   string  $key
     * @param   mixed   $value
     * @return  mixed   The value it replaced
     */
    public function set($key, $value)
    {
        $old = $this->get($key);
        $this->data[$key] = $value;
        return $old;
    }

    /**
     * @param   string  $key
     * @return  bool
     */
    public function has($key)
    {
        return array_key_exists($key, $this->data);
    }

    /**
     * @param   string  $key
     * @return  void
     */
    public function clear($key)
    {
        unset($this->data[$key]);
    }

    /**
     * @return  bool
     */
    public function isNew()
    {
        return false;
    }

    /**
     * A new session id on login; this session has none to change
     *
     * @return  bool
     */
    public function regenerate()
    {
        return true;
    }

    /**
     * @return  string
     */
    public function getId()
    {
        return 'test-session';
    }
}
