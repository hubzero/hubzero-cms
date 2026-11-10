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
     * @param   string  $url
     */
    public function __construct($url)
    {
        parent::__construct('redirect to ' . $url);
        $this->url = $url;
    }
}
