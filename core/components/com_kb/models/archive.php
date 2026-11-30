<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Kb\Models;

use Hubzero\Database\Rows;

/**
 * Knowledgebase archive model class
 */
class Archive
{
    /**
     * Returns a reference to this model
     *
     * @param   string  $key
     * @return  self
     */
    public static function &getInstance($key = 'site')
    {
        static $instances;

        if (!isset($instances)) {
            $instances = [];
        }

        if (!isset($instances[$key])) {
            $instances[$key] = new self();
        }

        return $instances[$key];
    }

    /**
     * Get the top-level categories, each carrying its own article count
     * and its subcategories (`subcategories`, each with its own count)
     *
     * Two queries however many categories there are: one grouped count
     * over the articles and one over the categories.
     *
     * @param   array<string, mixed>  $filters  state, access
     * @return  Rows  Top-level categories, ordered by title
     */
    public function categories($filters = [])
    {
        $counts = $this
            ->articles()
            ->select('category')
            ->select('count(*)', 'articles');

        if (isset($filters['state'])) {
            $counts->whereEquals('state', $filters['state']);
        }

        if (isset($filters['access'])) {
            $counts->whereIn('access', $filters['access']);
        }

        $totals = [];

        foreach ($counts->group('category')->rows() as $c) {
            $totals[$c->get('category')] = (int) $c->get('articles');
        }

        $categories = Category::all();

        if (isset($filters['state'])) {
            $categories->whereEquals('published', $filters['state']);
        }

        if (isset($filters['access'])) {
            $categories->whereIn('access', $filters['access']);
        }

        $cats     = new Rows();
        $children = [];

        foreach ($categories->order('title', 'ASC')->rows() as $category) {
            $id = $category->get('id');

            $category->set('articles', $totals[$id] ?? 0);

            if ((int) $category->get('parent_id') == 1) {
                $cats->push($category);
            } else {
                $children[$category->get('parent_id')][] = $category;
            }
        }

        foreach ($cats as $category) {
            $category->set('subcategories', $children[$category->get('id')] ?? []);
        }

        return $cats;
    }

    /**
     * Get a count or list of articles
     *
     * @return     mixed
     */
    public function articles()
    {
        return Article::all();
    }
}
