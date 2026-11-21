<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

use Hubzero\Facades\Html;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Request;
use Hubzero\Facades\Route;
use Hubzero\Facades\User;

// @phpcs:disable PSR1.Files.SideEffects

// No direct access
defined('_HZEXEC_') or die();

/**
 * What this template is given.
 *
 * @var \Hubzero\Plugin\View&object{archive: mixed, config: mixed, member: mixed, option: mixed, row: mixed} $this
 */

$entry_year  = substr($this->row->get('publish_up'), 0, 4);
$entry_month = substr($this->row->get('publish_up'), 5, 2);

$base = $this->member->link() . '&active=blog';

$this
     ->css()
     ->js();
?>

<ul id="page_options">
<?php if (User::get('id') == $this->member->get('id')) : ?>
    <li>
        <a class="icon-add add btn" href="<?php echo Route::url($base . '&task=new'); ?>">
            <?php echo Lang::txt('PLG_MEMBERS_BLOG_NEW_ENTRY'); ?>
        </a>
    </li>
<?php endif; ?>
    <li>
        <a class="icon-archive archive btn" href="<?php echo Route::url($base); ?>">
            <?php echo Lang::txt('PLG_MEMBERS_BLOG_ARCHIVE'); ?>
        </a>
    </li>
</ul>

<section class="main section entry-container">
    <div class="subject">
        <?php if ($this->getError()) : ?>
            <p class="error"><?php echo $this->getError(); ?></p>
        <?php endif; ?>
        <?php
            $cls = '';

        if (!$this->row->isAvailable()) {
            $cls = ' pending';
        }
        if ($this->row->ended()) {
            $cls = ' expired';
        }
        if ($this->row->get('state') == 0) {
            $cls = ' private';
        }
        ?>
        <div class="entry<?php echo $cls; ?>">
            <h2 class="entry-title">
                <?php echo $this->escape(stripslashes($this->row->get('title'))); ?>
            </h2>

            <dl class="entry-meta">
                <dt>
                    <span>
                        <?php echo Lang::txt('PLG_MEMBERS_BLOG_ENTRY_NUMBER', $this->row->get('id')); ?>
                    </span>
                </dt>
                <dd class="date">
                    <time datetime="<?php echo $this->row->published(); ?>">
                        <?php echo $this->row->published('date'); ?>
                    </time>
                </dd>
                <dd class="time">
                    <time datetime="<?php echo $this->row->published(); ?>">
                        <?php echo $this->row->published('time'); ?>
                    </time>
                </dd>
            <?php if ($this->row->get('allow_comments')) {
                    $comments = $this->row
                        ->comments()
                        ->whereIn('state', [
                            Components\Blog\Models\Comment::STATE_PUBLISHED,
                            Components\Blog\Models\Comment::STATE_FLAGGED,
                        ])
                        ->count();
                ?>
                <dd class="comments">
                    <a href="<?php echo Route::url($this->row->link('comments')); ?>">
                        <?php echo Lang::txts('PLG_MEMBERS_BLOG_NUM_COMMENTS', $comments); ?>
                    </a>
                </dd>
            <?php } else { ?>
                <dd class="comments">
                    <span>
                        <?php echo Lang::txt('PLG_MEMBERS_BLOG_COMMENTS_OFF'); ?>
                    </span>
                </dd>
            <?php } ?>
            <?php if (User::get('id') == $this->row->get('created_by')) { ?>
                <dd class="state">
                    <?php echo $this->row->visibility('text'); ?>
                </dd>
                <dd class="entry-options">
                    <a class="edit" href="<?= Route::url($this->row->link('edit')) ?>"
                        title="<?= Lang::txt('PLG_MEMBERS_BLOG_EDIT') ?>">
                        <span><?php echo Lang::txt('PLG_MEMBERS_BLOG_EDIT'); ?></span>
                    </a>
                    <a class="delete" data-confirm="<?= Lang::txt('PLG_MEMBERS_BLOG_CONFIRM_DELETE') ?>"
                        href="<?= Route::url($this->row->link('delete')) ?>"
                        title="<?= Lang::txt('PLG_MEMBERS_BLOG_DELETE') ?>">
                        <span><?php echo Lang::txt('PLG_MEMBERS_BLOG_DELETE'); ?></span>
                    </a>
                </dd>
            <?php } ?>
            </dl>

            <div class="entry-content">
                <?php echo $this->row->content; ?>
                <?php echo $this->row->tags('cloud'); ?>
            </div>
        </div>
    </div><!-- /.subject -->
    <aside class="aside">
        <div class="container blog-popular-entries">
            <h4><?php echo Lang::txt('PLG_MEMBERS_BLOG_POPULAR_ENTRIES'); ?></h4>
            <?php
            $filters = [
                'state' => [Components\Blog\Models\Entry::STATE_PUBLISHED],
                'access' => User::getAuthorisedViewLevels(),
            ];
            if (User::get('id') == $this->member->get('id')) {
                $filters['state'][] = Components\Blog\Models\Entry::STATE_UNPUBLISHED;
                unset($filters['access']);
            }
            $popular = $this->archive
                    ->entries($filters)
                    ->order('hits', 'desc')
                    ->limit(5)
                    ->rows();
            if ($popular->count()) { ?>
                <ol>
                <?php foreach ($popular as $row) { ?>
                    <li>
                        <a href="<?php echo Route::url($row->link()); ?>">
                            <?php echo $this->escape(stripslashes($row->get('title'))); ?>
                        </a>
                    </li>
                <?php } ?>
                </ol>
            <?php } else { ?>
                <p><?php echo Lang::txt('PLG_MEMBERS_BLOG_NO_ENTRIES_FOUND'); ?></p>
            <?php } ?>
        </div><!-- / .blog-popular-entries -->
    </aside><!-- /.aside -->
</section>

<?php if ($this->row->get('allow_comments')) { ?>
    <section class="section below">
        <div class="subject">
            <h3>
                <?php echo Lang::txt('PLG_MEMBERS_BLOG_COMMENTS_HEADER'); ?>
            </h3>
            <?php
            $comments = $this->row
                ->comments()
                ->including(['creator', function ($creator) {
                    $creator->select('*');
                }])
                ->whereIn('state', [
                    Components\Blog\Models\Comment::STATE_PUBLISHED,
                    Components\Blog\Models\Comment::STATE_FLAGGED,
                ])
                ->whereEquals('parent', 0)
                ->ordered()
                ->rows();

            if ($comments->count() > 0) {
                $this
                     ->view('_list', 'comments')
                     ->set('parent', 0)
                     ->set('cls', 'odd')
                     ->set('depth', 0)
                     ->set('option', $this->option)
                     ->set('comments', $comments)
                     ->set('config', $this->config)
                     ->set('base', $this->row->link())
                     ->set('member', $this->member)
                     ->display();
                ?>
            <?php } else { ?>
                <p class="no-comments">
                    <?php echo Lang::txt('PLG_MEMBERS_BLOG_NO_COMMENTS'); ?>
                </p>
            <?php } ?>

            <h3 id="comments">
                <?php echo Lang::txt('PLG_MEMBERS_BLOG_ADD_A_COMMENT'); ?>
            </h3>
            <form method="post" action="<?php echo Route::url($this->row->link()); ?>" id="commentform">
                <p class="comment-member-photo">
                    <?php
                    $user = Components\Members\Models\Member::oneOrNew(User::get('id'));
                    // The anonymous picture for a visitor; it was the other way round, and a
                    // signed-in member saw a grey silhouette beside their own comment box
                    $anon = (User::isGuest() ? 1 : 0);
                    ?>
                    <img src="<?php echo $user->picture($anon); ?>" alt="" />
                </p>
                <fieldset>
                    <?php
                        $replyto = $this->row
                            ->comments()
                            ->whereEquals('id', Request::getInt('reply', 0))
                            ->whereIn('state', [
                                Components\Blog\Models\Comment::STATE_PUBLISHED,
                                Components\Blog\Models\Comment::STATE_FLAGGED,
                            ])
                            ->row();

                    if ($replyto->get('id')) {
                        $name = Lang::txt('JANONYMOUS');
                        if (!$replyto->get('anonymous')) {
                            $name = $this->escape(stripslashes($replyto->creator->get('name')));
                            if (in_array($replyto->creator->get('access'), User::getAuthorisedViewLevels())) {
                                $name = '<a href="' . Route::url($replyto->creator->link()) . '">' . $name . '</a>';
                            }
                        }
                        ?>
                    <blockquote cite="c<?php echo $replyto->get('id'); ?>">
                        <p>
                            <strong><?php echo $name; ?></strong>
                            <span class="comment-date-at"><?php echo Lang::txt('PLG_MEMBERS_BLOG_AT'); ?></span>
                            <?php
                            $datetime = $replyto->get('created');
                            ?>
                            <span class="time"><time
                                datetime="<?= $datetime ?>"><?= $replyto->created('time') ?></time></span>
                            <span class="comment-date-on"><?php echo Lang::txt('PLG_MEMBERS_BLOG_ON'); ?></span>
                            <?php
                            $datetime = $replyto->get('created');
                            ?>
                            <span class="date"><time
                                datetime="<?= $datetime ?>"><?= $replyto->created('date') ?></time></span>
                        </p>
                        <p>
                            <?= $this->escape(
                                \Hubzero\Utility\Str::truncate(
                                    html_entity_decode(
                                        strip_tags(stripslashes($replyto->get('content'))),
                                        ENT_QUOTES,
                                        'UTF-8',
                                    ),
                                    300,
                                ),
                            ) ?>
                        </p>
                    </blockquote>
                        <?php
                    }
                    ?>
                    <label>
                        <?= Lang::txt('PLG_MEMBERS_BLOG_FIELD_COMMENTS') ?>: <span
                            class="required"><?= Lang::txt('JOPTION_REQUIRED') ?></span>
                        <?php
                        if (!User::isGuest()) {
                            echo $this->editor(
                                'comment[content]',
                                '',
                                40,
                                15,
                                'commentcontent',
                                ['class' => 'minimal no-footer'],
                            );
                        } else {
                            ?>
                        <p class="warning">
                            <?= Lang::txt(
                                'PLG_MEMBERS_BLOG_MUST_LOG_IN',
                                '<a href="'
                                    . Route::url(
                                        'index.php?option=com_users&view=login&return='
                                            . base64_encode(
                                                Route::url($this->row->link() . '#post-comment', false, true),
                                            ),
                                    ) . '">' . Lang::txt('PLG_MEMBERS_BLOG_LOG_IN') . '</a>',
                            ) ?>
                        </p>
                        <?php } ?>
                    </label>

                <?php if (!User::isGuest()) { ?>
                    <label class="comment-anonymous-label">
                        <input class="option" type="checkbox" name="comment[anonymous]" id="comment-anonymous"
                            value="1" />
                        <?php echo Lang::txt('PLG_MEMBERS_BLOG_POST_ANONYMOUS'); ?>
                    </label>

                    <p class="submit">
                        <input type="submit" name="submit" value="<?= Lang::txt('PLG_MEMBERS_BLOG_SUBMIT') ?>" />
                    </p>
                <?php } ?>
                    <input type="hidden" name="id" value="<?php echo $this->member->get('id'); ?>" />
                    <input type="hidden" name="comment[id]" value="0" />
                    <input type="hidden" name="comment[entry_id]" value="<?php echo $this->row->get('id'); ?>" />
                    <input type="hidden" name="comment[parent]" value="<?php echo $replyto->get('id'); ?>" />
                    <input type="hidden" name="comment[created]" value="" />
                    <input type="hidden" name="comment[created_by]" value="<?php echo User::get('id'); ?>" />
                    <input type="hidden" name="comment[state]" value="1" />
                    <input type="hidden" name="option" value="<?php echo $this->option; ?>" />
                    <input type="hidden" name="active" value="blog" />
                    <input type="hidden" name="task" value="view" />
                    <input type="hidden" name="action" value="savecomment" />

                    <?php echo Html::input('token'); ?>

                    <div class="sidenote">
                        <p>
                            <strong><?php echo Lang::txt('PLG_MEMBERS_BLOG_COMMENTS_KEEP_POLITE'); ?></strong>
                        </p>
                        <p>
                            <?php echo Lang::txt('PLG_MEMBERS_BLOG_COMMENT_HELP'); ?>
                        </p>
                    </div>
                </fieldset>
            </form>
        </div><!-- /.subject -->
        <aside class="aside aside-below">
            <p>
                <a class="add btn" href="#post-comment">
                    <?php echo Lang::txt('PLG_MEMBERS_BLOG_ADD_A_COMMENT'); ?>
                </a>
            </p>
        </aside><!-- / .aside -->
    </section>
<?php }
