/**
 * Tinypath: copy field formats and bulk delete confirmation.
 *
 * @package Tinypath
 */
( function () {
	'use strict';

	// The format button cycles through URL, HTML and shortcode.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.tinypath-copy__format' );
		if ( ! button ) {
			return;
		}

		var box = button.closest( '.tinypath-copy' );
		var formats = JSON.parse( box.dataset.formats );
		var index = formats.findIndex( function ( format ) {
			return format.key === box.dataset.current;
		} );
		var next = formats[ ( index + 1 ) % formats.length ];

		box.dataset.current = next.key;
		box.querySelector( '.tinypath-copy__label' ).textContent = next.label;
		box.querySelector( 'input' ).value = next.value;
	} );

	document.addEventListener( 'focusin', function ( event ) {
		if ( event.target.matches( '.tinypath-copy input' ) ) {
			event.target.select();
		}
	} );

	// Ask before links are deleted in bulk.
	var list = document.getElementById( 'tinypath-list' );
	if ( list ) {
		list.addEventListener( 'submit', function ( event ) {
			var submitter = event.submitter;
			if ( ! submitter || ( 'doaction' !== submitter.id && 'doaction2' !== submitter.id ) ) {
				return;
			}

			var select = document.getElementById( 'doaction' === submitter.id ? 'bulk-action-selector-top' : 'bulk-action-selector-bottom' );
			var hasSelection = list.querySelector( 'input[name="links[]"]:checked' );
			// eslint-disable-next-line no-alert
			if ( 'delete' === select.value && hasSelection && ! window.confirm( window.tinypathAdmin.confirmBulk ) ) {
				event.preventDefault();
			}
		} );
	}
} )();
