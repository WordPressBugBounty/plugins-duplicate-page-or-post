<?php
/**
 * Navigation menu duplication (F14): Appearance > Duplicate Menu.
 *
 * Copies a classic menu (nav_menu term + nav_menu_item posts) with every item, in the same order and nesting,
 * with all item fields and all item meta (the meta rows are copied byte for byte; only the parent item IDs
 * are remapped to the new items). The copy is not assigned to any theme location.
 *
 * Hooks:
 * - filter `wpda_duplicate_menu_excluded_meta_keys` ( string[] $keys, WP_Term $menu ): item meta keys that are not copied.
 * - action `wpda_duplicate_menu_after` ( int $new_menu_id, WP_Term $menu, int[] $item_map ): after a menu was copied;
 *   $item_map maps old item IDs to new item IDs.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duplicates classic navigation menus.
 */
class WPDA_Duplicate_Menus {

	/**
	 * Admin page slug (Appearance > Duplicate Menu).
	 */
	const PAGE_SLUG = 'wpda_duplicate_menu';

	/**
	 * Nonce action and field of the form.
	 */
	const NONCE_ACTION = 'wpda_duplicate_menu';
	const NONCE_FIELD  = 'wpda_duplicate_menu_nonce';

	/**
	 * Script handle.
	 */
	const SCRIPT = 'wpda-duplicate-menus';

	/**
	 * Single instance.
	 *
	 * @var WPDA_Duplicate_Menus|null
	 */
	private static $instance = null;

	/**
	 * Item meta keys that are never copied (editing locks and trash bookkeeping).
	 *
	 * @var string[]
	 */
	private static $excluded_meta_keys = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_wp_desired_post_slug',
		'_wpda_duplicate_original',
	);

	/**
	 * Hook suffix of the admin page.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Error of the last form submit, shown on the page.
	 *
	 * @var WP_Error|null
	 */
	private $error = null;

	/**
	 * Values of the last failed form submit, so the form keeps them.
	 *
	 * @var array
	 */
	private $posted = array(
		'menu' => 0,
		'name' => '',
	);

	/**
	 * Returns the instance.
	 *
	 * @return WPDA_Duplicate_Menus
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers the hooks.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * URL of the Duplicate Menu page (raw: escape it on output).
	 *
	 * @param int $menu_id Menu to preselect (optional).
	 * @return string
	 */
	public static function page_url( $menu_id = 0 ) {
		$url     = admin_url( 'themes.php?page=' . self::PAGE_SLUG );
		$menu_id = absint( $menu_id );
		if ( $menu_id ) {
			$url = add_query_arg( 'menu', $menu_id, $url );
		}
		return $url;
	}

	/**
	 * Default name of a copy: "{name} (Copy)", or "{name} (Copy 2)" and so on when that name is taken.
	 *
	 * @param int|string|WP_Term $menu Menu ID, slug, name or object.
	 * @return string
	 */
	public static function get_default_name( $menu ) {
		$menu = wp_get_nav_menu_object( $menu );
		if ( ! $menu ) {
			return '';
		}
		/* translators: %s: menu name. */
		$name   = sprintf( __( '%s (Copy)', 'duplicate-page-or-post' ), $menu->name );
		$number = 1;
		while ( $number < 100 && self::menu_name_exists( $name ) ) {
			++$number;
			/* translators: 1: menu name, 2: number of the copy. */
			$name = sprintf( __( '%1$s (Copy %2$d)', 'duplicate-page-or-post' ), $menu->name, $number );
		}
		return $name;
	}

	/**
	 * Copies a menu with all its items. Does not check permissions (callers do) and assigns no theme location.
	 *
	 * @param int|string|WP_Term $menu Menu ID, slug, name or object.
	 * @param string             $name Name of the new menu (plain text, not slashed). Empty = default name.
	 * @return int|WP_Error ID of the new menu.
	 */
	public function duplicate( $menu, $name = '' ) {
		$source = wp_get_nav_menu_object( $menu );
		if ( ! $source ) {
			return new WP_Error( 'wpda_duplicate_menu_missing', __( 'The menu you want to duplicate does not exist.', 'duplicate-page-or-post' ) );
		}
		$name = trim( (string) $name );
		if ( '' === $name ) {
			$name = self::get_default_name( $source );
		}

		$new_menu_id = wp_update_nav_menu_object(
			0,
			wp_slash(
				array(
					'menu-name'   => $name,
					'description' => $source->description,
				)
			)
		);
		if ( is_wp_error( $new_menu_id ) ) {
			return $new_menu_id;
		}
		if ( ! $new_menu_id ) {
			return new WP_Error( 'wpda_duplicate_menu_failed', __( 'The new menu could not be created.', 'duplicate-page-or-post' ) );
		}
		$new_menu_id = (int) $new_menu_id;

		// 1. Create every item first, so all new IDs are known before parents are remapped.
		$map = array();
		wp_defer_term_counting( true );
		foreach ( $this->get_menu_items( $source ) as $item ) {
			$new_item_id = $this->insert_item( $item, $new_menu_id );
			if ( is_wp_error( $new_item_id ) ) {
				wp_defer_term_counting( false );
				$this->rollback( $new_menu_id, $map );
				return $new_item_id;
			}
			$map[ (int) $item->ID ] = $new_item_id;
		}
		wp_defer_term_counting( false );

		// 2. Copy the item meta.
		$excluded = apply_filters( 'wpda_duplicate_menu_excluded_meta_keys', self::$excluded_meta_keys, $source );
		$excluded = is_array( $excluded ) ? $excluded : array();
		foreach ( $map as $old_id => $new_id ) {
			$this->copy_item_meta( $old_id, $new_id, $map, $excluded );
			clean_post_cache( $new_id );
		}

		do_action( 'wpda_duplicate_menu_after', $new_menu_id, $source, $map );

		return $new_menu_id;
	}

	/**
	 * Whether the menu tool is of use on this site: the theme uses classic menus (or widgets, where the
	 * Navigation Menu widget shows them), or classic menus exist. Block themes use the Navigation block
	 * instead, and WordPress hides Appearance > Menus for them.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' ) ) {
			return true;
		}
		$menus = wp_get_nav_menus();

		return ! empty( $menus );
	}

	/**
	 * Adds Appearance > Duplicate Menu (only where classic menus are used, see is_available()).
	 */
	public function register_page() {
		if ( ! self::is_available() ) {
			return;
		}
		$this->hook_suffix = (string) add_theme_page(
			__( 'Duplicate Menu', 'duplicate-page-or-post' ),
			__( 'Duplicate Menu', 'duplicate-page-or-post' ),
			'edit_theme_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		if ( '' !== $this->hook_suffix ) {
			add_action( 'load-' . $this->hook_suffix, array( $this, 'handle_submit' ) );
		}
	}

	/**
	 * Handles the form before any output: duplicates, then redirects to the page with a success notice.
	 */
	public function handle_submit() {
		if ( ! isset( $_POST['wpda_duplicate_menu_submit'] ) ) {
			return;
		}
		check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to duplicate menus.', 'duplicate-page-or-post' ),
				'',
				array( 'response' => 403 )
			);
		}

		$this->posted = array(
			'menu' => isset( $_POST['menu'] ) ? absint( wp_unslash( $_POST['menu'] ) ) : 0,
			'name' => isset( $_POST['menu_name'] ) ? sanitize_text_field( wp_unslash( $_POST['menu_name'] ) ) : '',
		);

		$result = $this->duplicate( $this->posted['menu'], $this->posted['name'] );
		if ( is_wp_error( $result ) ) {
			$this->error = $result;
			return;
		}

		wp_safe_redirect( add_query_arg( 'wpda_menu_duplicated', $result, self::page_url( $this->posted['menu'] ) ) );
		exit;
	}

	/**
	 * Renders the Duplicate Menu page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		$menus    = wp_get_nav_menus();
		$selected = $this->get_selected_menu_id( $menus );
		$default  = $selected ? self::get_default_name( $selected ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Duplicate Menu', 'duplicate-page-or-post' ); ?></h1>
			<?php $this->render_notices(); ?>
			<p><?php esc_html_e( 'Make a copy of a navigation menu with all its items, in the same order and nesting, with every item setting. The copy is not assigned to any menu location.', 'duplicate-page-or-post' ); ?></p>

			<?php if ( empty( $menus ) ) : ?>
				<p>
					<?php esc_html_e( 'There are no menus to duplicate yet.', 'duplicate-page-or-post' ); ?>
					<?php if ( current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>"><?php esc_html_e( 'Create a menu', 'duplicate-page-or-post' ); ?></a>
					<?php endif; ?>
				</p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( self::page_url() ); ?>">
					<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wpda-duplicate-menu-source"><?php esc_html_e( 'Menu to duplicate', 'duplicate-page-or-post' ); ?></label></th>
							<td>
								<select name="menu" id="wpda-duplicate-menu-source">
									<?php foreach ( $menus as $menu ) : ?>
										<option value="<?php echo esc_attr( $menu->term_id ); ?>" data-wpda-default-name="<?php echo esc_attr( self::get_default_name( $menu ) ); ?>" <?php selected( (int) $menu->term_id, $selected ); ?>><?php echo esc_html( $menu->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpda-duplicate-menu-name"><?php esc_html_e( 'Name of the new menu', 'duplicate-page-or-post' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" name="menu_name" id="wpda-duplicate-menu-name" value="<?php echo esc_attr( $this->posted['name'] ); ?>" placeholder="<?php echo esc_attr( $default ); ?>" />
								<p class="description"><?php esc_html_e( 'Leave empty to use the name shown in the field.', 'duplicate-page-or-post' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Duplicate Menu', 'duplicate-page-or-post' ), 'primary', 'wpda_duplicate_menu_submit' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Loads the script on Appearance > Menus (the "Duplicate this menu" link) and on our page.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_scripts( $hook_suffix ) {
		if ( 'nav-menus.php' === $hook_suffix ) {
			// Set by wp-admin/nav-menus.php before the admin header loads.
			$menu_id = isset( $GLOBALS['nav_menu_selected_id'] ) ? absint( $GLOBALS['nav_menu_selected_id'] ) : 0;
			if ( ! $menu_id || ! is_nav_menu( $menu_id ) || ! current_user_can( 'edit_theme_options' ) ) {
				return;
			}
			$this->enqueue_script();
			wp_localize_script(
				self::SCRIPT,
				'wpdaDuplicateMenus',
				array(
					'url'  => self::page_url( $menu_id ),
					'text' => __( 'Duplicate this menu', 'duplicate-page-or-post' ),
				)
			);
		} elseif ( '' !== $this->hook_suffix && $hook_suffix === $this->hook_suffix ) {
			$this->enqueue_script();
		}
	}

	/**
	 * Enqueues admin/js/wpda-duplicate-menus.js.
	 */
	private function enqueue_script() {
		$main = defined( 'WPDA_DUPLICATE_POST_FILE' ) ? WPDA_DUPLICATE_POST_FILE : dirname( __DIR__ ) . '/wpdevart-duplicate-post.php';
		$path = dirname( $main ) . '/admin/js/wpda-duplicate-menus.js';
		wp_enqueue_script(
			self::SCRIPT,
			plugins_url( 'admin/js/wpda-duplicate-menus.js', $main ),
			array( 'jquery' ),
			file_exists( $path ) ? (string) filemtime( $path ) : false,
			true
		);
	}

	/**
	 * Prints the success or error notice of the last submit.
	 */
	private function render_notices() {
		if ( $this->error ) {
			echo '<div class="notice notice-error"><p>' . wp_kses_post( $this->error->get_error_message() ) . '</p></div>';
			return;
		}

		// Read-only display parameter set by our own redirect after a successful, nonce-checked submit.
		$new_id   = isset( $_GET['wpda_menu_duplicated'] ) ? absint( wp_unslash( $_GET['wpda_menu_duplicated'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$new_menu = $new_id ? wp_get_nav_menu_object( $new_id ) : false;
		if ( ! $new_menu ) {
			return;
		}
		$edit_url = add_query_arg(
			array(
				'action' => 'edit',
				'menu'   => (int) $new_menu->term_id,
			),
			admin_url( 'nav-menus.php' )
		);
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				/* translators: %s: name of the new menu. */
				printf( esc_html__( 'Menu duplicated. The new menu is %s.', 'duplicate-page-or-post' ), '<strong>' . esc_html( $new_menu->name ) . '</strong>' );
				?>
				<?php if ( current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' ) ) : ?>
					<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit the new menu', 'duplicate-page-or-post' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Menu preselected in the form: the one just submitted, then ?menu=ID, then the first menu.
	 *
	 * @param WP_Term[] $menus All menus.
	 * @return int
	 */
	private function get_selected_menu_id( $menus ) {
		$ids = array();
		foreach ( (array) $menus as $menu ) {
			$ids[] = (int) $menu->term_id;
		}
		if ( empty( $ids ) ) {
			return 0;
		}

		$wanted = $this->posted['menu'];
		if ( ! $wanted && isset( $_GET['menu'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preselects a form field only.
			$wanted = absint( wp_unslash( $_GET['menu'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return in_array( $wanted, $ids, true ) ? $wanted : $ids[0];
	}

	/**
	 * Every item of a menu (any status but trash/auto-draft), in menu order. Reads the posts directly,
	 * without the `wp_get_nav_menu_items` filter, so plugins that add virtual items do not affect the copy.
	 *
	 * @param WP_Term $menu Menu.
	 * @return WP_Post[]
	 */
	private function get_menu_items( $menu ) {
		$ids = get_objects_in_term( (int) $menu->term_id, 'nav_menu' );
		if ( empty( $ids ) || is_wp_error( $ids ) ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'              => 'nav_menu_item',
				'post__in'               => array_map( 'intval', $ids ),
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);
	}

	/**
	 * Creates the copy of one item (post fields only) and puts it in the new menu.
	 *
	 * @param WP_Post $item    Original item.
	 * @param int     $menu_id New menu ID.
	 * @return int|WP_Error New item ID.
	 */
	private function insert_item( $item, $menu_id ) {
		// wp_insert_post() unslashes its input, so the raw values are slashed first.
		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'             => 'nav_menu_item',
					'post_status'           => $item->post_status,
					'post_title'            => $item->post_title,
					'post_content'          => $item->post_content,
					'post_excerpt'          => $item->post_excerpt,
					'post_content_filtered' => $item->post_content_filtered,
					'post_parent'           => (int) $item->post_parent,
					'menu_order'            => (int) $item->menu_order,
					'post_author'           => (int) $item->post_author,
					'post_password'         => $item->post_password,
					'comment_status'        => $item->comment_status,
					'ping_status'           => $item->ping_status,
				)
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		if ( ! $new_id ) {
			return new WP_Error( 'wpda_duplicate_menu_item_failed', __( 'A menu item could not be copied.', 'duplicate-page-or-post' ) );
		}

		$terms = wp_set_object_terms( $new_id, array( $menu_id ), 'nav_menu' );
		if ( is_wp_error( $terms ) ) {
			wp_delete_post( $new_id, true );
			return $terms;
		}
		return (int) $new_id;
	}

	/**
	 * Copies all meta rows of an item in their original order. `_menu_item_menu_item_parent` points to the
	 * new parent item, and a custom link's `_menu_item_object_id` (its own ID) to the new item.
	 *
	 * @param int      $old_id   Original item ID.
	 * @param int      $new_id   New item ID.
	 * @param int[]    $map      Old item ID => new item ID.
	 * @param string[] $excluded Meta keys to skip.
	 */
	private function copy_item_meta( $old_id, $new_id, $map, $excluded ) {
		global $wpdb;

		// Raw rows in insertion order: get_post_meta() would merge and unserialize them.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id ASC", $old_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( empty( $rows ) ) {
			return;
		}

		$type = '';
		foreach ( $rows as $row ) {
			if ( '_menu_item_type' === $row->meta_key ) {
				$type = (string) $row->meta_value;
				break;
			}
		}

		foreach ( $rows as $row ) {
			$key = (string) $row->meta_key;
			$raw = (string) $row->meta_value;
			if ( in_array( $key, $excluded, true ) ) {
				continue;
			}
			if ( '_menu_item_menu_item_parent' === $key && isset( $map[ (int) $raw ] ) ) {
				$raw = (string) $map[ (int) $raw ];
			} elseif ( '_menu_item_object_id' === $key && 'custom' === $type && (int) $raw === (int) $old_id ) {
				$raw = (string) $new_id;
			}
			self::add_meta_exact( $new_id, $key, $raw );
		}
	}

	/**
	 * Adds a meta row whose stored value equals $raw byte for byte.
	 *
	 * Goes through add_post_meta() (with deep-slashed data, as it unslashes) when the value survives the
	 * unserialize/serialize round trip; otherwise (class not loaded, unusual serialization) the raw string
	 * is inserted directly.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param string $raw     Raw meta_value from the database.
	 */
	private static function add_meta_exact( $post_id, $key, $raw ) {
		global $wpdb;

		$value = maybe_unserialize( $raw );
		if ( ! self::has_incomplete_object( $value ) && maybe_serialize( $value ) === $raw ) {
			add_post_meta( $post_id, wp_slash( $key ), map_deep( $value, array( __CLASS__, 'slash_string' ) ) );
			return;
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->postmeta,
			array(
				'post_id'    => (int) $post_id,
				'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $raw, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			),
			array( '%d', '%s', '%s' )
		);
		wp_cache_delete( (int) $post_id, 'post_meta' );
	}

	/**
	 * Adds slashes to strings only (map_deep() callback; numbers and booleans keep their type).
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function slash_string( $value ) {
		return is_string( $value ) ? addslashes( $value ) : $value;
	}

	/**
	 * Whether a value contains an object other than stdClass (for example of a class that is not loaded)
	 * or is nested too deep to check.
	 *
	 * @param mixed $value Unserialized value.
	 * @param int   $depth Current depth.
	 * @return bool
	 */
	private static function has_incomplete_object( $value, $depth = 0 ) {
		if ( $depth > 50 ) {
			return true; // Deep or recursive structures are stored raw.
		}
		if ( is_object( $value ) ) {
			// Only stdClass is walked; other objects (also of classes not loaded) are stored raw, because
			// map_deep() cannot change readonly properties, enums or objects with magic setters safely.
			if ( 'stdClass' !== get_class( $value ) ) {
				return true;
			}
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( self::has_incomplete_object( $item, $depth + 1 ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Deletes a half-made copy after an error.
	 *
	 * @param int   $menu_id New menu ID.
	 * @param int[] $map     Old item ID => new item ID.
	 */
	private function rollback( $menu_id, $map ) {
		foreach ( $map as $new_item_id ) {
			wp_delete_post( $new_item_id, true );
		}
		wp_delete_term( $menu_id, 'nav_menu' );
	}

	/**
	 * Whether a menu with this name exists.
	 *
	 * @param string $name Menu name (not slashed).
	 * @return bool
	 */
	private static function menu_name_exists( $name ) {
		return (bool) get_term_by( 'name', wp_slash( $name ), 'nav_menu' );
	}
}
