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
 * @var \Hubzero\Component\View&object{result: mixed} $this
 */
?>
<p><?php
echo Lang::txt(
    'COM_INSTALLER_SUPERGROUPS_STATE_' . strtoupper($this->result['state']),
    $this->escape($this->result['branch']),
    substr($this->result['commit'], 0, 10),
);
?></p>

<?php if ($this->result['replaced']) : ?>
    <p><?php echo Lang::txt('COM_INSTALLER_SUPERGROUPS_REPLACED'); ?></p>
    <pre><?php echo $this->escape(implode("\n", $this->result['replaced'])); ?></pre>
<?php endif; ?>
