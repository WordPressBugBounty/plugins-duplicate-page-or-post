/**
 * Settings page of Duplicate Page or Post: tabs, and saving every tab with one AJAX request.
 *
 * ES5 only (no build step). Needs jQuery and the localized object `wpdevart_js_object`
 * ({ ajax_url, error_text, saving_text, saved_text }).
 */
/* global jQuery, wpdevart_js_object */
(function ($) {
	'use strict';

	var settings = window.wpdevart_js_object || {};
	var hashPrefix = '#tab-';

	/**
	 * Shows one tab and hides the others.
	 *
	 * @param {string}  slug       Tab slug.
	 * @param {boolean} updateHash Whether to remember the tab in the address bar.
	 * @return {boolean} Whether the tab exists.
	 */
	function showTab(slug, updateHash) {
		var $panels = $('.wpda_duplicate_tab');
		// Compare attributes instead of building a selector from the URL hash.
		var $panel = $panels.filter(function () {
			return $(this).attr('data-tab') === slug;
		});

		if (!$panel.length) {
			return false;
		}

		$panels.removeClass('wpda_duplicate_tab_active');
		$panel.addClass('wpda_duplicate_tab_active');

		$('.wpda_duplicate_tabs .nav-tab').each(function () {
			var $link = $(this);
			var isActive = $link.attr('data-tab') === slug;
			$link.toggleClass('nav-tab-active', isActive);
			if (isActive) {
				$link.attr('aria-current', 'page');
			} else {
				$link.removeAttr('aria-current');
			}
		});

		if (updateHash && window.history && window.history.replaceState) {
			try {
				window.history.replaceState(null, '', hashPrefix + slug);
			} catch (e) {
				// Some contexts (sandboxed frames) refuse; remembering the tab is optional.
			}
		}

		return true;
	}

	/**
	 * Puts the Save button back to its normal state.
	 *
	 * @param {jQuery} $button Save button.
	 */
	function resetButton($button) {
		$button.attr('data-clickabel', 'yes').removeClass('padding_loading').prop('disabled', false);
	}

	/**
	 * Shows a save error.
	 *
	 * @param {jQuery} $button Save button.
	 * @param {string} message Server response.
	 */
	function showError($button, message) {
		var text = $.trim(message || '');

		// "0" / "-1" are WordPress AJAX failures; HTML is a PHP or server error page.
		if (text === '' || text === '0' || text === '-1' || text.indexOf('<') !== -1) {
			text = settings.error_text || 'Error';
		}

		$button.find('.saving_in_progress').css('display', 'none');
		$button.find('.error_in_saving').css('display', 'inline-block');
		setStatus($button, '');
		$button.parent().find('.error_massage').eq(0).text(text);
		resetButton($button);
	}

	/**
	 * Writes the save state as text into the status region (announced by screen readers).
	 *
	 * @param {jQuery} $button Save button.
	 * @param {string} text    Text, or '' to clear it.
	 */
	function setStatus($button, text) {
		$button.parent().find('.wpda_duplicate_save_status').eq(0).text(text || '');
	}

	/**
	 * Checks the fields of every tab before saving. The form has novalidate, because the browser cannot
	 * show its message for a field on a hidden tab and would block Save silently. Here the tab of the
	 * first invalid field is opened and the browser's message is shown next to that field.
	 *
	 * @param {jQuery} $form Settings form.
	 * @return {boolean} Whether all fields are valid (or the browser cannot check them).
	 */
	function fieldsAreValid($form) {
		var form = $form.get(0);
		var invalid = null;
		var $panel;

		if (!form || typeof form.checkValidity !== 'function' || form.checkValidity()) {
			return true;
		}

		$form.find('input, select, textarea').each(function () {
			if (this.willValidate && this.validity && !this.validity.valid) {
				invalid = this;
				return false;
			}
			return true;
		});

		if (!invalid) {
			return true;
		}

		$panel = $(invalid).closest('.wpda_duplicate_tab');
		if ($panel.length) {
			showTab($panel.attr('data-tab'), true);
		}

		if (typeof invalid.reportValidity === 'function') {
			invalid.reportValidity();
		} else {
			invalid.focus();
		}

		return false;
	}

	/**
	 * Saves every tab of the form.
	 *
	 * @param {jQuery} $form Settings form.
	 */
	function save($form) {
		var $button = $('#wpdevart_save_in_databese');

		if ($button.attr('data-clickabel') !== 'yes') {
			return;
		}

		$button.attr('data-clickabel', 'no').addClass('padding_loading').prop('disabled', true);
		$button.find('.sucsses_save, .error_in_saving').css('display', 'none');
		$button.find('.saving_in_progress').css('display', 'inline-block');
		$button.parent().find('.error_massage').eq(0).text('');
		setStatus($button, settings.saving_text || '');

		$.ajax({
			type: 'POST',
			url: settings.ajax_url,
			data: $form.serialize(),
			dataType: 'text'
		}).done(function (response) {
			if ($.trim(response) !== '1') {
				showError($button, response);
				return;
			}
			$button.find('.saving_in_progress').css('display', 'none');
			$button.find('.sucsses_save').css('display', 'inline-block');
			setStatus($button, settings.saved_text || '');
			setTimeout(function () {
				$button.find('.sucsses_save').hide('fast');
				resetButton($button);
			}, 1800);
		}).fail(function (xhr) {
			showError($button, xhr && xhr.responseText ? xhr.responseText : '');
		});
	}

	$(function () {
		var $form = $('#wpda_duplicate_settings_form');
		var hash = window.location.hash || '';

		if (!$form.length) {
			return;
		}

		if (hash.indexOf(hashPrefix) === 0) {
			showTab(hash.substring(hashPrefix.length), false);
		}

		$('.wpda_duplicate_tabs').on('click', '.nav-tab', function (event) {
			if (showTab($(this).attr('data-tab'), true)) {
				event.preventDefault();
			}
		});

		$form.on('submit', function (event) {
			event.preventDefault();
			if (!fieldsAreValid($form)) {
				return;
			}
			save($form);
		});
	});
}(jQuery));
