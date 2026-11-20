<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

use Hubzero\Base\Application;

/**
 * The real application (isAdmin() comes from its client), except that a redirect
 * ends the request with an exception instead of sending headers and exiting
 */
class ShibTestApplication extends Application
{
    /**
     * @param   string       $url
     * @param   string|null  $message
     * @param   string       $type
     * @return  never
     */
    public function redirect($url, $message = null, $type = 'success')
    {
        throw new ShibTestRedirect((string) $url, $message, $type);
    }
}
