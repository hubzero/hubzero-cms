<?php

/**
 * @package    framework
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Hubzero\Console\Command;

use Hubzero\Facades\App;

/**
 * The addresses a hub's components answer at
 *
 * Every site component has an entry in the component menu, and that entry is
 * what gives it an address and an Itemid - and with the Itemid, the modules
 * assigned to that page and its template style. The entry is made when the
 * component is installed, so ordinarily there is nothing to do here.
 *
 * Ordinarily. A component dropped into a hub without a migration has none. A
 * hub that has been upgraded across many versions may be missing the ones added
 * before any of this existed. And an entry is locked in the admin, on purpose,
 * so this is also the way to change one that is wrong.
 **/
class Routes extends Base implements CommandInterface
{
    /**
     * Default - say what is out of step without changing anything
     *
     * @return  void
     **/
    public function execute()
    {
        $this->check();
    }

    /**
     * Output help documentation
     *
     * @return  void
     **/
    public function help()
    {
        $this->output
            ->getHelpOutput()
            ->addOverview(
                'The addresses a hub\'s components answer at. "check" says what is out'
                . ' of step; "fix" puts it right.',
            )
            ->addTasks($this)
            ->render();
    }

    /**
     * Say which components have no address, and which addresses have no component
     *
     * @museDescription  Report components whose route is missing or stale
     *
     * @return  void
     */
    public function check()
    {
        $this->report($this->survey());
    }

    /**
     * Give every site component the address it should have
     *
     * @museDescription  Create any missing component routes
     *
     * @return  void
     */
    public function fix()
    {
        $found = $this->survey();

        if (!$found['missing'] && !$found['orphaned'] && !$found['asleep']) {
            $this->output->addLine('Every site component already has its address.', 'success');
            return;
        }

        foreach ($found['asleep'] as $element => $row) {
            if (!$row['generated']) {
                $this->output->addLine(
                    'Left #' . $row['id'] . ' alone: /' . substr($element, 4) . ' is switched off'
                    . ' in ' . $row['menutype'] . ', and that is not a generated entry to switch'
                    . ' back on - somebody chose it',
                    'warning',
                );

                continue;
            }

            App::get('db')
                ->getQuery()
                ->update('#__menu')
                ->set(['published' => 1])
                ->whereEquals('id', $row['id'])
                ->execute();

            $this->output->addLine(
                'Switched the address /' . substr($element, 4) . ' back on',
                'success',
            );
        }

        $routes = new \Hubzero\Menu\ComponentRoute(App::get('db'));

        foreach ($found['missing'] as $element => $id) {
            if ($routes->create($element, $id)) {
                $this->output->addLine(
                    'Gave ' . $element . ' the address /' . substr($element, 4),
                    'success',
                );
            } else {
                $this->output->addLine('Could not give ' . $element . ' an address', 'warning');
            }
        }

        foreach ($found['orphaned'] as $alias => $element) {
            $this->output->addLine(
                'Left /' . $alias . ' alone: ' . $element . ' is not installed here,'
                . ' and an address somebody may be linking to is not this command\'s to remove',
                'warning',
            );
        }
    }

    /**
     * What is there against what should be
     *
     * @return  array<mixed>
     */
    protected function survey()
    {
        $db = App::get('db');

        $components = [];
        $installed  = [];

        $rows = $db
            ->getQuery()
            ->select('extension_id')
            ->select('element')
            ->select('enabled')
            ->from('#__extensions')
            ->whereEquals('type', 'component')
            ->fetch();

        foreach ($rows as $row) {
            // A row comes as an object or an array, by the driver's fetch mode
            $row = (array) $row;
            $element = $row['element'];
            $enabled = (int) $row['enabled'];
            $id      = (int) $row['extension_id'];

            if (substr($element, 0, 4) !== 'com_') {
                continue;
            }

            if (in_array($element, \Hubzero\Menu\ComponentRoute::notPages(), true)) {
                continue;
            }

            if (!is_dir(PATH_CORE . '/components/' . $element . '/site')) {
                continue;
            }

            $installed[$element] = $enabled;

            // Only a component that is switched on needs an address that works
            if ($enabled) {
                $components[$element] = $id;
            }
        }

        $routed = [];

        $entries = $db
            ->getQuery()
            ->select('alias')
            ->select('link')
            ->from('#__menu')
            ->whereEquals('client_id', 0)
            ->whereEquals('menutype', $this->menutype($db))
            ->fetch();

        $m = null;
        foreach ($entries as $row) {
            // A row comes as an object or an array, by the driver's fetch mode
            $row = (array) $row;
            $alias = $row['alias'];
            $link  = $row['link'];

            $routed[$alias] = preg_match('/option=(com_\w+)/', (string) $link, $m)
                ? $m[1]
                : 'com_' . $alias;
        }

        $missing = [];

        $asleep = [];

        foreach ($components as $element => $id) {
            // Anything already reachable under that name counts, whichever menu
            // it is filed under - a hub may have made its own
            $rows = $this->at($db, substr($element, 4));

            if (!$rows) {
                $missing[$element] = $id;
                continue;
            }

            // A row is not an address. The menu only loads published items, so
            // an entry that is switched off leaves the component answering by
            // component name with no Itemid - no modules, no template style, no
            // breadcrumb - while a check that only asks whether a row exists
            // reports everything as fine.
            foreach ($rows as $row) {
                if ($row['published']) {
                    continue 2;
                }
            }

            // Prefer to report - and to wake - the generated one, because that
            // is the entry this command owns. With only somebody else's item
            // sitting there, say so and leave it.
            $asleep[$element] = $rows[0];

            foreach ($rows as $row) {
                if ($row['generated']) {
                    $asleep[$element] = $row;
                    break;
                }
            }
        }

        $orphaned = [];

        foreach ($routed as $alias => $element) {
            if (isset($components[$element])) {
                continue;
            }

            // An address for a component that is installed but switched off is
            // not an address left behind - it is waiting, and the menu leaves
            // it out for as long as the component is off. Only an address for
            // something this hub does not have at all is worth saying.
            if (isset($installed[$element])) {
                continue;
            }

            $orphaned[$alias] = $element;
        }

        return [
            'components' => $components,
            'missing'    => $missing,
            'orphaned'   => $orphaned,
            'asleep'     => $asleep,
            'shared'     => $this->shared($db),
        ];
    }

    /**
     * Print a survey
     *
     * @param   array<mixed>  $found  What survey() returned
     * @return  void
     */
    protected function report($found)
    {
        $this->output->addLine(
            count($found['components']) . ' site components should have an address.',
        );

        if (!$found['missing']) {
            $this->output->addLine('None is missing one.', 'success');
        } else {
            $this->output->addLine(
                count($found['missing']) . ' with no address:',
                'warning',
            );

            foreach ($found['missing'] as $element => $id) {
                $this->output->addLine('  ' . $element . '  ->  /' . substr($element, 4));
            }

            $this->output->addLine('Run "muse routes fix" to create them.');
        }

        if ($found['asleep']) {
            $this->output->addLine(
                count($found['asleep']) . ' address'
                . (count($found['asleep']) == 1 ? ' exists but is' : 'es exist but are')
                . ' switched off, so nothing answers there with an Itemid:',
                'warning',
            );

            foreach ($found['asleep'] as $element => $row) {
                $this->output->addLine(
                    '  ' . $element . '  ->  #' . $row['id'] . ' in ' . $row['menutype']
                    . ($row['generated'] ? ' (generated)' : ' (not a generated entry)'),
                );
            }

            $this->output->addLine(
                '"muse routes fix" will publish the generated ones. The others are'
                . ' somebody has decided and are left alone.',
            );
        }

        if ($found['shared']) {
            $this->output->addLine(
                count($found['shared']) . ' address'
                . (count($found['shared']) == 1 ? ' is' : 'es are')
                . ' claimed by more than one menu item:',
                'warning',
            );

            foreach ($found['shared'] as $path => $items) {
                $this->output->addLine('  /' . $path);

                foreach ($items as $i => $item) {
                    $this->output->addLine(
                        '    ' . ($i === 0 ? 'answers:' : 'shadowed:')
                        . ' #' . $item['id'] . ' in ' . $item['menutype']
                        . ' (' . $item['kind'] . ')',
                    );
                }
            }

            $this->output->addLine(
                'The one that answers is decided by the kind of menu it is in -'
                . ' a menu the hub shows beats one it does not, and both beat a'
                . ' generated entry. Where that ties, the item earlier in the'
                . ' tree wins, which is not something worth relying on.',
            );
        }

        if ($found['orphaned']) {
            $this->output->addLine(
                count($found['orphaned']) . ' address'
                . (count($found['orphaned']) == 1 ? '' : 'es')
                . ' for something not installed or switched off:',
                'warning',
            );

            foreach ($found['orphaned'] as $alias => $element) {
                $this->output->addLine('  /' . $alias . '  ->  ' . $element);
            }

            $this->output->addLine(
                'These are left alone: somebody may be linking to them.',
            );
        }
    }

    /**
     * The menu items sitting at an address
     *
     * @param   \Hubzero\Database\Driver  $db    The database
     * @param   string  $path  The address
     * @return  array<int, mixed>   id, published and whether it is a generated entry
     */
    protected function at($db, $path)
    {
        $ranked = $db->tableHasField('#__menu_types', 'type');

        $query = $db
            ->getQuery()
            ->select('m.id')
            ->select('m.published')
            ->select('m.menutype')
            ->from('#__menu', 'm')
            ->whereEquals('m.client_id', 0)
            ->whereEquals('m.path', $path);

        if ($ranked) {
            $query
                ->select('t.type', 'kind')
                ->join('#__menu_types AS t', 't.menutype', 'm.menutype', 'left');
        }

        $found = [];

        foreach ($query->fetch() as $row) {
            // A row comes as an object or an array, by the driver's fetch mode
            $row = (array) $row;
            $kind = $ranked ? $row['kind'] : 'display';

            $found[] = [
                'id'        => (int) $row['id'],
                'menutype'  => $row['menutype'],
                'published' => (int) $row['published'],
                'generated' => ($kind == 'component'),
            ];
        }

        return $found;
    }

    /**
     * Addresses more than one menu item claims
     *
     * Two items may answer at one address and the router picks by the kind of
     * menu each is in. That is a rule now rather than an accident of tree
     * order, but it is still worth being able to see, because the losing item
     * is a page somebody made that nobody can reach.
     *
     * @param   \Hubzero\Database\Driver  $db  The database
     * @return  array<mixed>  path => items, the one that answers first
     */
    protected function shared($db)
    {
        $ranked = $db->tableHasField('#__menu_types', 'type');

        $query = $db
            ->getQuery()
            ->select('m.id')
            ->select('m.path')
            ->select('m.menutype')
            ->select('m.lft')
            ->from('#__menu', 'm')
            ->whereEquals('m.client_id', 0)
            ->whereEquals('m.published', 1)
            ->where('m.parent_id', '>', 0)
            ->where('m.path', '!=', '')
            ->where('m.type', '!=', 'alias')
            // a separator is a label, and the router lets it answer nowhere
            ->where('m.type', '!=', 'separator')
            ->order('m.lft', 'asc');

        if ($ranked) {
            $query
                ->select('t.type', 'kind')
                ->join('#__menu_types AS t', 't.menutype', 'm.menutype', 'left');
        }

        $byPath = [];

        foreach ($query->fetch() as $row) {
            // Rows come back as objects or arrays; read them one way
            $row  = (array) $row;
            $path = $row['path'];
            $kind = $ranked ? $row['kind'] : 'display';

            $byPath[$path][] = [
                'id'       => (int) $row['id'],
                'menutype' => $row['menutype'],
                'kind'     => $kind ? $kind : 'display',
                'rank'     => $this->rank($kind),
            ];
        }

        $shared = [];

        foreach ($byPath as $path => $items) {
            if (count($items) < 2) {
                continue;
            }

            // Same order the router settles it in
            usort($items, function ($a, $b) {
                return $a['rank'] <=> $b['rank'];
            });

            $shared[$path] = $items;
        }

        return $shared;
    }

    /**
     * How strong a claim on an address a kind of menu has, lower being stronger
     *
     * @param   string  $kind  display, routing or component
     * @return  integer
     */
    protected function rank($kind)
    {
        return \Hubzero\Menu\ComponentRoute::rank($kind);
    }

    /**
     * The menu the component routes live in
     *
     * @param   \Hubzero\Database\Driver  $db  The database
     * @return  string
     */
    protected function menutype($db)
    {
        $routes = new \Hubzero\Menu\ComponentRoute($db);

        $found = $routes->menutype();

        return $found ? $found : 'components';
    }
}
