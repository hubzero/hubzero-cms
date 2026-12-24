<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Tests;

use Components\Groups\Api\Controllers;
use Components\Groups\Api\Router;
use Hubzero\Test\Basic;

/**
 * Tests for the API paths of a group's pages and page categories
 */
class PageRoutesTest extends Basic
{
    /**
     * The method and the path together choose the task
     *
     * @return  void
     */
    public function testTaskComesFromMethodAndPath()
    {
        $this->assertSame(
            ['controller' => 'pages', 'task' => 'update', 'record_id' => '12', 'revision' => '0'],
            Router::pageRoute('PUT', ['pages', '12']),
        );
        $this->assertSame(
            ['controller' => 'pages', 'task' => 'restore', 'record_id' => '12', 'revision' => '3'],
            Router::pageRoute('POST', ['pages', '12', 'versions', '3', 'restore']),
        );
        $this->assertSame(
            ['controller' => 'categories', 'task' => 'delete', 'record_id' => '4', 'revision' => '0'],
            Router::pageRoute('DELETE', ['categories', '4']),
        );
    }

    /**
     * A GET, whatever its path, has no task that changes something
     *
     * @return  void
     */
    public function testGetOnlyReads()
    {
        $reads = ['index', 'list', 'read', 'versions', 'version'];

        foreach (Router::PAGE_ROUTES as $controller => $paths) {
            foreach (array_keys($paths) as $path) {
                $segments = $path === '' ? [] : explode('/', str_replace('#', '7', $path));
                array_unshift($segments, $controller);

                foreach (['GET', 'HEAD'] as $method) {
                    $this->assertContains(
                        Router::pageRoute($method, $segments)['task'],
                        array_merge($reads, ['']),
                        $method . ' ' . implode('/', $segments),
                    );
                }
            }
        }
    }

    /**
     * An unknown path and a method the path does not take are told apart
     *
     * @return  void
     */
    public function testUnknownPathAndWrongMethod()
    {
        $this->assertSame('unknown', Router::pageRoute('GET', ['pages', 'delete'])['task']);
        $this->assertSame('unknown', Router::pageRoute('GET', ['pages', '12', 'delete'])['task']);
        $this->assertSame('unknown', Router::pageRoute('GET', ['pages', '-1'])['task']);

        $this->assertSame('', Router::pageRoute('GET', ['pages', '12', 'publish'])['task']);
        $this->assertSame('', Router::pageRoute('PATCH', ['pages', '12'])['task']);
        $this->assertSame('', Router::pageRoute('DELETE', ['pages'])['task']);
    }

    /**
     * Every route has a controller method to answer it
     *
     * @return  void
     */
    public function testEveryTaskExists()
    {
        $controllers = [
            'pages'      => Controllers\Pagesv1r0::class,
            'categories' => Controllers\Categoriesv1r0::class,
        ];
        $this->assertSame(array_keys($controllers), array_keys(Router::PAGE_ROUTES));

        foreach ($controllers as $controller => $class) {
            foreach (Router::PAGE_ROUTES[$controller] as $tasks) {
                foreach ($tasks as $task) {
                    $this->assertTrue(method_exists($class, $task . 'Task'), $controller . ' ' . $task);
                }
            }
        }
    }
}
