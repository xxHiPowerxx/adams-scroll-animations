<?php
/**
 * Plugin Name: Adams Scroll Animations
 * Plugin URI:  https://github.com/xxHiPowerxx
 * Description: Let any Gutenberg block opt into a scroll-triggered entrance animation. Adds a "Scroll Animation" panel to the block inspector; the frontend fires the animation when the block scrolls into view. Zero dependencies, portable across sites.
 * Version:     1.3.2
 * Author:      Ricky Adams
 * Author URI:  https://rickyradams.com
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: adams-scroll-animations
 * Domain Path: /languages
 *
 * @package AdamsScrollAnimations
 */

namespace AdamsScrollAnimations;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) :
	die;
endif;

// Define plugin constants.
define( 'ADAMS_SCROLL_ANIM_VERSION',  '1.3.2' );
define( 'ADAMS_SCROLL_ANIM_PATH',     plugin_dir_path( __FILE__ ) );
define( 'ADAMS_SCROLL_ANIM_URI',      plugin_dir_url( __FILE__ ) );
define( 'ADAMS_SCROLL_ANIM_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Load the plugin.
 */
require_once ADAMS_SCROLL_ANIM_PATH . 'includes/class-adams-scroll-animations.php';

/**
 * Bootstrap the plugin on plugins_loaded.
 *
 * @return void
 */
function init() {
	Adams_Scroll_Animations::instance();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\init' );
