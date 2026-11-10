<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Plugins\Authentication\Shibboleth\Tests\Fixtures;

use Hubzero\Database\Drivers\Sqlite\SqliteDriver;

/**
 * An in-memory SQLite database with the default Joomla groups and root asset
 * rules, an administrator, a registered member and their Shibboleth links
 */
class ShibTestSchema
{
    /**
     * @return  SqliteDriver
     */
    public static function create()
    {
        $db = new SqliteDriver(['database' => ':memory:', 'prefix' => 'jos_', 'user' => '', 'password' => '']);

        $rules = json_encode([
            'core.login.site'    => ['6' => 1, '2' => 1],
            'core.login.admin'   => ['6' => 1],
            'core.login.offline' => ['6' => 1],
            'core.admin'         => ['8' => 1],
            'core.manage'        => ['7' => 1],
        ]);

        $statements = [
            'CREATE TABLE jos_users (id INTEGER PRIMARY KEY, name TEXT, givenName TEXT, middleName TEXT,
                surname TEXT, username TEXT, email TEXT, password TEXT, usertype TEXT, block INTEGER DEFAULT 0,
                approved INTEGER DEFAULT 2, sendEmail INTEGER DEFAULT 0, activation INTEGER DEFAULT 1,
                registerDate TEXT, lastvisitDate TEXT, params TEXT, secret TEXT, homeDirectory TEXT,
                loginShell TEXT, ftpShell TEXT, access INTEGER DEFAULT 1, usageAgreement INTEGER DEFAULT 0,
                modifyDate TEXT, registerIP TEXT, lastresetTime TEXT, resetCount INTEGER DEFAULT 0)',
            'CREATE TABLE jos_usergroups (id INTEGER PRIMARY KEY, parent_id INTEGER, lft INTEGER, rgt INTEGER,
                title TEXT)',
            'CREATE TABLE jos_user_usergroup_map (user_id INTEGER, group_id INTEGER)',
            'CREATE TABLE jos_assets (id INTEGER PRIMARY KEY, parent_id INTEGER, lft INTEGER, rgt INTEGER,
                level INTEGER, name TEXT, title TEXT, rules TEXT)',
            'CREATE TABLE jos_auth_domain (id INTEGER PRIMARY KEY, type TEXT, authenticator TEXT, domain TEXT,
                params TEXT)',
            'CREATE TABLE jos_auth_link (id INTEGER PRIMARY KEY, auth_domain_id INTEGER, username TEXT,
                email TEXT, password TEXT, params TEXT, user_id INTEGER DEFAULT 0, linked_on TEXT,
                linked_user TEXT)',
            'CREATE TABLE jos_shibboleth_sessions (id INTEGER PRIMARY KEY, session_key TEXT, data TEXT)',
            'CREATE TABLE jos_users_password (id INTEGER PRIMARY KEY, user_id INTEGER, passhash TEXT,
                shadowLastChange INTEGER, shadowMin INTEGER, shadowMax INTEGER, shadowWarning INTEGER,
                shadowInactive INTEGER, shadowExpire INTEGER, shadowFlag INTEGER)',

            // Joomla's defaults: Manager (6) and its child Administrator (7) may log in to the administrator
            "INSERT INTO jos_usergroups VALUES (1, 0, 1, 12, 'Public'), (6, 1, 2, 5, 'Manager'),
                (7, 6, 3, 4, 'Administrator'), (2, 1, 6, 9, 'Registered'), (3, 2, 7, 8, 'Author'),
                (8, 1, 10, 11, 'Super Users')",
            "INSERT INTO jos_assets VALUES (1, 0, 0, 1, 0, 'root.1', 'Root Asset', '" . $rules . "')",

            "INSERT INTO jos_users (id, name, username, email, secret, registerDate) VALUES
                (100, 'An Administrator', 'admin1', 'admin1@example.edu', 's1', '2020-01-01 00:00:00'),
                (101, 'A Member', 'member1', 'member1@example.edu', 's2', '2020-01-01 00:00:00')",
            // An unexpired local password, as afterOtherSignIn() reads it
            "INSERT INTO jos_users_password (user_id, passhash) VALUES (100, 'x'), (101, 'x')",
            'INSERT INTO jos_user_usergroup_map VALUES (100, 7), (100, 2), (101, 2)',
            "INSERT INTO jos_auth_domain VALUES (1, 'authentication', 'shibboleth', '" . ShibTestFixture::IDP
                . "', '')",
            "INSERT INTO jos_auth_link (id, auth_domain_id, username, email, user_id) VALUES
                (1, 1, 'admin1@example.edu', 'admin1@example.edu', 100),
                (2, 1, 'member1@example.edu', 'member1@example.edu', 101)",
        ];

        // A statement that fails throws
        foreach ($statements as $sql) {
            $db->setQuery($sql);
            $db->query();
        }

        return $db;
    }
}
