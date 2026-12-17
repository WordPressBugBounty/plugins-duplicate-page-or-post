/**
 * Duplicate Page or Post: block editor integration.
 *
 * Adds a "Duplicate" button (and "Duplicate & Edit" when that link is turned on) and a
 * "Copy of: <original>" line to the post status / Summary panel of the post editor.
 * Plain ES5 without a build step, using the wp.* globals; works on WordPress 5.0 to 7.1.
 * Data comes from wp_localize_script() as window.wpdaDuplicateEditor:
 * postId, duplicateUrl, duplicateEditUrl, linkText, editLinkText, copyOfText, original {title, url} or null, legacyButton.
 */
( function ( wp, settings ) {
	'use strict';

	if ( ! wp || ! settings || ! wp.plugins || ! wp.element || ! wp.components || ! wp.data ) {
		return;
	}

	// WordPress 6.6+ exports the slot from wp.editor (wp.editPost's copy is deprecated); 5.0 to 6.5 only from wp.editPost.
	var PluginPostStatusInfo = ( wp.editor && wp.editor.PluginPostStatusInfo ) ||
		( wp.editPost && wp.editPost.PluginPostStatusInfo );

	if ( ! PluginPostStatusInfo || ! wp.plugins.registerPlugin || ! wp.data.withSelect ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var Button = wp.components.Button;
	var postId = parseInt( settings.postId, 10 ) || 0;

	/**
	 * Props of a secondary link button on every supported WordPress version.
	 *
	 * @param {string} key       React key.
	 * @param {string} href      Link URL.
	 * @param {string} className Extra class name.
	 * @return {Object} Button props.
	 */
	function buttonProps( key, href, className ) {
		var props = {
			key: key,
			href: href,
			className: 'wpda-duplicate-button ' + className
		};

		if ( settings.legacyButton ) {
			props.isDefault = true; // WordPress 5.0 to 5.3.
		} else {
			props.variant = 'secondary'; // WordPress 5.8+.
			props.isSecondary = true; // WordPress 5.4 to 5.7.
		}

		return props;
	}

	/**
	 * The "Copy of: <original>" line.
	 *
	 * @return {Object} Element.
	 */
	function originalLine() {
		var original = settings.original;
		var parts = String( settings.copyOfText || '%s' ).split( '%s' );
		var target = original.url ?
			el( 'a', { href: original.url, className: 'wpda-duplicate-original-link' }, original.title ) :
			el( 'strong', null, original.title );

		return el(
			'span',
			{ className: 'wpda-duplicate-original' },
			parts[ 0 ],
			target,
			parts.slice( 1 ).join( '%s' )
		);
	}

	/**
	 * Panel rows of the plugin.
	 *
	 * @param {Object}  props               Props from withSelect().
	 * @param {boolean} props.isNew         Whether the post was never saved (auto-draft).
	 * @param {number}  props.currentPostId ID of the post the editor shows now.
	 * @return {Object|null} Element.
	 */
	function DuplicatePanel( props ) {
		var rows = [];
		var buttons;

		// The editor can switch to another entity (a template or pattern) without reloading the page.
		if ( postId && props.currentPostId && parseInt( props.currentPostId, 10 ) !== postId ) {
			return null;
		}

		// Like the classic editor, the button is shown for saved posts only.
		if ( settings.duplicateUrl && ! props.isNew ) {
			buttons = [ el( Button, buttonProps( 'duplicate', settings.duplicateUrl, 'wpda-duplicate-button-duplicate' ), settings.linkText ) ];
			if ( settings.duplicateEditUrl ) {
				buttons.push( el( Button, buttonProps( 'duplicate-edit', settings.duplicateEditUrl, 'wpda-duplicate-button-edit' ), settings.editLinkText ) );
			}
			rows.push(
				el(
					PluginPostStatusInfo,
					{ key: 'wpda-duplicate-buttons', className: 'wpda-duplicate-panel-row' },
					el( 'div', { className: 'wpda-duplicate-buttons' }, buttons )
				)
			);
		}

		if ( settings.original && settings.original.title ) {
			rows.push(
				el(
					PluginPostStatusInfo,
					{ key: 'wpda-duplicate-original', className: 'wpda-duplicate-panel-row wpda-duplicate-original-row' },
					originalLine()
				)
			);
		}

		return rows.length ? el( Fragment, null, rows ) : null;
	}

	var DuplicatePanelWithData = wp.data.withSelect( function ( select ) {
		var editor = select( 'core/editor' );

		return {
			isNew: editor && editor.isEditedPostNew ? editor.isEditedPostNew() : false,
			currentPostId: editor && editor.getCurrentPostId ? editor.getCurrentPostId() : 0
		};
	} )( DuplicatePanel );

	wp.plugins.registerPlugin( 'wpda-duplicate', {
		render: DuplicatePanelWithData
	} );
}( window.wp, window.wpdaDuplicateEditor ) );
