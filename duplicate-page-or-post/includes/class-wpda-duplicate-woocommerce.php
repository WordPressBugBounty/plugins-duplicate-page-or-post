<?php
/**
 * WooCommerce products (F13).
 *
 * Products are duplicated by WooCommerce's own engine (WC_Admin_Duplicate_Product::product_duplicate()), which
 * copies variations, makes SKUs unique and keeps stock and the lookup tables right. Our settings only decide the
 * title (prefix/suffix rule) and the status of the copy, and the engine's $args overrides (title, status, author)
 * are honoured.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce integration: product duplication, one "Duplicate" link per screen, HPOS declaration.
 */
class WPDA_Duplicate_WooCommerce {

	/**
	 * Single instance.
	 *
	 * @var WPDA_Duplicate_WooCommerce|null
	 */
	private static $instance = null;

	/**
	 * Whether the hooks are registered.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * WooCommerce's duplicator, never with a second set of WooCommerce hooks.
	 *
	 * @var WC_Admin_Duplicate_Product|null
	 */
	private $duplicator = null;

	/**
	 * Title, status, date and author for the product copy being created right now (null when idle).
	 *
	 * @var array|null
	 */
	private $pending = null;

	/**
	 * Returns the instance.
	 *
	 * @return WPDA_Duplicate_WooCommerce
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * WooCommerce loads after this plugin, so the hooks are added once all plugins are loaded.
	 */
	private function __construct() {
		if ( did_action( 'plugins_loaded' ) ) {
			$this->init();
		} else {
			add_action( 'plugins_loaded', array( $this, 'init' ) );
		}
	}

	/**
	 * Whether WooCommerce is active and loaded.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_active() {
		return class_exists( 'WooCommerce', false ) && defined( 'WC_ABSPATH' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Registers the hooks. Does nothing unless WooCommerce is active.
	 */
	public function init() {
		if ( $this->initialized || ! self::is_woocommerce_active() ) {
			return;
		}
		$this->initialized = true;

		add_filter( 'wpda_duplicate_pre_duplicate', array( $this, 'pre_duplicate' ), 10, 3 );
		add_filter( 'wpda_duplicate_user_can_duplicate', array( $this, 'filter_user_can_duplicate' ), 10, 3 );
		add_filter( 'wpda_duplicate_show_editor_button', array( $this, 'filter_editor_button' ), 10, 2 );
		// After our "copy" (priority 10, added first) and WooCommerce's "duplicate" (priority 10, added on init).
		add_filter( 'post_row_actions', array( $this, 'filter_row_actions' ), 20, 2 );
		// After our bulk action (priority 10, added on load-edit.php).
		add_filter( 'bulk_actions-edit-product', array( $this, 'filter_bulk_actions' ), 20 );
		add_filter( 'woocommerce_duplicate_product_exclude_meta', array( $this, 'exclude_meta' ) );
		add_action( 'woocommerce_product_duplicate_before_save', array( $this, 'before_save' ), 5, 2 );
		add_filter( 'woocommerce_new_product_data', array( $this, 'filter_new_product_data' ), 20 );
	}

	/**
	 * Declares compatibility with WooCommerce High-Performance Order Storage (HPOS).
	 */
	public static function declare_compatibility() {
		if ( defined( 'WPDA_DUPLICATE_POST_FILE' ) && class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPDA_DUPLICATE_POST_FILE, true );
		}
	}

	/**
	 * Duplicates products through WooCommerce (filter `wpda_duplicate_pre_duplicate`).
	 *
	 * @param mixed   $pre  Null, or a result from an earlier callback.
	 * @param WP_Post $post Original post.
	 * @param array   $args Engine arguments.
	 * @return mixed New product ID, WP_Error, or $pre unchanged for anything that is not a product.
	 */
	public function pre_duplicate( $pre, $post, $args ) {
		if ( null !== $pre ) {
			return $pre;
		}
		$post = get_post( $post );
		if ( ! $post || 'product' !== $post->post_type || ! class_exists( 'WPDA_Duplicate_Engine' ) ) {
			return $pre;
		}
		$args = is_array( $args ) ? $args : array();
		if ( ! empty( $args['post_type'] ) && 'product' !== $args['post_type'] ) {
			return $pre; // Copying a product into another post type is the generic engine's job.
		}

		$product = wc_get_product( $post->ID );
		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'wpda_duplicate_wc_product', __( 'WooCommerce could not load this product.', 'duplicate-page-or-post' ) );
		}
		$duplicator = $this->get_duplicator();
		if ( ! $duplicator ) {
			return new WP_Error( 'wpda_duplicate_wc_unavailable', __( 'The WooCommerce product duplicator is not available. WooCommerce 3.0 or newer is required.', 'duplicate-page-or-post' ) );
		}

		$engine  = WPDA_Duplicate_Engine::instance();
		$pending = array(
			'original_id'     => (int) $product->get_id(),
			'name'            => $this->get_copy_title( $engine, $post, $args ),
			'status'          => $engine->resolve_status( $post, $args ),
			'author'          => isset( $args['author'] ) ? absint( $args['author'] ) : 0,
			'date'            => null,
			'object'          => null,
			'awaiting_insert' => false,
		);
		if ( 'future' === $pending['status'] ) {
			// WooCommerce gives the copy a new date; a scheduled copy keeps the original's publish date.
			$date            = $product->get_date_created( 'edit' );
			$pending['date'] = $date ? $date->getTimestamp() : null;
		}

		// Save the outer state in case a WooCommerce hook duplicates another product meanwhile.
		$previous      = $this->pending;
		$this->pending = $pending;
		$duplicate     = null;
		$error         = null;
		try {
			$duplicate = $duplicator->product_duplicate( $product );
		} catch ( Exception $e ) {
			$error = new WP_Error( 'wpda_duplicate_wc_failed', wp_strip_all_tags( $e->getMessage() ) );
		}
		$created       = $this->pending['object'];
		$this->pending = $previous;

		if ( ! $error && ( ! $duplicate instanceof WC_Product || ! $duplicate->get_id() ) ) {
			$error = new WP_Error( 'wpda_duplicate_wc_failed', __( 'WooCommerce could not create the copy of this product.', 'duplicate-page-or-post' ) );
		}
		if ( $error ) {
			if ( $created instanceof WC_Product && $created->get_id() ) {
				$created->delete( true ); // Remove a half-made copy (its variations go with it).
			}
			return $error;
		}

		// Same actions as WooCommerce's own "Duplicate" link, so extensions copy their extra data too.
		do_action( 'woocommerce_product_duplicate', $duplicate, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
		if ( function_exists( 'wc_do_deprecated_action' ) ) {
			wc_do_deprecated_action( 'woocommerce_duplicate_product', array( $duplicate->get_id(), get_post( $product->get_id() ) ), '3.0', 'Use woocommerce_product_duplicate action instead.' );
		}

		return (int) $duplicate->get_id();
	}

	/**
	 * Gives the product copy our title, status and date before WooCommerce saves it.
	 *
	 * @param WC_Product $duplicate Copy, not saved yet.
	 * @param WC_Product $original  Product being copied (a variation for variation copies).
	 */
	public function before_save( $duplicate, $original ) {
		if ( empty( $this->pending ) || null !== $this->pending['object'] || ! $duplicate instanceof WC_Product
			|| ! $original instanceof WC_Product || (int) $original->get_id() !== $this->pending['original_id'] ) {
			return;
		}
		$duplicate->set_name( $this->pending['name'] );
		$duplicate->set_status( $this->pending['status'] );
		if ( $this->pending['date'] ) {
			$duplicate->set_date_created( $this->pending['date'] );
		}
		$this->pending['object']          = $duplicate;
		$this->pending['awaiting_insert'] = $this->pending['author'] > 0;
	}

	/**
	 * Sets the author override ($args['author']) when WooCommerce inserts the product copy.
	 *
	 * @param array $data Post data for wp_insert_post().
	 * @return array
	 */
	public function filter_new_product_data( $data ) {
		if ( ! empty( $this->pending['awaiting_insert'] ) && is_array( $data ) ) {
			$data['post_author']              = $this->pending['author'];
			$this->pending['awaiting_insert'] = false;
		}
		return $data;
	}

	/**
	 * Never copies our "copy of" marker: the engine sets it for the new product, and a copy made with
	 * WooCommerce's own button must not point at the original of the original.
	 *
	 * @param array $exclude Meta keys WooCommerce leaves out of the copy.
	 * @return array
	 */
	public function exclude_meta( $exclude ) {
		$exclude   = is_array( $exclude ) ? $exclude : array();
		$exclude[] = WPDA_Duplicate_Engine::ORIGINAL_META;
		return $exclude;
	}

	/**
	 * Products: also requires WooCommerce's own duplicate capability (default `manage_woocommerce`).
	 *
	 * @param bool        $can     Whether the user may duplicate.
	 * @param WP_Post|int $post    Post.
	 * @param int         $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function filter_user_can_duplicate( $can, $post, $user_id = 0 ) {
		$post = get_post( $post );
		if ( ! $can || ! $post || 'product' !== $post->post_type ) {
			return $can;
		}
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		return user_can( $user_id, self::get_wc_capability() );
	}

	/**
	 * Products list: one "Duplicate" link only. When our `copy` link is there, WooCommerce's `duplicate` goes.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public function filter_row_actions( $actions, $post ) {
		if ( is_array( $actions ) && isset( $actions['copy'], $actions['duplicate'] ) && $post instanceof WP_Post
			&& 'product' === $post->post_type && is_string( $actions['copy'] )
			&& false !== strpos( $actions['copy'], 'wpdevart_duplicate_post_page' ) ) {
			unset( $actions['duplicate'] );
		}
		return $actions;
	}

	/**
	 * Products list: the Duplicate bulk action only for users WooCommerce allows to duplicate products
	 * (every product would be refused for the others).
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public function filter_bulk_actions( $actions ) {
		if ( is_array( $actions ) && class_exists( 'WPDA_Duplicate_Links' ) && isset( $actions[ WPDA_Duplicate_Links::BULK_ACTION ] )
			&& ! current_user_can( self::get_wc_capability() ) ) {
			unset( $actions[ WPDA_Duplicate_Links::BULK_ACTION ] );
		}
		return $actions;
	}

	/**
	 * Product edit screen: WooCommerce's "Copy to a new draft" stays, so our editor button is hidden
	 * wherever WooCommerce shows its own.
	 *
	 * @param bool         $show Whether to show our button.
	 * @param WP_Post|null $post Post being edited.
	 * @return bool
	 */
	public function filter_editor_button( $show, $post = null ) {
		$post = get_post( $post );
		if ( $show && $post && 'product' === $post->post_type
			&& self::find_wc_duplicator( 'post_submitbox_start', 'dupe_button' )
			&& current_user_can( self::get_wc_capability() ) ) {
			return false;
		}
		return $show;
	}

	/**
	 * WooCommerce re-creates its duplicator on 'init' in wp-admin. If we loaded the class file before that,
	 * WooCommerce's include_once is skipped, so give it its usual instance (and buttons) back.
	 */
	public function restore_wc_duplicate_ui() {
		if ( class_exists( 'WC_Admin_Post_Types', false ) && class_exists( 'WC_Admin_Duplicate_Product', false )
			&& ! function_exists( 'duplicate_post_plugin_activation' )
			&& ! self::find_wc_duplicator( 'admin_action_duplicate_product', 'duplicate_product_action' ) ) {
			new WC_Admin_Duplicate_Product();
		}
	}

	/**
	 * Title of the product copy: $args['title'] wins, else the engine's prefix + title + suffix rule.
	 *
	 * @param WPDA_Duplicate_Engine $engine Engine.
	 * @param WP_Post               $post   Original.
	 * @param array                 $args   Engine arguments.
	 * @return string
	 */
	private function get_copy_title( $engine, $post, $args ) {
		if ( isset( $args['title'] ) && is_scalar( $args['title'] ) ) {
			return (string) $args['title'];
		}
		return (string) $engine->build_title( $post, $args );
	}

	/**
	 * Returns WooCommerce's duplicator without adding a second set of WooCommerce hooks.
	 *
	 * The class file creates an instance when it loads and its constructor adds the "Duplicate" row link,
	 * the "Copy to a new draft" button and the admin action. We reuse WooCommerce's registered instance
	 * when there is one; otherwise we create one and remove every hook it added.
	 *
	 * @return WC_Admin_Duplicate_Product|null
	 */
	private function get_duplicator() {
		if ( null !== $this->duplicator ) {
			return $this->duplicator;
		}

		$duplicator = self::find_wc_duplicator( 'admin_action_duplicate_product', 'duplicate_product_action' );
		if ( ! $duplicator ) {
			$loaded_here = false;
			if ( ! class_exists( 'WC_Admin_Duplicate_Product', false ) ) {
				$file = WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
				if ( ! is_readable( $file ) ) {
					return null;
				}
				$duplicator  = include_once $file; // Returns the instance the file creates.
				$loaded_here = true;
			}
			if ( ! $duplicator instanceof WC_Admin_Duplicate_Product ) {
				if ( ! class_exists( 'WC_Admin_Duplicate_Product', false ) ) {
					return null;
				}
				$duplicator = new WC_Admin_Duplicate_Product();
			}
			self::remove_object_hooks( $duplicator );

			// Also while 'init' runs: products can be loaded from init priority 0 on, and WooCommerce
			// creates its own duplicator at priority 10.
			if ( $loaded_here && is_admin() && ( ! did_action( 'init' ) || doing_action( 'init' ) ) ) {
				add_action( 'init', array( $this, 'restore_wc_duplicate_ui' ), 11 );
			}
		}

		if ( ! method_exists( $duplicator, 'product_duplicate' ) ) {
			return null; // WooCommerce older than 3.0.
		}
		$this->duplicator = $duplicator;
		return $duplicator;
	}

	/**
	 * WooCommerce's capability for duplicating products.
	 *
	 * @return string
	 */
	private static function get_wc_capability() {
		return apply_filters( 'woocommerce_duplicate_product_capability', 'manage_woocommerce' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
	}

	/**
	 * Callbacks registered on a hook, as priority => callbacks (WP_Hook on WP 4.7+, plain array on 4.6).
	 *
	 * @param string $hook_name Hook name.
	 * @return array
	 */
	private static function get_hook_callbacks( $hook_name ) {
		global $wp_filter;
		if ( ! isset( $wp_filter[ $hook_name ] ) ) {
			return array();
		}
		$hook = $wp_filter[ $hook_name ];
		if ( is_object( $hook ) && isset( $hook->callbacks ) && is_array( $hook->callbacks ) ) {
			return $hook->callbacks;
		}
		return is_array( $hook ) ? $hook : array();
	}

	/**
	 * Finds the WC_Admin_Duplicate_Product instance hooked to $hook_name with $method.
	 *
	 * @param string $hook_name Hook name.
	 * @param string $method    Method name.
	 * @return WC_Admin_Duplicate_Product|null
	 */
	private static function find_wc_duplicator( $hook_name, $method ) {
		foreach ( self::get_hook_callbacks( $hook_name ) as $callbacks ) {
			foreach ( (array) $callbacks as $callback ) {
				// is_array() first: a Closure callback cannot be read with [0].
				if ( isset( $callback['function'] ) && is_array( $callback['function'] ) && isset( $callback['function'][0], $callback['function'][1] )
					&& $callback['function'][0] instanceof WC_Admin_Duplicate_Product && $method === $callback['function'][1] ) {
					return $callback['function'][0];
				}
			}
		}
		return null;
	}

	/**
	 * Removes every hook callback that belongs to $owner.
	 *
	 * @param object $owner Instance whose callbacks are removed.
	 */
	private static function remove_object_hooks( $owner ) {
		global $wp_filter;
		if ( empty( $wp_filter ) || ! is_array( $wp_filter ) ) {
			return;
		}
		$found = array();
		foreach ( array_keys( $wp_filter ) as $hook_name ) {
			foreach ( self::get_hook_callbacks( $hook_name ) as $priority => $callbacks ) {
				foreach ( (array) $callbacks as $callback ) {
					if ( isset( $callback['function'] ) && is_array( $callback['function'] ) && isset( $callback['function'][0] )
						&& $callback['function'][0] === $owner ) {
						$found[] = array( $hook_name, $callback['function'], $priority );
					}
				}
			}
		}
		// Removed after the scan, so the hook list is not changed while it is read.
		foreach ( $found as $hook ) {
			remove_filter( $hook[0], $hook[1], $hook[2] );
		}
	}
}

add_action( 'before_woocommerce_init', array( 'WPDA_Duplicate_WooCommerce', 'declare_compatibility' ) );
