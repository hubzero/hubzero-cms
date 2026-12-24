<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Massmail\Migrations;

use Hubzero\Content\Migration\Base;

/**
 * Addresses that used the unsubscribe link. #__users.sendEmail can only hold
 * the choice of someone with an account; a mailing can also go to typed
 * addresses that have none, and those had nowhere to record an opt-out.
 **/
class Migration20261224000000ComMassmailOptouts extends Base
{
    /**
     * Up
     *
     * @return  void
     **/
    public function up()
    {
        if (!$this->db->tableExists('#__massmail_optouts')) {
            // Joined to #__users.email, so the collation has to match that
            // column's rather than follow the server default.
            $this->db->setQuery(
                "CREATE TABLE `#__massmail_optouts` (
					`id` int(11) unsigned NOT NULL AUTO_INCREMENT,
					`email` varchar(150) NOT NULL DEFAULT '',
					`mailing_id` int(11) unsigned NOT NULL DEFAULT '0',
					`created` datetime DEFAULT NULL,
					PRIMARY KEY (`id`),
					UNIQUE KEY `uniq_email` (`email`)
				) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;",
            );
            $this->db->query();
        }
    }

    /**
     * Down
     *
     * @return  void
     **/
    public function down()
    {
        if ($this->db->tableExists('#__massmail_optouts')) {
            $this->db->setQuery("DROP TABLE `#__massmail_optouts`;");
            $this->db->query();
        }
    }
}
