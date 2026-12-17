/**
 * Duplicate Page or Post: menu duplication helpers (ES5, no build step).
 *
 * - Appearance > Menus: adds a "Duplicate this menu" link for the menu being edited (data: wpdaDuplicateMenus).
 * - Appearance > Duplicate Menu: shows the default name of the selected menu in the name field.
 */
( function ( $ ) {
	'use strict';

	/**
	 * Adds the "Duplicate this menu" link to the menu selection box of nav-menus.php.
	 */
	function addMenuScreenLink() {
		var data = window.wpdaDuplicateMenus;
		var $box = $( '.manage-menus' ).first();
		var $anchor, $link, $wrap;

		if ( ! data || ! data.url || ! $box.length || $box.find( '.wpda-duplicate-menu-action' ).length ) {
			return;
		}

		$link = $( '<a />' ).attr( 'href', data.url ).text( data.text );
		$wrap = $( '<span class="wpda-duplicate-menu-action" />' )
			.css( { display: 'inline-block', marginLeft: '6px', verticalAlign: 'middle' } )
			.append( $link );

		// After "or create a new menu" (several menus) or "Edit your menu below" (one menu).
		$anchor = $box.find( '.add-new-menu-action, .add-edit-menu-action' ).last();
		if ( $anchor.length ) {
			$anchor.after( $wrap );
		} else {
			$box.append( $wrap );
		}
	}

	/**
	 * Keeps the placeholder of the name field in step with the selected menu.
	 */
	function syncDefaultName() {
		var $select = $( '#wpda-duplicate-menu-source' );
		var $name = $( '#wpda-duplicate-menu-name' );

		if ( ! $select.length || ! $name.length ) {
			return;
		}

		$select.on( 'change', function () {
			var name = $select.find( 'option:selected' ).attr( 'data-wpda-default-name' );
			$name.attr( 'placeholder', name || '' );
		} );
	}

	$( function () {
		addMenuScreenLink();
		syncDefaultName();
	} );
}( jQuery ) );
