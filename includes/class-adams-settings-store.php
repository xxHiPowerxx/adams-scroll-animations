<?php
/**
 * Settings store for admin-configured selector groups.
 *
 * Wraps the single `wp_option` that holds the repeater of selector groups
 * created through the settings page. Every read returns canonical,
 * sanitized configs (via Adams_Schema) so consumers never see raw data.
 *
 * The legacy `adams_scroll_selector_groups` PHP filter still works and is
 * merged in on read, so code-defined groups (e.g. a consuming site's
 * developer config file) and admin-defined groups coexist. Admin groups
 * are appended after filter groups.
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
 * Adams_Settings_Store class.
 */
class Adams_Settings_Store {

	/**
	 * Option name holding the admin-defined groups.
	 *
	 * @var string
	 */
	const OPTION = 'adams_scroll_groups';

	/**
	 * Get the admin-defined groups, sanitized.
	 *
	 * @return array[] List of canonical group configs.
	 */
	public static function get_admin_groups() {
		$stored = get_option( self::OPTION, [] );

		if ( ! is_array( $stored ) ) :
			return [];
		endif;

		$groups = [];

		foreach ( $stored as $raw ) :
			$config = Adams_Schema::sanitize( $raw );

			// A group with no selectors animates nothing — drop it.
			if ( ! Adams_Schema::is_active( $config, true ) ) :
				continue;
			endif;

			$groups[] = $config;
		endforeach;

		return $groups;
	}

	/**
	 * Get every selector group destined for the frontend: legacy filter
	 * groups first, then admin-defined groups.
	 *
	 * Legacy filter groups use the old flat shape (selector/animation/delay/
	 * staggerIncrement). They are normalized into the canonical schema here so
	 * the frontend sees one shape only.
	 *
	 * @return array[] List of canonical group configs.
	 */
	public static function get_all_groups() {
		$groups = [];

		// 1. Legacy code-defined groups via the filter (back-compat).
		$filter_groups = apply_filters( 'adams_scroll_selector_groups', [] );

		if ( is_array( $filter_groups ) ) :
			foreach ( $filter_groups as $legacy ) :
				$normalized = self::normalize_legacy_group( $legacy );

				if ( null === $normalized ) :
					continue;
				endif;

				$groups[] = $normalized;
			endforeach;
		endif;

		// 2. Admin-defined groups.
		$groups = array_merge( $groups, self::get_admin_groups() );

		return $groups;
	}

	/**
	 * Normalize a legacy filter group (flat shape with a single `selector`
	 * string) into the canonical schema. Returns null if it has no selector.
	 *
	 * @param  array $legacy Legacy group.
	 * @return array|null
	 */
	private static function normalize_legacy_group( $legacy ) {
		if ( ! is_array( $legacy ) || empty( $legacy['selector'] ) ) :
			return null;
		endif;

		$raw = [
			'selectors'        => [ $legacy['selector'] ],
			'animation'        => isset( $legacy['animation'] ) ? $legacy['animation'] : 'fade-in',
			'delay'            => isset( $legacy['delay'] ) ? $legacy['delay'] : 0,
			'staggerIncrement' => isset( $legacy['staggerIncrement'] ) ? $legacy['staggerIncrement'] : 0,
			// Legacy groups stagger only when a positive increment was set.
			'stagger'          => isset( $legacy['staggerIncrement'] ) && intval( $legacy['staggerIncrement'] ) > 0,
			'trigger'          => 'scroll',
		];

		return Adams_Schema::sanitize( $raw );
	}

	/**
	 * Persist a set of groups. Each entry is sanitized before saving; inert
	 * (selectorless) groups are dropped so the store never accumulates noise.
	 *
	 * @param  array $groups Raw groups (e.g. from $_POST).
	 * @return bool          Whether the option was updated.
	 */
	public static function save_groups( $groups ) {
		$clean = [];

		if ( is_array( $groups ) ) :
			foreach ( $groups as $raw ) :
				$config = Adams_Schema::sanitize( $raw );

				if ( ! Adams_Schema::is_active( $config, true ) ) :
					continue;
				endif;

				$clean[] = $config;
			endforeach;
		endif;

		return update_option( self::OPTION, array_values( $clean ) );
	}
}
