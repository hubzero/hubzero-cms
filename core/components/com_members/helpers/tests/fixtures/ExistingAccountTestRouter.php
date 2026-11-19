<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Members\Helpers\Tests\Fixtures;

/**
 * Route::url() without the site router: returns the URL as given
 */
class ExistingAccountTestRouter
{
    /**
     * URLs to answer with a SEF path, as the site router would
     *
     * @var  array<string, string>
     */
    public $sef = [];

    /**
     * @param   string     $url
     * @param   bool       $xhtml
     * @param   bool|null  $ssl
     * @return  string
     */
    public function url($url, $xhtml = true, $ssl = null)
    {
        return $this->sef[$url] ?? $url;
    }
}
