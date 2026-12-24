/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

Hubzero.submitbutton = function(task) {
	var frm = document.getElementById('item-form');

	if (!frm) {
		return;
	}

	if (task == 'cancel' || document.formvalidator.isValid(frm)) {
		Hubzero.submitform(task, frm);
	} else {
		alert(frm.getAttribute('data-invalid-msg'));
	}
};
