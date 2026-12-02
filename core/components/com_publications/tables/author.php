<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Publications\Tables;

use Hubzero\Database\Table;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Date;
use Hubzero\Facades\User;

/**
 * Table class for publication author
 *
 * @property  mixed  $created
 * @property  mixed  $created_by
 * @property  mixed  $credit
 * @property  mixed  $department
 * @property  mixed  $firstName
 * @property  mixed  $lastName
 * @property  mixed  $modified
 * @property  mixed  $modified_by
 * @property  mixed  $name
 * @property  mixed  $orcid
 * @property  mixed  $orcid_work_put_code
 * @property  mixed  $ordering
 * @property  mixed  $organization
 * @property  mixed  $orgid
 * @property  mixed  $project_owner_id
 * @property  mixed  $publication_version_id
 * @property  mixed  $repository_contact
 * @property  mixed  $role
 * @property  mixed  $status
 * @property  mixed  $user_id
 */
class Author extends Table
{
    /**
     * Constructor
     *
     * @param   \Hubzero\Database\Driver  &$db  Database
     * @return  void
     */
    public function __construct(&$db)
    {
        parent::__construct('#__publication_authors', 'id', $db);
    }

    /**
     * Validate data
     *
     * @return  boolean  True if data is valid
     */
    public function check()
    {
        if (!$this->user_id) {
            $this->setError(Lang::txt('Must have an author ID.'));
            return false;
        }

        if (!$this->publication_version_id) {
            $this->setError(Lang::txt('Must have an item ID.'));
            return false;
        }

        return true;
    }

    /**
     * Load record
     *
     * @param   integer|null  $uid  User ID
     * @param   integer|null  $vid  Pub version ID
     * @return  bool    True when the record was found and loaded
     */
    public function loadAssociation($uid = null, $vid = null)
    {
        if (!$uid) {
            $uid = $this->user_id;
        }
        if (!$uid) {
            return false;
        }
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }

        $query  = "SELECT * FROM $this->tableName WHERE publication_version_id="
                . $this->db->quote($vid) . " AND user_id=" . $this->db->quote($uid);
        $query .= " AND (role IS NULL OR role != 'submitter') LIMIT 1";
        $this->db->setQuery($query);
        if ($result = $this->db->loadAssoc()) {
            return $this->bind($result);
        } else {
            return false;
        }
    }

    /**
     * Get array of author Ids ordered by ordering
     *
     * @param   array<mixed>|null    $uids  Ids of authors for publication
     * @param   integer|null  $vid   Pub version ID
     * @return  mixed    False if error, Object on success
     */
    public function getAuthorOrder($uids = null, $vid = null)
    {
        if (!$uids) {
            return false;
        }
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }
        $uids = "'" . implode("','", $uids) . "'";
        $query  = "SELECT id FROM $this->tableName WHERE publication_version_id="
            . $this->db->quote($vid)
            . " AND id IN ("
            . $uids
            . ")";
        $query .= " AND (role != 'submitter')";
        $query .= " ORDER BY ordering";
        $this->db->setQuery($query);
        if ($result = $this->db->loadAssocList()) {
            return $result;
        } else {
            return false;
        }
    }

    /**
     * Load record by owner ID
     *
     * @param   int|string|null  $owner_id  Project owner ID
     * @param   integer|null  $vid       Pub version ID
     * @return  bool    True when the record was found and loaded
     */
    public function loadAssociationByOwner($owner_id = null, $vid = null)
    {
        if (!$owner_id) {
            $owner_id = $this->project_owner_id;
        }
        if (!$owner_id) {
            return false;
        }
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }

        $query = "SELECT * FROM $this->tableName WHERE publication_version_id="
                . $this->db->quote($vid) . " AND project_owner_id=" . $this->db->quote($owner_id);
        $query .= " AND (role IS NULL OR role != 'submitter') LIMIT 1";
        $this->db->setQuery($query);
        if ($result = $this->db->loadAssoc()) {
            return $this->bind($result);
        } else {
            return false;
        }
    }

    /**
     * Get records
     *
     * @param   integer|null  $vid               Pub version ID
     * @param   integer  $get_uids          Get user IDs
     * @param   integer  $active            Get only active records
     * @param   boolean  $return_uid_array  Return array
     * @param   boolean  $incSubmitter
     * @return  mixed    Object or array
     */
    public function getAuthorsWithProfiles(
        $vid = null,
        $get_uids = 0,
        $active = 1,
        $return_uid_array = false,
        $incSubmitter = false,
    ) {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }

        $query  = "SELECT ";
        $query .= $get_uids == 1
                ? "A.user_id"
                : "A.*, x.name as p_name, x.username, x.organization as p_organization, x.public as open,
				x.picture, x.givenName, x.middleName, x.surname, x.orcid, PO.invited_name, PO.invited_email ";
        if ($get_uids == 2) {
            $query  = "SELECT A.project_owner_id";
        }
        $query .= " FROM $this->tableName as A ";

        if (!$get_uids) {
            $query .= " JOIN #__project_owners as PO ON PO.id=A.project_owner_id ";
            $query .= " LEFT JOIN #__xprofiles as x ON x.uidNumber=PO.userid ";
        }

        $query .= " WHERE A.publication_version_id=" . $this->db->quote($vid);
        $query .= $active ? " AND A.status=1" : "";

        if ($incSubmitter == false) {
            $query .= " AND (A.role != 'submitter' || A.role IS NULL)";
        }

        $query .= " ORDER BY A.ordering ASC ";
        $this->db->setQuery($query);
        $results = $this->db->loadObjectList();

        if ($return_uid_array) {
            $uids = [];
            if ($results) {
                foreach ($results as $entry) {
                    if ($get_uids == 1) {
                        if ($entry->user_id) {
                            $uids[] = $entry->user_id;
                        }
                    } else {
                        $uids[] = $entry->project_owner_id;
                    }
                }
            }
            return $uids;
        }
        return $results;
    }

    /**
     * Get authors
     *
     * @param   integer|null  $vid
     * @param   integer  $get_uids
     * @param   integer  $active
     * @param   boolean  $return_uid_array
     * @param   boolean  $incSubmitter
     * @return  mixed    False if error, Array on success
     */
    public function getAuthors(
        $vid = null,
        $get_uids = 0,
        $active = 1,
        $return_uid_array = false,
        $incSubmitter = false,
    ) {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }

        $query  = "SELECT ";
        $query .= $get_uids == 1
            ? "A.user_id"
            : "A.*, PO.invited_name, PO.invited_email ";
        if ($get_uids == 2) {
            $query  = "SELECT A.project_owner_id";
        }
        $query .= " FROM $this->tableName as A ";

        if (!$get_uids) {
            $query .= " JOIN #__project_owners as PO ON PO.id=A.project_owner_id ";
        }

        $query .= " WHERE A.publication_version_id=" . $this->db->quote($vid);
        $query .= $active ? " AND A.status=1" : "";

        if ($incSubmitter == false) {
            $query .= " AND (A.role != 'submitter' || A.role IS NULL)";
        }

        $query .= " ORDER BY A.ordering ASC ";
        $this->db->setQuery($query);
        $results = $this->db->loadObjectList();

        if (!$get_uids) {
            foreach ($results as $res) {
                $resId = $res->user_id;
                $user = \Components\Members\Models\Member::oneOrNew($resId);

                // An author with no member account still needs these, as
                // getAuthorsForVersions() sets them: the views and plugins
                // that list contributors read them unguarded
                $res->p_name = '';
                $res->username = '';
                $res->p_organization = '';
                $res->open = 0;
                $res->givenName = '';
                $res->middleName = '';
                $res->surname = '';
                $res->p_email = '';

                if (!$user->isNew()) {
                    $res->p_name = $user->get('name');
                    $res->username = $user->get('username');
                    $res->p_organization = $user->get('organization');
                    $res->open = $user->get('access');
                    $res->picture = $user->picture(0, false);
                    $res->givenName = $user->get('givenName');
                    $res->middleName = $user->get('middleName');
                    $res->surname = $user->get('surname');
                    $res->p_email = $user->get('email');

                    if (empty($res->orcid) && !empty($user->get('orcid'))) {
                        $res->orcid = $user->get('orcid');
                    }

                    if (empty($res->organization) && !empty($user->get('organization'))) {
                        $res->organization = $user->get('organization');
                    }

                    if (empty($res->orgid) && !empty($user->get('orgid'))) {
                        $res->orgid = $user->get('orgid');
                    }
                } else {
                    // The default picture, as for any visitor with none
                    $res->picture = $user->picture(0, false);
                }
            }
        }

        if ($return_uid_array) {
            $uids = [];
            if ($results) {
                foreach ($results as $entry) {
                    if ($get_uids == 1) {
                        if ($entry->user_id) {
                            $uids[] = $entry->user_id;
                        }
                    } else {
                        $uids[] = $entry->project_owner_id;
                    }
                }
            }
            return $uids;
        }
        return $results;
    }

    /**
     * Batched version of getAuthors() for many publication versions at once.
     *
     * The per-version getAuthors() above is fine on a single-publication
     * page, but on a list view it triggers an N+1: one author query per
     * row, each followed by ~k Member::oneOrNew() loads. On a 100-row
     * page that's ~500 model instantiations and as many SQL round-trips.
     *
     * This variant runs:
     *   - 1 SQL for #__publication_authors + #__project_owners filtered
     *     by version_id IN (...)
     *   - 1 SQL against #__xprofiles for the deduped user_ids
     * and returns a map: [version_id => [enrichedAuthorRow, ...]].
     *
     * Mirrors the field shape produced by getAuthors() so list-view
     * templates ($contributor->p_name, ->username, ->p_organization,
     * ->open, ->givenName/middleName/surname, ->p_email, ->orcid, etc.)
     * keep working unchanged. The pictureResolver call is intentionally
     * skipped — list views don't read $author->picture, and resolvers
     * touch the filesystem.
     *
     * @param   array<mixed>    $vids          Publication version IDs
     * @param   integer  $active        Only status=1 authors
     * @param   boolean  $incSubmitter  Include role='submitter' rows
     * @return  array<mixed>                   [vid => array of author rows]
     */
    public function getAuthorsForVersions(array $vids, $active = 1, $incSubmitter = false)
    {
        $vids = array_values(array_unique(array_map('intval', $vids)));
        $vids = array_filter($vids, function ($v) {
            return $v > 0;
        });
        if (empty($vids)) {
            return [];
        }
        $vidList = implode(',', $vids);

        $query  = "SELECT A.*, PO.invited_name, PO.invited_email ";
        $query .= " FROM $this->tableName as A ";
        $query .= " JOIN #__project_owners as PO ON PO.id = A.project_owner_id ";
        $query .= " WHERE A.publication_version_id IN ($vidList) ";
        if ($active) {
            $query .= " AND A.status = 1 ";
        }
        if (!$incSubmitter) {
            $query .= " AND (A.role != 'submitter' OR A.role IS NULL) ";
        }
        $query .= " ORDER BY A.publication_version_id ASC, A.ordering ASC ";

        $this->db->setQuery($query);
        $authors = $this->db->loadObjectList();
        if (!$authors) {
            return [];
        }

        // Bulk-load member profile rows for every distinct user_id in
        // the result set. Single SELECT against the same table the
        // Member ORM model reads from (#__xprofiles).
        $userIds = [];
        foreach ($authors as $a) {
            if (!empty($a->user_id)) {
                $userIds[(int) $a->user_id] = true;
            }
        }

        // Bulk-load Member models for the deduped user_ids. Member's
        // fields are spread across #__users, #__xprofiles, and ROR
        // relation tables, so reading from the model is more robust
        // than hand-rolling a join here. One IN-query replaces N
        // per-row Member::oneOrNew() calls.
        $memberMap = [];
        if (!empty($userIds)) {
            $members = \Components\Members\Models\Member::all()
                ->whereIn('id', array_keys($userIds))
                ->rows();
            if (count($members)) {
                foreach ($members as $m) {
                    $mid = (int) $m->get('id');
                    if ($mid) {
                        $memberMap[$mid] = $m;
                    }
                }
            }
        }

        // Enrich each author row with member fields (matching the field
        // names the per-version getAuthors() applies) and group by vid.
        // Default the member-derived properties to empty strings up front
        // so views that read them don't trip "Undefined property" notices
        // when a row's user_id has no matching member record (the per-row
        // getAuthors() got the same effect because Member::oneOrNew()
        // returned a blank model with empty fields).
        $byVersion = [];
        foreach ($authors as $a) {
            $a->p_name         = '';
            $a->username       = '';
            $a->p_organization = '';
            $a->open           = 0;
            $a->givenName      = '';
            $a->middleName     = '';
            $a->surname        = '';
            $a->p_email        = '';

            $uid = (int) ($a->user_id ?? 0);
            if ($uid && isset($memberMap[$uid])) {
                $m = $memberMap[$uid];
                $a->p_name         = $m->get('name');
                $a->username       = $m->get('username');
                $a->p_organization = $m->get('organization');
                $a->open           = $m->get('access');
                $a->givenName      = $m->get('givenName');
                $a->middleName     = $m->get('middleName');
                $a->surname        = $m->get('surname');
                $a->p_email        = $m->get('email');
                $mOrcid = $m->get('orcid');
                if (!empty($mOrcid)) {
                    $a->orcid = $mOrcid;
                }
                $mOrg = $m->get('organization');
                if (empty($a->organization) && !empty($mOrg)) {
                    $a->organization = $mOrg;
                }
                $mOrgid = $m->get('orgid');
                if (empty($a->orgid) && !empty($mOrgid)) {
                    $a->orgid = $mOrgid;
                }
            }
            $vid = (int) $a->publication_version_id;
            if (!isset($byVersion[$vid])) {
                $byVersion[$vid] = [];
            }
            $byVersion[$vid][] = $a;
        }

        return $byVersion;
    }

    /**
     * Get publication submitter
     *
     * @param   integer|null  $vid  Pub version ID
     * @param   integer  $by   Publication creator
     * @return  \stdClass|false  The row, or false
     */
    public function getSubmitter($vid = null, $by = 0)
    {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid || !$by) {
            return false;
        }

        $query = "SELECT * FROM $this->tableName WHERE role='submitter' AND publication_version_id="
            . $this->db->quote($vid)
            . " LIMIT 1";
        $this->db->setQuery($query);

        $result = $this->db->loadObjectList();
        if ($result) {
            return $result[0];
        }

        $query  = "SELECT A.id as owner_id, x.uidNumber as user_id, ";
        $query .= " COALESCE(A.name , x.name) as name, x.username, x.orcid, COALESCE(A.organization , x.organization) "
            . "as organization ";
        $query .= " FROM #__xprofiles as x  ";
        $query .= " LEFT JOIN $this->tableName as A ON x.uidNumber=A.user_id 
		            AND A.publication_version_id=" . $this->db->quote($vid);
        $query .= " AND A.status=1 AND A.role = 'submitter' ";
        $query .= " WHERE (x.uidNumber=" . $this->db->quote($by) . ")";
        $query .= " LIMIT 1 ";

        $this->db->setQuery($query);
        $result = $this->db->loadObjectList();
        return $result ? $result[0] : false;
    }

    /**
     * Save publication submitter
     *
     * @param   integer|null  $vid        Pub version ID
     * @param   integer  $by         Publication creator
     * @param   integer  $projectid
     * @return  bool  Whether the submitter was saved
     */
    public function saveSubmitter($vid = null, $by = 0, $projectid = 0)
    {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid || !$by) {
            return false;
        }

        // Get name/org
        $author = $this->getAuthorByUid($vid, $by);

        if (!$author) {
            return false;
        }

        // Get project owner info
        $objO = new \Components\Projects\Tables\Owner($this->db);
        $owner_id = $objO->getOwnerId($projectid, $by);

        // Load submitter record if exists
        $query = "SELECT * FROM $this->tableName WHERE role='submitter' AND publication_version_id="
            . $this->db->quote($vid);
        $this->db->setQuery($query);
        if ($result = $this->db->loadAssoc()) {
            $this->bind($result);
            $this->modified    = Date::toSql();
            $this->modified_by = User::get('id');
        } else {
            $this->publication_version_id = $vid;
            $this->role                   = 'submitter';
            $this->created                = Date::toSql();
            $this->created_by             = User::get('id');
            $this->ordering               = 1;
        }

        $this->project_owner_id = $owner_id;
        $this->user_id          = $by;
        $this->status           = 1;
        $this->name             = $author->name ? $author->name : $author->p_name;
        $this->organization     = $author->organization ? $author->organization : $author->p_organization;
        $this->firstName        = $author->firstName ? $author->firstName : null;
        $this->lastName         = $author->lastName ? $author->lastName : null;
        $this->credit           = 'Submitter';

        return $this->store();
    }

    /**
     * Get record by user ID
     *
     * @param   integer|null  $vid     Pub version ID
     * @param   integer  $uid     User ID
     * @param   integer  $active  Get only active records
     * @return  \stdClass|false  The row, or false
     */
    public function getAuthorByUid($vid = null, $uid = 0, $active = 0)
    {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }
        if (!$uid) {
            return false;
        }

        $query  = "SELECT A.*, x.username, x.organization as p_organization, ";
        $query .= " x.name as p_name, x.givenName, x.surname, x.username, x.orcid,
					x.picture, NULL as invited_email, NULL as invited_name, ";
        $query .= " COALESCE(A.name , x.name) as name,
					COALESCE(A.organization , x.organization) as organization, ";
        $query .= " COALESCE(A.firstName, x.givenName) firstName, ";
        $query .= " COALESCE(A.lastName, x.surname) lastName ";
        $query .= " FROM #__xprofiles as x  ";
        $query .= " LEFT JOIN $this->tableName as A ON x.uidNumber=A.user_id
		            AND A.publication_version_id=" . $this->db->quote($vid);
        $query .= $active ? " AND A.status=1" : "";
        $query .= " WHERE x.uidNumber=" . $this->db->quote($uid);
        $query .= " AND (A.role IS NULL OR A.role != 'submitter')  ";
        $query .= " LIMIT 1 ";

        $this->db->setQuery($query);
        $result = $this->db->loadObjectList();
        return $result ? $result[0] : false;
    }

    /**
     * Get record by owner ID
     *
     * @param   integer|null  $vid       Pub version ID
     * @param   integer  $owner_id  Owner ID
     * @return  \stdClass|false|null  The row, or false or null
     */
    public function getAuthorByOwnerId($vid = null, $owner_id = 0)
    {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }
        if (!$owner_id) {
            return false;
        }
        $query  = "SELECT  A.*, po.invited_email as invited_email, po.invited_name as invited_name ";
        $query .= " FROM #__project_owners as po  ";
        $query .= " LEFT JOIN $this->tableName as A ON po.id=A.project_owner_id
		            AND A.publication_version_id=" . $this->db->quote($vid);
        $query .= " AND po.status!=2 ";
        $query .= " WHERE po.id=" . $this->db->quote($owner_id);
        $query .= " AND (A.role IS NULL OR A.role != 'submitter')  ";
        $query .= " LIMIT 1 ";

        $this->db->setQuery($query);
        $result = $this->db->loadObject();
        if (!$result) {
            return null;
        }

        if (!empty($result->user_id)) {
            $user = \Components\Members\Models\Member::oneOrNew($result->user_id);
            $result->username = $user->get('username');
            $result->p_name = $user->get('name');
            $result->givenName = $user->get('givenName');
            $result->surname = $user->get('surname');
            $result->p_email = $user->get('email');
            $result->p_organization = $user->get('organization');
            $result->picture = $user->picture(0, false);

            if (empty($result->orcid) && !empty($user->get('orcid'))) {
                $result->orcid = $user->get('orcid');
            }

            if (empty($result->organization) && !empty($user->get('organization'))) {
                $result->organization = $user->get('organization');
            }

            if (empty($result->orgid) && !empty($user->get('orgid'))) {
                $result->orgid = $user->get('orgid');
            }
        } else {
            $result->p_name = $result->username = $result->p_organization = $result->picture
                = $result->givenName = $result->surname = $result->p_email = null;
        }

        return $result;
    }

    /**
     * Get record by author ID
     *
     * @param   integer  $id  Author ID
     * @return  \stdClass|false|null  The row, or false or null
     */
    public function getAuthorById($id = 0)
    {
        if (!$id) {
            return false;
        }
        $query  = "SELECT  A.*, po.invited_email, po.invited_name";
        $query .= " FROM #__project_owners as po  ";
        $query .= " LEFT JOIN $this->tableName as A ON po.id=A.project_owner_id";
        $query .= " AND A.status=1 ";
        $query .= " WHERE A.id=" . $this->db->quote($id);
        $query .= " AND (A.role IS NULL OR A.role != 'submitter')  ";
        $query .= " LIMIT 1 ";

        $this->db->setQuery($query);
        $result = $this->db->loadObject();
        if (!$result) {
            return null;
        }

        if (!empty($result->user_id)) {
            $user = \Components\Members\Models\Member::oneOrNew($result->user_id);
            $result->username = $user->get('username');
            $result->p_name = $user->get('name');
            $result->givenName = $user->get('givenName');
            $result->surname = $user->get('surname');
            $result->p_email = $user->get('email');
            $result->p_organization = $user->get('organization');
            $result->picture = $user->picture(0, false);

            if (empty($result->orcid) && !empty($user->get('orcid'))) {
                $result->orcid = $user->get('orcid');
            }

            if (empty($result->organization) && !empty($user->get('organization'))) {
                $result->organization = $user->get('organization');
            }

            if (empty($result->orgid) && !empty($user->get('orgid'))) {
                $result->orgid = $user->get('orgid');
            }
        } else {
            $result->p_name = $result->username = $result->p_organization = $result->picture
                = $result->givenName = $result->surname = $result->p_email = null;
        }

        return $result;
    }

    /**
     * Delete records
     *
     * @param   integer|null  $vid  Pub version ID
     * @return  boolean
     */
    public function deleteAssociations($vid = null)
    {
        if (!$vid) {
            return false;
        }

        $query = "DELETE FROM $this->tableName WHERE publication_version_id=" . $this->db->quote($vid);
        $this->db->setQuery($query);
        $this->db->query();
        return true;
    }

    /**
     * Delete record
     *
     * @param   integer|null  $uid     User ID
     * @param   integer|null  $vid     Pub version ID
     * @param   integer  $delete  Permanent delete?
     * @return  boolean
     */
    public function deleteAssociation($uid = null, $vid = null, $delete = 0)
    {
        if (!$uid) {
            $uid = $this->user_id;
        }
        if (!$uid) {
            return false;
        }
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }
        if ($delete == 1) {
            $query  = "DELETE FROM $this->tableName WHERE publication_version_id="
                . $this->db->quote($vid)
                . " AND user_id="
                . $this->db->quote($uid);
            $query .= " AND (role IS NULL OR role != 'submitter')  ";
        } else {
            $query  = "UPDATE $this->tableName SET status=0 WHERE publication_version_id="
                . $this->db->quote($vid)
                . " AND user_id="
                . $this->db->quote($uid);
            $query .= " AND (role IS NULL OR role != 'submitter')  ";
        }

        $this->db->setQuery($query);
        $this->db->query();
        return true;
    }

    /**
     * Delete record by owner ID
     *
     * @param   integer|null  $owner_id  Owner ID
     * @param   integer|null  $vid       Pub version ID
     * @param   integer  $delete    Permanent delete?
     * @return  boolean
     */
    public function deleteAssociationByOwner($owner_id = null, $vid = null, $delete = 0)
    {
        if (!$owner_id) {
            $owner_id = $this->project_owner_id;
        }
        if (!$owner_id) {
            return false;
        }
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }
        if ($delete == 1) {
            $query  = "DELETE FROM $this->tableName WHERE publication_version_id="
                . $this->db->quote($vid)
                . " AND project_owner_id="
                . $this->db->quote($owner_id);
            $query .= " AND (role IS NULL OR role != 'submitter')  ";
        } else {
            $query  = "UPDATE $this->tableName SET status=0 WHERE publication_version_id="
                . $this->db->quote($vid)
                . " AND project_owner_id="
                . $this->db->quote($owner_id);
            $query .= " AND (role IS NULL OR role != 'submitter')  ";
        }

        $this->db->setQuery($query);
        $this->db->query();
        return true;
    }

    /**
     * Create record
     *
     * @return  boolean
     */
    public function createAssociation()
    {
        $query = "INSERT INTO $this->tableName (	publication_version_id, user_id, ordering,
				name, firstName, lastName, organization, credit, created,
				created_by, status, project_owner_id)
				VALUES(" . $this->db->quote($this->publication_version_id) . ", "
                . $this->db->quote($this->user_id) . ", "
                . $this->db->quote($this->ordering) . ", "
                . $this->db->quote($this->name) . ", "
                . $this->db->quote($this->firstName) . ", "
                . $this->db->quote($this->lastName) . ", "
                . $this->db->quote($this->organization) . ", "
                . $this->db->quote($this->credit) . ", "
                . $this->db->quote(Date::toSql()) . ", "
                . $this->db->quote($this->created_by) . ", "
                . $this->db->quote($this->status) . ", "
                . $this->db->quote($this->project_owner_id) . ")";

        $this->db->setQuery($query);
        $this->db->query();
        return true;
    }

    /**
     * Update record by owner id
     *
     * @return  boolean
     */
    public function updateAssociationByOwner()
    {
        $query = "UPDATE $this->tableName
					SET ordering=" . $this->db->quote($this->ordering) . ",
					name=" . $this->db->quote($this->name) . ",
					firstName=" . $this->db->quote($this->firstName) . ",
					lastName=" . $this->db->quote($this->lastName) . ",
					credit=" . $this->db->quote($this->credit) . ",
					modified=" . $this->db->quote($this->modified) . ",
					modified_by=" . $this->db->quote($this->modified_by) . ",
					role=" . $this->db->quote($this->role) . ",
					name=" . $this->db->quote($this->name) . ",
					status=" . $this->db->quote($this->status) . ",
					organization=" . $this->db->quote($this->organization) . "
					WHERE publication_version_id=" . $this->db->quote($this->publication_version_id)
                    . " AND project_owner_id=" . $this->db->quote($this->project_owner_id)
                    . " AND (role IS NULL OR role != 'submitter')";

        $this->db->setQuery($query);
        $this->db->query();
        return true;
    }

    /**
     * Get profile info by owner ID
     *
     * @param   int|string  $owner_id  Owner ID
     * @return  \stdClass|false  The row, or false
     */
    public function getProfileInfoByOwner($owner_id)
    {
        if (!$owner_id) {
            return false;
        }

        $query  = " SELECT PO.invited_email, PO.invited_name,
					x.name, x.organization, x.uidNumber, x.givenName, x.surname, x.orcid ";
        $query .= " FROM #__project_owners as PO  ";
        $query .= " LEFT JOIN #__xprofiles as x ON x.uidNumber=PO.userid ";
        $query .= " WHERE PO.id=" . $this->db->quote($owner_id) . " LIMIT 1";

        $this->db->setQuery($query);
        $result = $this->db->loadObjectList();
        return $result ? $result[0] : false;
    }

    /**
     * Get record count
     *
     * @param   integer|null  $vid    Pub version ID
     * @return  mixed    integer or null
     */
    public function getCount($vid = null)
    {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }
        $this->db->setQuery(
            "SELECT count(*) FROM $this->tableName WHERE publication_version_id="
                . $this->db->quote($vid)
                . " AND status=1 ",
        );
        return $this->db->loadResult();
    }

    /**
     * Get last order
     *
     * @param   integer|null  $vid  Pub version ID
     * @return  mixed    integer or null
     */
    public function getLastOrder($vid = null)
    {
        if (!$vid) {
            $vid = $this->publication_version_id;
        }
        if (!$vid) {
            return false;
        }
        $this->db->setQuery("SELECT ordering FROM $this->tableName
			WHERE publication_version_id=" . $this->db->quote($vid) . "
			ORDER BY ordering DESC LIMIT 1");
        return $this->db->loadResult();
    }

    /**
     * Get neighbor
     *
     * @param   string  $move  Direction
     * @return  bool   True when the record was found and loaded
     */
    public function getNeighbor($move)
    {
        switch ($move) {
            case 'orderup':
                $sql = "SELECT * FROM $this->tableName WHERE publication_version_id="
                    . $this->db->quote($this->publication_version_id)
                    . " AND ordering < "
                    . $this->db->quote($this->ordering)
                    . " ORDER BY ordering DESC LIMIT 1";
                break;

            case 'orderdown':
                $sql = "SELECT * FROM $this->tableName WHERE publication_version_id="
                    . $this->db->quote($this->publication_version_id)
                    . " AND ordering > "
                    . $this->db->quote($this->ordering)
                    . " ORDER BY ordering LIMIT 1";
                break;

            default:
                // Unknown direction: there is no neighbour to find
                return false;
        }
        $this->db->setQuery($sql);
        if ($result = $this->db->loadAssoc()) {
            return $this->bind($result);
        } else {
            return false;
        }
    }

    /**
     * Save ORCID work put-code
     *
     * @param   string  $authorID   Author's id
     * @param   string  $putCode    ORCID work put-code
     *
     * @return  void
     */
    public function saveORCIDPutCode($authorID, $putCode)
    {
        $query = "SELECT * FROM $this->tableName WHERE id=" . $this->db->quote($authorID);
        $this->db->setQuery($query);
        if ($result = $this->db->loadAssoc()) {
            $this->bind($result);
        }

        $this->orcid_work_put_code = $putCode;
        $this->store();
    }
}
