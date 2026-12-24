<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Massmail\Site\Controllers;

use Hubzero\Component\SiteController;
use Components\Massmail\Helpers\Token;
use Request;
use Date;
use App;

/**
 * Public, tokenized unsubscribe endpoint. Records the address in
 * #__massmail_optouts, which covers addresses without an account, and sets the
 * "Receive email updates" preference of any account using it to no
 * (#__users.sendEmail = 0), the same field the member profile edits. The
 * recipient filter reads both.
 *
 * A GET only shows a confirmation button; the preference changes on POST.
 * Mail gateways (Safe Links, URL Defense, link prefetchers) fetch every link
 * in a message, so a GET that opted the recipient out would unsubscribe
 * people who never clicked. The POST also serves RFC 8058 one-click
 * unsubscribe from the List-Unsubscribe-Post header.
 */
class Unsubscribe extends SiteController
{
    /**
     * Default to the unsubscribe task
     *
     * @return  void
     */
    public function execute()
    {
        $this->registerTask('__default', 'unsubscribe');

        parent::execute();
    }

    /**
     * Confirm (GET) or process (POST) an unsubscribe request
     *
     * @return  void
     */
    public function unsubscribeTask()
    {
        $email = trim(Request::getString('e', ''));
        $mid   = Request::getInt('m', 0);
        $token = Request::getString('t', '');

        $valid = ($email !== '' && $mid && Token::verify($mid, $email, $token));
        $done  = false;

        if ($valid && Request::method() == 'POST') {
            $db = App::get('db');

            $db->setQuery(
                "INSERT INTO `#__massmail_optouts` (`email`, `mailing_id`, `created`)
					 VALUES (" . $db->quote(strtolower($email)) . ", " . (int) $mid . ", " . $db->quote(Date::toSql()) . ")
					 ON DUPLICATE KEY UPDATE `mailing_id` = VALUES(`mailing_id`), `created` = VALUES(`created`)",
            );
            $db->execute();

            // Every account with this address, not just the first: an account
            // left at sendEmail = 1 would count as opted back in.
            $db->setQuery("UPDATE `#__users` SET `sendEmail` = 0 WHERE `email` = " . $db->quote($email));
            $db->execute();

            // A failed query throws, so this is only reached once it is saved.
            $done = true;
        }

        $this->view
            ->set('valid', $valid)
            ->set('done', $done)
            ->set('email', $email)
            ->set('mailing', $mid)
            ->set('token', $token)
            ->setLayout('default')
            ->display();
    }
}
