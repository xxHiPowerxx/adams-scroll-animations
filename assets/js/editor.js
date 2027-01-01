/**
 * Adams Scroll Animations — editor integration.
 *
 * Two block filters:
 *   1. blocks.registerBlockType — injects the full scroll-animation schema
 *      into every block type's attribute schema.
 *   2. editor.BlockEdit — adds a "Scroll Animation" panel to the inspector
 *      controls of every block, exposing the whole canonical schema (minus
 *      `selectors`, which is meaningless on a block — the block is the target).
 *
 * No build step: uses WP globals directly via wp.element.createElement.
 *
 * @package AdamsScrollAnimations
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var addFilter = wp.hooks.addFilter;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var ToggleControl = wp.components.ToggleControl;
	var SelectControl = wp.components.SelectControl;
	var __ = wp.i18n.__;

	// RangeControl/__experimentalNumberControl availability varies by WP
	// version; fall back to a plain number TextControl when needed.
	var NumberControl =
		wp.components.__experimentalNumberControl ||
		wp.components.TextControl;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;

	var ANIMATION_OPTIONS = [
		{ label: __( 'Fade in', 'adams-scroll-animations' ), value: 'fade-in' },
		{ label: __( 'Slide up', 'adams-scroll-animations' ), value: 'slide-up' },
		{ label: __( 'Slide left', 'adams-scroll-animations' ), value: 'slide-left' },
		{ label: __( 'Slide right', 'adams-scroll-animations' ), value: 'slide-right' }
	];

	var TRIGGER_OPTIONS = [
		{ label: __( 'On scroll into view', 'adams-scroll-animations' ), value: 'scroll' },
		{ label: __( 'On page load (DOM ready)', 'adams-scroll-animations' ), value: 'dom-ready' }
	];

	/**
	 * Coerce a stored value to a non-negative integer (or empty for breakpoint
	 * fields, which allow "unset").
	 *
	 * @param {*} value
	 * @return {number}
	 */
	function toInt( value ) {
		var n = parseInt( value, 10 );
		return isNaN( n ) || n < 0 ? 0 : n;
	}

	/**
	 * Coerce a stored value to an integer percent clamped to 0-100.
	 *
	 * @param {*} value
	 * @return {number}
	 */
	function toPercent( value ) {
		var n = parseInt( value, 10 );
		if ( isNaN( n ) ) {
			return 20;
		}
		return Math.max( 0, Math.min( 100, n ) );
	}

	/**
	 * 1. Inject the attributes into every block type.
	 *
	 * @param {Object} settings Block type settings.
	 * @return {Object} Modified settings.
	 */
	function addScrollAttributes( settings ) {
		if ( ! settings.attributes ) {
			settings.attributes = {};
		}

		settings.attributes = Object.assign( {}, settings.attributes, {
			adamsScrollEnabled: { type: 'boolean', default: false },
			adamsScrollAnimation: { type: 'string', default: 'fade-in' },
			adamsScrollTrigger: { type: 'string', default: 'scroll' },
			adamsScrollDelay: { type: 'number', default: 0 },
			adamsScrollStagger: { type: 'boolean', default: false },
			adamsScrollStaggerIncrement: { type: 'number', default: 100 },
			adamsScrollMinWidth: { type: 'number', default: 0 },
			adamsScrollMaxWidth: { type: 'number', default: 0 },
			adamsScrollTriggerOffset: { type: 'number', default: 20 }
		} );

		return settings;
	}

	addFilter(
		'blocks.registerBlockType',
		'adams-scroll-animations/attributes',
		addScrollAttributes
	);

	/**
	 * 2. Add the inspector panel to every block.
	 */
	var withScrollPanel = createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;

			var enabled = !! attributes.adamsScrollEnabled;

			var controls = [
				el( ToggleControl, {
					key: 'enable',
					label: __( 'Enable scroll animation', 'adams-scroll-animations' ),
					checked: enabled,
					onChange: function ( value ) {
						setAttributes( { adamsScrollEnabled: value } );
					}
				} )
			];

			if ( enabled ) {
				controls.push(
					el( SelectControl, {
						key: 'animation',
						label: __( 'Animation', 'adams-scroll-animations' ),
						value: attributes.adamsScrollAnimation || 'fade-in',
						options: ANIMATION_OPTIONS,
						onChange: function ( value ) {
							setAttributes( { adamsScrollAnimation: value } );
						}
					} ),
					el( SelectControl, {
						key: 'trigger',
						label: __( 'Trigger', 'adams-scroll-animations' ),
						value: attributes.adamsScrollTrigger || 'scroll',
						options: TRIGGER_OPTIONS,
						onChange: function ( value ) {
							setAttributes( { adamsScrollTrigger: value } );
						}
					} ),
					el( NumberControl, {
						key: 'delay',
						label: __( 'Delay (ms)', 'adams-scroll-animations' ),
						value: String( toInt( attributes.adamsScrollDelay ) ),
						min: 0,
						step: 50,
						onChange: function ( value ) {
							setAttributes( { adamsScrollDelay: toInt( value ) } );
						}
					} ),
					el( ToggleControl, {
						key: 'stagger',
						label: __( 'Stagger children', 'adams-scroll-animations' ),
						help: __( 'Cascade this block’s matched elements in, one after another.', 'adams-scroll-animations' ),
						checked: !! attributes.adamsScrollStagger,
						onChange: function ( value ) {
							setAttributes( { adamsScrollStagger: value } );
						}
					} )
				);

				if ( attributes.adamsScrollStagger ) {
					controls.push(
						el( NumberControl, {
							key: 'staggerIncrement',
							label: __( 'Stagger increment (ms)', 'adams-scroll-animations' ),
							value: String( toInt( attributes.adamsScrollStaggerIncrement ) ),
							min: 0,
							step: 25,
							onChange: function ( value ) {
								setAttributes( { adamsScrollStaggerIncrement: toInt( value ) } );
							}
						} )
					);
				}

				controls.push(
					el( NumberControl, {
						key: 'triggerOffset',
						label: __( 'Trigger offset (% up from bottom of viewport)', 'adams-scroll-animations' ),
						help: __( 'How far up from the bottom of the screen the element must scroll before it animates in. Higher values trigger earlier.', 'adams-scroll-animations' ),
						value: String( toPercent( attributes.adamsScrollTriggerOffset ) ),
						min: 0,
						max: 100,
						step: 5,
						onChange: function ( value ) {
							setAttributes( { adamsScrollTriggerOffset: toPercent( value ) } );
						}
					} )
				);

				controls.push(
					el( NumberControl, {
						key: 'minWidth',
						label: __( 'Min width (px, 0 = none)', 'adams-scroll-animations' ),
						value: String( toInt( attributes.adamsScrollMinWidth ) ),
						min: 0,
						step: 1,
						onChange: function ( value ) {
							setAttributes( { adamsScrollMinWidth: toInt( value ) } );
						}
					} ),
					el( NumberControl, {
						key: 'maxWidth',
						label: __( 'Max width (px, 0 = none)', 'adams-scroll-animations' ),
						value: String( toInt( attributes.adamsScrollMaxWidth ) ),
						min: 0,
						step: 1,
						onChange: function ( value ) {
							setAttributes( { adamsScrollMaxWidth: toInt( value ) } );
						}
					} )
				);
			}

			return el(
				Fragment,
				null,
				el( BlockEdit, props ),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{
							title: __( 'Scroll Animation', 'adams-scroll-animations' ),
							initialOpen: false
						},
						controls
					)
				)
			);
		};
	}, 'withScrollPanel' );

	addFilter(
		'editor.BlockEdit',
		'adams-scroll-animations/inspector',
		withScrollPanel
	);
} )( window.wp );
