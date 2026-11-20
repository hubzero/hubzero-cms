<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

/**
 * Thrown where the application would have redirected
 */
class ShibTestRedirect extends \Exception
{
    /**
     * @var  string
     */
    public $url;

    /**
     * @var  string|null
     */
    public $text;

    /**
     * @var  string|null
     */
    public $type;

    /**
     * @param   string       $url
     * @param   string|null  $text  The message shown after the redirect
     * @param   string|null  $type  Its type ('error', 'success', ...)
     */
    public function __construct($url, $text = null, $type = null)
    {
        parent::__construct('redirect to ' . $url);
        $this->url  = $url;
        $this->text = $text;
        $this->type = $type;
    }
}
