/**
 * Adams Scroll Animations — admin settings page.
 *
 * Drives the selector-group repeater: add, duplicate, and delete groups, keep
 * field-name indices contiguous, and show/hide the stagger-increment field in
 * step with each group's stagger checkbox.
 *
 * No build step: plain DOM APIs.
 *
 * @package AdamsScrollAnimations
 */
( function () {
	'use strict';

	var container = document.getElementById( 'adams-scroll-groups' );
	var addButton = document.getElementById( 'adams-scroll-add-group' );
	var template = document.getElementById( 'adams-scroll-row-template' );

	if ( ! container || ! addButton || ! template ) {
		return;
	}

	/**
	 * Re-index every group's field names to a contiguous 0..n sequence so
	 * PHP receives a clean array even after deletes/duplicates.
	 */
	function reindex() {
		var groups = container.querySelectorAll( '.adams-scroll-group' );
		Array.prototype.forEach.call( groups, function ( group, index ) {
			group.setAttribute( 'data-index', String( index ) );
			var fields = group.querySelectorAll( '[name^="groups["]' );
			Array.prototype.forEach.call( fields, function ( field ) {
				field.name = field.name.replace( /^groups\[[^\]]*\]/, 'groups[' + index + ']' );
			} );
		} );
	}

	/**
	 * Build a fresh group row from the template, optionally seeded with the
	 * values of an existing row (for Duplicate).
	 *
	 * @param {Element} [source] Group to copy values from.
	 * @return {Element}
	 */
	function buildRow( source ) {
		var html = template.innerHTML.replace( /__INDEX__/g, '0' );
		var wrapper = document.createElement( 'div' );
		wrapper.innerHTML = html.trim();
		var row = wrapper.firstChild;

		if ( source ) {
			copyValues( source, row );
		}

		return row;
	}

	/**
	 * Copy field values from one group row into another (Duplicate).
	 *
	 * @param {Element} from
	 * @param {Element} to
	 */
	function copyValues( from, to ) {
		var fromFields = from.querySelectorAll( 'input, select, textarea' );
		var toFields = to.querySelectorAll( 'input, select, textarea' );

		Array.prototype.forEach.call( fromFields, function ( field, i ) {
			var target = toFields[ i ];
			if ( ! target ) {
				return;
			}
			if ( field.type === 'checkbox' ) {
				target.checked = field.checked;
			} else {
				target.value = field.value;
			}
		} );

		syncStagger( to );
	}

	/**
	 * Show or hide a row's stagger-increment field based on its stagger toggle.
	 *
	 * @param {Element} row
	 */
	function syncStagger( row ) {
		var toggle = row.querySelector( '.adams-scroll-stagger-toggle' );
		var incField = row.querySelector( '.adams-scroll-stagger-increment' );
		if ( ! toggle || ! incField ) {
			return;
		}
		incField.style.display = toggle.checked ? '' : 'none';
	}

	// Event delegation for duplicate / delete / stagger toggle.
	container.addEventListener( 'click', function ( e ) {
		var target = e.target;

		if ( target.classList.contains( 'adams-scroll-delete' ) ) {
			e.preventDefault();
			var groups = container.querySelectorAll( '.adams-scroll-group' );
			// Keep at least one row so there is always something to author.
			if ( groups.length <= 1 ) {
				var only = groups[ 0 ];
				resetRow( only );
			} else {
				var row = target.closest( '.adams-scroll-group' );
				if ( row ) {
					row.parentNode.removeChild( row );
				}
			}
			reindex();
			return;
		}

		if ( target.classList.contains( 'adams-scroll-duplicate' ) ) {
			e.preventDefault();
			var src = target.closest( '.adams-scroll-group' );
			if ( src ) {
				var clone = buildRow( src );
				src.parentNode.insertBefore( clone, src.nextSibling );
				reindex();
			}
			return;
		}
	} );

	container.addEventListener( 'change', function ( e ) {
		if ( e.target.classList.contains( 'adams-scroll-stagger-toggle' ) ) {
			var row = e.target.closest( '.adams-scroll-group' );
			if ( row ) {
				syncStagger( row );
			}
		}
	} );

	/**
	 * Clear every field in a row back to empty/default (used when deleting the
	 * last remaining row).
	 *
	 * @param {Element} row
	 */
	function resetRow( row ) {
		var fields = row.querySelectorAll( 'input, select, textarea' );
		Array.prototype.forEach.call( fields, function ( field ) {
			if ( field.type === 'checkbox' ) {
				field.checked = false;
			} else if ( field.tagName === 'SELECT' ) {
				field.selectedIndex = 0;
			} else {
				field.value = '';
			}
		} );
		syncStagger( row );
	}

	addButton.addEventListener( 'click', function ( e ) {
		e.preventDefault();
		var row = buildRow( null );
		container.appendChild( row );
		reindex();
	} );

	// Initial sync of stagger fields on load.
	Array.prototype.forEach.call(
		container.querySelectorAll( '.adams-scroll-group' ),
		syncStagger
	);
} )();
