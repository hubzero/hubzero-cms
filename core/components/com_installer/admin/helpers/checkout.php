<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Installer\Admin\Helpers;

use Hubzero\Filesystem\Adapter\Local;
use Hubzero\Facades\Lang;
use RuntimeException;

/**
 * The git checkout of a super group's code, in the group's folder
 *
 * Unlike a custom extension, the folder is there before the code is: it is made
 * with the group and also holds what the group owns (its uploads and database
 * settings). So the repository is attached to the folder rather than cloned
 * into place, and those files are never written to.
 *
 * Any other file that is in the way is saved in a git stash before the
 * repository's version replaces it. When something fails halfway, the files are
 * put back as they were.
 *
 * Every method that fails throws a RuntimeException fit to show an admin.
 */
class Checkout
{
    /**
     * What the group owns, as git pathspecs
     *
     * @var  array<int, string>
     */
    private static $owned = ['uploads', 'config/db.php'];

    /**
     * Most commits to list
     *
     * @var  integer
     */
    public const LIST_LIMIT = 50;

    /**
     * File in the git directory for as long as an install is not finished
     *
     * @var  string
     */
    public const UNFINISHED = 'hub-install-unfinished';

    /**
     * Ref to the commit that was installed last
     *
     * What it has came from the repository, also when the branch it was on is no
     * longer there
     *
     * @var  string
     */
    public const INSTALLED = 'refs/installer/installed';

    /**
     * Path to the group's folder
     *
     * @var  string
     */
    private $path;

    /**
     * Repository URL
     *
     * @var  string
     */
    private $url;

    /**
     * Branch to follow, empty for the repository's default
     *
     * @var  string
     */
    private $branch;

    /**
     * Access token
     *
     * @var  string
     */
    private $token;

    /**
     * Group that the files of super groups belong to
     *
     * @var  string
     */
    private $owner;

    /**
     * Path to the git directory, which is elsewhere while installing
     *
     * @var  string
     */
    private $gitDir;

    /**
     * Path to an index to use instead of the checkout's own
     *
     * @var  string
     */
    private $index = '';

    /**
     * Constructor
     *
     * @param   string  $path    Path to the group's folder
     * @param   string  $url     Repository URL
     * @param   string  $branch  Branch to follow, empty for the repository's default
     * @param   string  $token   Access token, if the repository needs one
     * @param   string  $owner   Group for the group's folder, if that has to be made
     * @return  void
     */
    public function __construct($path, $url, $branch = '', $token = '', $owner = '')
    {
        $this->path   = rtrim($path, DS);
        $this->url    = $url;
        $this->branch = (string) $branch;
        $this->token  = $token;
        $this->owner  = $owner;
        $this->gitDir = $this->path . DS . '.git';
    }

    /**
     * Is the group's folder a git checkout?
     *
     * @return  bool
     */
    public function exists()
    {
        return file_exists($this->path . DS . '.git');
    }

    /**
     * Report what update() would do, without touching the group's files
     *
     * @return  array<mixed>  state (new, behind or current), branch, commit, and for a
     *                 checkout: from (branch to switch from), total, dropped,
     *                 commits, local
     */
    public function check()
    {
        $remote = $this->remote();

        if ($this->isNew()) {
            return ['state' => 'new'] + $remote;
        }

        return $this->locked(function () use ($remote) {
            $plan = $this->plan($remote['branch']);

            return [
                'state'   => $plan['behind'] ? 'behind' : 'current',
                'branch'  => $remote['branch'],
                'commit'  => $plan['behind'] ? $remote['commit'] : $plan['head'],
                'from'    => $plan['current'] !== $remote['branch'] ? $plan['current'] : '',
                'total'   => $plan['total'],
                'dropped' => $plan['dropped'],
                'commits' => $this->lines($this->must([
                    'log', '--max-count=' . self::LIST_LIMIT,
                    '--pretty=format:%h %an: "%s" (%ar)',
                    'HEAD..' . $plan['to'],
                ])),
                'local'   => $plan['replaced'],
            ];
        });
    }

    /**
     * Bring the group's files to the tip of the branch, installing if needed
     *
     * @return  array<mixed>  state (installed, updated or current), branch, commit, replaced
     */
    public function update()
    {
        $remote = $this->remote();

        return $this->locked(function () use ($remote) {
            $result = $this->isNew() ? $this->install($remote['branch']) : $this->merge($remote['branch']);

            return [
                'state'    => $result['state'],
                'branch'   => $remote['branch'],
                'commit'   => trim($this->must(['rev-parse', 'HEAD'])),
                'replaced' => $result['replaced'],
            ];
        });
    }

    /**
     * Is there no code installed yet?
     *
     * A checkout that nothing was ever committed to counts as such. Setting up a
     * group's GitLab repository leaves one when its first commit fails. So does
     * one whose install was cut off.
     *
     * @return  bool
     */
    private function isNew()
    {
        if (!$this->exists() || is_file($this->gitDir . DS . self::UNFINISHED)) {
            return true;
        }

        if (is_file($this->gitDir . DS . 'logs' . DS . 'HEAD')) {
            return false;
        }

        $head = $this->git(['rev-parse', '--verify', '--quiet', 'HEAD^{commit}']);
        $refs = $this->git(['for-each-ref', '--format=%(refname)']);

        // Git has something to say when it can not read a branch, so that one is
        // broken rather than new
        return $head['status'] !== 0
            && $refs['status'] === 0
            && trim($refs['error']) === ''
            && !preg_grep('#^refs/(?!remotes/)#', $this->lines($refs['output']));
    }

    /**
     * Do something in the group's folder while no other update does
     *
     * @param   callable  $callback
     * @return  mixed     What the callback returns
     */
    private function locked($callback)
    {
        // The web server and the system user both work in this folder
        $umask = umask(0002);
        $file  = $this->path . DS . '.update.lock';
        $lock  = null;

        try {
            if (!is_dir($this->path)) {
                $this->create();
            }

            // "e" keeps it from git, which can leave a cleanup running behind
            $lock = @fopen($file, 'ce');

            if (!$lock) {
                $file = file_exists($file) ? $file : $this->path;

                throw new RuntimeException(
                    Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_WRITABLE', $this->user(), $file),
                );
            }

            $busy = 0;

            if (!flock($lock, LOCK_EX | LOCK_NB, $busy) && !$busy) {
                throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NO_LOCK', $file));
            }

            // An update that was just done may have deleted the file in between
            clearstatcache(true, $file);

            $there = $busy ? false : @stat($file);
            $ours  = fstat($lock);

            if (!$there || $there['ino'] !== $ours['ino']) {
                throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_BUSY'));
            }

            try {
                $this->tidy();

                return $callback();
            } finally {
                @unlink($file);
                flock($lock, LOCK_UN);
            }
        } finally {
            if ($lock) {
                fclose($lock);
            }
            umask($umask);
        }
    }

    /**
     * Make the group's folder, as the Groups component does
     *
     * @return  void
     */
    private function create()
    {
        if (@mkdir($this->path, 0770, true)) {
            // The web server is to get in too. The files will follow the folder.
            if (
                ($this->owner !== '' && @chgrp($this->path, $this->owner))
                || @chgrp($this->path, filegroup(dirname($this->path)))
            ) {
                // mkdir() itself drops the 2
                chmod($this->path, 02770);
                return;
            }
            @rmdir($this->path);
        }

        // Another update can have been first
        if (!is_dir($this->path)) {
            throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NO_FOLDER', $this->path));
        }
    }

    /**
     * Delete what an update that was cut off left behind
     *
     * Only for when no other is running
     *
     * @return  void
     */
    private function tidy()
    {
        $local = new Local();

        foreach (preg_grep('#/\.install-[0-9a-f]{12}$#', (array) glob($this->path . DS . '.install-*')) as $folder) {
            $local->deleteDirectory($folder);
        }

        foreach (preg_grep('#/index-[0-9a-f]{12}(\.lock)?$#', (array) glob($this->gitDir . DS . 'index-*')) as $file) {
            @unlink($file);
        }
    }

    /**
     * Attach the repository to a folder that has no code installed yet
     *
     * What can fail without changing a file comes first. From there on the git
     * directory is marked as unfinished. Without that, the group would look up to
     * date with its old files if this gets cut off.
     *
     * @param   string  $branch
     * @return  array<mixed>
     */
    private function install($branch)
    {
        $target = $this->gitDir;
        $resume = is_file($target . DS . self::UNFINISHED);
        $local  = new Local();

        $temp = $this->path . DS . '.install-' . bin2hex(random_bytes(6));
        $git  = $temp . DS . '.git';
        $old  = $this->exists() ? $temp . DS . 'old' : '';

        try {
            if ($resume) {
                $this->assertNoCommands();
            } else {
                $this->must([
                    'clone', '--quiet', '--no-checkout', '--branch', $branch,
                    '--config', 'core.fileMode=false', '--config', 'core.sharedRepository=group',
                    '--', $this->url, $temp,
                ], false);

                // Same as what the group's GitLab setup keeps out of the repository
                @mkdir($git . DS . 'info');
                file_put_contents(
                    $git . DS . 'info' . DS . 'exclude',
                    "\n.DS_Store\nuploads/*\nconfig/db.php\n",
                    FILE_APPEND,
                );

                if (!touch($git . DS . self::UNFINISHED)) {
                    throw new RuntimeException(
                        Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_WRITABLE', $this->user(), $git),
                    );
                }

                $this->gitDir = $git;

                $this->must(['update-ref', self::INSTALLED, 'HEAD']);
            }

            $this->must(['read-tree', 'HEAD']);
            $this->assertNoSubmodules('HEAD');

            // Files the folder lacks, the group's own included. When the group
            // has uploads or settings of another kind there, those stay.
            $taken   = array_filter($this->diff('D', 'HEAD', null, self::$owned), function ($file) {
                return $this->obstacle($file) !== '';
            });
            $missing = array_diff($this->diff('D', 'HEAD'), $taken);
            $differs = $this->changed('MT');
            $files   = array_merge($missing, $differs);

            $this->assertSameKind($files);
            $this->assertWritable($files);
            $this->assertNoPointers($files, 'HEAD');

            $saved = $this->save($differs, 'Before installing ' . $branch);

            if (!$resume) {
                $this->swap($git, $target, $old);
            }

            try {
                $this->write($files, 'HEAD');
            } catch (RuntimeException $e) {
                $undone = $this->undo($saved, function () use (
                    $missing,
                    $differs,
                    $saved,
                    $git,
                    $target,
                    $old,
                    $resume,
                ) {
                    $this->delete($missing);
                    $this->write($differs, $saved);

                    if (!$resume && (!@rename($target, $git) || ($old && !@rename($old, $target)))) {
                        throw new RuntimeException('Could not move ' . $target);
                    }
                });

                throw new RuntimeException($e->getMessage() . $undone);
            }

            @unlink($target . DS . self::UNFINISHED);
        } finally {
            $this->gitDir = $target;

            if (is_dir($temp)) {
                $local->deleteDirectory($temp);
            }
        }

        if ($resume) {
            // There can be more by now, or another branch to follow
            $next    = $this->merge($branch);
            $differs = array_values(array_unique(array_merge($differs, $next['replaced'])));
        }

        return ['state' => 'installed', 'replaced' => $differs];
    }

    /**
     * Move a new git directory in place
     *
     * @param   string  $git     Where it is
     * @param   string  $target  Where it goes
     * @param   string  $old     Where to put the one that is there, if any
     * @return  void
     */
    private function swap($git, $target, $old)
    {
        $moved = $old && @rename($target, $old);

        if (($old && !$moved) || !@rename($git, $target)) {
            if ($moved) {
                rename($old, $target);
            }
            throw new RuntimeException(
                Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_WRITABLE', $this->user(), $this->path),
            );
        }

        $this->gitDir = $target;
    }

    /**
     * Find out what an update would do, and stop if it should not be done
     *
     * @param   string  $branch
     * @return  array<mixed>   head (commit), current (branch), to (ref), total (commits to
     *                  bring in), dropped (commits the repository took back), behind,
     *                  rivals (branches to delete), and the files: incoming (to
     *                  write), changed (on the server), replaced (to save first)
     */
    private function plan($branch)
    {
        $this->assertNoCommands();

        $head = $this->git(['rev-parse', '--verify', 'HEAD^{commit}']);

        if ($head['status'] !== 0) {
            throw new RuntimeException(
                Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NO_COMMIT') . "\n" . trim($head['error']),
            );
        }

        $current = $this->currentBranch();
        $to      = $this->fetch($branch, $current !== $branch);
        $rivals  = $this->assertFollows($branch, $to);
        $total   = (int) $this->must(['rev-list', '--count', 'HEAD..' . $to]);
        $dropped = 0;

        if ($current === $branch && !$this->unpushed('HEAD', $to)) {
            $dropped = (int) $this->must(['rev-list', '--count', $to . '..HEAD']);
        }

        $plan = [
            'head'     => trim($head['output']),
            'current'  => $current,
            'to'       => $to,
            'total'    => $total,
            'dropped'  => $dropped,
            'behind'   => ($total || $dropped || $current !== $branch),
            'rivals'   => $rivals,
            'incoming' => [],
            'changed'  => [],
            'replaced' => [],
        ];

        if ($plan['behind']) {
            $this->assertNoSubmodules($to);
            $this->assertOwnedUntouched($to);

            // What the group owns stays when the repository no longer has it
            $kept = $this->diff('D', 'HEAD', $to, self::$owned);

            $plan['incoming'] = array_values(array_diff($this->diff('', 'HEAD', $to), $kept));

            $changed = array_merge($this->changed(), $this->hidden($plan['incoming']));

            $plan['changed']  = array_values(array_unique($changed));
            $plan['replaced'] = array_merge($plan['changed'], $this->inTheWay($to));

            $written = $this->diff('AMT', 'HEAD', $to);

            $this->assertSameKind(array_merge($plan['changed'], $written), array_keys($this->entries('HEAD')));
            $this->assertWritable(array_merge($plan['changed'], $plan['incoming']));
            $this->assertNoPointers($plan['changed'], 'HEAD');
            $this->assertNoPointers($written, $to);
        }

        return $plan;
    }

    /**
     * Update an existing checkout
     *
     * This does what a fast-forward does, but not by "git merge". That one stops at
     * a branch that was rewritten in the repository, and at files that it takes for
     * changed because of their line endings, or that it was told to not look at. It
     * also deletes the group's uploads if the repository once had them.
     *
     * HEAD goes last, so an update that is cut off can just be done again.
     *
     * @param   string  $branch
     * @return  array<mixed>
     */
    private function merge($branch)
    {
        $plan = $this->plan($branch);

        if (!$plan['behind']) {
            return ['state' => 'current', 'replaced' => []];
        }

        $to    = $plan['to'];
        $saved = $this->save($plan['replaced'], 'Before updating to ' . $branch);

        // The same kind of tag that muse's own update leaves, so its rollback
        // works here. Only the newest is of any use.
        $tag  = 'cmsrollbackpoint-' . date('U');
        $tags = $this->lines($this->must(['tag', '--list', 'cmsrollbackpoint-*']));

        $this->must(['tag', '--force', $tag]);

        try {
            $this->write(array_diff($plan['changed'], $plan['incoming']), 'HEAD');
            $this->write($plan['incoming'], $to);

            if ($plan['current'] === $branch) {
                $this->must(['reset', '--quiet', $to, '--']);
            } else {
                $this->follow($branch, $to, $plan['rivals']);
            }
        } catch (RuntimeException $e) {
            $undone = $this->undo($saved, function () use ($plan, $saved, $tag, $tags) {
                if (trim($this->must(['rev-parse', 'HEAD'])) !== $plan['head']) {
                    throw new RuntimeException('HEAD has moved');
                }

                $this->write(array_diff($plan['incoming'], $plan['replaced']), $plan['head']);
                $this->write($plan['replaced'], $saved);

                if (!in_array($tag, $tags, true)) {
                    $this->must(['tag', '--delete', $tag]);
                }
            });

            throw new RuntimeException($e->getMessage() . $undone);
        }

        $this->git(['update-ref', self::INSTALLED, $to]);

        // So that a plain "git pull" works too; there may be no such remote
        $this->git(['update-ref', 'refs/remotes/origin/' . $branch, $to]);
        $this->git(['branch', '--set-upstream-to=origin/' . $branch, $branch]);

        if ($old = array_diff($tags, [$tag])) {
            $this->git(array_merge(['tag', '--delete'], $old));
        }

        return ['state' => 'updated', 'replaced' => $plan['replaced']];
    }

    /**
     * Switch to another branch, for which the files were written already
     *
     * @param   string  $branch
     * @param   string  $to
     * @param   array<mixed>   $rivals  Branches to delete, see rivals()
     * @return  void
     */
    private function follow($branch, $to, $rivals)
    {
        // Off any branch first, as it can be one of those to delete
        $this->must(['update-ref', '--no-deref', 'HEAD', $to]);

        foreach ($rivals as $rival) {
            $this->must(['update-ref', '-d', 'refs/heads/' . $rival]);
        }

        // assertFollows() made sure this drops nothing that was never pushed
        $this->must(['update-ref', 'refs/heads/' . $branch, $to]);
        $this->must(['symbolic-ref', 'HEAD', 'refs/heads/' . $branch]);
        $this->must(['reset', '--quiet']);
    }

    /**
     * Put files back after a failure
     *
     * @param   string    $saved     Stash with the files that were on the server, if any
     * @param   callable  $callback  What puts them back
     * @return  string    What to add to the error message
     */
    private function undo($saved, $callback)
    {
        try {
            $callback();
        } catch (RuntimeException $e) {
            return "\n" . Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_UNDONE')
                . ($saved ? ' ' . Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_STASHED', substr($saved, 0, 10)) : '');
        }

        return '';
    }

    /**
     * Ask the repository for the branch to follow and its latest commit
     *
     * @return  array<mixed>  branch, commit
     */
    private function remote()
    {
        $output = $this->must([
            'ls-remote', '--symref', '--', $this->url,
            'HEAD', 'refs/heads/' . ($this->branch === '' ? '*' : $this->branch),
        ], false);

        $branch = $this->branch;
        $refs   = [];

        foreach ($this->lines($output) as $line) {
            list($value, $name) = array_pad(explode("\t", $line, 2), 2, '');

            if (strpos($value, 'ref: ') === 0) {
                if ($branch === '' && $name === 'HEAD') {
                    $branch = preg_replace('#^ref: refs/heads/#', '', $value);
                }
                continue;
            }

            $refs[$name] = $value;
        }

        if (!$refs) {
            throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_EMPTY'));
        }

        if ($branch === '' || !isset($refs['refs/heads/' . $branch])) {
            throw new RuntimeException(
                Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_UNKNOWN_BRANCH', $branch === '' ? 'HEAD' : $branch),
            );
        }

        return ['branch' => $branch, 'commit' => $refs['refs/heads/' . $branch]];
    }

    /**
     * Fetch a branch
     *
     * This goes by the registered URL and leaves the checkout's own remotes as
     * they are: a checkout made by hand or by the group's GitLab setup may have
     * its credentials in there. The refs are apart too, as an old one can keep
     * git from having a new one. See rivals().
     *
     * @param   string  $branch
     * @param   bool    $all     Also fetch the other branches
     * @return  string  The ref it was fetched to
     */
    private function fetch($branch, $all = false)
    {
        $ref   = 'refs/installer/branch';
        $fetch = ['fetch', '--quiet', '--no-tags', '--no-recurse-submodules'];

        $this->must(array_merge($fetch, ['--', $this->url, '+refs/heads/' . $branch . ':' . $ref]));

        if ($all) {
            // Only to know what was pushed. If this fails, less counts as pushed.
            $this->git(array_merge($fetch, ['--prune', '--', $this->url, '+refs/heads/*:refs/installer/heads/*']));
        }

        return $ref;
    }

    /**
     * Get the name of the branch checked out
     *
     * @return  string  HEAD when it is not on a branch
     */
    private function currentBranch()
    {
        // rev-parse --abbrev-ref has another name for it when there is also a
        // tag called that
        $result = $this->git(['symbolic-ref', '--quiet', 'HEAD']);

        return $result['status'] === 0 ? preg_replace('#^refs/heads/#', '', trim($result['output'])) : 'HEAD';
    }

    /**
     * Make sure an update would only move forward
     *
     * Commits made on the server and never pushed would otherwise be dropped,
     * or need a merge that nobody is there to resolve. Those that came from the
     * repository can go, when its branch was rewritten.
     *
     * @param   string  $branch
     * @param   string  $to
     * @return  array<mixed>   Branches to delete, see rivals()
     */
    private function assertFollows($branch, $to)
    {
        $current = $this->currentBranch();
        $rivals  = [];

        if ($current !== $branch) {
            $rivals = $this->rivals($branch);

            // Leaving the branch checked out takes its commits off the site
            foreach ($rivals + [$current => 'HEAD'] as $name => $ref) {
                if ($unpushed = $this->unpushed($ref, $to)) {
                    throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_UNPUSHED', $unpushed, $name));
                }
            }
        }

        $tip   = 'refs/heads/' . $branch;
        $local = $this->git(['rev-parse', '--verify', '--quiet', $tip]);

        if ($local['status'] === 0) {
            $unpushed = $this->unpushed($tip, $to);
            $behind   = (int) $this->must(['rev-list', '--count', $tip . '..' . $to]);

            // With nothing to bring in, the branch checked out can stay as it is
            if ($unpushed && ($behind || $current !== $branch)) {
                throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_DIVERGED', $unpushed, $branch));
            }
        }

        return array_map('strval', array_keys($rivals));
    }

    /**
     * Count the commits that never were in the repository
     *
     * @param   string  $ref
     * @param   string  $to
     * @return  int
     */
    private function unpushed($ref, $to)
    {
        return (int) $this->must([
            'rev-list', '--count', $ref, '--not', $to,
            '--glob=refs/installer/*', '--remotes=origin',
        ]);
    }

    /**
     * Find the branches that keep git from having another
     *
     * Branches are files, so there can be no "release" next to "release/1.0"
     *
     * @param   string  $branch
     * @return  array<mixed>   Name => ref
     */
    private function rivals($branch)
    {
        $rivals = [];

        foreach ($this->lines($this->must(['for-each-ref', '--format=%(refname)', 'refs/heads'])) as $ref) {
            $name = substr($ref, strlen('refs/heads/'));

            if (strpos($branch, $name . '/') === 0 || strpos($name, $branch . '/') === 0) {
                $rivals[$name] = $ref;
            }
        }

        return $rivals;
    }

    /**
     * Make sure the checkout's settings do not have git run commands
     *
     * Others can write to the group's folder too, and what they put in its
     * .git/config is not to be run as the system user, nor to have the access
     * token sent elsewhere. See also git().
     *
     * @return  void
     */
    private function assertNoCommands()
    {
        $settings = $this->names($this->must(['config', '--local', '--list', '--name-only', '-z']));

        $commands = preg_grep(
            '#^(include|includeif|hook|http|url)\.'
            // A remote can have a URL for its name, and then this goes for that URL
            . '|^remote\.https?:'
            . '|^filter\..*\.(clean|smudge|process)$'
            . '|^diff\.(external|.*\.(command|textconv))$'
            . '|^credential\.(.*\.)?helper$'
            . '|^core\.(askpass|sshcommand|gitproxy|alternaterefscommand)$'
            . '|^gpg\..*(program|command)$'
            . '|^gc\.recentobjectshook$'
            // Has settings in another file
            . '|^extensions\.worktreeconfig$#is',
            $settings,
        );

        if ($commands) {
            throw new RuntimeException(
                Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_COMMANDS', $this->summarize(array_unique($commands))),
            );
        }
    }

    /**
     * Make sure a commit has no submodules
     *
     * Those are other repositories, with credentials of their own. Their folders
     * would stay empty while the code is reported as installed.
     *
     * @param   string  $commit
     * @return  void
     */
    private function assertNoSubmodules($commit)
    {
        $submodules = [];

        foreach ($this->entries($commit) as $name => $entry) {
            if (strpos($entry, '160000 ') === 0) {
                $submodules[] = $name;
            }
        }

        if ($submodules) {
            throw new RuntimeException(
                Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_SUBMODULES', $this->summarize($submodules)),
            );
        }
    }

    /**
     * Make sure files are not just pointers to files in Git LFS
     *
     * Git writes the pointers and has nothing to say about it when git-lfs is not
     * there, so images and such would be replaced by a few lines of text
     *
     * @param   array<mixed>   $files
     * @param   string  $commit
     * @return  void
     */
    private function assertNoPointers($files, $commit)
    {
        if (!$files) {
            return;
        }

        $lfs = $this->git(['config', '--get-regexp', '^filter\.lfs\.(smudge|process)$']);

        if ($lfs['status'] === 0) {
            return;
        }

        $output = $this->withIndex($commit, function () use ($files) {
            $names = implode("\0", $files) . "\0";

            return $this->must(['check-attr', '--cached', '-z', '--stdin', 'filter'], true, $names);
        });

        $pointers = [];

        // Name, attribute and value of each
        foreach (array_chunk(explode("\0", $output), 3) as $attribute) {
            if (isset($attribute[2]) && $attribute[2] === 'lfs') {
                $pointers[] = $attribute[0];
            }
        }

        if ($pointers) {
            throw new RuntimeException(
                Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_LFS', $this->user(), $this->summarize($pointers)),
            );
        }
    }

    /**
     * Make sure an update leaves what the group owns alone
     *
     * Git would not: these are ignored files, and it takes those to be expendable
     *
     * @param   string  $to
     * @return  void
     */
    private function assertOwnedUntouched($to)
    {
        $incoming = $this->diff('AMT', 'HEAD', $to, self::$owned);

        if (!$incoming) {
            return;
        }

        $tracked = $this->names($this->must(array_merge([
            'ls-tree', '-r', '-z', '--name-only', 'HEAD', '--',
        ], self::$owned)));

        // As it is in HEAD, so it came from the repository
        $pristine = array_diff($tracked, $this->diff('', 'HEAD', null, self::$owned), $this->hidden($incoming));

        $blocked = array_filter(array_diff($incoming, $pristine), function ($file) {
            return $this->has($file) || $this->obstacle($file) !== '';
        });

        if ($blocked) {
            throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_OWNED', $this->summarize($blocked)));
        }
    }

    /**
     * Make sure no file has to go where the group has a folder, or the reverse
     *
     * Git makes room by deleting the whole folder, and a stash would not have it
     *
     * @param   array<mixed>  $files
     * @param   array<mixed>  $known  Files of the last commit. Those git can take away.
     * @return  void
     */
    private function assertSameKind($files, $known = [])
    {
        $known   = array_flip($known);
        $folders = [];

        foreach ($known as $file => $position) {
            for ($dir = dirname($file); $dir !== '.' && !isset($folders[$dir]); $dir = dirname($dir)) {
                $folders[$dir] = true;
            }
        }

        $blocked = [];

        foreach ($files as $file) {
            $obstacle = $this->obstacle($file);

            if ($obstacle === '') {
                continue;
            }

            if ($obstacle !== $file) {
                $expected = isset($known[$obstacle]);
            } else {
                $expected = isset($folders[$obstacle]) && !array_diff_key($this->contents($obstacle), $known);
            }

            if (!$expected) {
                $blocked[$obstacle] = $obstacle;
            }
        }

        if ($blocked) {
            throw new RuntimeException(Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_KIND', $this->summarize($blocked)));
        }
    }

    /**
     * List the files in a folder
     *
     * @param   string  $folder
     * @return  array<mixed>   With the names as keys
     */
    private function contents($folder)
    {
        $files = [];

        foreach (array_diff(scandir($this->path . DS . $folder), ['.', '..']) as $name) {
            $name = $folder . '/' . $name;
            $path = $this->path . DS . $name;

            $files += is_dir($path) && !is_link($path) ? $this->contents($name) : [$name => true];
        }

        return $files;
    }

    /**
     * Make sure files can be written before starting on any of them
     *
     * @param   array<mixed>  $files
     * @return  void
     */
    private function assertWritable($files)
    {
        $blocked = [];

        foreach ($files as $file) {
            // Git replaces files rather than writing to them, so what counts
            // is the closest folder that exists
            $dir = dirname($this->path . DS . $file);

            while (!is_dir($dir) && strlen($dir) > strlen($this->path)) {
                $dir = dirname($dir);
            }

            if (!is_writable($dir)) {
                $blocked[$dir] = $dir;
            }
        }

        if ($blocked) {
            throw new RuntimeException(
                Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_WRITABLE', $this->user(), $this->summarize($blocked)),
            );
        }
    }

    /**
     * Files changed since the last commit, other than what the group owns
     *
     * @param   string  $filter  Kinds of change, as for git diff --diff-filter
     * @return  array<mixed>
     */
    private function changed($filter = 'MDTU')
    {
        $files = array_diff($this->diff($filter, 'HEAD'), $this->diff($filter, 'HEAD', null, self::$owned));

        return $this->edited(array_values(array_unique($files)));
    }

    /**
     * Find changed files among those that git was told to not look at
     *
     * That is a way to keep an edit on the server. It is left alone, until the
     * repository comes with a new version of the file.
     *
     * @param   array<mixed>  $files
     * @return  array<mixed>
     */
    private function hidden($files)
    {
        $hidden = [];

        foreach ($this->names($this->must(['ls-files', '-v', '-z'])) as $entry) {
            // "S" is for skip-worktree, and any in lower case for assume-unchanged
            if (preg_match('#^[a-zS] #', $entry)) {
                $hidden[] = substr($entry, 2);
            }
        }

        return $this->edited(array_filter(array_intersect($hidden, $files), [$this, 'has']));
    }

    /**
     * Leave out files that are byte for byte what is in the last commit
     *
     * Git takes those for changed too, if the repository has settings for line
     * endings that the committed file does not follow
     *
     * @param   array<mixed>  $files
     * @return  array<mixed>
     */
    private function edited($files)
    {
        $entries = $this->entries('HEAD');
        $compare = [];

        foreach ($files as $file) {
            if (
                isset($entries[$file]) && strpos($entries[$file], '100') === 0
                && $this->has($file) && !is_link($this->path . DS . $file) && strpos($file, "\n") === false
            ) {
                $compare[] = $file;
            }
        }

        if (!$compare) {
            return array_values($files);
        }

        $paths  = implode("\n", $compare) . "\n";
        $hashes = $this->lines($this->must(['hash-object', '--no-filters', '--stdin-paths'], true, $paths));
        $same   = [];

        foreach ($compare as $i => $file) {
            // Mode, type and hash
            if (explode(' ', strstr($entries[$file], "\t", true))[2] === $hashes[$i]) {
                $same[] = $file;
            }
        }

        return array_values(array_diff($files, $same));
    }

    /**
     * Get the files of a commit
     *
     * @param   string  $commit
     * @return  array<mixed>   Name => mode, type, hash and name, as git has it
     */
    private function entries($commit)
    {
        $entries = [];

        foreach ($this->names($this->must(['ls-tree', '-r', '-z', $commit])) as $entry) {
            $entries[substr(strstr($entry, "\t"), 1)] = $entry;
        }

        return $entries;
    }

    /**
     * Files the repository does not know yet, but is about to bring in
     *
     * @param   string  $to
     * @return  array<mixed>
     */
    private function inTheWay($to)
    {
        $incoming = array_diff($this->diff('A', 'HEAD', $to), $this->diff('A', 'HEAD', $to, self::$owned));

        return array_values(array_filter($incoming, [$this, 'has']));
    }

    /**
     * Does the group's folder have this file?
     *
     * @param   string  $file
     * @return  bool
     */
    private function has($file)
    {
        $path = $this->path . DS . $file;

        return (is_file($path) || is_link($path)) && $this->obstacle($file) === '';
    }

    /**
     * Find what keeps a file from being in the group's folder
     *
     * @param   string  $file
     * @return  string  The file itself if there is a folder instead, the folder it
     *                  goes in if that is a file or a link instead, or empty
     */
    private function obstacle($file)
    {
        $path = $this->path;
        $name = '';

        foreach (explode('/', dirname($file)) as $folder) {
            if ($folder === '.') {
                break;
            }

            $name .= ($name === '' ? '' : '/') . $folder;
            $path .= DS . $folder;

            if (is_link($path) || is_file($path)) {
                return $name;
            }

            if (!is_dir($path)) {
                return '';
            }
        }

        $path = $this->path . DS . $file;

        return is_dir($path) && !is_link($path) ? $file : '';
    }

    /**
     * Save files as they are now to a stash, leaving them in place
     *
     * This makes the stash that "git stash" would, but of these files only and
     * also of the ones git does not know. The files are read by name, whereas
     * "git add" skips those in a folder that is a repository of its own.
     *
     * @param   array<mixed>   $files
     * @param   string  $message
     * @return  string  The stash, or empty with nothing to save
     */
    private function save($files, $message)
    {
        if (!$files) {
            return '';
        }

        // Fails in the middle of a merge, which is best left alone
        $staged = trim($this->must(['write-tree']));

        $tree = $this->withIndex('HEAD', function () use ($files) {
            $this->must(['update-index', '--add', '--remove', '-z', '--stdin'], true, implode("\0", $files) . "\0");

            $lost = array_diff(array_filter($files, [$this, 'has']), $this->names($this->must(['ls-files', '-z'])));

            if ($lost) {
                throw new RuntimeException(
                    Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_NOT_SAVED', $this->summarize($lost)),
                );
            }

            return trim($this->must(['write-tree']));
        });

        $staged = trim($this->must(['commit-tree', '-p', 'HEAD', '-m', 'Index. ' . $message, $staged]));
        $stash  = trim($this->must(['commit-tree', '-p', 'HEAD', '-p', $staged, '-m', $message, $tree]));

        $this->must(['stash', 'store', '--message', $message, $stash]);

        return $stash;
    }

    /**
     * Make files what they are in a commit, deleting those it does not have
     *
     * Files that are right already are not touched
     *
     * @param   array<mixed>   $files
     * @param   string  $commit
     * @return  void
     */
    private function write($files, $commit)
    {
        if (!$files) {
            return;
        }

        $files   = array_flip($files);
        $entries = array_intersect_key($this->entries($commit), $files);
        $gone    = array_map('strval', array_keys(array_diff_key($files, $entries)));

        $this->delete($gone);

        // Git does not keep empty folders either
        foreach ($gone as $file) {
            for ($dir = dirname($file); $dir !== '.' && @rmdir($this->path . DS . $dir); $dir = dirname($dir)) {
                continue;
            }
        }

        if (!$entries) {
            return;
        }

        $this->withIndex('', function () use ($entries) {
            $this->must(['update-index', '-z', '--index-info'], true, implode("\0", $entries) . "\0");

            $differs = $this->must(['diff', '--name-only', '--no-renames', '-z']);

            if ($differs === '') {
                return;
            }

            $result = $this->git(['checkout-index', '--force', '-z', '--stdin'], true, $differs);

            // Before 2.30 git has only this to say that it could not write a file
            if ($result['status'] !== 0 || preg_match('#^error: #m', $result['error'])) {
                $this->fail($result);
            }
        });
    }

    /**
     * Delete files that are in the group's folder
     *
     * @param   array<mixed>  $files
     * @return  void
     */
    private function delete($files)
    {
        foreach (array_filter($files, [$this, 'has']) as $file) {
            if (!@unlink($this->path . DS . $file)) {
                throw new RuntimeException('Could not delete ' . $file);
            }
        }
    }

    /**
     * Run git on an index of its own, leaving the checkout's alone
     *
     * @param   string    $commit    What to have in it, or empty for nothing
     * @param   callable  $callback
     * @return  mixed     What the callback returns
     */
    private function withIndex($commit, $callback)
    {
        $this->index = $this->gitDir . DS . 'index-' . bin2hex(random_bytes(6));

        try {
            $this->must(['read-tree', $commit === '' ? '--empty' : $commit]);

            return $callback();
        } finally {
            @unlink($this->index);

            $this->index = '';
        }
    }

    /**
     * Names of the files that differ
     *
     * @param   string  $filter  Kinds of change, or empty for all
     * @param   string  $from
     * @param   string  $to      Null to compare with the files in the folder
     * @param   array<mixed>   $paths   Only look at these
     * @return  array<mixed>
     */
    private function diff($filter, $from, $to = null, $paths = [])
    {
        $arguments = ['diff', '--name-only', '--no-renames', '--ignore-submodules=all', '-z'];

        if ($filter) {
            $arguments[] = '--diff-filter=' . $filter;
        }

        $arguments[] = $from;

        if ($to) {
            $arguments[] = $to;
        }

        return $this->names($this->must(array_merge($arguments, ['--'], $paths)));
    }

    /**
     * Split a NUL-separated list of file names
     *
     * @param   string  $output
     * @return  array<mixed>
     */
    private function names($output)
    {
        return array_values(array_filter(explode("\0", $output), static fn($value) => $value !== ''));
    }

    /**
     * Split output in lines
     *
     * @param   string  $output
     * @return  array<mixed>
     */
    private function lines($output)
    {
        return array_values(array_filter(explode("\n", trim($output)), static fn($value) => $value !== ''));
    }

    /**
     * Put a list of files in an error message
     *
     * @param   array<mixed>   $files
     * @return  string
     */
    private function summarize($files)
    {
        $list = implode(', ', array_slice($files, 0, 10));

        return $list . (count($files) > 10 ? ', ...' : '');
    }

    /**
     * Get the name of the user this runs as
     *
     * @return  string
     */
    private function user()
    {
        $user = function_exists('posix_getpwuid') ? posix_getpwuid(posix_geteuid()) : false;

        return $user ? $user['name'] : get_current_user();
    }

    /**
     * Run git and return its output, or throw if it fails
     *
     * @param   array<mixed>   $arguments
     * @param   bool    $checkout   Whether to work on the group's checkout
     * @param   string  $input
     * @return  string
     */
    private function must($arguments, $checkout = true, $input = '')
    {
        $result = $this->git($arguments, $checkout, $input);

        if ($result['status'] !== 0) {
            $this->fail($result);
        }

        return $result['output'];
    }

    /**
     * Throw what git has to say about a failure
     *
     * @param   array<mixed>  $result  What git() returned
     * @return  void
     */
    private function fail($result)
    {
        $detail = trim($result['error']) ?: 'git exited with status ' . $result['status'];
        $key    = '';

        if (preg_match('/could not read (Username|Password)/i', $detail)) {
            $key = $this->token ? 'TOKEN_REFUSED' : 'TOKEN_MISSING';
        } elseif (preg_match('/Authentication failed|Access denied|returned error: 40[13]/i', $detail)) {
            $key = 'TOKEN_REFUSED';
        } elseif (preg_match('/repository .* not found|returned error: 404/i', $detail)) {
            $key = 'NOT_FOUND';
        } elseif (
            preg_match('/Could not resolve host|Failed to connect|Couldn\'t connect/i', $detail)
            || preg_match('/timed out|Operation too slow/i', $detail)
        ) {
            $key = 'UNREACHABLE';
        }

        throw new RuntimeException(($key ? Lang::txt('COM_INSTALLER_SUPERGROUPS_ERROR_' . $key) . "\n" : '') . $detail);
    }

    /**
     * Run git
     *
     * @param   array<mixed>   $arguments
     * @param   bool    $checkout   Whether to work on the group's checkout
     * @param   string  $input
     * @return  array<mixed>   status, output, error
     */
    private function git($arguments, $checkout = true, $input = '')
    {
        $command = [
            'git',
            // File names are not patterns
            '--literal-pathspecs',
            // Others can write to the group's folder too, and what they put in its
            // .git is not to be run as the system user. See also assertNoCommands().
            '-c', 'core.hooksPath=/dev/null', '-c', 'core.fsmonitor=false',
            // Saving a group makes all of its files executable
            '-c', 'core.fileMode=false',
            // Stashes need an author
            '-c', 'user.name=HUBzero', '-c', 'user.email=hubzero@localhost', '-c', 'tag.gpgSign=false',
            // Give up on a repository that stops responding
            '-c', 'http.lowSpeedLimit=1', '-c', 'http.lowSpeedTime=60',
        ];

        $env = array_merge(getenv(), [
            'LC_ALL'              => 'C',
            'GIT_ALLOW_PROTOCOL'  => 'https',
            'GIT_ASKPASS'         => '',
            'GIT_TERMINAL_PROMPT' => '0',
        ]);

        if ($this->index) {
            $env['GIT_INDEX_FILE'] = $this->index;
        }

        if ($this->token) {
            // Answer git when it asks, for this host only. In the URL the token
            // would end up in the process list and in the checkout's config,
            // inside a folder that the site serves files from.
            $helper = 'credential.' . preg_replace('#^(https?://[^/]+).*$#', '$1', $this->url) . '.helper=';

            array_push($command, '-c', $helper);
            array_push(
                $command,
                '-c',
                $helper . '!f() { test "$1" = get'
                . ' && printf "username=oauth2\npassword=%s\n" "$HUB_GIT_TOKEN"; }; f',
            );

            $env['HUB_GIT_TOKEN'] = $this->token;
        }

        if ($checkout) {
            // Naming the directory also keeps git from refusing a folder that
            // belongs to the web server rather than to the system user
            $command[] = '--git-dir=' . $this->gitDir;
            $command[] = '--work-tree=' . $this->path;
        }

        $streams = [tmpfile(), tmpfile(), tmpfile()];

        fwrite($streams[0], $input);
        rewind($streams[0]);

        $process = @proc_open(
            array_merge($command, $arguments),
            $streams,
            $pipes,
            // Elsewhere, git would find the group's checkout and use its settings
            $checkout ? $this->path : DS,
            $env,
        );

        $status = is_resource($process) ? proc_close($process) : 127;

        rewind($streams[1]);
        rewind($streams[2]);

        $error = stream_get_contents($streams[2]);

        return [
            'status' => $status,
            'output' => stream_get_contents($streams[1]),
            'error'  => $this->token ? str_replace($this->token, '***', $error) : $error,
        ];
    }
}
