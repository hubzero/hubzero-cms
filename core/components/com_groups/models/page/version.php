<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Models\Page;

use Components\Groups\Models\Page;
use Hubzero\Base\Model;
use Hubzero\Facades\Request;
use Hubzero\Facades\App;
use Hubzero\Facades\Component;
use Hubzero\Facades\Route;

/**
 * Group page version model class
 *
 */
class Version extends Model
{
    /**
     * Table object
     *
     * @var  \Components\Groups\Tables\PageVersion
     */
    protected $table;

    /**
     * Table name
     *
     * @var  class-string<\Components\Groups\Tables\PageVersion>
     */
    protected $tableClass = '\\Components\\Groups\\Tables\\PageVersion';

    /**
     * Model context
     *
     * @var  string
     */
    protected $context = 'com_groups.page_version.content';

    /**
     * Constructor
     *
     * @param   mixed  $oid  Integer, array, or object
     * @return  void
     */
    public function __construct($oid = null)
    {
        // Create database object
        $this->db = App::get('db');

        // Create page cateogry table object
        $this->table = new $this->tableClass($this->db);

        // Load object
        if (is_numeric($oid)) {
            $this->table->load($oid);
        } elseif (is_object($oid) || is_array($oid)) {
            $this->bind($oid);
        }
    }

    /**
     * Overload Store method so we can run some purifying before save
     *
     * @param   boolean  $check           Run the Table Check Method
     * @param   bool|int  $trustedContent  Is content trusted
     * @return  bool
     */
    public function store($check = true, $trustedContent = false)
    {
        // We must have a page id to save the page
        if ($this->get('pageid') < 1) {
            return true;
        }

        // Get content
        $content = $this->get('content');

        // If content is not trusted, strip php and scripts
        if (!$this->get('page_trusted', 0)) {
            $content = self::filter((string) $content, $trustedContent);
        }

        // Set the purified content
        $this->set('content', $content);

        // Call parent store
        if (!parent::store($check)) {
            return false;
        }
        return true;
    }

    /**
     * Get the content of the page version
     *
     * @param   string   $as       Format to return state in [text, number]
     * @param   integer  $shorten  Number of characters to shorten text to
     * @return  string
     */
    public function content($as = 'parsed', $shorten = 0)
    {
        $as = strtolower($as);
        $options = [];

        switch ($as) {
            case 'parsed':
                $content = $this->get('content_parsed', null);
                if ($content == null) {
                    // Get group
                    $group = \Hubzero\User\Group::getInstance(Request::getString('cn', Request::getString('gid', '')))
                        ?: new \Hubzero\User\Group();

                    // Get base path
                    $basePath = Component::params('com_groups')->get('uploadpath');

                    // Build config
                    $config = [
                        'option'         => Request::getCmd('option', 'com_groups'),
                        'scope'          => '',
                        'pagename'       => $group->get('cn'),
                        'pageid'         => 0,
                        'filepath'       => $basePath . DS . $group->get('gidNumber') . DS . 'uploads',
                        'domain'         => $group->get('cn'),
                        'alt_macro_path' => PATH_APP . $basePath . DS . $group->get('gidNumber') . DS . 'macros',
                    ];

                    $content = stripslashes($this->get('content'));
                    $this->importPlugin('content')->trigger('onContentPrepare', [
                        $this->context,
                        &$this,
                        &$config,
                    ]);

                    $this->set('content_parsed', $this->get('content'));
                    $this->set('content', $content);

                    return $this->content($as, $shorten);
                }

                $options['html'] = true;
                break;

            case 'clean':
                $content = strip_tags($this->content('parsed'));
                break;

            case 'raw':
            default:
                $content = stripslashes($this->get('content'));
                $content = preg_replace('/^(<!-- \{FORMAT:.*\} -->)/i', '', $content);
                break;
        }

        if ($shorten) {
            $content = \Hubzero\Utility\Str::truncate($content, $shorten, $options);
        }
        return $content;
    }

    /**
     * Filter content the way store() does
     *
     * @param   string    $content         Content as it was written
     * @param   bool|int  $trustedContent  May the content keep PHP and scripts?
     * @return  string
     */
    public static function filter($content, $trustedContent = false)
    {
        if (!$trustedContent) {
            $content = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $content);
            $content = preg_replace('/<\?[\s\S]*?\?>/', '', (string) $content);
        }

        return self::purify((string) $content, $trustedContent);
    }

    /**
     * Purify the HTML content via HTML Purifier
     *
     * @param   string   $content         Unpurified HTML content
     * @param   bool|int  $trustedContent  Is the content trusted?
     * @return  string
     */
    public static function purify($content, $trustedContent = false)
    {
        // array to hold options
        $options = [];

        // Create array of custom filters
        $filters = [
            new \Components\Groups\Helpers\Filters\GroupInclude(),
        ];

        // Is this trusted content
        if ($trustedContent) {
            $options['CSS.Trusted']  = true;
            $options['HTML.Trusted'] = true;

            $filters[] = new \Components\Groups\Helpers\Filters\ExternalScripts();
            $filters[] = new \Components\Groups\Helpers\Filters\Php();
        }

        // Add our custom filters
        $options['Filter.Custom'] = $filters;

        // Turn OFF linkify
        $options['AutoFormat.Linkify'] = false;
        $options['Cache.SerializerPath'] = App::get('config')->get('tmp_path');

        // Run hubzero html sanitize
        return \Hubzero\Utility\Sanitize::html($content, $options);
    }

    /**
     * Return a URL to this page
     *
     * @param   string  $to  Format
     * @return  string
     */
    public function url($to = 'raw')
    {
        $page  = new Page($this->get('pageid'));
        $group = \Hubzero\User\Group::getInstance($page->get('gidNumber')) ?: new \Hubzero\User\Group();

        $url = 'index.php?option=com_groups&cn=' . $group->get('cn');
        $pageId = $page->get('id');
        $version = $this->get('version');
        switch ($to) {
            case 'restore':
                $url .= '&controller=pages&task=restore&pageid=' . $pageId . '&version=' . $version;
                break;
            case 'raw':
            default:
                $url .= '&controller=pages&task=raw&pageid=' . $pageId . '&version=' . $version;
                break;
        }

        return Route::url($url);
    }
}
