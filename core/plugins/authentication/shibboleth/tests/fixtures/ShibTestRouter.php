<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

/**
 * Builds no SEF URLs: an address comes back as it was given
 */
class ShibTestRouter
{
    /**
     * @param   string  $url
     * @param   bool    $xhtml
     * @return  string
     */
    public function url($url, $xhtml = true)
    {
        return $url;
    }
}
