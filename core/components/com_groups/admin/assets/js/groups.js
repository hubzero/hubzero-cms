/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

Hubzero.submitbutton = function(task) {
	var cfrm = document.getElementById('component-form');

	if (cfrm) {
		Hubzero.submitform(task, cfrm);
		return;
	}

	var frm = document.getElementById('item-form');

	if (frm) {
		if (!frm.task) {
			frm.task = {}
		}

		$(document).trigger('editorSave');

		if (task == 'markscanned') {
			if (!confirm(frm.getAttribute('data-confirm'))) {
				return false;
			}
		}

		if (task == 'cancel' || document.formvalidator.isValid(frm)) {
			Hubzero.submitform(task, frm);
		} else {
			alert(frm.getAttribute('data-invalid-msg'));
		}
	}
}

jQuery(document).ready(function($){
	$("#toolbar-unblock a").on('click', function(e){
		e.preventDefault();

		if (document.adminForm.boxchecked.value==0){
			alert('Please first make a selection from the list');
		}else{
			var serialized = '';
			$('input[type=checkbox]').each(function() {
				if (this.checked) {
					serialized += '&'+this.name+'='+this.value;
				}
			});
			if (serialized) {
				$.fancybox({
					arrows: false,
					type: 'iframe',
					autoSize: false,
					width: 400,
					height: 400,
					fitToView: true,
					href: $(this).attr('href') + serialized
				});
			}
		}
	});

	$("#btn-save").on('click', function(e){
		Hubzero.submitbutton('save');
	});

	$("#btn-cancel").on('click', function(e){
		Hubzero.submitbutton('cancel');
	});
});

//-----------------------------------------------------------
//  Discussion email default for new members: the delivery
//  options apply only while auto-subscribe is checked, and
//  the digest frequency only when a digest is chosen
//-----------------------------------------------------------
jQuery(document).ready(function($){
	$('[data-discussion-email-toggle]').each(function(){
		var toggle  = $(this),
			options = $('#' + toggle.attr('data-discussion-email-toggle'));

		if (!options.length) {
			return;
		}

		var sync = function() {
			var on = toggle.is(':checked');

			options.find('input[type="radio"]').prop('disabled', !on);
			options.find('select').prop('disabled', !on || !options.find('[data-discussion-email-digest]').is(':checked'));
			options.toggleClass('disabled', !on);
		};

		toggle.on('change', sync);
		options.find('input[type="radio"]').on('change', sync);
		sync();
	});
});
