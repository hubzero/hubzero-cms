<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Pucas\Tests\Fixtures;

use Plugins\Authentication\Pucas\Pucas;

/**
 * Opens the link lookups to the tests; they would otherwise need phpCAS
 */
class PucasTestPlugin extends Pucas
{
    /**
     * @param   string        $username
     * @param   array<mixed>  $options
     * @return  \Hubzero\Auth\Link|false
     */
    public function findLink($username, $options)
    {
        return parent::findLink($username, $options);
    }

    /**
     * @param   string       $username
     * @param   int          $userId
     * @param   string|null  $email
     * @return  string|false
     */
    public function claimLink($username, $userId, $email)
    {
        return parent::claimLink($username, $userId, $email);
    }

    /**
     * @param   string  $username
     * @return  \Hubzero\User\User|null
     */
    public static function matchingAccount($username)
    {
        return parent::matchingAccount($username);
    }
}
