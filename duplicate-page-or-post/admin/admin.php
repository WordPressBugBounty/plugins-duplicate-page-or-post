<?php
/**
 * Admin panel: plugin menu, settings page and the wpdevart pages.
 *
 * The class name, its public methods and the hooks registered in admin_filters() are unchanged since
 * 1.6.7, so code that calls remove_filter() on them keeps working. Duplicating itself lives in
 * WPDA_Duplicate_Engine and WPDA_Duplicate_Links; the old methods here are thin wrappers.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin panel of Duplicate Page or Post.
 */
class wpda_duplicate_post_admin_panel {

	/**
	 * Default address of the Premium add-on's page (filter: wpda_duplicate_premium_url).
	 */
	const PREMIUM_URL = 'https://wpdevart.com/wordpress-duplicate-page-plugin-easily-clone-posts-and-pages/';

	/**
	 * Admin menu icon: a 20x20 SVG (a page with a "+" badge), base64 encoded, so WordPress paints it in the colors
	 * of the admin color scheme, like its own menu icons. Only fill colors are used for that reason. Source:
	 * <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="20" height="20">
	 * <path fill="#a7aaad" fill-rule="evenodd" d="M4.6 1.5h6.6l4.3 4.3V10a5.6 5.6 0 0 0-1.7-.3V6.6h-3.1a.9.9 0 0 1-.9-.9V3.2H4.6c-.5 0-.9.4-.9.9v12.3c0 .5.4.9.9.9h4.8c.3.6.6 1.2 1 1.7H4.6A2.6 2.6 0 0 1 2 16.4V4.1a2.6 2.6 0 0 1 2.6-2.6zm9.2 9.3a4.6 4.6 0 1 1 0 9.2 4.6 4.6 0 0 1 0-9.2zm-.8 1.9v1.9h-1.9v1.6H13v1.9h1.6v-1.9h1.9v-1.6h-1.9v-1.9z"/></svg>
	 */
	const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCIgd2lkdGg9IjIwIiBoZWlnaHQ9IjIwIj48cGF0aCBmaWxsPSIjYTdhYWFkIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiIGQ9Ik00LjYgMS41aDYuNmw0LjMgNC4zVjEwYTUuNiA1LjYgMCAwIDAtMS43LS4zVjYuNmgtMy4xYS45LjkgMCAwIDEtLjktLjlWMy4ySDQuNmMtLjUgMC0uOS40LS45Ljl2MTIuM2MwIC41LjQuOS45LjloNC44Yy4zLjYuNiAxLjIgMSAxLjdINC42QTIuNiAyLjYgMCAwIDEgMiAxNi40VjQuMWEyLjYgMi42IDAgMCAxIDIuNi0yLjZ6bTkuMiA5LjNhNC42IDQuNiAwIDEgMSAwIDkuMiA0LjYgNC42IDAgMCAxIDAtOS4yem0tLjggMS45djEuOWgtMS45djEuNkgxM3YxLjloMS42di0xLjloMS45di0xLjZoLTEuOXYtMS45eiIvPjwvc3ZnPg==';

	/**
	 * Current settings (kept for backward compatibility; see WPDA_Duplicate_Settings).
	 *
	 * @var array
	 */
	private $parametrs;

	/**
	 * Whether the settings page being printed shows the locked "(pro)" rows (Premium not active).
	 *
	 * @var bool
	 */
	private $pro_locked = false;

	/**
	 * Built-in settings tabs: slug => method that prints the tab.
	 *
	 * @var array
	 */
	private $tab_renderers = array(
		'general'      => 'render_general_tab',
		'post_types'   => 'render_post_types_tab',
		'what_to_copy' => 'render_what_to_copy_tab',
		'permissions'  => 'render_permissions_tab',
		'display'      => 'render_display_tab',
		'tools'        => 'render_tools_tab',
	);

	/**
	 * Sets up the admin panel.
	 */
	public function __construct() {
		$this->initial_standart_parametrs();
		$this->admin_filters();
	}

	/*###################### Admin filters function ##################*/

	/**
	 * Registers the admin hooks (same hooks and callbacks as 1.6.7).
	 */
	private function admin_filters() {
		// Admin menu.
		add_action( 'admin_menu', array( $this, 'create_admin_menu' ) );
		// Saving the settings.
		add_action( 'wp_ajax_wpdevart_duplicate_post_parametrs_save_in_db', array( $this, 'save_in_db' ) );
		// "Duplicate" link in the post and page lists.
		add_filter( 'post_row_actions', array( $this, 'duplicate_post_page_link' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'duplicate_post_page_link' ), 10, 2 );
		// The duplicate request.
		add_action( 'admin_action_wpdevart_duplicate_post_page', array( $this, 'duplicate_post_or_page' ) );
		// "Settings" link on the Plugins screen.
		add_filter( 'plugin_action_links_' . plugin_basename( WPDA_DUPLICATE_POST_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/*###################### URL function ##################*/

	/**
	 * Adds the Duplicate row actions (wrapper kept for backward compatibility).
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post of the row.
	 * @return array
	 */
	public function duplicate_post_page_link( $actions, $post ) {
		return WPDA_Duplicate_Links::instance()->filter_row_actions( $actions, $post );
	}

	/**
	 * Handles admin.php?action=wpdevart_duplicate_post_page (wrapper kept for backward compatibility).
	 */
	public function duplicate_post_or_page() {
		WPDA_Duplicate_Links::instance()->handle_duplicate_request();
	}

	/**
	 * Adds a "Settings" link to the plugin row on the Plugins screen.
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$links = (array) $links;
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift(
				$links,
				sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( admin_url( 'admin.php?page=wpda_duplicate_post_menu' ) ),
					esc_html__( 'Settings', 'duplicate-page-or-post' )
				)
			);
		}
		if ( $this->show_premium_upsell() ) {
			$links['wpda_duplicate_go_premium'] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="wpda-duplicate-go-premium"><strong>%2$s</strong><span class="screen-reader-text"> %3$s</span></a>',
				esc_url( $this->get_premium_url() ),
				esc_html__( 'Go Premium', 'duplicate-page-or-post' ),
				esc_html__( '(opens in a new tab)', 'duplicate-page-or-post' )
			);
		}

		return $links;
	}

	/**
	 * Whether to present the Premium add-on: only while it is not active. Then the plugin shows the Upgrade box
	 * of the banner, the locked "(pro)" settings rows, the locked previews of the Premium pages and the
	 * "Go Premium" link on the Plugins screen.
	 *
	 * @return bool
	 */
	private function show_premium_upsell() {
		/**
		 * Filters whether the plugin presents Duplicate Page or Post Premium (API level 2: Upgrade box of the
		 * banner, locked "(pro)" settings rows and preview pages, "Go Premium" link on the Plugins screen).
		 * When false, the settings page fires wpda_duplicate_settings_slot instead of printing locked rows.
		 *
		 * @param bool $show Default: true unless Duplicate Page or Post Premium is active.
		 */
		return (bool) apply_filters( 'wpda_duplicate_show_premium_upsell', ! defined( 'WPDA_DUPLICATE_PREMIUM_VERSION' ) );
	}

	/**
	 * Loads the class of the "Pro look" (banner, locked rows and page previews) when it is first needed.
	 */
	private function load_pro_preview() {
		if ( ! class_exists( 'WPDA_Duplicate_Pro_Preview', false ) ) {
			require_once wpda_duplicate_post_plugin_path . 'admin/class-wpda-duplicate-pro-preview.php';
		}
	}

	/**
	 * Address of the Premium add-on's page.
	 *
	 * @return string
	 */
	private function get_premium_url() {
		/**
		 * Filters the address of the Premium add-on's page.
		 *
		 * @param string $url Address.
		 */
		$url = apply_filters( 'wpda_duplicate_premium_url', self::PREMIUM_URL );

		return ( is_string( $url ) && '' !== $url ) ? $url : self::PREMIUM_URL;
	}

	/*###################### Admin menu ##################*/

	/**
	 * Adds the plugin menu and its pages.
	 */
	public function create_admin_menu() {
		global $submenu;

		$main_page           = add_menu_page( esc_html__( 'Duplicate Post', 'duplicate-page-or-post' ), esc_html__( 'Duplicate Post', 'duplicate-page-or-post' ), 'manage_options', 'wpda_duplicate_post_menu', array( $this, 'options_page' ), self::MENU_ICON );
		add_submenu_page( 'wpda_duplicate_post_menu', esc_html__( 'Duplicate Post', 'duplicate-page-or-post' ), esc_html__( 'Duplicate Post', 'duplicate-page-or-post' ), 'manage_options', 'wpda_duplicate_post_menu', array( $this, 'options_page' ) );
		// Premium pages as locked previews (Premium not active). Premium adds its real pages with the same slugs.
		if ( $this->show_premium_upsell() ) {
			$this->load_pro_preview();
			foreach ( WPDA_Duplicate_Pro_Preview::get_pages() as $slug => $title ) {
				$preview_page = add_submenu_page( 'wpda_duplicate_post_menu', $title, esc_html( $title ) . ' <span style="color:#7052fb;font-weight:600;">' . esc_html__( '(pro)', 'duplicate-page-or-post' ) . '</span>', 'manage_options', $slug, array( $this, 'pro_preview_page' ) );
				if ( $preview_page ) {
					add_action( 'admin_print_styles-' . $preview_page, array( $this, 'pro_preview_style_js' ) );
				}
			}
		}
		$featured_page       = add_submenu_page( 'wpda_duplicate_post_menu', esc_html__( 'Featured Plugins', 'duplicate-page-or-post' ), esc_html__( 'Featured Plugins', 'duplicate-page-or-post' ), 'manage_options', 'wpda_duplicate_post_feature_plugin', array( $this, 'featured_plugins' ) );
		$featured_theme_page = add_submenu_page( 'wpda_duplicate_post_menu', esc_html__( 'Featured Themes', 'duplicate-page-or-post' ), esc_html__( 'Featured Themes', 'duplicate-page-or-post' ), 'manage_options', 'wpda_duplicate_post_feature_theme', array( $this, 'featured_themes' ) );
		$hire_expert         = add_submenu_page( 'wpda_duplicate_post_menu', esc_html__( 'Hire an Expert', 'duplicate-page-or-post' ), '<span style="color:#00ff66" >' . esc_html__( 'Hire an Expert', 'duplicate-page-or-post' ) . '</span>', 'manage_options', 'wpda_duplicate_post_hire_expert', array( $this, 'hire_expert' ) );

		// Page styles and scripts.
		add_action( 'admin_print_styles-' . $main_page, array( $this, 'create_option_page_style_js' ) );
		add_action( 'admin_print_styles-' . $featured_page, array( $this, 'featured_plugins_js_css' ) );
		add_action( 'admin_print_styles-' . $featured_theme_page, array( $this, 'featured_themes_js_css' ) );
		add_action( 'admin_print_styles-' . $hire_expert, array( $this, 'hire_expert_js_css' ) );

		// "Support or Any Ideas?" opens the wordpress.org support forum.
		if ( isset( $submenu['wpda_duplicate_post_menu'] ) ) {
			add_submenu_page( 'wpda_duplicate_post_menu', esc_html__( 'Support or Any Ideas?', 'duplicate-page-or-post' ), '<span style="color:#00ff66" >' . esc_html__( 'Support or Any Ideas?', 'duplicate-page-or-post' ) . '</span>', 'manage_options', 'wpdevart_comingsoon_any_ideas', array( $this, 'any_ideas' ), 155 );
			$count_pages = count( $submenu['wpda_duplicate_post_menu'] ) - 1;
			$submenu['wpda_duplicate_post_menu'][ $count_pages ][2] = wpdevart_duplicate_post_support_url; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- points the menu item to the support forum (since 1.6.7).
		}
	}

	/**
	 * Fallback for admin.php?page=wpdevart_comingsoon_any_ideas (the menu item itself links to the forum).
	 */
	public function any_ideas() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Support or Any Ideas?', 'duplicate-page-or-post' ); ?></h1>
			<p><a href="<?php echo esc_url( wpdevart_duplicate_post_support_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wpdevart_duplicate_post_support_url ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Prints the locked preview of a Premium page (menu items "… (pro)", only while Premium is not active).
	 */
	public function pro_preview_page() {
		global $plugin_page;

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->load_pro_preview();
		WPDA_Duplicate_Pro_Preview::render_page( (string) $plugin_page, $this->get_premium_url() );
	}

	/**
	 * Styles and script of the Premium page previews.
	 */
	public function pro_preview_style_js() {
		wp_enqueue_style( 'wpdevart_duplicate_post_admin_menu_css', wpda_duplicate_post_plugin_url . 'admin/css/duplicate_post_menu.css', array(), $this->asset_version( 'admin/css/duplicate_post_menu.css' ) );
		wp_enqueue_style( 'wpda_duplicate_pro_preview_css', wpda_duplicate_post_plugin_url . 'admin/css/wpda-duplicate-pro-preview.css', array( 'wpdevart_duplicate_post_admin_menu_css' ), $this->asset_version( 'admin/css/wpda-duplicate-pro-preview.css' ) );
		$this->enqueue_pro_lock_script();
	}

	/**
	 * Script that shows the "Pro version" alert when a locked "(pro)" control is used.
	 */
	private function enqueue_pro_lock_script() {
		$this->load_pro_preview();
		wp_enqueue_script( 'wpda_duplicate_pro_lock', wpda_duplicate_post_plugin_url . 'admin/js/wpda-duplicate-pro-lock.js', array(), $this->asset_version( 'admin/js/wpda-duplicate-pro-lock.js' ), true );
		wp_localize_script(
			'wpda_duplicate_pro_lock',
			'wpdaDuplicateProLock',
			array(
				'alert' => WPDA_Duplicate_Pro_Preview::get_alert_text(),
			)
		);
	}

	/*###################### Standard parameters function ##################*/

	/**
	 * Loads the current settings into $this->parametrs.
	 */
	private function initial_standart_parametrs() {
		$this->parametrs = WPDA_Duplicate_Settings::get_all();
	}

	/*###################### Database function ##################*/

	/**
	 * AJAX: saves the settings. Prints 1 on success.
	 */
	public function save_in_db() {
		if ( false === check_ajax_referer( 'wpdevart_duplicate_post_save_paramas_nonce', 'wpdevart_duplicate_post_save_paramas_nonce', false ) ) {
			wp_die( esc_html__( 'Security error.', 'duplicate-page-or-post' ), '', array( 'response' => 403 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Security error.', 'duplicate-page-or-post' ), '', array( 'response' => 403 ) );
		}

		// Every key is whitelisted and sanitized by WPDA_Duplicate_Settings::save().
		$input = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		WPDA_Duplicate_Settings::save( $input );
		$this->initial_standart_parametrs();

		wp_die( '1' );
	}

	/**
	 * Styles and scripts of the settings page.
	 */
	public function create_option_page_style_js() {
		wp_enqueue_style( 'wpdevart_duplicate_post_admin_menu_css', wpda_duplicate_post_plugin_url . 'admin/css/duplicate_post_menu.css', array(), $this->asset_version( 'admin/css/duplicate_post_menu.css' ) );
		wp_enqueue_script( 'wpdevart_duplicate_post_admin_menu_js', wpda_duplicate_post_plugin_url . 'admin/js/duplicate_post_menu.js', array( 'jquery' ), $this->asset_version( 'admin/js/duplicate_post_menu.js' ), true );
		wp_localize_script(
			'wpdevart_duplicate_post_admin_menu_js',
			'wpdevart_js_object',
			array(
				'ajax_url'    => admin_url( 'admin-ajax.php' ),
				'error_text'  => __( 'The settings were not saved. Please reload the page and try again.', 'duplicate-page-or-post' ),
				'saving_text' => __( 'Saving…', 'duplicate-page-or-post' ),
				'saved_text'  => __( 'Settings saved.', 'duplicate-page-or-post' ),
			)
		);
		if ( $this->show_premium_upsell() ) {
			$this->enqueue_pro_lock_script();
		}
	}

	/**
	 * Styles of the Featured Plugins page.
	 */
	public function featured_plugins_js_css() {
		wp_enqueue_style( 'wpda_duplicate_post_featured_page_css', wpda_duplicate_post_plugin_url . 'admin/css/featured_plugins_css.css', array(), $this->asset_version( 'admin/css/featured_plugins_css.css' ) );
	}

	/**
	 * Styles of the Featured Themes page.
	 */
	public function featured_themes_js_css() {
		wp_enqueue_style( 'wpda_duplicate_post_featured_themes_page_css', wpda_duplicate_post_plugin_url . 'admin/css/featured_themes_css.css', array(), $this->asset_version( 'admin/css/featured_themes_css.css' ) );
	}

	/**
	 * Styles of the Hire an Expert page.
	 */
	public function hire_expert_js_css() {
		wp_enqueue_style( 'wpda_duplicate_post_hire_expert_css', wpda_duplicate_post_plugin_url . 'admin/css/hire_expert.css', array(), $this->asset_version( 'admin/css/hire_expert.css' ) );
	}

	/**
	 * Cache-busting version of a plugin file (its modification time).
	 *
	 * @param string $file Path relative to the plugin folder.
	 * @return string
	 */
	private function asset_version( $file ) {
		$path = wpda_duplicate_post_plugin_path . $file;

		return file_exists( $path ) ? (string) filemtime( $path ) : '1.6.8';
	}

	/*###################### Options page function ##################*/

	/**
	 * Settings page: one form with tabs, saved through AJAX by a single Save button.
	 */
	public function options_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->initial_standart_parametrs();
		$this->load_pro_preview();

		$this->pro_locked = $this->show_premium_upsell();
		$tabs             = $this->get_settings_tabs();
		$active           = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects the visible tab.
		if ( ! isset( $tabs[ $active ] ) ) {
			reset( $tabs );
			$active = (string) key( $tabs );
		}
		?>
		<div class="wrap wpda_duplicate_settings_wrap">
			<?php WPDA_Duplicate_Pro_Preview::render_banner( $this->pro_locked, $this->get_premium_url() ); ?>
			<h1><?php esc_html_e( 'Duplicate Page or Post', 'duplicate-page-or-post' ); ?></h1>
			<nav class="nav-tab-wrapper wp-clearfix wpda_duplicate_tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'duplicate-page-or-post' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<?php $slug = (string) $slug; ?>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wpda_duplicate_post_menu', 'tab' => $slug ), admin_url( 'admin.php' ) ) ); ?>" class="nav-tab<?php echo $slug === $active ? ' nav-tab-active' : ''; ?>" data-tab="<?php echo esc_attr( $slug ); ?>"<?php echo $slug === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<form id="wpda_duplicate_settings_form" class="wpda_duplicate_settings_form" method="post" novalidate="novalidate" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
				<input type="hidden" name="action" value="wpdevart_duplicate_post_parametrs_save_in_db">
				<?php wp_nonce_field( 'wpdevart_duplicate_post_save_paramas_nonce', 'wpdevart_duplicate_post_save_paramas_nonce', false ); ?>
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<?php $slug = (string) $slug; ?>
					<div id="wpda-tab-<?php echo esc_attr( $slug ); ?>" class="wpda_duplicate_tab<?php echo $slug === $active ? ' wpda_duplicate_tab_active' : ''; ?>" data-tab="<?php echo esc_attr( $slug ); ?>">
						<?php
						if ( isset( $this->tab_renderers[ $slug ] ) ) {
							$renderer = $this->tab_renderers[ $slug ];
							$this->$renderer();
						}

						/**
						 * Prints extra settings in a tab (for example an add-on's own tab). Fields named after keys
						 * added through 'wpda_duplicate_default_settings' are saved with the rest of the form.
						 *
						 * @param string $slug Tab slug.
						 */
						do_action( 'wpda_duplicate_settings_tab_content', $slug );
						?>
					</div>
				<?php endforeach; ?>
				<div class="wpda_duplicate_save_bar">
					<button data-clickabel="yes" type="submit" id="wpdevart_save_in_databese" class="save_section_parametrs button button-primary"><span class="save_button_span"><?php esc_html_e( 'Save Settings', 'duplicate-page-or-post' ); ?></span> <span class="saving_in_progress"> </span><span class="sucsses_save"> </span><span class="error_in_saving"> </span></button>
					<span class="error_massage" role="alert"></span>
					<span class="wpda_duplicate_save_status" role="status" aria-live="polite"></span>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Settings tabs: slug => label.
	 *
	 * @return array
	 */
	private function get_settings_tabs() {
		$tabs = array(
			'general'      => __( 'General', 'duplicate-page-or-post' ),
			'post_types'   => __( 'Post types', 'duplicate-page-or-post' ),
			'what_to_copy' => __( 'What to copy', 'duplicate-page-or-post' ),
			'permissions'  => __( 'Permissions', 'duplicate-page-or-post' ),
			'display'      => __( 'Display', 'duplicate-page-or-post' ),
			'tools'        => __( 'Tools', 'duplicate-page-or-post' ),
		);

		/**
		 * Filters the settings tabs (slug => label). Print the content of a new tab on
		 * 'wpda_duplicate_settings_tab_content'.
		 *
		 * @param array $tabs Tabs.
		 */
		$filtered = apply_filters( 'wpda_duplicate_settings_tabs', $tabs );
		if ( ! is_array( $filtered ) ) {
			return $tabs;
		}

		$clean = array();
		foreach ( $filtered as $slug => $label ) {
			$slug = sanitize_key( $slug );
			if ( '' !== $slug && is_scalar( $label ) ) {
				$clean[ $slug ] = (string) $label;
			}
		}

		return $clean ? $clean : $tabs;
	}

	/*###################### Settings tabs ##################*/

	/**
	 * General tab.
	 */
	private function render_general_tab() {
		$this->panel_start( __( 'Duplicate Page or Post Settings', 'duplicate-page-or-post' ) );
		$this->text_row( 'link_text', __( 'Text of the Duplicate links and buttons', 'duplicate-page-or-post' ), __( 'Leave empty to use "Duplicate".', 'duplicate-page-or-post' ), __( 'Duplicate', 'duplicate-page-or-post' ) );
		$this->text_row( 'title_prefix', __( 'Title prefix (prefix is the custom text before the title)', 'duplicate-page-or-post' ), __( 'End it with a space to separate it from the title, for example "Copy of ".', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_title', __( 'Copy title from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->text_row( 'title_sufix', __( 'Title suffix (suffix is the custom text after the title)', 'duplicate-page-or-post' ), __( 'Start it with a space to separate it from the title, for example " (copy)".', 'duplicate-page-or-post' ) );
		$this->select_row(
			'copy_status',
			__( 'Copy Status from the duplicated page/post?', 'duplicate-page-or-post' ),
			array(
				'1'       => __( 'Yes, same status as the original', 'duplicate-page-or-post' ),
				'0'       => __( 'Copy and set as draft', 'duplicate-page-or-post' ),
				'pending' => __( 'Copy and set as pending review', 'duplicate-page-or-post' ),
				'private' => __( 'Copy and set as private', 'duplicate-page-or-post' ),
			),
			__( 'Users who are not allowed to publish always get a draft instead of a published, scheduled or private copy.', 'duplicate-page-or-post' )
		);
		$this->select_row(
			'after_duplicate',
			__( 'After duplicating', 'duplicate-page-or-post' ),
			array(
				'list' => __( 'Go back to the list', 'duplicate-page-or-post' ),
				'edit' => __( 'Open the copy in the editor', 'duplicate-page-or-post' ),
			),
			__( 'When the "Duplicate & Edit" link is shown (Display tab), this is not used: Duplicate always goes back to the list and Duplicate & Edit opens the copy.', 'duplicate-page-or-post' )
		);
		$this->panel_end();
	}

	/**
	 * Post types tab.
	 */
	private function render_post_types_tab() {
		$types   = WPDA_Duplicate_Settings::get_available_post_types();
		$choices = array();
		foreach ( $types as $slug => $type ) {
			$choices[ $slug ] = $this->object_label( $type, $slug );
		}

		$this->panel_start( __( 'Post types', 'duplicate-page-or-post' ) );
		$this->checkbox_list_row(
			'post_types',
			__( 'Post types that can be duplicated', 'duplicate-page-or-post' ),
			$choices,
			__( 'The Duplicate links, buttons and bulk action appear only for the ticked types.', 'duplicate-page-or-post' )
		);
		if ( isset( $types['product'] ) && class_exists( 'WooCommerce' ) ) {
			$this->notice_row( __( 'WooCommerce products are copied by WooCommerce\'s own duplicate tool, so variations, SKUs and stock stay correct. Of the copy settings, only the title prefix, Copy title, title suffix and status of the copy apply to products (WooCommerce copies the categories, tags and other data itself). Only users whom WooCommerce allows to duplicate products (by default Shop managers and Administrators) see the link.', 'duplicate-page-or-post' ) );
		}
		$this->panel_end();

		$this->render_slot( 'woocommerce', 'post_types' );
	}

	/**
	 * What to copy tab.
	 */
	private function render_what_to_copy_tab() {
		$this->panel_start( __( 'Content', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_content', __( 'Copy Content from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_excerpt', __( 'Copy Excerpt from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_date', __( 'Copy Date from the duplicated page/post?', 'duplicate-page-or-post' ), __( 'If not, the copy gets the date when it is created.', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_featured_image', __( 'Copy Featured Image from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->render_slot( 'content_media', 'what_to_copy' );
		$this->yes_no_row( 'copy_template',__( 'Copy Template from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_format', __( 'Copy Format from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_author', __( 'Copy Author(page/post author) from the duplicated page/post?', 'duplicate-page-or-post' ), __( 'If not, the user who duplicates becomes the author.', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_password', __( 'Copy Password(page/post password) from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_comments', __( 'Copy Comments from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_slug', __( 'Copy the slug (URL name) from the duplicated page/post?', 'duplicate-page-or-post' ), __( 'WordPress keeps URLs unique: a published copy gets a numbered slug, for example my-page-2.', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_parent', __( 'Copy the parent page from the duplicated page?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_menu_order', __( 'Copy the order (menu order) from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_sticky', __( 'Keep a copy of a sticky post sticky?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_children', __( 'Duplicate child pages too?', 'duplicate-page-or-post' ), __( 'Copies all child pages (and their children) under the new copy. Only for hierarchical types, such as pages.', 'duplicate-page-or-post' ) );
		$this->panel_end();

		$this->panel_start( __( 'Categories, tags and taxonomies', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_categories', __( 'Copy Categories from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_tags', __( 'Copy Tags from the duplicated page/post?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'copy_taxonomies', __( 'Copy other taxonomies from the duplicated page/post?', 'duplicate-page-or-post' ), __( 'Custom taxonomies, for example portfolio types or event categories.', 'duplicate-page-or-post' ) );
		$this->checkbox_list_row(
			'exclude_taxonomies',
			__( 'Never copy these taxonomies', 'duplicate-page-or-post' ),
			$this->get_taxonomy_choices(),
			'',
			__( 'No other taxonomies are registered for the available post types.', 'duplicate-page-or-post' )
		);
		$this->panel_end();

		$this->panel_start( __( 'Custom fields', 'duplicate-page-or-post' ) );
		$this->textarea_row(
			'exclude_meta',
			__( 'Custom fields (meta keys) not to copy', 'duplicate-page-or-post' ),
			__( 'One meta key per line, or separated by commas. Use * as a wildcard, for example _oembed_* or *_cache. Keys are case-sensitive. Edit locks, old slugs and other internal keys are never copied.', 'duplicate-page-or-post' )
		);
		$this->panel_end();

		$this->render_slot( 'terms_users', 'what_to_copy' );
		$this->render_slot( 'transfer', 'what_to_copy' );
	}

	/**
	 * Permissions tab.
	 */
	private function render_permissions_tab() {
		$allowed = $this->get_list_setting( 'allowed_roles' );
		$roles   = $this->get_role_choices();

		$this->panel_start( __( 'Who can duplicate', 'duplicate-page-or-post' ) );
		?>
		<tr>
			<td>
				<span class="wpda_duplicate_label" id="wpda_duplicate_allowed_roles_label"><?php esc_html_e( 'Roles that can duplicate', 'duplicate-page-or-post' ); ?></span>
				<p class="description"><?php esc_html_e( 'If no role is ticked, every role can duplicate. Administrators can always duplicate. Users also need permission to edit the original and to create posts of its type.', 'duplicate-page-or-post' ); ?></p>
			</td>
			<td>
				<fieldset class="wpda_duplicate_checkbox_list" aria-labelledby="wpda_duplicate_allowed_roles_label">
					<input type="hidden" name="allowed_roles[]" value="">
					<?php foreach ( $roles as $slug => $name ) : ?>
						<?php if ( 'administrator' === $slug ) : ?>
							<label><input type="checkbox" checked="checked" disabled="disabled"> <?php echo esc_html( $name ); ?></label>
						<?php else : ?>
							<label><input type="checkbox" name="allowed_roles[]" value="<?php echo esc_attr( $slug ); ?>"<?php checked( in_array( (string) $slug, $allowed, true ) ); ?>> <?php echo esc_html( $name ); ?></label>
						<?php endif; ?>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<?php
		$this->panel_end();
	}

	/**
	 * Display tab.
	 */
	private function render_display_tab() {
		$this->panel_start( __( 'Where to show Duplicate', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'show_row_link', __( 'Show the Duplicate link in post lists?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'show_duplicate_edit_link', __( 'Show the "Duplicate & Edit" link in post lists?', 'duplicate-page-or-post' ), __( 'Duplicates and opens the copy in the editor. When the editor button is on, the editor also shows a "Duplicate & Edit" button (not for WooCommerce products). The plain Duplicate link, button and admin bar item then always go back to the list.', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'show_bulk_action', __( 'Add Duplicate to the Bulk actions menu?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'show_editor_button', __( 'Show the Duplicate button in the editor?', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'show_admin_bar', __( 'Show Duplicate in the admin bar?', 'duplicate-page-or-post' ), __( 'In the editor and when you view a single post on the site.', 'duplicate-page-or-post' ) );
		$this->yes_no_row( 'show_original', __( 'Show which post a copy was made from?', 'duplicate-page-or-post' ), __( 'Shows "Copy of: …" in post lists and in the editor.', 'duplicate-page-or-post' ) );
		$this->render_slot( 'display_links', 'display' );
		$this->panel_end();
	}

	/**
	 * Tools tab.
	 */
	private function render_tools_tab() {
		$this->panel_start( __( 'Tools', 'duplicate-page-or-post' ) );
		?>
		<tr>
			<td>
				<span class="wpda_duplicate_label"><?php esc_html_e( 'Duplicate a menu', 'duplicate-page-or-post' ); ?></span>
				<p class="description"><?php esc_html_e( 'Copies a navigation menu with all its items, their order and sub-items.', 'duplicate-page-or-post' ); ?></p>
			</td>
			<td>
				<?php if ( class_exists( 'WPDA_Duplicate_Menus' ) && method_exists( 'WPDA_Duplicate_Menus', 'page_url' ) && current_user_can( 'edit_theme_options' ) ) : ?>
					<?php if ( ! method_exists( 'WPDA_Duplicate_Menus', 'is_available' ) || WPDA_Duplicate_Menus::is_available() ) : ?>
						<a class="button" href="<?php echo esc_url( WPDA_Duplicate_Menus::page_url() ); ?>"><?php esc_html_e( 'Appearance → Duplicate Menu', 'duplicate-page-or-post' ); ?></a>
					<?php else : ?>
						<span class="description wpda_duplicate_menus_unavailable"><?php esc_html_e( 'Your theme does not use classic menus (block themes use the Navigation block), and there are no menus to duplicate.', 'duplicate-page-or-post' ); ?></span>
					<?php endif; ?>
				<?php else : ?>
					<span class="description"><?php esc_html_e( 'Not available for your account on this site.', 'duplicate-page-or-post' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<?php
		$this->panel_end();

		$this->render_slot( 'log', 'tools' );
	}

	/*###################### Premium slots (API level 2) ##################*/

	/**
	 * Prints a slot of the settings page.
	 *
	 * While Premium is not active, the slot shows the matching Premium settings as locked "(pro)" rows (they
	 * have no name, so they are never saved). Otherwise it fires wpda_duplicate_settings_slot: the callbacks
	 * print table rows (<tr>) in the markup of the free rows. In-panel slots print them as they are; a slot
	 * with a panel title gets its own panel, printed only when the callbacks printed something.
	 *
	 * @param string $slot Slot id.
	 * @param string $tab  Slug of the tab the slot is on.
	 */
	private function render_slot( $slot, $tab ) {
		$title = $this->get_slot_panel_title( $slot );

		if ( $this->pro_locked ) {
			$fields = class_exists( 'WPDA_Duplicate_Pro_Preview', false ) ? WPDA_Duplicate_Pro_Preview::get_slot_fields( $slot ) : array();
			if ( ! $fields ) {
				return;
			}
			if ( '' !== $title ) {
				$this->panel_start( $title, true );
			}
			WPDA_Duplicate_Pro_Preview::render_locked_rows( $slot, $fields );
			if ( '' !== $title ) {
				$this->panel_end();
			}
			return;
		}

		ob_start();
		/**
		 * Prints Premium settings at a fixed place of the settings page (API level 2). Fires only when
		 * wpda_duplicate_show_premium_upsell is false (Premium active). Print table rows (<tr> with a label
		 * cell and a field cell, like the free rows); fields named after their setting key are saved by the
		 * Save button through wpda_duplicate_sanitize_settings.
		 *
		 * Slots: woocommerce (post_types tab, own panel "WooCommerce" after "Post types"), content_media
		 * (what_to_copy tab, in "Content" after "Copy Featured Image"), terms_users (what_to_copy tab, own panel
		 * "Categories, tags and users" after "Custom fields"), transfer (what_to_copy tab, own panel
		 * "Copy to other sites" at the end), display_links (display tab, at the end of "Where to show
		 * Duplicate"), log (tools tab, own panel "Activity log" after "Tools").
		 *
		 * @param string $slot Slot id.
		 * @param string $tab  Tab slug.
		 */
		do_action( 'wpda_duplicate_settings_slot', $slot, $tab );
		$html = (string) ob_get_clean();

		if ( '' === $title ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rows printed (and escaped) by the hooked callbacks.
			return;
		}
		if ( '' === trim( $html ) ) {
			return;
		}
		$this->panel_start( $title );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rows printed (and escaped) by the hooked callbacks.
		$this->panel_end();
	}

	/**
	 * Title of the panel of a slot that has a panel of its own ('' for slots inside an existing panel).
	 *
	 * @param string $slot Slot id.
	 * @return string
	 */
	private function get_slot_panel_title( $slot ) {
		switch ( $slot ) {
			case 'woocommerce':
				return __( 'WooCommerce', 'duplicate-page-or-post' );
			case 'terms_users':
				return __( 'Categories, tags and users', 'duplicate-page-or-post' );
			case 'transfer':
				return __( 'Copy to other sites', 'duplicate-page-or-post' );
			case 'log':
				return __( 'Activity log', 'duplicate-page-or-post' );
		}

		return '';
	}

	/*###################### Settings field helpers ##################*/

	/**
	 * Opens a settings panel (same look as 1.6.7).
	 *
	 * @param string $title Panel title.
	 * @param bool   $pro   Whether to add the "(pro)" badge to the title (locked Premium panel).
	 */
	private function panel_start( $title, $pro = false ) {
		?>
		<div class="main_parametrs_group_div<?php echo $pro ? ' wpda_duplicate_pro_panel_locked' : ''; ?>">
			<div class="head_panel_div">
				<span class="title_parametrs_image"></span>
				<span class="title_parametrs_group"><?php echo esc_html( $title ); ?><?php if ( $pro ) : ?> <?php WPDA_Duplicate_Pro_Preview::badge(); ?><?php endif; ?></span>
				<span class="enabled_or_disabled_parametr"></span>
			</div>
			<div class="inside_information_div">
				<table class="widefat fixed section_parametrs_table" role="presentation">
					<tbody>
		<?php
	}

	/**
	 * Closes a settings panel.
	 */
	private function panel_end() {
		?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Field ID of a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private function field_id( $key ) {
		return 'wpda_duplicate_' . $key;
	}

	/**
	 * Current value of a setting, as a string.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private function field_value( $key ) {
		return ( isset( $this->parametrs[ $key ] ) && is_scalar( $this->parametrs[ $key ] ) ) ? (string) $this->parametrs[ $key ] : '';
	}

	/**
	 * Current value of a list setting (array of strings).
	 *
	 * @param string $key Setting key.
	 * @return string[]
	 */
	private function get_list_setting( $key ) {
		return ( isset( $this->parametrs[ $key ] ) && is_array( $this->parametrs[ $key ] ) ) ? array_map( 'strval', $this->parametrs[ $key ] ) : array();
	}

	/**
	 * Prints the label cell of a row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $description Help text.
	 */
	private function label_cell( $key, $label, $description ) {
		?>
		<td>
			<label for="<?php echo esc_attr( $this->field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( '' !== $description ) : ?>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
		</td>
		<?php
	}

	/**
	 * Row with a Yes/No select.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $description Help text.
	 */
	private function yes_no_row( $key, $label, $description = '' ) {
		$this->select_row(
			$key,
			$label,
			array(
				'1' => __( 'Yes', 'duplicate-page-or-post' ),
				'0' => __( 'No', 'duplicate-page-or-post' ),
			),
			$description
		);
	}

	/**
	 * Row with a select.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param array  $choices     Value => label.
	 * @param string $description Help text.
	 */
	private function select_row( $key, $label, $choices, $description = '' ) {
		$value = $this->field_value( $key );
		?>
		<tr>
			<?php $this->label_cell( $key, $label, $description ); ?>
			<td>
				<select id="<?php echo esc_attr( $this->field_id( $key ) ); ?>" name="<?php echo esc_attr( $key ); ?>">
					<?php foreach ( $choices as $choice => $choice_label ) : ?>
						<option value="<?php echo esc_attr( $choice ); ?>"<?php selected( $value, (string) $choice ); ?>><?php echo esc_html( $choice_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<?php
	}

	/**
	 * Row with a text input.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $description Help text.
	 * @param string $placeholder Placeholder.
	 */
	private function text_row( $key, $label, $description = '', $placeholder = '' ) {
		?>
		<tr>
			<?php $this->label_cell( $key, $label, $description ); ?>
			<td>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $this->field_id( $key ) ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $this->field_value( $key ) ); ?>"<?php echo '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : ''; ?>>
			</td>
		</tr>
		<?php
	}

	/**
	 * Row with a textarea.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $description Help text.
	 */
	private function textarea_row( $key, $label, $description = '' ) {
		?>
		<tr>
			<?php $this->label_cell( $key, $label, $description ); ?>
			<td>
				<textarea class="large-text code" rows="6" id="<?php echo esc_attr( $this->field_id( $key ) ); ?>" name="<?php echo esc_attr( $key ); ?>"><?php echo esc_textarea( $this->field_value( $key ) ); ?></textarea>
			</td>
		</tr>
		<?php
	}

	/**
	 * Row with a list of checkboxes saved as an array. A hidden empty item makes sure the list is sent
	 * (and saved empty) when nothing is ticked.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param array  $choices     Value => label.
	 * @param string $description Help text.
	 * @param string $empty_text  Text shown when there is nothing to choose.
	 */
	private function checkbox_list_row( $key, $label, $choices, $description = '', $empty_text = '' ) {
		$selected = $this->get_list_setting( $key );
		$label_id = $this->field_id( $key ) . '_label';
		?>
		<tr>
			<td>
				<span class="wpda_duplicate_label" id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $label ); ?></span>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
			<td>
				<fieldset class="wpda_duplicate_checkbox_list" aria-labelledby="<?php echo esc_attr( $label_id ); ?>">
					<input type="hidden" name="<?php echo esc_attr( $key ); ?>[]" value="">
					<?php foreach ( $choices as $value => $choice_label ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[]" value="<?php echo esc_attr( $value ); ?>"<?php checked( in_array( (string) $value, $selected, true ) ); ?>> <?php echo esc_html( $choice_label ); ?></label>
					<?php endforeach; ?>
					<?php if ( ! $choices && '' !== $empty_text ) : ?>
						<span class="description"><?php echo esc_html( $empty_text ); ?></span>
					<?php endif; ?>
				</fieldset>
			</td>
		</tr>
		<?php
	}

	/**
	 * Full-width row with an informational notice.
	 *
	 * @param string $text Notice text.
	 */
	private function notice_row( $text ) {
		?>
		<tr>
			<td colspan="2"><p class="wpda_duplicate_note"><?php echo esc_html( $text ); ?></p></td>
		</tr>
		<?php
	}

	/**
	 * "Label (slug)" for a post type or taxonomy object.
	 *
	 * @param object $object Post type or taxonomy object.
	 * @param string $slug   Its name.
	 * @return string
	 */
	private function object_label( $object, $slug ) {
		$name = ( isset( $object->labels->name ) && '' !== $object->labels->name ) ? $object->labels->name : $slug;

		/* translators: 1: post type or taxonomy name, 2: its slug. */
		return sprintf( __( '%1$s (%2$s)', 'duplicate-page-or-post' ), $name, $slug );
	}

	/**
	 * Taxonomies offered under "Never copy these taxonomies": those of the available post types that have
	 * an admin screen, except categories, tags and post formats (they have their own settings) and Polylang
	 * translation groups (never copied). With WooCommerce active, product taxonomies are not offered: WooCommerce
	 * copies products with their terms itself, so these settings do not apply to them.
	 *
	 * @return array Slug => label.
	 */
	private function get_taxonomy_choices() {
		$skip    = array( 'category', 'post_tag', 'post_format', 'post_translations' );
		$choices = array();
		$woo     = class_exists( 'WPDA_Duplicate_WooCommerce' ) && WPDA_Duplicate_WooCommerce::is_woocommerce_active();
		foreach ( array_keys( WPDA_Duplicate_Settings::get_available_post_types() ) as $post_type ) {
			if ( $woo && 'product' === $post_type ) {
				continue;
			}
			foreach ( get_object_taxonomies( $post_type, 'objects' ) as $slug => $taxonomy ) {
				if ( isset( $choices[ $slug ] ) || in_array( $slug, $skip, true ) || empty( $taxonomy->show_ui ) ) {
					continue;
				}
				$choices[ $slug ] = $this->object_label( $taxonomy, $slug );
			}
		}

		// Keep excluded taxonomies visible even if they no longer have an admin screen.
		foreach ( $this->get_list_setting( 'exclude_taxonomies' ) as $slug ) {
			$taxonomy = get_taxonomy( $slug );
			if ( $taxonomy && ! isset( $choices[ $slug ] ) ) {
				$choices[ $slug ] = $this->object_label( $taxonomy, $slug );
			}
		}

		asort( $choices );

		return $choices;
	}

	/**
	 * Roles offered on the Permissions tab: roles that can edit posts of at least one available type.
	 *
	 * @return array Slug => translated name, Administrator first.
	 */
	private function get_role_choices() {
		$caps = array( 'edit_posts' );
		foreach ( WPDA_Duplicate_Settings::get_available_post_types() as $type ) {
			if ( isset( $type->cap->edit_posts ) ) {
				$caps[] = $type->cap->edit_posts;
			}
		}
		$caps = array_unique( $caps );

		$wp_roles = wp_roles();
		$choices  = array();
		foreach ( $wp_roles->role_objects as $slug => $role ) {
			$can_edit = false;
			foreach ( $caps as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$can_edit = true;
					break;
				}
			}
			if ( $can_edit || 'administrator' === $slug ) {
				$name             = isset( $wp_roles->role_names[ $slug ] ) ? $wp_roles->role_names[ $slug ] : $slug;
				$choices[ $slug ] = translate_user_role( $name );
			}
		}

		// Keep roles that are saved but can no longer edit posts, so saving does not silently drop them.
		foreach ( $this->get_list_setting( 'allowed_roles' ) as $slug ) {
			if ( ! isset( $choices[ $slug ] ) && isset( $wp_roles->role_names[ $slug ] ) ) {
				$choices[ $slug ] = translate_user_role( $wp_roles->role_names[ $slug ] );
			}
		}

		if ( isset( $choices['administrator'] ) ) {
			$choices = array( 'administrator' => $choices['administrator'] ) + $choices;
		}

		return $choices;
	}

	/*############################### wpdevart pages ########################################*/

	/**
	 * Hire an Expert page.
	 */
	public function hire_expert() {
		$plugins_array = array(
			'custom_site_dev'   => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/1.png',
				'title'       => 'Custom WordPress Development',
				'description' => 'Hire a WordPress expert and make any custom development for your WordPress website.',
			),
			'custom_plug_dev'   => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/2.png',
				'title'       => 'WordPress Plugin Development',
				'description' => 'Our developers can create any WordPress plugin from zero. Also, they can customize any plugin and add any functionality.',
			),
			'custom_theme_dev'  => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/3.png',
				'title'       => 'WordPress Theme Development',
				'description' => 'If you need an unique theme or any customizations for a ready theme, then our developers are ready.',
			),
			'custom_theme_inst' => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/4.png',
				'title'       => 'WordPress Theme Installation and Customization',
				'description' => 'If you need a theme installation and configuration, then just let us know, our experts configure it.',
			),
			'gen_wp_speed'      => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/5.png',
				'title'       => 'General WordPress Support',
				'description' => 'Our developers can provide general support. If you have any problem with your website, then our experts are ready to help.',
			),
			'speed_op'          => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/6.png',
				'title'       => 'WordPress Speed Optimization',
				'description' => 'Hire an expert from WpDevArt and let him take care of your website speed optimization.',
			),
			'mig_serv'          => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/7.png',
				'title'       => 'WordPress Migration Services',
				'description' => 'Our developers can migrate websites from any platform to WordPress.',
			),
			'page_seo'          => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/hire_expert/8.png',
				'title'       => 'WordPress SEO',
				'description' => 'SEO is an important part of any website. Hire an expert and he will organize the SEO of your website.',
			),
		);
		$hire_url = 'https://wpdevart.com/hire-a-wordpress-developer-online-submit-form/';
		?>
		<h1 class="wpda_hire_exp_h1"> Hire an Expert from WpDevArt </h1>
		<div class="hire_expert_main">
			<?php foreach ( $plugins_array as $plugin ) : ?>
				<div class="wpdevart_hire_main"><a target="_blank" rel="noopener" class="wpda_hire_buklet" href="<?php echo esc_url( $hire_url ); ?>">
					<div class="wpdevart_hire_image"><img src="<?php echo esc_url( $plugin['image_url'] ); ?>" alt=""></div>
					<div class="wpdevart_hire_information">
						<div class="wpdevart_hire_title"><?php echo esc_html( $plugin['title'] ); ?></div>
						<p class="wpdevart_hire_description"><?php echo esc_html( $plugin['description'] ); ?></p>
					</div></a></div>
			<?php endforeach; ?>
			<div><a target="_blank" rel="noopener" class="wpda_hire_button" href="<?php echo esc_url( $hire_url ); ?>">Hire an Expert</a></div>
		</div>
		<?php
	}

	/**
	 * Featured Plugins page.
	 */
	public function featured_plugins() {
		$plugins_array = array(
			'gallery_album'           => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/gallery-album-icon.png',
				'site_url'    => 'http://wpdevart.com/wordpress-gallery-plugin',
				'title'       => 'WordPress Gallery plugin',
				'description' => 'Gallery plugin is an useful tool that will help you to create Galleries and Albums. Try our nice Gallery views and awesome animations.',
			),
			'coming_soon'             => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/coming_soon.png',
				'site_url'    => 'http://wpdevart.com/wordpress-coming-soon-plugin/',
				'title'       => 'Coming soon and Maintenance mode',
				'description' => 'Coming soon and Maintenance mode plugin is an awesome tool to show your visitors that you are working on your website to make it better.',
			),
			'Contact forms'           => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/contact_forms.png',
				'site_url'    => 'http://wpdevart.com/wordpress-contact-form-plugin/',
				'title'       => 'Contact Form Builder',
				'description' => 'Contact Form Builder plugin is an handy tool for creating different types of contact forms on your WordPress websites.',
			),
			'Booking Calendar'        => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/Booking_calendar_featured.png',
				'site_url'    => 'http://wpdevart.com/wordpress-booking-calendar-plugin/',
				'title'       => 'WordPress Booking Calendar',
				'description' => 'WordPress Booking Calendar plugin is an awesome tool to create a booking system for your website. Create booking calendars in a few minutes.',
			),
			'chart'                   => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/chart-featured.png',
				'site_url'    => 'https://wpdevart.com/wordpress-organization-chart-plugin/',
				'title'       => __( 'WordPress Organization Chart', 'duplicate-page-or-post' ),
				'description' => __( 'WordPress organization chart plugin is a great tool for adding organizational charts to your WordPress websites.', 'duplicate-page-or-post' ),
			),
			'deposits-payment-plans'  => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/deposits-payment-plans.png',
				'site_url'    => 'https://wpdevart.com/woocommerce-deposits-payment-plans-plugin/',
				'title'       => 'WooCommerce Deposits & Payment Plans',
				'description' => 'Offer deposits, installments, and flexible partial payments. It also takes care of schedules, payment links, and more.',
			),
			'youtube'                 => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/youtube.png',
				'site_url'    => 'http://wpdevart.com/wordpress-youtube-embed-plugin',
				'title'       => 'WordPress YouTube Embed',
				'description' => 'YouTube Embed plugin is an convenient tool for adding videos to your website. Use YouTube Embed plugin for adding YouTube videos in posts/pages, widgets.',
			),
			'facebook-comments'       => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/facebook-comments-icon.png',
				'site_url'    => 'http://wpdevart.com/wordpress-facebook-comments-plugin/',
				'title'       => 'Wpdevart Social comments',
				'description' => 'WordPress Facebook comments plugin will help you to display Facebook Comments on your website. You can use Facebook Comments on your pages/posts.',
			),
			'countdown'               => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/countdown.jpg',
				'site_url'    => 'http://wpdevart.com/wordpress-countdown-plugin/',
				'title'       => 'WordPress Countdown plugin',
				'description' => 'WordPress Countdown plugin is an nice tool for creating countdown timers for your website posts/pages and widgets.',
			),
			'lightbox'                => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/lightbox.png',
				'site_url'    => 'http://wpdevart.com/wordpress-lightbox-plugin',
				'title'       => 'WordPress Lightbox plugin',
				'description' => 'WordPress Lightbox Popup is an high customizable and responsive plugin for displaying images and videos in popup.',
			),
			'facebook'                => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/facebook.png',
				'site_url'    => 'http://wpdevart.com/wordpress-facebook-like-box-plugin',
				'title'       => 'Social Like Box',
				'description' => 'Facebook like box plugin will help you to display Facebook like box on your website, just add Facebook Like box widget to sidebar or insert it into posts/pages and use it.',
			),
			'woo_wishlist'            => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/wishlist-for-woocommerce.png',
				'site_url'    => 'https://wpdevart.com/woocommerce-wishlist-quick-view-plugin/',
				'title'       => 'WooCommerce Wishlist & Quick View',
				'description' => 'This plugin is a great tool for any store. Its functionality allows site visitors to preview products in a quick view pop-up window and add them to their wishlist.',
			),
			'estimated-delivery-date' => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/estimated-delivery-date.png',
				'site_url'    => 'https://wpdevart.com/woocommerce-estimated-delivery-date-plugin/',
				'title'       => 'WooCommerce Estimated Delivery Date',
				'description' => 'This is a powerful tool for adding and managing estimated delivery dates for your products.',
			),
			'request-quote'           => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/request-quote.png',
				'site_url'    => 'https://wpdevart.com/woocommerce-request-a-quote-plugin/',
				'title'       => 'WooCommerce Request a Quote',
				'description' => 'This plugin is very useful if you need to collect quote requests, offer custom deals, and much more.',
			),
			'pre-order'               => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_plugins/pre-order.png',
				'site_url'    => 'https://wpdevart.com/woocommerce-pre-order-plugin-with-deposits/',
				'title'       => 'WooCommerce Pre-order',
				'description' => 'This plugin allows you to turn any product into a pre-order item with a release date and countdown.',
			),
		);
		?>
		<h1 class="wpda_featured_plugins_title">Featured Plugins</h1>
		<?php foreach ( $plugins_array as $plugin ) : ?>
			<div class="featured_plugin_main">
				<div class="featured_plugin_image"><a target="_blank" rel="noopener" href="<?php echo esc_url( $plugin['site_url'] ); ?>"><img src="<?php echo esc_url( $plugin['image_url'] ); ?>" alt=""></a></div>
				<div class="featured_plugin_information">
					<div class="featured_plugin_title">
						<h4><a target="_blank" rel="noopener" href="<?php echo esc_url( $plugin['site_url'] ); ?>"><?php echo esc_html( $plugin['title'] ); ?></a></h4>
					</div>
					<p class="featured_plugin_description"><?php echo esc_html( $plugin['description'] ); ?></p>
					<a target="_blank" rel="noopener" href="<?php echo esc_url( $plugin['site_url'] ); ?>" class="blue_button">Check The Plugin</a>
				</div>
				<div style="clear:both"></div>
			</div>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Featured Themes page.
	 */
	public function featured_themes() {
		$themes_array = array(
			'tistore'              => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/tistore.jpg',
				'site_url'    => 'https://wpdevart.com/tistore-best-ecommerce-theme-for-wordpress/',
				'title'       => 'TiStore',
				'description' => 'TiStore is one of the best eCommerce WordPress themes that is fully integrated with WooCommerce.',
			),
			'megastore'            => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/megastore.jpg',
				'site_url'    => 'https://wpdevart.com/megastore-best-woocommerce-theme-for-wordpress/',
				'title'       => 'MegaStore',
				'description' => 'MegaStore is one of the best WooCommerce themes available for WordPress.',
			),
			'jevstore'             => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/jevstore.jpg',
				'site_url'    => 'https://wpdevart.com/jewstore-best-wordpress-jewelry-store-theme/',
				'title'       => 'JewStore',
				'description' => 'JewStore is a WordPress WooCommerce theme designed for jewelry stores and blogs.',
			),
			'cakeshop'             => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/cakeshop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-cake-shop-theme/',
				'title'       => 'Cake Shop',
				'description' => 'WordPress Cake Shop is a multi-purpose WooCommerce-ready theme.',
			),
			'flowershop'           => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/flowershop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-flower-shop-theme/',
				'title'       => 'Flower Shop',
				'description' => 'WordPress Flower Shop is a responsive and WooCommerce-ready theme developed by our team.',
			),
			'coffeeshop'           => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/coffeeshop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-coffee-shop-cafe-theme/',
				'title'       => 'Coffee Shop',
				'description' => 'It is a responsive and user-friendly theme designed specifically for coffee shop or cafe websites.',
			),
			'weddingplanner'       => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/weddingplanner.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-wedding-planner-theme/',
				'title'       => 'Wedding Planner',
				'description' => 'Wedding Planner is a responsive WordPress theme that is fully integrated with WooCommerce.',
			),
			'Amberd'               => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/amberd.jpg',
				'site_url'    => 'https://wpdevart.com/amberd-wordpress-online-store-theme/',
				'title'       => 'AmBerd',
				'description' => 'AmBerd has all the necessary features and functionality to create a beautiful WordPress website.',
			),
			'bookshop'             => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/bookshop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-book-shop-theme/',
				'title'       => 'Book Shop',
				'description' => 'The Book Shop WordPress theme is a fresh and well-designed theme for creating bookstores or book blogs.',
			),
			'ecommercemodernstore' => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/ecommercemodernstore.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-ecommerce-modern-store-theme/',
				'title'       => 'Ecommerce Modern Store',
				'description' => 'WordPress Ecommerce Modern Store theme is one of the best solutions if you want to create an online store.',
			),
			'electrostore'         => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/electrostore.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-electronics-store-electro-theme/',
				'title'       => 'ElectroStore',
				'description' => 'This is a responsive and WooCommerce-ready electronic store theme.',
			),
			'jewelryshop'          => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/jewelryshop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-jewelry-shop-theme/',
				'title'       => 'Jewelry Shop',
				'description' => 'WordPress Jewelry Shop theme is designed specifically for jewelry websites, but of course, you can use this theme for other types of websites as well.',
			),
			'fashionshop'          => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/fashionshop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-fashion-shop-theme/',
				'title'       => 'Fashion Shop',
				'description' => 'The Fashion Shop is one of the best responsive WordPress WooCommerce themes for creating a fashion store website.',
			),
			'barbershop'           => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/barbershop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-barbershop-theme/',
				'title'       => 'Barbershop',
				'description' => 'WordPress Barbershop is another responsive and functional theme developed by our team.',
			),
			'furniturestore'       => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/furniturestore.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-furniture-store-theme/',
				'title'       => 'Furniture Store',
				'description' => 'This is a great option to quickly create an online store using our theme and the WooCommerce plugin. Our theme is fully integrated with WooCommerce.',
			),
			'clothing'             => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/clothing.jpg',
				'site_url'    => 'https://wpdevart.com/tistore-best-ecommerce-theme-for-wordpress/',
				'title'       => 'Clothing',
				'description' => 'The Clothing WordPress theme is one of the best responsive eCommerce themes available for WordPress.',
			),
			'weddingphotography'   => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/weddingphotography.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-wedding-photography-theme/',
				'title'       => 'Wedding Photography',
				'description' => 'WordPress Wedding Photography theme is one of the best themes specially designed for wedding photographers or photography companies.',
			),
			'petshop'              => array(
				'image_url'   => wpda_duplicate_post_plugin_url . 'admin/images/featured_themes/petshop.jpg',
				'site_url'    => 'https://wpdevart.com/wordpress-pet-shop-theme/',
				'title'       => 'Pet Shop',
				'description' => 'Pet Shop is a powerful and well-designed WooCommerce WordPress theme.',
			),
		);
		?>
		<div class="wpdevart_main"><h1 class="wpda_featured_themes_title">Featured Themes</h1>
			<div class="div-container">
				<?php foreach ( $themes_array as $theme ) : ?>
					<div class="theme" data-slug="tistore"><div class="theme-img">
						<img src="<?php echo esc_url( $theme['image_url'] ); ?>" alt="<?php echo esc_attr( $theme['title'] ); ?>">
					</div>
					<div class="theme-description"><?php echo esc_html( $theme['description'] ); ?></div>
					<div class="theme-name-container">
						<h2 class="theme-name"><?php echo esc_html( $theme['title'] ); ?></h2>
						<div class="theme-actions">
							<a target="_blank" rel="noopener" aria-label="Check theme" class="button button-primary load-customize" href="<?php echo esc_url( $theme['site_url'] ); ?>">Check Theme</a>
						</div></div></div>
				<?php endforeach; ?>
			</div></div>
		<?php
	}
}
