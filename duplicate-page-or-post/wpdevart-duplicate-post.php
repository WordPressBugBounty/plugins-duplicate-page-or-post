<?php
/*
* Plugin Name: Duplicate Page or Post
* Plugin URI: https://wpdevart.com/wordpress-duplicate-page-plugin-easily-clone-posts-and-pages/
* Author URI: https://wpdevart.com/
* Description: Duplicate Page or Post is an great tool that allow to duplicate pages and posts. Now you can do it in one click.
* Version: 1.6.8
* Author: wpdevart
* License: GPLv3
* License URI: http://www.gnu.org/licenses/gpl-3.0.html
* Requires at least: 4.6
* Requires PHP: 5.6
* Text Domain: duplicate-page-or-post
* Domain Path: /languages
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class (name, global `$wpda_duplicate_post` and `->admin_menu` unchanged since 1.6.7).
 */
class wpda_duplicate_post {

	/**
	 * Admin panel.
	 *
	 * @var wpda_duplicate_post_admin_panel
	 */
	public $admin_menu;

	/**
	 * Loads the plugin.
	 */
	public function __construct() {
		$this->define_constants();
		// Include files.
		$this->include_files();
		// Base hooks.
		$this->call_base_filters();
		// Modules that register their own hooks.
		WPDA_Duplicate_Links::instance();
		WPDA_Duplicate_WooCommerce::instance();
		WPDA_Duplicate_Menus::instance();
		// Admin panel.
		$this->create_admin();
	}

	/*###################### Creating admin function ##################*/

	/**
	 * Creates the admin panel.
	 */
	private function create_admin() {
		$this->admin_menu = new wpda_duplicate_post_admin_panel();
	}

	/**
	 * Loads translations: language packs from translate.wordpress.org first, then the bundled files.
	 */
	public function plugin_multilanguage() {
		load_plugin_textdomain( 'duplicate-page-or-post', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}

	/*###################### Call base filters function ##################*/

	/**
	 * Registers the base hooks.
	 */
	private function call_base_filters() {
		add_action( 'init', array( $this, 'plugin_multilanguage' ) );
	}

	/**
	 * Defines the plugin constants.
	 */
	private function define_constants() {
		define( 'wpda_duplicate_post_plugin_url', trailingslashit( plugins_url( '', __FILE__ ) ) );
		define( 'wpda_duplicate_post_plugin_path', trailingslashit( plugin_dir_path( __FILE__ ) ) );
		define( 'wpdevart_duplicate_post_support_url', 'https://wordpress.org/support/plugin/duplicate-page-or-post/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- legacy name used since 1.x, kept for backward compatibility.
		define( 'WPDA_DUPLICATE_POST_FILE', __FILE__ );
		// Version of the developer API that add-ons rely on (1: wpda_duplicate_args, $args['settings'],
		// meta helpers of WPDA_Duplicate_Engine; 2: "Pro look" - settings page slots fired on
		// wpda_duplicate_settings_slot, locked "(pro)" rows and Premium page previews while Premium is not
		// active). Duplicate Page or Post Premium needs 1 or higher.
		define( 'WPDA_DUPLICATE_POST_API', 2 );
	}

	/*###################### Function for including files ##################*/

	/**
	 * Loads the plugin files.
	 */
	private function include_files() {
		require_once wpda_duplicate_post_plugin_path . 'includes/class-wpda-duplicate-settings.php';
		require_once wpda_duplicate_post_plugin_path . 'includes/class-wpda-duplicate-engine.php';
		require_once wpda_duplicate_post_plugin_path . 'includes/class-wpda-duplicate-links.php';
		require_once wpda_duplicate_post_plugin_path . 'includes/class-wpda-duplicate-woocommerce.php';
		require_once wpda_duplicate_post_plugin_path . 'includes/class-wpda-duplicate-menus.php';
		require_once wpda_duplicate_post_plugin_path . 'admin/admin.php';
	}
}
$wpda_duplicate_post = new wpda_duplicate_post();
