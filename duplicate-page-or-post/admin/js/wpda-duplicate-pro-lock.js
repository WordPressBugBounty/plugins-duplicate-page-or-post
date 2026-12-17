/**
 * Duplicate Page or Post (free version, Premium not active): locks of the "(pro)" settings rows and of the
 * Premium page previews.
 *
 * Any click, change, paste or typing inside an element with the class `wpda_duplicate_pro_locked` is stopped,
 * the control goes back to its default state and an alert says that the feature is in the Pro version. Tab and
 * Shift+Tab still move the focus (keyboard users are not trapped), and so do the other keys that change nothing
 * (modifier keys, Escape, function keys, browser shortcuts). Panel headers (.head_panel_div) are never locked.
 *
 * ES5 only (no build step), no dependencies. Needs the localized object `wpdaDuplicateProLock` ({ alert }).
 */
/* global wpdaDuplicateProLock */
(function (window, document) {
	'use strict';

	var LOCKED_CLASS = 'wpda_duplicate_pro_locked';
	var FREE_CLASS = 'head_panel_div';
	var settings = window.wpdaDuplicateProLock || {};
	var message = settings.alert || 'This feature is available only in the Pro version. Click the Upgrade button at the top of the page to learn more.';
	var lastAlert = 0;

	if (!document.addEventListener) {
		return;
	}

	/**
	 * Whether an element has a CSS class (works for SVG elements too).
	 *
	 * @param {Element} el   Element.
	 * @param {string}  name Class name.
	 * @return {boolean}
	 */
	function hasClass(el, name) {
		var cls = el.getAttribute ? el.getAttribute('class') : '';

		return !!cls && (' ' + cls + ' ').replace(/[\t\r\n\f]/g, ' ').indexOf(' ' + name + ' ') !== -1;
	}

	/**
	 * Whether a node is inside a locked area (and not inside a panel header).
	 *
	 * @param {Node} node Event target.
	 * @return {boolean}
	 */
	function isLocked(node) {
		while (node && node !== document) {
			if (node.nodeType === 1) {
				if (hasClass(node, FREE_CLASS)) {
					return false;
				}
				if (hasClass(node, LOCKED_CLASS)) {
					return true;
				}
			}
			node = node.parentNode;
		}

		return false;
	}

	/**
	 * Shows the alert once per burst of events (for example mousedown + click + change of one click).
	 */
	function showAlert() {
		if (new Date().getTime() - lastAlert < 400) {
			return;
		}
		lastAlert = new Date().getTime();
		window.alert(message);
		// The alert blocks: count the burst from the moment it was closed.
		lastAlert = new Date().getTime();
	}

	/**
	 * Whether a key press only moves the focus or is a browser shortcut (it changes no control).
	 *
	 * @param {KeyboardEvent} e Event.
	 * @return {boolean}
	 */
	function isFreeKey(e) {
		var key = e.key || '';
		var code = e.keyCode || e.which || 0;

		if (key === 'Tab' || code === 9) {
			return true;
		}
		if (/^(Shift|Control|Alt|AltGraph|Meta|OS|Win|CapsLock|NumLock|ScrollLock|Escape|Esc|Fn|FnLock|Dead|Unidentified)$/.test(key) || /^F\d{1,2}$/.test(key)) {
			return true;
		}
		if (!key && ((code >= 16 && code <= 20) || code === 27 || code === 91 || code === 92 || code === 93 || code === 144 || code === 145 || (code >= 112 && code <= 135))) {
			return true;
		}
		// Ctrl / Cmd shortcuts (copy, find, reload, ...) change nothing in a read-only control.
		return !!(e.ctrlKey || e.metaKey);
	}

	/**
	 * Puts a control back to the state it had when the page loaded.
	 *
	 * @param {Element} el Control.
	 */
	function restore(el) {
		var tag = el && el.tagName ? el.tagName.toLowerCase() : '';
		var i;

		if (tag === 'select') {
			for (i = 0; i < el.options.length; i++) {
				el.options[i].selected = el.options[i].defaultSelected;
			}
		} else if (tag === 'input' && (el.type === 'checkbox' || el.type === 'radio')) {
			el.checked = el.defaultChecked;
		} else if (tag === 'input' || tag === 'textarea') {
			el.value = el.defaultValue;
		}
	}

	/**
	 * Stops an event inside a locked area.
	 *
	 * @param {Event} e Event.
	 */
	function onEvent(e) {
		var target = e.target || e.srcElement;
		var alertUser = true;

		if (!isLocked(target)) {
			return;
		}

		switch (e.type) {
			case 'keydown':
				if (isFreeKey(e)) {
					return;
				}
				break;
			case 'keypress':
			case 'keyup':
				if (isFreeKey(e)) {
					return;
				}
				alertUser = false;
				break;
			case 'mousedown':
			case 'dragstart':
				// The click that follows shows the alert.
				alertUser = false;
				break;
			case 'change':
			case 'input':
				restore(target);
				break;
		}

		if (e.preventDefault) {
			e.preventDefault();
		}
		if (e.stopPropagation) {
			e.stopPropagation();
		}
		if (alertUser) {
			showAlert();
		}
	}

	var events = ['mousedown', 'click', 'dblclick', 'auxclick', 'keydown', 'keypress', 'keyup', 'change', 'input', 'paste', 'cut', 'drop', 'dragstart', 'submit'];
	var i;

	// Capture phase on the document: runs before any other handler of the controls.
	for (i = 0; i < events.length; i++) {
		document.addEventListener(events[i], onEvent, true);
	}
}(window, document));
