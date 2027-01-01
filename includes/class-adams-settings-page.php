<?php
/**
 * Admin settings page — selector-group repeater.
 *
 * Registers a top-level "Scroll Animations" admin page where selector groups
 * are created and managed through the UI, no code deploy required. Each group
 * is the canonical schema (animation, trigger, delay, stagger,
 * staggerIncrement, minWidth, maxWidth) plus a list of CSS selectors.
 *
 * Persistence goes through Adams_Settings_Store, which sanitizes every value
 * via Adams_Schema before saving. The page itself only marshals $_POST into
 * the array shape the store expects.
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
 * Adams_Settings_Page class.
 */
class Adams_Settings_Page {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const SLUG = 'adams-scroll-animations';

	/**
	 * Nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'adams_scroll_save_groups';

	/**
	 * Nonce field name.
	 *
	 * @var string
	 */
	const NONCE_NAME = 'adams_scroll_nonce';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Register the admin menu page.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Scroll Animations', 'adams-scroll-animations' ),
			__( 'Scroll Animations', 'adams-scroll-animations' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render_page' ],
			'dashicons-image-rotate',
			81
		);
	}

	/**
	 * Enqueue the settings-page assets, scoped to this page only.
	 *
	 * @param  string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) :
			return;
		endif;

		$js  = ADAMS_SCROLL_ANIM_PATH . 'assets/js/admin-settings.js';
		$css = ADAMS_SCROLL_ANIM_PATH . 'assets/css/admin-settings.css';

		wp_enqueue_script(
			'adams-scroll-admin-settings',
			ADAMS_SCROLL_ANIM_URI . 'assets/js/admin-settings.js',
			[ 'wp-i18n' ],
			Adams_Scroll_Animations::cache_bust_version( $js ),
			true
		);

		wp_localize_script(
			'adams-scroll-admin-settings',
			'adamsScrollAdmin',
			[
				'animations' => Adams_Schema::ANIMATIONS,
				'triggers'   => Adams_Schema::TRIGGERS,
				'defaults'   => Adams_Schema::defaults(),
			]
		);

		wp_enqueue_style(
			'adams-scroll-admin-settings',
			ADAMS_SCROLL_ANIM_URI . 'assets/css/admin-settings.css',
			[],
			Adams_Scroll_Animations::cache_bust_version( $css )
		);
	}

	/**
	 * Handle a settings POST and render the page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) :
			wp_die( esc_html__( 'You do not have permission to access this page.', 'adams-scroll-animations' ) );
		endif;

		$notice = $this->maybe_save();
		$groups = Adams_Settings_Store::get_admin_groups();

		// Always render at least one empty group row to author against.
		if ( empty( $groups ) ) :
			$groups = [ Adams_Schema::defaults() ];
		endif;

		?>
		<div class="wrap adams-scroll-settings">
			<h1><?php esc_html_e( 'Scroll Animations', 'adams-scroll-animations' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Define selector groups: each group animates every element matching its CSS selectors. For animating individual blocks, use the Scroll Animation panel in the block editor instead.', 'adams-scroll-animations' ); ?>
			</p>

			<?php if ( $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<form method="post" id="adams-scroll-form">
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>

				<div id="adams-scroll-groups">
					<?php foreach ( $groups as $index => $group ) : ?>
						<?php $this->render_group_row( $index, $group ); ?>
					<?php endforeach; ?>
				</div>

				<p class="adams-scroll-actions-row">
					<button type="button" class="button" id="adams-scroll-add-group">
						<?php esc_html_e( '+ Add group', 'adams-scroll-animations' ); ?>
					</button>
				</p>

				<?php submit_button( __( 'Save groups', 'adams-scroll-animations' ) ); ?>
			</form>

			<?php $this->render_row_template(); ?>
		</div>
		<?php
	}

	/**
	 * Persist the POSTed groups, if any. Returns a success notice string or ''.
	 *
	 * @return string
	 */
	private function maybe_save() {
		if ( empty( $_POST[ self::NONCE_NAME ] ) ) :
			return '';
		endif;

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) :
			return '';
		endif;

		if ( ! current_user_can( 'manage_options' ) ) :
			return '';
		endif;

		$raw_groups = isset( $_POST['groups'] ) && is_array( $_POST['groups'] )
			? wp_unslash( $_POST['groups'] )
			: [];

		$prepared = [];

		foreach ( $raw_groups as $raw ) :
			$prepared[] = $this->prepare_group_from_post( $raw );
		endforeach;

		Adams_Settings_Store::save_groups( $prepared );

		return __( 'Groups saved.', 'adams-scroll-animations' );
	}

	/**
	 * Shape one POSTed group into the raw array Adams_Schema::sanitize expects.
	 * Selectors arrive as a newline-delimited textarea OR an array of inputs;
	 * support both.
	 *
	 * @param  array $raw Raw POSTed group.
	 * @return array
	 */
	private function prepare_group_from_post( $raw ) {
		$selectors = [];

		if ( isset( $raw['selectors'] ) ) :
			if ( is_array( $raw['selectors'] ) ) :
				$selectors = $raw['selectors'];
			else :
				// Newline-delimited textarea.
				$selectors = preg_split( '/[\r\n]+/', (string) $raw['selectors'] );
			endif;
		endif;

		return [
			'selectors'        => $selectors,
			'animation'        => isset( $raw['animation'] ) ? $raw['animation'] : 'fade-in',
			'trigger'          => isset( $raw['trigger'] ) ? $raw['trigger'] : 'scroll',
			'delay'            => isset( $raw['delay'] ) ? $raw['delay'] : 0,
			'stagger'          => ! empty( $raw['stagger'] ),
			'staggerIncrement' => isset( $raw['staggerIncrement'] ) ? $raw['staggerIncrement'] : 100,
			'minWidth'         => isset( $raw['minWidth'] ) ? $raw['minWidth'] : null,
			'maxWidth'         => isset( $raw['maxWidth'] ) ? $raw['maxWidth'] : null,
			'triggerOffset'    => isset( $raw['triggerOffset'] ) ? $raw['triggerOffset'] : 20,
		];
	}

	/**
	 * Render one group row.
	 *
	 * @param  int   $index Row index (used to namespace field names).
	 * @param  array $group Canonical group config.
	 * @return void
	 */
	private function render_group_row( $index, $group ) {
		$group       = wp_parse_args( $group, Adams_Schema::defaults() );
		$selectors   = implode( "\n", (array) $group['selectors'] );
		$name        = 'groups[' . intval( $index ) . ']';
		$min         = null === $group['minWidth'] ? '' : intval( $group['minWidth'] );
		$max         = null === $group['maxWidth'] ? '' : intval( $group['maxWidth'] );
		$stagger_on  = ! empty( $group['stagger'] );
		?>
		<div class="adams-scroll-group" data-index="<?php echo intval( $index ); ?>">
			<div class="adams-scroll-group-header">
				<span class="adams-scroll-group-title"><?php esc_html_e( 'Selector group', 'adams-scroll-animations' ); ?></span>
				<span class="adams-scroll-group-buttons">
					<button type="button" class="button-link adams-scroll-duplicate"><?php esc_html_e( 'Duplicate', 'adams-scroll-animations' ); ?></button>
					<button type="button" class="button-link adams-scroll-delete"><?php esc_html_e( 'Delete', 'adams-scroll-animations' ); ?></button>
				</span>
			</div>

			<div class="adams-scroll-field">
				<label><?php esc_html_e( 'CSS selectors (one per line)', 'adams-scroll-animations' ); ?></label>
				<textarea name="<?php echo esc_attr( $name ); ?>[selectors]" rows="3" class="large-text code" placeholder=".my-card, .another-selector"><?php echo esc_textarea( $selectors ); ?></textarea>
			</div>

			<div class="adams-scroll-field-grid">
				<div class="adams-scroll-field">
					<label><?php esc_html_e( 'Animation', 'adams-scroll-animations' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[animation]">
						<?php foreach ( Adams_Schema::ANIMATIONS as $anim ) : ?>
							<option value="<?php echo esc_attr( $anim ); ?>" <?php selected( $group['animation'], $anim ); ?>><?php echo esc_html( $anim ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="adams-scroll-field">
					<label><?php esc_html_e( 'Trigger', 'adams-scroll-animations' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[trigger]">
						<?php foreach ( Adams_Schema::TRIGGERS as $trig ) : ?>
							<option value="<?php echo esc_attr( $trig ); ?>" <?php selected( $group['trigger'], $trig ); ?>><?php echo esc_html( $trig ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="adams-scroll-field">
					<label><?php esc_html_e( 'Delay (ms)', 'adams-scroll-animations' ); ?></label>
					<input type="number" min="0" step="50" name="<?php echo esc_attr( $name ); ?>[delay]" value="<?php echo esc_attr( intval( $group['delay'] ) ); ?>" />
				</div>

				<div class="adams-scroll-field adams-scroll-field-checkbox">
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[stagger]" value="1" <?php checked( $stagger_on ); ?> class="adams-scroll-stagger-toggle" />
						<?php esc_html_e( 'Stagger', 'adams-scroll-animations' ); ?>
					</label>
				</div>

				<div class="adams-scroll-field adams-scroll-stagger-increment" <?php echo $stagger_on ? '' : 'style="display:none;"'; ?>>
					<label><?php esc_html_e( 'Stagger increment (ms)', 'adams-scroll-animations' ); ?></label>
					<input type="number" min="0" step="25" name="<?php echo esc_attr( $name ); ?>[staggerIncrement]" value="<?php echo esc_attr( intval( $group['staggerIncrement'] ) ); ?>" />
				</div>

				<div class="adams-scroll-field">
					<label><?php esc_html_e( 'Min width (px)', 'adams-scroll-animations' ); ?></label>
					<input type="number" min="0" step="1" name="<?php echo esc_attr( $name ); ?>[minWidth]" value="<?php echo esc_attr( $min ); ?>" placeholder="<?php esc_attr_e( 'none', 'adams-scroll-animations' ); ?>" />
				</div>

				<div class="adams-scroll-field">
					<label><?php esc_html_e( 'Max width (px)', 'adams-scroll-animations' ); ?></label>
					<input type="number" min="0" step="1" name="<?php echo esc_attr( $name ); ?>[maxWidth]" value="<?php echo esc_attr( $max ); ?>" placeholder="<?php esc_attr_e( 'none', 'adams-scroll-animations' ); ?>" />
				</div>

				<div class="adams-scroll-field">
					<label><?php esc_html_e( 'Trigger offset (% up from bottom)', 'adams-scroll-animations' ); ?></label>
					<input type="number" min="0" max="100" step="5" name="<?php echo esc_attr( $name ); ?>[triggerOffset]" value="<?php echo esc_attr( intval( $group['triggerOffset'] ) ); ?>" />
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a hidden template row used by the JS "Add group" / "Duplicate"
	 * buttons. Field names use the placeholder __INDEX__ which JS rewrites to
	 * a real numeric index on insertion.
	 *
	 * @return void
	 */
	private function render_row_template() {
		echo '<script type="text/html" id="adams-scroll-row-template">';
		$this->render_group_row( '__INDEX__', Adams_Schema::defaults() );
		echo '</script>';
	}
}
