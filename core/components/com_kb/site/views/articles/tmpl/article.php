<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

use Hubzero\Facades\Document;
use Hubzero\Facades\Html;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Pathway;
use Hubzero\Facades\Request;
use Hubzero\Facades\Route;
use Hubzero\Facades\User;

// No direct access
defined('_HZEXEC_') or die();

/**
 * What this template is given.
 *
 * @var \Hubzero\Component\View&object{
 *     archive: mixed,
 *     article: \Components\Kb\Models\Article,
 *     category: mixed,
 *     catid: mixed,
 *     vote: mixed,
 * } $this
 */

$this
     ->css()
     ->js();

if (Pathway::count() <= 0) {
    Pathway::append(
        Lang::txt('COM_KB'),
        'index.php?option=' . $this->option,
    );
}
Pathway::append(
    $this->category->get('title'),
    $this->category->link(),
);
Pathway::append(
    $this->article->get('title'),
    $this->article->link(),
);

Document::setTitle(Lang::txt('COM_KB') . ': ' . $this->category->get('title') . ': ' . $this->article->get('title'));
?>
<header id="content-header">
    <h2><?php echo Lang::txt('COM_KB'); ?></h2>

    <div id="content-header-extra">
        <p>
            <a class="icon-main main-page btn"
                href="<?= Route::url('index.php?option=' . $this->option) ?>"><?= Lang::txt('COM_KB_MAIN') ?></a>
        </p>
    </div>
</header>

<section class="main section">
    <div class="section-inner hz-layout-with-aside">
        <div class="subject">
            <?php if ($this->getError()) { ?>
                <p class="error"><?php echo implode("\n", $this->getErrors()); ?></p>
            <?php } ?>
            <article class="container" id="entry-<?php echo $this->article->get('id'); ?>">
                <div class="container-block">
                    <h3><?php echo $this->escape(stripslashes($this->article->get('title'))); ?></h3>
                    <div class="entry-content">
                        <?php echo stripslashes($this->article->fulltxt()); ?>
                    </div>
                    <?php if ($tags = $this->article->tags('cloud')) { ?>
                        <div class="entry-tags">
                            <p><?php echo Lang::txt('COM_KB_TAGS'); ?></p>
                            <?php echo $tags; ?>
                        </div><!-- / .entry-tags -->
                    <?php } ?>

                    <div class="entry-voting voting">
                        <?php
                            $this
                                 ->view('_vote')
                                 ->set('option', $this->option)
                                 ->set('item', $this->article)
                                 ->set('type', 'entry')
                                 ->set('vote', $this->vote)
                                 ->set('id', 0) //$this->article->get('id');
                                 ->display();
                        ?>
                    </div>

                    <p class="entry-details">
                        <?php echo Lang::txt('COM_KB_LAST_MODIFIED'); ?>
                        <span class="entry-date-at"><?php echo Lang::txt('COM_KB_DATETIME_AT'); ?></span>
                        <?php
                        $datetime = $this->article->modified();
                        ?>
                        <span class="entry-time"><time
                            datetime="<?= $datetime ?>"><?= $this->article->modified('time') ?></time></span>
                        <span class="entry-date-on"><?php echo Lang::txt('COM_KB_DATETIME_ON'); ?></span>
                        <?php
                        $datetime = $this->article->modified();
                        ?>
                        <span class="entry-date"><time
                            datetime="<?= $datetime ?>"><?= $this->article->modified('date') ?></time></span>
                    </p>
                </div><!-- / .container-block -->
            </article><!-- / .container -->
        </div><!-- / .subject -->
        <aside class="aside">
            <nav aria-label="<?php echo Lang::txt('COM_KB_CATEGORIES'); ?>">
                <div class="container">
                    <h3><?php echo Lang::txt('COM_KB_CATEGORIES'); ?></h3>
                    <ul class="categories">
                        <li>
                            <?php
                            $linkUrl = Route::url('index.php?option=' . $this->option . '&section=all');
                            ?>
                            <a<?= $this->catid <= 0 ? ' class="active" aria-current="page"' : '' ?>
                                href="<?= $linkUrl ?>">
                                <?php echo Lang::txt('COM_KB_ALL_ARTICLES'); ?>
                            </a>
                        </li>
                        <?php
                        $filters = [
                            'state' => Components\Kb\Models\Category::STATE_PUBLISHED,
                            'access' => User::getAuthorisedViewLevels(),
                        ];

                        $categories = $this->archive->categories($filters);

                        foreach ($categories as $row) { ?>
                            <?php
                            $children = $row->children($filters)->rows();
                            $hasChildArticles = false;

                            foreach ($children as $cat) {
                                $count = $cat->articles()
                                    ->whereEquals('state', 1)
                                    ->whereIn('access', User::getAuthorisedViewLevels())
                                    ->total();

                                $cat->set('articles', $count);
                                $hasChildArticles = $hasChildArticles || $count > 0;
                            }

                            if ($row->get('articles', 0) <= 0 && !$hasChildArticles) {
                                continue;
                            }
                            ?>
                            <li>
                                <?php
                                $linkUrl = Route::url($row->link());
                                ?>
                                <a <?= $this->catid == $row->get('id') ? 'class="active" aria-current="page" ' : '' ?>
                                    href="<?= $linkUrl ?>">
                                    <?= $this->escape(stripslashes($row->get('title'))) ?>
                                    <?php if ($row->get('articles', 0) > 0) { ?>
                                        <span class="item-count"><?= $row->get('articles', 0) ?></span>
                                    <?php } ?>
                                </a>
                                <?php if ($this->catid == $row->get('id') && $hasChildArticles) { ?>
                                    <ul class="categories">
                                    <?php foreach ($children as $cat) { ?>
                                        <?php
                                        if ($cat->get('articles', 0) <= 0) {
                                            continue;
                                        }
                                        ?>
                                        <li>
                                            <?php
                                            $linkUrl = Route::url($cat->link());
                                            $attributes = $this->category->get('id') == $cat->get('id')
                                                ? 'class="active" aria-current="page" '
                                                : '';
                                            ?>
                                            <a <?= $attributes ?> href="<?= $linkUrl ?>">
                                                <?= $this->escape(stripslashes($cat->get('title'))) ?> <span
                                                    class="item-count"><?= $cat->get('articles', 0) ?></span>
                                            </a>
                                        </li>
                                    <?php } ?>
                                    </ul>
                                <?php } ?>
                            </li>
                        <?php } ?>
                    </ul>
                </div><!-- / .container -->
            </nav>
        </aside><!-- / .aside -->
    </div><!-- / .section-inner -->
</section><!-- / .main section -->

<?php //if ($this->article->param('allow_comments')) {?>
<section class="below section" id="comments">
    <div class="section-inner">
        <div class="subject">
            <h3 class="comments-title">
                <?php echo Lang::txt('COM_KB_COMMENTS_ON_ENTRY'); ?>
                <?php
                /*if ($this->article->param('feeds_enabled') && $this->article->comments($filters)->count() > 0) { ?>
                    <a class="icon-feed feed btn" href="<?php echo $this->article->link('feed'); ?>" title="<?php echo
                        Lang::txt('COM_KB_COMMENT_FEED'); ?>">
                        <?php echo Lang::txt('COM_KB_FEED'); ?>
                    </a>
                <?php }*/ ?>
            </h3>

            <?php
            $comments = $this->article
                ->comments()
                ->whereIn('state', [
                    Components\Kb\Models\Comment::STATE_PUBLISHED,
                    Components\Kb\Models\Comment::STATE_FLAGGED,
                ])
                ->rows();

            if ($comments->count() > 0) {
                $this
                     ->view('_list')
                     ->set('parent', 0)
                     ->set('cls', 'odd')
                     ->set('depth', 0)
                     ->set('option', $this->option)
                     ->set('article', $this->article)
                     ->set('comments', $comments)
                     ->set('base', $this->article->link())
                     ->display();
            } else {
                ?>
            <p class="no-comments">
                <?php echo Lang::txt('COM_KB_NO_COMMENTS'); ?>
            </p>
            <?php } ?>

            <h3 class="post-comment-title">
                <?php echo Lang::txt('COM_KB_POST_COMMENT'); ?>
            </h3>
            <form method="post" action="<?php echo Route::url($this->article->link()); ?>" id="commentform">
                <p class="comment-member-photo">
                    <img src="<?php echo User::picture(!User::isGuest() ? 0 : 1); ?>" alt="" />
                </p>
                <fieldset>
                    <legend><?php echo Lang::txt('COM_KB_POST_COMMENT'); ?></legend>
                    <?php
                    $replyto = \Components\Kb\Models\Comment::oneOrNew(Request::getInt('replyto'));

                    // The id is taken from the URL: only quote a comment that is
                    // published on this very article, otherwise treat it as none.
                    if (
                        !$replyto->isNew()
                        && ($replyto->get('entry_id') != $this->article->get('id')
                        || $replyto->get('state') != \Components\Kb\Models\Comment::STATE_PUBLISHED)
                    ) {
                        $replyto = \Components\Kb\Models\Comment::blank();
                    }

                    if (!User::isGuest()) {
                        if (!$replyto->isNew()) {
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
                                    <span class="comment-date-at"><?php echo Lang::txt('COM_KB_DATETIME_AT'); ?></span>
                                    <?php
                                    $timeText = $replyto->created('time');
                                    ?>
                                    <span class="time"><time
                                        datetime="<?= $replyto->created() ?>"><?= $timeText ?></time></span>
                                    <span class="comment-date-on"><?php echo Lang::txt('COM_KB_DATETIME_ON'); ?></span>
                                    <?php
                                    $timeText = $replyto->created('date');
                                    ?>
                                    <span class="date"><time
                                        datetime="<?= $replyto->created() ?>"><?= $timeText ?></time></span>
                                </p>
                                <p>
                                    <?php echo \Hubzero\Utility\Sanitize::html((string) $replyto->get('content')); ?>
                                </p>
                            </blockquote>
                            <?php
                        }
                    }
                    ?>

                    <?php if ($this->article->commentsOpen()) { ?>
                        <div class="form-group">
                            <label for="commentcontent">
                                <?= Lang::txt('COM_KB_YOUR_COMMENTS') ?> <span
                                    class="required"><?= Lang::txt('JREQUIRED') ?></span>
                                <?php
                                if (!User::isGuest()) {
                                    echo $this->editor(
                                        'comment[content]',
                                        '',
                                        40,
                                        15,
                                        'commentcontent',
                                        ['class' => 'minimal'],
                                    );
                                } else {
                                    $rtrn = Route::url($this->article->link() . '#post-comment', false, true);
                                    ?>
                                    <p class="warning">
                                        <?= Lang::txt(
                                            'COM_KB_MUST_LOG_IN',
                                            Route::url(
                                                'index.php?option=com_users&view=login&return=' . base64_encode($rtrn),
                                                false,
                                            ),
                                        ) ?>
                                    </p>
                                    <?php
                                }
                                ?>
                            </label>
                        </div>

                        <?php if (!User::isGuest()) { ?>
                            <div class="form-group">
                                <label class="comment-anonymous-label" for="comment-anonymous">
                                    <input class="option" type="checkbox" name="comment[anonymous]"
                                        id="comment-anonymous" value="1" />
                                    <?php echo Lang::txt('COM_KB_FIELD_ANONYMOUS'); ?>
                                </label>
                            </div>

                            <p class="submit">
                                <input type="submit" name="submit" value="<?php echo Lang::txt('COM_KB_SUBMIT'); ?>" />
                            </p>
                        <?php } ?>
                    <?php } else { ?>
                        <p class="warning">
                            <?php echo Lang::txt('COM_KB_COMMENTS_CLOSED'); ?>
                        </p>
                    <?php } ?>

                    <input type="hidden" name="comment[id]" value="0" />
                    <input type="hidden" name="comment[entry_id]"
                        value="<?= $this->escape($this->article->get('id')) ?>" />
                    <input type="hidden" name="comment[parent]"
                        value="<?= ($replyto->get('id') ? $this->escape($replyto->get('id')) : '') ?>" />
                    <input type="hidden" name="comment[created]" value="" />
                    <input type="hidden" name="comment[created_by]" value="<?= $this->escape(User::get('id')) ?>" />
                    <input type="hidden" name="comment[state]" value="1" />
                    <input type="hidden" name="option" value="<?php echo $this->option; ?>" />
                    <input type="hidden" name="task" value="savecomment" />

                    <?php echo Html::input('token'); ?>

                    <div class="sidenote">
                        <p>
                            <strong><?php echo Lang::txt('COM_KB_COMMENT_KEEP_RELEVANT'); ?></strong>
                        </p>
                    </div>
                </fieldset>
            </form>
        </div><!-- / .subject -->
    </div><!-- / .section-inner -->
</section><!-- / .below -->

<?php //}
