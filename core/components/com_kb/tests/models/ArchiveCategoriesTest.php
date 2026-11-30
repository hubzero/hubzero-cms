<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

namespace Components\Kb\Tests\Models;

use Hubzero\Test\Basic;
use Hubzero\Container\Container;
use Hubzero\Facades\Facade;
use Hubzero\Config\Registry;
use Hubzero\Database\Drivers\Sqlite\SqliteDriver;
use Hubzero\Database\Relational;
use Components\Kb\Models\Archive;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

require_once dirname(__DIR__, 2) . '/models/archive.php';
require_once dirname(__DIR__, 2) . '/models/article.php';
require_once dirname(__DIR__, 2) . '/models/category.php';

/**
 * Archive::categories(): the category navigation's data
 *
 * Runs in separate processes because the models go through global facades
 * that another test file replaces at load time.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ArchiveCategoriesTest extends Basic
{
    /**
     * @var  mixed
     */
    private $previousApp;

    /**
     * An in-memory database with two top-level categories, one of them
     * holding a subcategory, plus the rows the filters must leave out
     *
     * @return  void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $db = new SqliteDriver(['database' => ':memory:', 'prefix' => 'jos_', 'user' => '', 'password' => '']);

        $statements = [
            // The KB keeps its categories in the shared categories table
            'CREATE TABLE jos_categories (id INTEGER PRIMARY KEY, parent_id INTEGER DEFAULT 0,
                lft INTEGER DEFAULT 0, rgt INTEGER DEFAULT 0, level INTEGER DEFAULT 0, path TEXT, extension TEXT,
                title TEXT, alias TEXT, description TEXT, published INTEGER DEFAULT 0, access INTEGER DEFAULT 0,
                params TEXT)',
            'CREATE TABLE jos_kb_articles (id INTEGER PRIMARY KEY, title TEXT, alias TEXT, params TEXT,
                fulltxt TEXT, state INTEGER DEFAULT 0, access INTEGER DEFAULT 0, category INTEGER DEFAULT 0,
                hits INTEGER DEFAULT 0)',
            // 1 is the root; 10 and 20 are top-level, 21 is under 20.
            // 11 is an unpublished child of 10, 30 is unpublished, 40 is restricted.
            // 50 belongs to another component.
            "INSERT INTO jos_categories (id, extension, title, alias, published, access, parent_id) VALUES
                (1,  'system',  'Root',       'root',       1, 1, 0),
                (20, 'com_kb',  'Beta',       'beta',       1, 1, 1),
                (10, 'com_kb',  'Alpha',      'alpha',      1, 1, 1),
                (21, 'com_kb',  'Beta child', 'beta-child', 1, 1, 20),
                (11, 'com_kb',  'Hidden',     'hidden',     0, 1, 10),
                (30, 'com_kb',  'Draft',      'draft',      0, 1, 1),
                (40, 'com_kb',  'Private',    'private',    1, 2, 1),
                (50, 'com_foo', 'Elsewhere',  'elsewhere',  1, 1, 1)",
            // Alpha: three published, one unpublished, one restricted.
            // Beta: none of its own; Beta child: two. Hidden and Draft: one each.
            "INSERT INTO jos_kb_articles (id, title, state, access, category) VALUES
                (1, 'a1', 1, 1, 10), (2, 'a2', 1, 1, 10), (3, 'a3', 1, 1, 10),
                (4, 'a4', 0, 1, 10), (5, 'a5', 1, 2, 10),
                (6, 'b1', 1, 1, 21), (7, 'b2', 1, 1, 21),
                (8, 'h1', 1, 1, 11), (9, 'd1', 1, 1, 30)",
        ];

        // A statement that fails throws
        foreach ($statements as $sql) {
            $db->setQuery($sql);
            $db->query();
        }

        Relational::setDefaultConnection($db);

        $app = new Container();
        $app['db'] = function () use ($db) {
            return $db;
        };
        $app['component'] = function () {
            return new class {
                /**
                 * @param   string  $option
                 * @return  \Hubzero\Config\Registry
                 */
                public function params($option)
                {
                    return new Registry();
                }
            };
        };
        $app['app'] = function () use ($app) {
            return new class ($app) {
                /**
                 * @var  \Hubzero\Container\Container
                 */
                private $container;
                /**
                 * @param   \Hubzero\Container\Container  $container
                 */
                public function __construct($container)
                {
                    $this->container = $container;
                }
                /**
                 * @param   string  $id
                 * @return  mixed
                 */
                public function get($id)
                {
                    return $this->container->get($id);
                }
                /**
                 * @param   string  $id
                 * @return  mixed
                 */
                public function has($id)
                {
                    return $this->container->has($id);
                }
            };
        };

        $this->previousApp = Facade::getApplication();
        Facade::setApplication($app);
    }

    /**
     * @return  void
     */
    protected function tearDown(): void
    {
        Facade::setApplication($this->previousApp);

        parent::tearDown();
    }

    /**
     * The published, visible categories, by title
     *
     * @return  array<string, \Hubzero\Database\Relational>  Category models keyed by alias
     */
    private function categories(): array
    {
        $archive = new Archive();
        $rows    = $archive->categories(['state' => 1, 'access' => [1]]);

        $byAlias = [];
        foreach ($rows as $row) {
            $byAlias[$row->get('alias')] = $row;
        }
        return $byAlias;
    }

    /**
     * Only published, visible top-level categories come back, in title order
     *
     * @return  void
     */
    public function testListsTopLevelCategoriesByTitle()
    {
        $this->assertSame(['alpha', 'beta'], array_keys($this->categories()));
    }

    /**
     * A category's count covers only its own published, visible articles
     *
     * @return  void
     */
    public function testCountsEachCategorysOwnArticles()
    {
        $categories = $this->categories();

        $this->assertSame(3, $categories['alpha']->get('articles'));
        $this->assertSame(0, $categories['beta']->get('articles'));
    }

    /**
     * Subcategories arrive with their parent, counted, with the hidden ones left out
     *
     * @return  void
     */
    public function testAttachesCountedSubcategories()
    {
        $categories = $this->categories();

        $this->assertSame([], $categories['alpha']->get('subcategories'));

        $children = $categories['beta']->get('subcategories');
        $this->assertCount(1, $children);
        $this->assertSame('beta-child', $children[0]->get('alias'));
        $this->assertSame(2, $children[0]->get('articles'));
    }
}
