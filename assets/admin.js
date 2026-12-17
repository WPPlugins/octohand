/* Octohand admin: copy buttons, app tabs, confirm before destructive actions. */
( function () {
	'use strict';

	var strings = window.octohandAdmin || { copy: 'Copy', copied: 'Copied', sure: 'Are you sure?' };

	document.addEventListener( 'click', function ( event ) {
		var copy = event.target.closest( '[data-octohand-copy]' );
		if ( copy ) {
			var source = document.getElementById( copy.getAttribute( 'data-octohand-copy' ) );
			if ( source && navigator.clipboard ) {
				navigator.clipboard.writeText( source.textContent ).then( function () {
					copy.textContent = strings.copied;
					setTimeout( function () {
						copy.textContent = strings.copy;
					}, 1500 );
				} );
			} else if ( source ) {
				var range = document.createRange();
				range.selectNodeContents( source );
				window.getSelection().removeAllRanges();
				window.getSelection().addRange( range );
			}
			return;
		}

		var tab = event.target.closest( '[data-octohand-tab]' );
		if ( tab ) {
			var box = tab.closest( '[data-octohand-tabs]' );
			var key = tab.getAttribute( 'data-octohand-tab' );
			box.querySelectorAll( '[data-octohand-tab]' ).forEach( function ( el ) {
				var active = el === tab;
				el.classList.toggle( 'is-active', active );
				el.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			} );
			box.querySelectorAll( '[data-octohand-panel]' ).forEach( function ( el ) {
				el.classList.toggle( 'is-active', el.getAttribute( 'data-octohand-panel' ) === key );
			} );
			return;
		}

		// A click on a group's on/off switch should not also open or close the group.
		if ( event.target.closest( '.octohand-switch' ) && event.target.closest( 'summary' ) ) {
			if ( 'INPUT' !== event.target.tagName ) {
				event.preventDefault();
				event.target.closest( '.octohand-switch' ).querySelector( 'input' ).click();
			}
			event.stopPropagation();
		}
	} );

	document.addEventListener( 'submit', function ( event ) {
		var button = event.submitter || event.target.querySelector( '[data-octohand-confirm]' );
		if ( button && button.hasAttribute( 'data-octohand-confirm' ) && ! window.confirm( strings.sure ) ) {
			event.preventDefault();
		}
	} );
}() );
