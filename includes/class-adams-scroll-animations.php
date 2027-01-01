<?php
/**
 * Core plugin class.
 *
 * Singleton that wires up asset enqueues and the render_block filter.
 *
 * @package AdamsScrollAnimations
 * @since   1.0.0
 */

namespace AdamsScrollAnimations;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) :
	exit;
endif;

require_once ADAMS_SCROLL_ANIM_PATH . 'includes/class-adams-schema.php';
require_once ADAMS_SCROLL_ANIM_PATH . 'includes/class-adams-settings-store.php';
require_once ADAMS_SCROLL_ANIM_PATH . 'includes/class-adams-blocks.php';
require_once ADAMS_SCROLL_ANIM_PATH . 'includes/class-adams-settings-page.php';

/**
 * Adams_Scroll_Animations class.
 *
 * Registers editor assets (inspector panel + injected attributes),
 * frontend assets (IntersectionObserver + CSS), and delegates the
 * server-side HTML attribute injection to Adams_Blocks.
 */
class Adams_Scroll_Animations {

	/**
	 * Singleton instance.
	 *
	 * @var Adams_Scroll_Animations|null
	 */
	private static $instance = null;

	/**
	 * Block render handler.
	 *
	 * @var Adams_Blocks
	 */
	private $blocks;

	/**
	 * Admin settings page.
	 *
	 * @var Adams_Settings_Page
	 */
	private $settings_page;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return Adams_Scroll_Animations
	 */
	public static function instance() {
		if ( null === self::$instance ) :
			self::$instance = new self();
		endif;

		return self::$instance;
	}

	/**
	 * Constructor. Registers hooks.
	 */
	private function __construct() {
		$this->blocks        = new Adams_Blocks();
		$this->settings_page = new Adams_Settings_Page();

		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );

		$this->blocks->register();
		$this->settings_page->register();
	}

	/**
	 * Cache-bust version string for an asset file.
	 *
	 * Appends the file's last-modified timestamp to the plugin version so any
	 * save to disk immediately invalidates the browser cache. Falls back to
	 * the plugin version alone if the file cannot be found.
	 *
	 * @param  string $file Absolute filesystem path to the asset.
	 * @return string       Version string, e.g. "1.0.0.1711234567".
	 */
	public static function cache_bust_version( $file ) {
		return file_exists( $file )
			? ADAMS_SCROLL_ANIM_VERSION . '.' . strval( filemtime( $file ) )
			: ADAMS_SCROLL_ANIM_VERSION;
	}

	/**
	 * Enqueue the editor script and styles.
	 *
	 * The editor script injects the "Scroll Animation" inspector panel and
	 * the supporting block attributes into every block type.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets() {
		$editor_js  = ADAMS_SCROLL_ANIM_PATH . 'assets/js/editor.js';
		$editor_css = ADAMS_SCROLL_ANIM_PATH . 'assets/css/editor.css';

		wp_enqueue_script(
			'adams-scroll-animations-editor',
			ADAMS_SCROLL_ANIM_URI . 'assets/js/editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-compose', 'wp-hooks', 'wp-i18n' ],
			self::cache_bust_version( $editor_js ),
			true
		);

		wp_enqueue_style(
			'adams-scroll-animations-editor',
			ADAMS_SCROLL_ANIM_URI . 'assets/css/editor.css',
			[],
			self::cache_bust_version( $editor_css )
		);
	}

	/**
	 * Enqueue the frontend script and styles.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets() {
		$frontend_js  = ADAMS_SCROLL_ANIM_PATH . 'assets/js/frontend.js';
		$frontend_css = ADAMS_SCROLL_ANIM_PATH . 'assets/css/frontend.css';

		wp_enqueue_script(
			'adams-scroll-animations-frontend',
			ADAMS_SCROLL_ANIM_URI . 'assets/js/frontend.js',
			[],
			self::cache_bust_version( $frontend_js ),
			true
		);

		wp_localize_script(
			'adams-scroll-animations-frontend',
			'adamsScrollGroups',
			Adams_Settings_Store::get_all_groups()
		);

		wp_enqueue_style(
			'adams-scroll-animations-frontend',
			ADAMS_SCROLL_ANIM_URI . 'assets/css/frontend.css',
			[],
			self::cache_bust_version( $frontend_css )
		);
	}
}
