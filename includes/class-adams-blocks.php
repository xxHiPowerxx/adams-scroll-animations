<?php
/**
 * Block render handling.
 *
 * Reads the scroll-animation attributes off each block and injects a single
 * `data-adams-config` JSON blob (plus the marker `data-adams-scroll`
 * attribute) onto the rendered block's outer HTML element. No save-side
 * modification, so block validation is never affected.
 *
 * Timing and viewport/media gating are owned entirely by the frontend
 * script — the server emits config, the client interprets it. This is what
 * lets block configs participate in the same group-anchored stagger and
 * matchMedia gating model as settings-page groups, off one schema.
 *
 * @package AdamsScrollAnimations
 * @since   1.0.0
 */

namespace AdamsScrollAnimations;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) :
	exit;
endif;

/**
 * Adams_Blocks class.
 */
class Adams_Blocks {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'render_block', [ $this, 'inject_animation_attributes' ], 10, 2 );
	}

	/**
	 * Inject the config blob onto the block's outer element.
	 *
	 * Fires for every rendered block. Returns the markup untouched unless the
	 * block has scroll animation enabled via its attributes.
	 *
	 * @param  string $block_content Rendered block HTML.
	 * @param  array  $block         Parsed block, including its attributes.
	 * @return string                Possibly modified block HTML.
	 */
	public function inject_animation_attributes( $block_content, $block ) {
		// Bail on empty markup or missing attributes.
		if ( empty( $block_content ) || empty( $block['attrs'] ) ) :
			return $block_content;
		endif;

		$attrs = $block['attrs'];

		// Only act when the block opted in.
		if ( empty( $attrs['adamsScrollEnabled'] ) ) :
			return $block_content;
		endif;

		$config = $this->build_config_from_attrs( $attrs );

		return $this->add_config_to_first_tag( $block_content, $config );
	}

	/**
	 * Translate a block's adamsScroll* attributes into a canonical config.
	 *
	 * A block is never a settings group, so `selectors` stays empty — the
	 * block element itself is the animation target.
	 *
	 * @param  array $attrs Block attributes.
	 * @return array        Canonical, sanitized config.
	 */
	private function build_config_from_attrs( $attrs ) {
		$raw = [
			'animation'        => isset( $attrs['adamsScrollAnimation'] ) ? $attrs['adamsScrollAnimation'] : null,
			'trigger'          => isset( $attrs['adamsScrollTrigger'] ) ? $attrs['adamsScrollTrigger'] : null,
			'delay'            => isset( $attrs['adamsScrollDelay'] ) ? $attrs['adamsScrollDelay'] : null,
			'stagger'          => isset( $attrs['adamsScrollStagger'] ) ? $attrs['adamsScrollStagger'] : null,
			'staggerIncrement' => isset( $attrs['adamsScrollStaggerIncrement'] ) ? $attrs['adamsScrollStaggerIncrement'] : null,
			'minWidth'         => isset( $attrs['adamsScrollMinWidth'] ) ? $attrs['adamsScrollMinWidth'] : null,
			'maxWidth'         => isset( $attrs['adamsScrollMaxWidth'] ) ? $attrs['adamsScrollMaxWidth'] : null,
			'triggerOffset'    => isset( $attrs['adamsScrollTriggerOffset'] ) ? $attrs['adamsScrollTriggerOffset'] : null,
		];

		$config = Adams_Schema::sanitize( $raw );

		// `selectors` is meaningless on a block target; drop it from the blob
		// so the emitted JSON stays minimal.
		unset( $config['selectors'] );

		return $config;
	}

	/**
	 * Add the marker attribute and config blob to the first HTML tag.
	 *
	 * Uses a narrowly anchored regex against the first opening tag only, so
	 * nested markup is left untouched. If the markup does not start with a
	 * recognizable tag, the content is returned unchanged.
	 *
	 * @param  string $html   Block HTML.
	 * @param  array  $config Sanitized config.
	 * @return string         Modified HTML.
	 */
	private function add_config_to_first_tag( $html, $config ) {
		$json = wp_json_encode( $config );

		if ( false === $json ) :
			return $html;
		endif;

		// Single-quote the JSON attribute value and HTML-escape the contents so
		// the double quotes inside the JSON do not terminate the attribute.
		$data_attrs = sprintf(
			" data-adams-scroll data-adams-config='%s'",
			esc_attr( $json )
		);

		// Match the very first opening tag (skipping leading whitespace).
		// Captures: (1) opening "<tagname" portion.
		$pattern = '/^(\s*<[a-zA-Z][a-zA-Z0-9-]*)/';

		if ( ! preg_match( $pattern, $html ) ) :
			return $html;
		endif;

		// Insert immediately after the tag name, before any existing
		// attributes or the closing ">".
		return preg_replace( $pattern, '$1' . $data_attrs, $html, 1 );
	}
}
