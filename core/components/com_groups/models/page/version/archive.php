<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Models\Page\Version;

use Components\Groups\Models\Page\Version;
use Components\Groups\Tables;
use Hubzero\Base\Model\ItemList;
use Hubzero\Base\Model;
use Hubzero\Facades\App;

/**
 * Group page version archive model class
 *
 */
class Archive extends Model
{
    /**
     * \Hubzero\Base\ItemList
     *
     * @var \Hubzero\Base\Model\ItemList|null
     */
    private $versions = null;

    /**
     * Version Count
     *
     * @var string|null
     */
    private $versions_count = null;

    /**
     * Constructor
     *
     * @return     void
     */
    public function __construct()
    {
        // create database object
        $this->db = App::get('db');
    }

    /**
     * Get a list of group page versions
     *
     * @param      string  $rtrn    What data to return
     * @param      array<mixed>   $filters Filters to apply to data retrieval
     * @param      boolean $clear Clear cached data?
     * @return     ($rtrn is 'count' ? int : ItemList)
     */
    public function versions($rtrn = 'list', $filters = [], $clear = false)
    {
        $tbl = new Tables\PageVersion($this->db);

        switch (strtolower($rtrn)) {
            case 'count':
                if (!isset($this->versions_count)) {
                    $this->versions_count = $tbl->count($filters);
                }
                return (int) $this->versions_count;
            case 'list':
            default:
                if (!($this->versions instanceof ItemList) || $clear) {
                    // make sure we have page id
                    if (!isset($filters['pageid'])) {
                        $filters['pageid'] = 0;
                    }

                    if ($results = $tbl->find($filters)) {
                        foreach ($results as $key => $result) {
                            $results[$key] = new Version($result);
                        }
                    }
                    $this->versions = new ItemList($results);
                }
                return $this->versions;
        }
    }

    /**
     * Get the newest version number of each page, and its newest approved one
     *
     * One query for a whole list of pages, without their content.
     *
     * @param   array<int, int>  $pageIds
     * @return  array<int, \stdClass>  By page ID; approved is 0 when no version is
     */
    public function newest($pageIds)
    {
        $pageIds = array_filter(array_map('intval', $pageIds));
        if (!$pageIds) {
            return [];
        }

        $this->db->setQuery(
            "SELECT `pageid`, MAX(`version`) AS `newest`,"
            . " MAX(CASE WHEN `approved` = 1 THEN `version` ELSE 0 END) AS `approved`"
            . " FROM `#__xgroups_pages_versions`"
            . " WHERE `pageid` IN (" . implode(',', $pageIds) . ")"
            . " GROUP BY `pageid`",
        );

        return $this->db->loadObjectList('pageid') ?: [];
    }
}
