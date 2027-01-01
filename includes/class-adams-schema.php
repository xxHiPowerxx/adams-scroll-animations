<?php
/**
 * Canonical animation config schema.
 *
 * Single source of truth for the animation config shape, its allowed
 * vocabulary, and its sanitization. Shared by both config surfaces:
 *
 *   1. Block attributes (the Gutenberg inspector panel) — one config per
 *      block, no `selectors` (the block itself is the target).
 *   2. Settings-page selector groups — one config per group, plus a
 *      `selectors` array naming the elements the group animates.
 *
 * Keeping both surfaces on one schema means the frontend has exactly one
 * config shape to interpret, and one sanitizer guards every value that
 * reaches the browser.
 *
 * @package AdamsScrollAnimations
 * @since   1.3.0
 */

namespace AdamsScrollAnimations;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) :
	exit;
endif;

/**
 * Adams_Schema class.
 */
class Adams_Schema {

	/**
	 * Allowed animation types.
	 *
	 * @var string[]
	 */
	const ANIMATIONS = [ 'fade-in', 'slide-up', 'slide-left', 'slide-right' ];

	/**
	 * Allowed trigger modes.
	 *
	 * - scroll:    animate when the element (or the group's first element)
	 *              crosses the viewport threshold.
	 * - dom-ready: animate at DOM ready, no viewport gating.
	 *
	 * @var string[]
	 */
	const TRIGGERS = [ 'scroll', 'dom-ready' ];

	/**
	 * Default config. Every field the frontend reads is represented here so a
	 * partial config (old data, hand-authored, a half-filled settings row)
	 * always resolves to a complete, valid shape.
	 *
	 * `selectors` defaults to an empty array — meaningful only for settings
	 * groups; block configs leave it empty because the block is the target.
	 *
	 * @return array
	 */
	public static function defaults() {
		return [
			'selectors'        => [],
			'animation'        => 'fade-in',
			'trigger'          => 'scroll',
			'delay'            => 0,
			'stagger'          => false,
			'staggerIncrement' => 100,
			'minWidth'         => null,
			'maxWidth'         => null,
			'triggerOffset'    => 20,
		];
	}

	/**
	 * Sanitize an arbitrary config array into the canonical shape.
	 *
	 * Unknown keys are dropped. Missing keys fall back to defaults. Out-of-range
	 * or wrong-type values are coerced or reset to their default. There is
	 * deliberately NO cap on `staggerIncrement` (a locked product decision).
	 *
	 * @param  array $raw Raw config (from block attrs or a stored option).
	 * @return array      Canonical, sanitized config.
	 */
	public static function sanitize( $raw ) {
		$defaults = self::defaults();

		if ( ! is_array( $raw ) ) :
			return $defaults;
		endif;

		$config = $defaults;

		// selectors[] — list of non-empty CSS selector strings.
		if ( isset( $raw['selectors'] ) && is_array( $raw['selectors'] ) ) :
			$config['selectors'] = self::sanitize_selectors( $raw['selectors'] );
		endif;

		// animation — allow-listed.
		if ( isset( $raw['animation'] ) && in_array( $raw['animation'], self::ANIMATIONS, true ) ) :
			$config['animation'] = $raw['animation'];
		endif;

		// trigger — allow-listed.
		if ( isset( $raw['trigger'] ) && in_array( $raw['trigger'], self::TRIGGERS, true ) ) :
			$config['trigger'] = $raw['trigger'];
		endif;

		// delay — non-negative integer ms.
		if ( isset( $raw['delay'] ) ) :
			$config['delay'] = max( 0, intval( $raw['delay'] ) );
		endif;

		// stagger — boolean.
		if ( isset( $raw['stagger'] ) ) :
			$config['stagger'] = (bool) $raw['stagger'];
		endif;

		// staggerIncrement — non-negative integer ms, NO maximum cap.
		if ( isset( $raw['staggerIncrement'] ) ) :
			$config['staggerIncrement'] = max( 0, intval( $raw['staggerIncrement'] ) );
		endif;

		// minWidth / maxWidth — positive integer px, or null when unset.
		$config['minWidth'] = self::sanitize_breakpoint( isset( $raw['minWidth'] ) ? $raw['minWidth'] : null );
		$config['maxWidth'] = self::sanitize_breakpoint( isset( $raw['maxWidth'] ) ? $raw['maxWidth'] : null );

		// triggerOffset — percent (0-100) up from the bottom of the viewport
		// where the scroll trigger fires. 0 = fires right at the bottom edge
		// (old, too-late-to-notice behavior); higher = fires earlier, giving
		// the reveal transition room to play before the element reaches eye
		// level. Defaults to 20.
		if ( isset( $raw['triggerOffset'] ) ) :
			$config['triggerOffset'] = self::sanitize_trigger_offset( $raw['triggerOffset'] );
		endif;

		return $config;
	}

	/**
	 * Sanitize a list of CSS selectors: trim, drop empties, re-index.
	 *
	 * @param  array $selectors Raw selectors.
	 * @return array            Clean selectors.
	 */
	public static function sanitize_selectors( $selectors ) {
		$clean = [];

		foreach ( $selectors as $selector ) :
			if ( ! is_string( $selector ) ) :
				continue;
			endif;

			$selector = trim( $selector );

			if ( '' === $selector ) :
				continue;
			endif;

			$clean[] = $selector;
		endforeach;

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Sanitize a breakpoint value: a positive integer px, or null.
	 *
	 * Zero, negatives, non-numerics, and empty strings all collapse to null
	 * (meaning "no bound on this side").
	 *
	 * @param  mixed $value Raw breakpoint.
	 * @return int|null
	 */
	public static function sanitize_breakpoint( $value ) {
		if ( null === $value || '' === $value ) :
			return null;
		endif;

		$int = intval( $value );

		return $int > 0 ? $int : null;
	}

	/**
	 * Sanitize a trigger offset: an integer percent clamped to 0-100.
	 *
	 * @param  mixed $value Raw trigger offset.
	 * @return int
	 */
	public static function sanitize_trigger_offset( $value ) {
		$int = intval( $value );

		return max( 0, min( 100, $int ) );
	}

	/**
	 * Decide whether a config is "active" — i.e. worth emitting to the
	 * frontend at all. A settings group with no selectors animates nothing,
	 * so it is inert and can be skipped.
	 *
	 * @param  array $config Sanitized config.
	 * @param  bool  $is_group Whether this is a settings group (needs selectors).
	 * @return bool
	 */
	public static function is_active( $config, $is_group ) {
		if ( $is_group ) :
			return ! empty( $config['selectors'] );
		endif;

		return true;
	}
}
