<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Groups\Api;

use Hubzero\Component\Router\Base;
use Hubzero\Facades\App;

/**
 * Routing class for the component
 */
class Router extends Base
{
    /**
     * Request attribute with what the path of a request for pages or page categories says
     *
     * @var  string
     */
    public const PAGE_ROUTE = 'com_groups.page_route';

    /**
     * What can follow /groups/{id|cn}/pages and /groups/{id|cn}/categories
     *
     * By controller, then by the rest of the path with # for each number in
     * it, then by HTTP method: the task that answers.
     *
     * @var  array<string, array<string, array<string, string>>>
     */
    public const PAGE_ROUTES = [
        'pages' => [
            ''                     => ['GET' => 'index', 'POST' => 'create'],
            'list'                 => ['GET' => 'list'],
            'order'                => ['PUT' => 'order'],
            '#'                    => ['GET' => 'read', 'PUT' => 'update', 'DELETE' => 'delete'],
            '#/publish'            => ['POST' => 'publish'],
            '#/unpublish'          => ['POST' => 'unpublish'],
            '#/home'               => ['POST' => 'sethome', 'DELETE' => 'unsethome'],
            '#/versions'           => ['GET' => 'versions'],
            '#/versions/#'         => ['GET' => 'version'],
            '#/versions/#/restore' => ['POST' => 'restore'],
        ],
        'categories' => [
            ''     => ['GET' => 'index', 'POST' => 'create'],
            'list' => ['GET' => 'list'],
            '#'    => ['GET' => 'read', 'PUT' => 'update', 'DELETE' => 'delete'],
        ],
    ];

    /**
     * Build the route for the component.
     *
     * @param   array<string, mixed>  &$query  An array of URL arguments
     * @return  array<int, mixed>  The URL arguments to use to assemble the subsequent URL.
     */
    public function build(&$query)
    {
        $segments = [];

        if (!empty($query['controller'])) {
            $segments[] = $query['controller'];
            unset($query['controller']);
        }

        if (!empty($query['task'])) {
            $segments[] = $query['task'];
            unset($query['task']);
        }

        return $segments;
    }

    /**
     * Parse the segments of a URL.
     *
     * @param   array<int, string>  &$segments  The segments of the URL to parse.
     * @return  array<string, mixed>  The URL attributes to be used by the application.
     */
    public function parse(&$segments)
    {
        $vars = [];

        $vars['controller'] = 'groups';

        if (isset($segments[0])) {
            // /groups/{id|cn}
            if (is_numeric($segments[0]) || !in_array($segments[0], ['list', 'create'])) {
                $vars['id'] = $segments[0];
                if (App::get('request')->method() == 'GET') {
                    $vars['task'] = 'read';
                }
            } else {
                // /groups/list
                // /groups/create
                $vars['task'] = $segments[0];
            }

            if (isset($segments[1])) {
                // /groups/{id|cn}/read
                // /groups/{id|cn}/update
                // /groups/{id|cn}/delete
                if (in_array($segments[1], ['read', 'update', 'delete'])) {
                    $vars['task'] = $segments[1];
                } elseif (isset(self::PAGE_ROUTES[$segments[1]])) {
                    // /groups/{id|cn}/pages/...
                    // /groups/{id|cn}/categories/...
                    $route = self::pageRoute(App::get('request')->method(), array_slice($segments, 1));
                    $vars  = array_merge($vars, $route);

                    // A variable can also come from the query string or the body.
                    // What these controllers do is for the path alone to say.
                    App::get('request')->attributes->set(self::PAGE_ROUTE, ['id' => $segments[0]] + $route);
                } else {
                    // /groups/{id|cn}/{plugin}
                    $vars['controller'] = 'plugins';
                    $vars['active']     = $segments[1];
                    // Only a GET falls back to the index; a POST/PUT/DELETE keeps
                    // the create/update/delete task the API's crud rule preset, or
                    // the documented POST /groups/{group}/{plugin} and
                    // PUT|DELETE /groups/{group}/{plugin}/{id} all answered "index"
                    if (\App::get('request')->method() == 'GET') {
                        $vars['task'] = 'index';
                    }

                    if ($segments[1] == 'members') {
                        $vars['controller'] = $segments[1];
                    }

                    // /groups/{id|cn}/{plugin}/list
                    // /groups/{id|cn}/{plugin}/create
                    // /groups/{id|cn}/{plugin}/{record}
                    if (isset($segments[2])) {
                        // /groups/{id|cn}/{plugin}/{record}
                        if (is_numeric($segments[2])) {
                            $vars['record_id'] = $segments[2];
                            if (App::get('request')->method() == 'GET') {
                                $vars['task'] = 'read';
                            }
                            if (isset($segments[3])) {
                                if (in_array($segments[3], ['read', 'update', 'delete'])) {
                                    $vars['task'] = $segments[3];
                                }
                            }
                        } else {
                            // /groups/{id|cn}/{plugin}/list
                            // /groups/{id|cn}/{plugin}/create
                            $vars['task'] = $segments[2];
                        }
                    }
                }
            }
        }

        return $vars;
    }

    /**
     * Find what answers a request for a group's pages or page categories
     *
     * Unlike the plugins' paths, these never take the task's name from the
     * path, so a GET cannot change anything. An unknown path gets the task
     * "unknown", which no controller has (404); a known path asked for with
     * a method it does not take gets an empty one (405).
     *
     * @param   string  $method  HTTP method
     * @param   array<int, string>  $segments  The path from "pages" or "categories" on
     * @return  array<string, string>
     */
    public static function pageRoute($method, $segments)
    {
        $controller = array_shift($segments);

        // The numbers: which record, and which version of it
        $numbers = array_values(array_filter($segments, 'ctype_digit'));
        $path    = implode('/', array_map(static fn ($part) => ctype_digit($part) ? '#' : $part, $segments));
        $methods = self::PAGE_ROUTES[$controller][$path] ?? null;

        return [
            'controller' => $controller,
            'task'       => $methods === null
                ? 'unknown'
                : ($methods[$method == 'HEAD' ? 'GET' : $method] ?? ''),
            'record_id'  => $numbers[0] ?? '0',
            'revision'   => $numbers[1] ?? '0',
        ];
    }
}
