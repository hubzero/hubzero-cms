<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

use Hubzero\Facades\Lang;

// No direct access
defined('_HZEXEC_') or die();

/**
 * What this template is given.
 *
 * @var \Hubzero\Component\View&object{failed: mixed, heading: mixed} $this
 */
?>
<?php if ($this->failed) : ?>
    <table class="adminlist failed">
        <thead>
            <tr>
                <th scope="col"><?php echo Lang::txt($this->heading); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->failed as $item) : ?>
                <tr>
                    <td class="merge-fail">
                        <strong><?php echo $this->escape($item['title']); ?></strong>
                        <pre><?php echo $this->escape(implode("\n", $item['errors'])); ?></pre>
                        <?php
                        if ($item['result']) {
                            // The code is in, and what failed came after that
                            $this->view('_result')->set('result', $item['result'])->display();
                        }
                        ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
