<?php
/**
 * Duplication engine of Duplicate Page or Post.
 *
 * Copies a post with its meta, terms, post format, sticky flag, comments and (optionally) its child pages.
 * Every copied meta row is byte-identical to the original row, so Gutenberg blocks, Elementor layouts and
 * other serialized or JSON data keep working in the copy.
 *
 * Developer hooks
 * ---------------
 * Actions:
 * - wpda_duplicate_before( WP_Post $post, array $args )
 *       Fires before a post is duplicated.
 * - wpda_duplicate_after( int $new_id, WP_Post $post, array $args )
 *       Fires after a copy was created successfully (also when wpda_duplicate_pre_duplicate made the copy).
 * - wpda_duplicate_settings_tab_content( string $tab_slug )
 *       Settings page: prints the content of a tab added with wpda_duplicate_settings_tabs.
 * - wpda_duplicate_settings_slot( string $slot_id, string $tab_slug )                     (API level 2)
 *       Settings page: prints Premium settings at a fixed place. Fires only while wpda_duplicate_show_premium_upsell
 *       is false (Premium active); otherwise the slot shows locked "(pro)" rows. Callbacks print table rows (<tr>
 *       with a label cell and a field cell, like the free rows); fields named after a setting key added through
 *       wpda_duplicate_default_settings are saved by the Save button (wpda_duplicate_sanitize_settings).
 *       Slots (slot => tab, place): woocommerce => post_types, own panel "WooCommerce" after "Post types";
 *       content_media => what_to_copy, inside "Content" right after "Copy Featured Image"; terms_users =>
 *       what_to_copy, own panel "Categories, tags and users" after "Custom fields"; transfer => what_to_copy, own
 *       panel "Copy to other sites" at the end; display_links => display, at the end of "Where to show Duplicate";
 *       log => tools, own panel "Activity log" after "Tools". An own panel is printed only when the callbacks
 *       printed something.
 * - wpda_duplicate_menu_after( int $new_menu_id, WP_Term $menu, int[] $item_map )
 *       After a navigation menu was duplicated (item_map: old item ID => new item ID).
 *
 * Filters:
 * - wpda_duplicate_args( array $args, WP_Post $post )                                      (API level 1)
 *       Duplication arguments, right after they are filled in and cleaned; cleaned again afterwards. Child pages
 *       get the filtered arguments too. Also runs in is_meta_key_excluded(), so keep callbacks free of side effects.
 * - wpda_duplicate_pre_duplicate( null $pre, WP_Post $post, array $args )
 *       Return the ID of a copy you made yourself to skip the built-in copy, or a WP_Error to stop.
 * - wpda_duplicate_post_data( array $postarr, WP_Post $post, array $args )
 *       Unslashed post data passed to wp_insert_post(). Meta keys given here in meta_input win over the original's.
 * - wpda_duplicate_meta_value( mixed $value, string $meta_key, WP_Post $post, int $new_id, array $args )
 *       Unserialized value of one meta row before it is added to the copy. $args (the duplication arguments)
 *       is passed since API level 1; callbacks registered with 4 arguments keep working.
 * - wpda_duplicate_excluded_meta_keys( string[] $keys, WP_Post $post, array $args )
 *       Meta keys that are not copied; "*" matches any characters (full key, case-sensitive).
 * - wpda_duplicate_taxonomies( string[] $taxonomies, WP_Post $post, array $args )
 *       Taxonomies whose terms are copied.
 * - wpda_duplicate_menu_excluded_meta_keys( string[] $keys, WP_Term $menu )
 *       Menu item meta keys that are not copied when a navigation menu is duplicated.
 * - wpda_duplicate_default_settings( array $defaults )
 * - wpda_duplicate_settings( array $settings )
 * - wpda_duplicate_sanitize_settings( array $new, array $input, array $stored )
 *       Settings right before they are saved.
 * - wpda_duplicate_sanitize_overrides( array $clean, array $overrides )                    (API level 1)
 *       Per-call setting overrides ($args['settings']) after the known keys were sanitized like save() does;
 *       add-ons sanitize their own keys here from the raw $overrides.
 * - wpda_duplicate_available_post_types( WP_Post_Type[] $types )
 * - wpda_duplicate_enabled_post_types( string[] $types )
 * - wpda_duplicate_user_can_duplicate( bool $can, WP_Post $post, int $user_id )
 * - wpda_duplicate_redirect_url( string $url, int $new_id, WP_Post $post, string $context )
 * - wpda_duplicate_row_actions( array $actions, WP_Post $post )
 * - wpda_duplicate_show_editor_button( bool $show, WP_Post $post )
 * - wpda_duplicate_settings_tabs( array $tabs )
 * - wpda_duplicate_show_premium_upsell( bool $show )                                       (API level 1, 2)
 *       Whether the plugin presents Premium. Default: true unless WPDA_DUPLICATE_PREMIUM_VERSION is defined.
 *       API level 2: true = the Upgrade box of the banner, the locked "(pro)" settings rows, the locked previews
 *       of the Premium pages (menu items "… (pro)", slugs wpda_duplicate_premium_generator, _transfer, _presets,
 *       _log, _schedules) and the "Go Premium" link on the Plugins screen; false = none of these, the settings
 *       page fires wpda_duplicate_settings_slot and its banner shows only the support link.
 *       (API level 1 showed a "Premium" settings tab instead; it is gone.)
 * - wpda_duplicate_premium_url( string $url )                                              (API level 1)
 *       Address of the Premium add-on's page.
 *
 * Duplication arguments ($args of duplicate(), resolve_status(), build_title(), resolve_author() and
 * wpda_duplicate_post()), all optional; null or missing means "use the settings":
 * - status        (string) Status of the copy: draft, pending, private, publish, future;
 *                 '1' = same as the original, '0' = draft.
 * - title         (string) Title of the copy, used as it is (no prefix or suffix).
 * - author        (int)    Author of the copy.
 * - post_type     (string) Post type of the copy.
 * - parent        (int)    Parent of the copy.
 * - copy_children (bool)   Whether child pages are copied too.
 * - context       (string) Entry point: row, edit, bulk, admin_bar, editor, api (default) or children.
 * - enforce_caps  (bool)   Default true: a user who cannot publish gets a draft, a user who cannot edit
 *                          other users' posts becomes the author of the copy, child pages the user cannot
 *                          edit are not copied, and only users who may make posts sticky get a sticky copy.
 * - settings      (array)  API level 1. Setting key => value, in the format of WPDA_Duplicate_Settings::get_all(),
 *                          used instead of the saved settings for this call only (copy_* switches, title
 *                          prefix/suffix, copy_status, exclude_meta, exclude_taxonomies, copy_children, ...).
 *                          Unknown keys are ignored; values are sanitized like the settings page does.
 * Other keys are kept and passed to the hooks, so add-ons can carry their own options.
 * Child pages get the same arguments, except: title (their own), parent (the new copy), copy_children (true),
 * context ('children').
 *
 * Public helpers (API level 1; WPDA_DUPLICATE_POST_API >= 1):
 * - get_meta_rows( $meta_type, $object_id )         Raw meta rows of a post, term, user or comment.
 * - write_meta_rows( $meta_type, $object_id, $rows ) Adds raw rows so each stored row is byte-identical.
 * - is_meta_key_excluded( $key, $post, $args )        Whether duplicate() would leave a meta key out.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates copies of posts. It does not check whether the current user may duplicate the post: callers do.
 */
class WPDA_Duplicate_Engine {

	/**
	 * Meta key that stores the ID of the original post on the copy.
	 */
	const ORIGINAL_META = '_wpda_duplicate_original';

	/**
	 * How many levels of child pages are copied at most.
	 */
	const MAX_DEPTH = 10;

	/**
	 * The single instance.
	 *
	 * @var WPDA_Duplicate_Engine|null
	 */
	private static $instance = null;

	/**
	 * Meta keys that are never copied.
	 *
	 * @var string[]
	 */
	private static $always_excluded_meta = array(
		// Editing state, slug and date history, trash data, ping queues.
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_wp_trash_meta_comments_status',
		'_wp_desired_post_slug',
		'_encloseme',
		'_pingme',
		// "Copy of" markers of this plugin and of Yoast Duplicate Post.
		'_wpda_duplicate_original',
		'_dp_original',
		'_dp_is_rewrite_republish_copy',
		'_dp_has_rewrite_republish_copy',
		'_dp_creation_date_gmt',
		// Elementor per-post caches: rebuilt by Elementor when missing; some hold the original's post ID.
		'_elementor_css',
		'_elementor_element_cache',
		'_elementor_page_assets',
		'_elementor_controls_usage',
		'_elementor_markdown_cache',
		'_elementor_screenshot',
		'_elementor_screenshot_failed',
		// Elementor global class usage index: rebuilt for the copy, so the copy joins the reverse index.
		'_elementor_used_global_class',
		'_elementor_used_global_class_preview',
		'_elementor_global_class_usage_indexed',
		'_elementor_global_class_usage_indexed_preview',
		// Elementor kit import marker: "Remove kit" deletes every post that has it, which must not include copies.
		'_elementor_import_session_id',
	);

	/**
	 * Meta keys whose rows in the copy are always exactly the original's rows: never excluded (not even by the
	 * exclude_meta setting or the excluded-keys filter), and removed from the copy when the original has none.
	 *
	 * Elementor prints the custom attributes of atomic widgets unfiltered only when the last editor of the
	 * layout (`_elementor_data_last_editor`) may post unfiltered HTML, and it records the current user whenever
	 * `_elementor_data` is added. Without this, a copy made by an administrator could turn another user's
	 * untrusted layout into a trusted one.
	 *
	 * @var string[]
	 */
	private static $mirrored_meta = array(
		'_elementor_data_last_editor',
	);

	/**
	 * State of the child-page copy that is running (null when none runs): originals already copied, posts
	 * created, and what was left out. Keeps a parent loop (possible through imports or direct database edits)
	 * from copying the same pages again and again.
	 *
	 * @var array|null
	 */
	private $children_run = null;

	/**
	 * Child pages of the last duplicate() call: copied, skipped (not allowed) and cut off by the depth limit.
	 *
	 * @var array
	 */
	private $children_report = array(
		'copied'    => 0,
		'skipped'   => 0,
		'truncated' => false,
	);

	/**
	 * Last setting overrides that were sanitized: array( raw input, sanitized result ), or null. The arguments are
	 * cleaned several times per copy (and per child page), so the same overrides are not sanitized again.
	 *
	 * @var array|null
	 */
	private $overrides_memo = null;

	/**
	 * Settings the engine uses, with their defaults (used only when a value is missing).
	 *
	 * @var array
	 */
	private static $fallback_settings = array(
		'title_prefix'        => '',
		'copy_title'          => '1',
		'title_sufix'         => '',
		'copy_content'        => '1',
		'copy_excerpt'        => '1',
		'copy_date'           => '1',
		'copy_status'         => '1',
		'copy_featured_image' => '1',
		'copy_template'       => '1',
		'copy_format'         => '1',
		'copy_author'         => '1',
		'copy_password'       => '1',
		'copy_comments'       => '1',
		'copy_categories'     => '1',
		'copy_tags'           => '1',
		'copy_taxonomies'     => '1',
		'exclude_taxonomies'  => array(),
		'exclude_meta'        => '',
		'copy_menu_order'     => '1',
		'copy_sticky'         => '0',
		'copy_parent'         => '1',
		'copy_slug'           => '1',
		'copy_children'       => '0',
	);

	/**
	 * Returns the single instance.
	 *
	 * @return WPDA_Duplicate_Engine
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Use instance().
	 */
	private function __construct() {}

	/**
	 * Duplicates a post.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param array       $args Optional arguments, see the file comment.
	 * @return int|WP_Error ID of the copy, or the error.
	 */
	public function duplicate( $post, $args = array() ) {
		if ( null === $this->children_run ) {
			$this->children_report = array(
				'copied'    => 0,
				'skipped'   => 0,
				'truncated' => false,
			);
		}

		$post = $this->load_post( $post );
		if ( ! $post ) {
			return new WP_Error( 'wpda_duplicate_missing', __( 'The item you want to duplicate does not exist.', 'duplicate-page-or-post' ) );
		}
		if ( in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return new WP_Error( 'wpda_duplicate_invalid_status', __( 'Items in the Trash and unsaved drafts cannot be duplicated.', 'duplicate-page-or-post' ) );
		}

		$args = $this->filter_args( $this->normalize_args( $args ), $post );

		/**
		 * Fires before a post is duplicated.
		 *
		 * @param WP_Post $post Original post.
		 * @param array   $args Duplication arguments.
		 */
		do_action( 'wpda_duplicate_before', $post, $args );

		/**
		 * Short-circuits the duplication. Return the ID of a copy you created, or a WP_Error.
		 *
		 * @param null|int|WP_Error $pre  Null to let the engine copy the post.
		 * @param WP_Post           $post Original post.
		 * @param array             $args Duplication arguments.
		 */
		$pre = apply_filters( 'wpda_duplicate_pre_duplicate', null, $post, $args );
		if ( is_wp_error( $pre ) ) {
			return $pre;
		}
		if ( $this->is_post_id( $pre ) ) {
			$new_id = (int) $pre;
			update_post_meta( $new_id, self::ORIGINAL_META, $post->ID );

			/** This action is documented below. */
			do_action( 'wpda_duplicate_after', $new_id, $post, $args );

			return $new_id;
		}

		// A media copy would share the original's file (deleting one deletes the file of both).
		if ( in_array( $post->post_type, array( 'attachment', 'revision' ), true ) ) {
			return new WP_Error( 'wpda_duplicate_unsupported_type', __( 'Media files and revisions cannot be duplicated.', 'duplicate-page-or-post' ) );
		}

		$settings = $this->get_settings( $args );
		$postarr  = $this->build_post_data( $post, $args, $settings );
		if ( is_wp_error( $postarr ) ) {
			return $postarr;
		}

		/**
		 * Filters the data of the copy before it is inserted (unslashed values, as for wp_insert_post()).
		 *
		 * @param array   $postarr Post data.
		 * @param WP_Post $post    Original post.
		 * @param array   $args    Duplication arguments.
		 */
		$filtered = apply_filters( 'wpda_duplicate_post_data', $postarr, $post, $args );
		if ( is_array( $filtered ) ) {
			$postarr = $filtered;
		}
		unset( $postarr['ID'] );

		/*
		 * wp_insert_post() unslashes its input, so the data is slashed first; otherwise every backslash is lost
		 * (Gutenberg's escaped "<" in block attributes became the text "u003c", "C:\Users" became "C:Users").
		 * The after-insert hooks run below, once meta and terms are copied.
		 */
		$new_id = wp_insert_post( $this->slash_deep( $postarr ), true, false );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		if ( ! $new_id ) {
			return new WP_Error( 'wpda_duplicate_insert_failed', __( 'The copy could not be created.', 'duplicate-page-or-post' ) );
		}
		$new_id = (int) $new_id;

		$this->copy_post_meta( $post, $new_id, $args, $settings, $this->get_provided_meta_keys( $postarr ) );
		$this->copy_taxonomies( $post, $new_id, $args, $settings );
		$this->copy_post_format( $post, $new_id, $settings );
		$this->copy_sticky( $post, $new_id, $args, $settings );
		if ( $this->is_on( $settings, 'copy_comments' ) ) {
			$this->copy_comments( $post, $new_id );
		}
		$this->copy_children( $post, $new_id, $args, $settings );

		update_post_meta( $new_id, self::ORIGINAL_META, $post->ID );
		clean_post_cache( $new_id );

		if ( function_exists( 'wp_after_insert_post' ) ) {
			wp_after_insert_post( $new_id, false, null );
		}

		/**
		 * Fires after a post was duplicated.
		 *
		 * @param int     $new_id ID of the copy.
		 * @param WP_Post $post   Original post.
		 * @param array   $args   Duplication arguments.
		 */
		do_action( 'wpda_duplicate_after', $new_id, $post, $args );

		return $new_id;
	}

	/**
	 * Child pages of the last duplicate() call, for the notice shown to the user.
	 *
	 * @return array { copied: int, skipped: int (not allowed for the current user), truncated: bool (deeper
	 *               than the depth limit) }
	 */
	public function get_children_report() {
		return $this->children_report;
	}

	/**
	 * Raw meta rows of an object, in the order they were added (API level 1).
	 *
	 * @param string $meta_type 'post', 'term', 'user' or 'comment'.
	 * @param int    $object_id Object ID.
	 * @return array[] Rows as array( 'meta_key' => string, 'meta_value' => raw string as stored ); empty for an
	 *                 unknown type.
	 */
	public function get_meta_rows( $meta_type, $object_id ) {
		$rows = array();

		foreach ( $this->fetch_meta_rows( $meta_type, $object_id ) as $row ) {
			$rows[] = array(
				'meta_key'   => (string) $row->meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- not a query.
				'meta_value' => $row->meta_value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- not a query.
			);
		}

		return $rows;
	}

	/**
	 * Adds meta rows to an object so that each stored row is byte-identical to the given raw row (API level 1).
	 *
	 * Handles slashing, objects of classes that are not loaded, float precision and registered sanitize
	 * callbacks the same way duplicate() does. Rows the object already has are kept; rows that other plugins'
	 * meta hooks add for one of these keys while they are written are removed.
	 *
	 * @param string $meta_type 'post', 'term', 'user' or 'comment'.
	 * @param int    $object_id Existing object that receives the rows.
	 * @param array  $rows      Rows as returned by get_meta_rows() (arrays or objects with meta_key and meta_value).
	 * @return int Number of rows written.
	 */
	public function write_meta_rows( $meta_type, $object_id, $rows ) {
		$object_id = is_numeric( $object_id ) ? (int) $object_id : 0;
		if ( $object_id <= 0 || ! is_array( $rows ) || ! $rows || ! $this->get_meta_table( $meta_type ) ) {
			return 0;
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( is_object( $row ) ) {
				$row = get_object_vars( $row );
			}
			if ( ! is_array( $row ) || ! isset( $row['meta_key'] ) || ! is_scalar( $row['meta_key'] )
				|| ! array_key_exists( 'meta_value', $row ) || ! ( null === $row['meta_value'] || is_scalar( $row['meta_value'] ) )
			) {
				continue;
			}
			$clean[] = (object) array(
				'meta_key'   => (string) $row['meta_key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- not a query.
				'meta_value' => null === $row['meta_value'] ? null : (string) $row['meta_value'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- not a query.
			);
		}
		if ( ! $clean ) {
			return 0;
		}

		$existing = array();
		foreach ( $this->fetch_meta_rows( $meta_type, $object_id ) as $row ) {
			$existing[ (int) $row->meta_id ] = true;
		}

		return $this->copy_meta_rows( $meta_type, $object_id, $clean, null, array(), $existing );
	}

	/**
	 * Whether duplicate() would leave a meta key out of the copy of a post (API level 1): always-excluded keys,
	 * featured image / template when they are switched off, the exclude_meta setting and the
	 * wpda_duplicate_excluded_meta_keys filter, with the arguments' setting overrides and the wpda_duplicate_args
	 * filter applied. Keys that are always mirrored (`_elementor_data_last_editor`) are never excluded.
	 *
	 * @param string      $key  Meta key.
	 * @param int|WP_Post $post Original post. If it does not exist, only the settings-based keys are checked.
	 * @param array       $args Duplication arguments.
	 * @return bool
	 */
	public function is_meta_key_excluded( $key, $post, $args = array() ) {
		$key = is_scalar( $key ) ? (string) $key : '';
		if ( in_array( $key, self::$mirrored_meta, true ) ) {
			return false;
		}

		$post = $this->load_post( $post );
		$args = $this->normalize_args( $args );
		if ( $post ) {
			$args = $this->filter_args( $args, $post );
		}

		return $this->is_excluded( $key, $this->compile_patterns( $this->get_excluded_meta_keys( $post, $args, $this->get_settings( $args ) ) ) );
	}

	/**
	 * Status the copy gets.
	 *
	 * Requested status: $args['status'] or the copy_status setting ('1' = same as the original, '0' = draft,
	 * 'pending', 'private'). A scheduled original stays scheduled only when its date is copied. Statuses that
	 * do not fit a new post become draft, and so do publish/future/private when enforce_caps is on and the
	 * current user cannot publish posts of that type.
	 *
	 * @param int|WP_Post $original_post Original post.
	 * @param array       $args          Duplication arguments.
	 * @return string
	 */
	public function resolve_status( $original_post, $args = array() ) {
		$original_post = $this->load_post( $original_post );
		$args          = $this->normalize_args( $args );
		$settings      = $this->get_settings( $args );

		$requested = ( null !== $args['status'] && '' !== $args['status'] ) ? $args['status'] : (string) $settings['copy_status'];

		if ( '1' === $requested ) {
			$status = $original_post ? $original_post->post_status : 'draft';
		} elseif ( '0' === $requested ) {
			$status = 'draft';
		} else {
			$status = sanitize_key( $requested );
		}

		if ( 'future' === $status && ! $this->is_on( $settings, 'copy_date' ) ) {
			$status = 'publish';
		}

		if ( in_array( $status, array( 'inherit', 'auto-draft', 'trash' ), true ) || ! get_post_status_object( $status ) ) {
			$status = 'draft';
		}

		if ( $args['enforce_caps'] && in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
			$type_object = get_post_type_object( $this->get_target_type( $original_post, $args ) );
			$cap         = $type_object ? $type_object->cap->publish_posts : 'publish_posts';
			if ( ! current_user_can( $cap ) ) {
				$status = 'draft';
			}
		}

		return $status;
	}

	/**
	 * Title the copy gets: $args['title'] if given; for child pages the original title; otherwise
	 * title prefix + original title (when copy_title is on) + title suffix. An empty result gives "Untitled".
	 *
	 * @param int|WP_Post $original_post Original post.
	 * @param array       $args          Duplication arguments.
	 * @return string
	 */
	public function build_title( $original_post, $args = array() ) {
		$original_post = $this->load_post( $original_post );
		$args          = $this->normalize_args( $args );
		$original      = $original_post ? (string) $original_post->post_title : '';

		if ( null !== $args['title'] ) {
			$title = $args['title'];
		} elseif ( 'children' === $args['context'] ) {
			$title = $original;
		} else {
			$settings = $this->get_settings( $args );
			$title    = $this->setting_text( $settings, 'title_prefix' )
				. ( $this->is_on( $settings, 'copy_title' ) ? $original : '' )
				. $this->setting_text( $settings, 'title_sufix' );
		}

		return '' === $title ? __( 'Untitled', 'duplicate-page-or-post' ) : $title;
	}

	/**
	 * Author the copy gets: $args['author'] if given; otherwise the original author (copy_author on) or the
	 * current user. With enforce_caps on, a user who cannot edit other users' posts becomes the author, so
	 * nobody creates a post they cannot edit.
	 *
	 * @param int|WP_Post $original_post Original post.
	 * @param array       $args          Duplication arguments.
	 * @return int
	 */
	public function resolve_author( $original_post, $args = array() ) {
		$original_post = $this->load_post( $original_post );
		$args          = $this->normalize_args( $args );

		if ( null !== $args['author'] ) {
			return $args['author'];
		}

		$settings = $this->get_settings( $args );
		$current  = get_current_user_id();
		$author   = $original_post ? (int) $original_post->post_author : 0;

		if ( $current && ( ! $original_post || ! $this->is_on( $settings, 'copy_author' ) ) ) {
			$author = $current;
		}

		if ( $args['enforce_caps'] && $current && $author !== $current ) {
			$type_object = get_post_type_object( $this->get_target_type( $original_post, $args ) );
			$cap         = $type_object ? $type_object->cap->edit_others_posts : 'edit_others_posts';
			if ( ! current_user_can( $cap ) ) {
				$author = $current;
			}
		}

		return $author;
	}

	/**
	 * Post data for wp_insert_post() (unslashed), like 1.6.7 built it, plus menu order and the new settings.
	 *
	 * @param WP_Post $post     Original post.
	 * @param array   $args     Normalized arguments.
	 * @param array   $settings Settings.
	 * @return array|WP_Error
	 */
	private function build_post_data( $post, $args, $settings ) {
		$post_type = $this->get_target_type( $post, $args );
		if ( ! post_type_exists( $post_type ) && $post_type !== $post->post_type ) {
			return new WP_Error( 'wpda_duplicate_invalid_post_type', __( 'The post type of the copy does not exist.', 'duplicate-page-or-post' ) );
		}

		if ( null !== $args['parent'] ) {
			$parent = $args['parent'];
		} elseif ( $this->is_on( $settings, 'copy_parent' ) ) {
			$parent = (int) $post->post_parent;
		} else {
			$parent = 0;
		}

		return array(
			'post_title'            => $this->build_title( $post, $args ),
			'post_type'             => $post_type,
			'post_name'             => $this->is_on( $settings, 'copy_slug' ) ? $post->post_name : '',
			'post_content'          => $this->is_on( $settings, 'copy_content' ) ? $post->post_content : '',
			'post_excerpt'          => $this->is_on( $settings, 'copy_excerpt' ) ? $post->post_excerpt : '',
			'post_date'             => $this->is_on( $settings, 'copy_date' ) ? $post->post_date : '',
			'post_status'           => $this->resolve_status( $post, $args ),
			'post_author'           => $this->resolve_author( $post, $args ),
			'post_password'         => $this->is_on( $settings, 'copy_password' ) ? $post->post_password : '',
			'comment_status'        => $post->comment_status,
			'ping_status'           => $post->ping_status,
			'post_content_filtered' => $post->post_content_filtered,
			'post_mime_type'        => $post->post_mime_type,
			'post_parent'           => $parent,
			'menu_order'            => $this->is_on( $settings, 'copy_menu_order' ) ? (int) $post->menu_order : 0,
		);
	}

	/**
	 * Copies the post meta rows that are not excluded (A2, A3, A4, F3, F4).
	 *
	 * @param WP_Post  $post          Original post.
	 * @param int      $new_id        Copy.
	 * @param array    $args          Normalized arguments.
	 * @param array    $settings      Settings.
	 * @param string[] $provided_keys Keys already set through wpda_duplicate_post_data (they win).
	 */
	private function copy_post_meta( $post, $new_id, $args, $settings, $provided_keys ) {
		$matcher = $this->compile_patterns( $this->get_excluded_meta_keys( $post, $args, $settings ) );
		$rows    = array();
		$keys    = array();

		foreach ( $this->fetch_meta_rows( 'post', $post->ID ) as $row ) {
			$key = (string) $row->meta_key;
			if ( in_array( $key, self::$mirrored_meta, true )
				|| ( ! isset( $provided_keys[ $key ] ) && ! $this->is_excluded( $key, $matcher ) )
			) {
				$rows[]       = $row;
				$keys[ $key ] = true;
			}
		}
		if ( ! $rows ) {
			$this->remove_unmirrored_meta( $new_id, $keys );
			return;
		}

		// Hooks that ran inside wp_insert_post() may have added some of these keys already: remove them, so
		// every copied key ends up with exactly the original's rows (1.6.7 overwrote them too).
		$deleted = array();
		foreach ( $this->fetch_meta_rows( 'post', $new_id ) as $row ) {
			$key = (string) $row->meta_key;
			if ( isset( $keys[ $key ] ) && ! isset( $deleted[ $key ] ) && '' !== $key && '0' !== $key ) {
				delete_metadata( 'post', $new_id, wp_slash( $key ) );
				$deleted[ $key ] = true;
			}
		}

		$this->copy_meta_rows( 'post', $new_id, $rows, $post, $args );
		$this->remove_unmirrored_meta( $new_id, $keys );
	}

	/**
	 * Removes the rows of mirrored keys (see $mirrored_meta) that the original does not have, for example the
	 * `_elementor_data_last_editor` row Elementor records for the user who duplicates. A copied key keeps
	 * exactly the original's rows already (copy_meta_rows()).
	 *
	 * @param int   $new_id Copy.
	 * @param array $copied Keys copied from the original, as array keys.
	 */
	private function remove_unmirrored_meta( $new_id, $copied ) {
		foreach ( self::$mirrored_meta as $key ) {
			if ( ! isset( $copied[ $key ] ) && metadata_exists( 'post', $new_id, $key ) ) {
				delete_post_meta( $new_id, $key );
			}
		}
	}

	/**
	 * Meta keys (and patterns) that are not copied.
	 *
	 * @param WP_Post|null $post     Original post (null: without the wpda_duplicate_excluded_meta_keys filter).
	 * @param array        $args     Normalized arguments.
	 * @param array        $settings Settings.
	 * @return string[]
	 */
	private function get_excluded_meta_keys( $post, $args, $settings ) {
		$keys = self::$always_excluded_meta;
		$post = $post instanceof WP_Post ? $post : null;

		if ( ! $this->is_on( $settings, 'copy_featured_image' ) ) {
			$keys[] = '_thumbnail_id';
		}
		if ( ! $this->is_on( $settings, 'copy_template' ) ) {
			$keys[] = '_wp_page_template';
		}

		$user_keys = preg_split( '/[\r\n,]+/', $this->setting_text( $settings, 'exclude_meta' ) );
		foreach ( (array) $user_keys as $key ) {
			$key = trim( $key );
			if ( '' !== $key ) {
				$keys[] = $key;
			}
		}
		$keys = array_values( array_unique( $keys ) );
		if ( ! $post ) {
			return $keys; // is_meta_key_excluded() for a post that does not exist: the filter expects a post.
		}

		/**
		 * Filters the meta keys that are not copied. "*" matches any characters.
		 *
		 * @param string[] $keys Keys and patterns.
		 * @param WP_Post  $post Original post.
		 * @param array    $args Duplication arguments.
		 */
		$filtered = apply_filters( 'wpda_duplicate_excluded_meta_keys', $keys, $post, $args );

		return is_array( $filtered ) ? $filtered : $keys;
	}

	/**
	 * Splits keys into exact keys and wildcard patterns.
	 *
	 * @param string[] $patterns Keys; "*" matches any characters.
	 * @return array { exact: array key => true, wildcard: string[] (runs of "*" collapsed to one) }
	 */
	private function compile_patterns( $patterns ) {
		$exact    = array();
		$wildcard = array();

		foreach ( (array) $patterns as $pattern ) {
			if ( ! is_scalar( $pattern ) ) {
				continue;
			}
			$pattern = trim( (string) $pattern );
			if ( '' === $pattern ) {
				continue;
			}
			if ( false === strpos( $pattern, '*' ) ) {
				$exact[ $pattern ] = true;
			} else {
				$wildcard[] = preg_replace( '/\*+/', '*', $pattern );
			}
		}

		return array(
			'exact'    => $exact,
			'wildcard' => array_values( array_unique( $wildcard ) ),
		);
	}

	/**
	 * Whether a meta key matches the compiled exclusion list.
	 *
	 * @param string $key     Meta key.
	 * @param array  $matcher Result of compile_patterns().
	 * @return bool
	 */
	private function is_excluded( $key, $matcher ) {
		if ( isset( $matcher['exact'][ $key ] ) ) {
			return true;
		}
		foreach ( $matcher['wildcard'] as $pattern ) {
			if ( self::wildcard_match( $pattern, $key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a whole string matches a pattern in which "*" stands for any characters (none included).
	 * Compares bytes, case-sensitively. Runs in linear-time steps per star (no regular expression, so a
	 * pattern with many stars can neither hang nor fail and let an excluded key through).
	 *
	 * @param string $pattern Pattern.
	 * @param string $subject String to test.
	 * @return bool
	 */
	private static function wildcard_match( $pattern, $subject ) {
		$pattern = (string) $pattern;
		$subject = (string) $subject;
		$p_len   = strlen( $pattern );
		$s_len   = strlen( $subject );
		$p       = 0;
		$s       = 0;
		$star    = -1;
		$mark    = 0;

		while ( $s < $s_len ) {
			if ( $p < $p_len && '*' === $pattern[ $p ] ) {
				$star = $p;
				$mark = $s;
				++$p;
			} elseif ( $p < $p_len && $pattern[ $p ] === $subject[ $s ] ) {
				++$p;
				++$s;
			} elseif ( -1 !== $star ) {
				// Let the last star take one more character and retry the rest of the pattern.
				$p = $star + 1;
				++$mark;
				$s = $mark;
			} else {
				return false;
			}
		}
		while ( $p < $p_len && '*' === $pattern[ $p ] ) {
			++$p;
		}

		return $p === $p_len;
	}

	/**
	 * Meta keys that the (filtered) post data already sets on the copy.
	 *
	 * @param array $postarr Post data passed to wp_insert_post().
	 * @return array Keys as array keys.
	 */
	private function get_provided_meta_keys( $postarr ) {
		$keys = array();

		if ( ! empty( $postarr['meta_input'] ) && is_array( $postarr['meta_input'] ) ) {
			foreach ( array_keys( $postarr['meta_input'] ) as $key ) {
				$keys[ (string) $key ] = true;
			}
		}
		if ( isset( $postarr['_thumbnail_id'] ) ) {
			$keys['_thumbnail_id'] = true;
		}
		if ( ! empty( $postarr['page_template'] ) ) {
			$keys['_wp_page_template'] = true;
		}

		return $keys;
	}

	/**
	 * Adds meta rows to an object so that each stored row is byte-identical to its source row.
	 *
	 * Values go through add_metadata(), which unslashes them (so they are slashed first), and the stored rows
	 * are checked afterwards: a row whose serialized form came out different (float precision, a sanitize
	 * callback) gets the original raw value back. Values that cannot pass through add_metadata() safely
	 * (objects of real classes or of classes not loaded, unreadable serialized strings, empty keys) are
	 * inserted raw.
	 *
	 * Rows that other plugins' meta hooks add for a copied key while the rows are copied are removed at the
	 * end, so every copied key keeps exactly the original's rows. Example: Elementor records the current user
	 * in `_elementor_data_last_editor` whenever `_elementor_data` is added; without this the copy would get a
	 * second row, and the first row (the one Elementor reads) would mark content written by another user as
	 * trusted by the user who duplicated it.
	 *
	 * @param string       $meta_type 'post', 'term', 'user' or 'comment'.
	 * @param int          $object_id Object that receives the rows.
	 * @param object[]     $rows      Source rows (meta_key, meta_value) in meta_id order.
	 * @param WP_Post|null $post      Original post; enables the wpda_duplicate_meta_value filter.
	 * @param array        $args      Normalized duplication arguments (passed to the filter).
	 * @param array        $keep      IDs (as array keys) of rows the object had before; never removed.
	 * @return int Number of rows added.
	 */
	private function copy_meta_rows( $meta_type, $object_id, $rows, $post = null, $args = array(), $keep = array() ) {
		$filter   = $post && has_filter( 'wpda_duplicate_meta_value' );
		$expected = array();
		$raw_rows = false;
		$inserted = array(); // meta_id => true for every row this method added.
		$copied   = array(); // meta_key => true for every key this method copied.

		foreach ( $rows as $row ) {
			$key   = (string) $row->meta_key;
			$raw   = $row->meta_value;
			$value = maybe_unserialize( $raw );

			$copied[ $key ] = true;

			// A serialized string that PHP cannot read any more is copied exactly as it is.
			$broken    = ( false === $value && is_string( $raw ) && 'b:0;' !== trim( $raw ) );
			$unchanged = true;

			if ( $filter && ! $broken ) {
				$before = maybe_serialize( $value );

				/**
				 * Filters the value of one meta row before it is added to the copy.
				 *
				 * @param mixed   $value    Unserialized value.
				 * @param string  $meta_key Meta key.
				 * @param WP_Post $post     Original post.
				 * @param int     $new_id   ID of the copy.
				 * @param array   $args     Duplication arguments (API level 1).
				 */
				$value     = apply_filters( 'wpda_duplicate_meta_value', $value, $key, $post, $object_id, $args );
				$unchanged = ( maybe_serialize( $value ) === $before );
			}

			if ( $broken || '' === $key || '0' === $key || $this->needs_raw_insert( $value ) ) {
				$meta_id = $this->insert_raw_meta( $meta_type, $object_id, $key, $unchanged ? $raw : maybe_serialize( $value ) );
				if ( $meta_id ) {
					$inserted[ $meta_id ] = true;
				}
				$raw_rows = true;
				continue;
			}

			$meta_id = add_metadata( $meta_type, $object_id, wp_slash( $key ), $this->slash_deep( $value ) );
			if ( is_int( $meta_id ) && $meta_id > 0 ) {
				$inserted[ $meta_id ] = true;
				if ( $unchanged ) {
					$expected[ $meta_id ] = array( $key, $raw );
				}
			}
		}

		if ( ( $expected && $this->restore_raw_values( $meta_type, $object_id, $expected ) ) || $raw_rows ) {
			wp_cache_delete( $object_id, $meta_type . '_meta' );
		}

		// Remove rows that hooks added for a copied key while the rows were copied.
		foreach ( $this->fetch_meta_rows( $meta_type, $object_id ) as $row ) {
			$meta_id = (int) $row->meta_id;
			if ( isset( $copied[ (string) $row->meta_key ] ) && ! isset( $inserted[ $meta_id ] ) && ! isset( $keep[ $meta_id ] ) ) {
				delete_metadata_by_mid( $meta_type, $meta_id );
			}
		}

		return count( $inserted );
	}

	/**
	 * Puts the original raw value back into rows whose stored value differs from it.
	 *
	 * @param string $meta_type 'post', 'term', 'user' or 'comment'.
	 * @param int    $object_id Object the rows belong to.
	 * @param array  $expected  meta_id => array( meta_key, raw meta_value ).
	 * @return bool Whether a row was corrected.
	 */
	private function restore_raw_values( $meta_type, $object_id, $expected ) {
		global $wpdb;

		$table = $this->get_meta_table( $meta_type );
		$fixed = false;
		if ( ! $table ) {
			return false;
		}

		foreach ( $this->fetch_meta_rows( $meta_type, $object_id ) as $row ) {
			$meta_id = (int) $row->meta_id;
			if ( ! isset( $expected[ $meta_id ] ) || $expected[ $meta_id ][0] !== (string) $row->meta_key ) {
				continue;
			}
			if ( $expected[ $meta_id ][1] !== $row->meta_value ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- restores the exact original bytes; the cache is cleared by the caller.
				$wpdb->update( $table['table'], array( 'meta_value' => $expected[ $meta_id ][1] ), array( $table['id_column'] => $meta_id ), array( '%s' ), array( '%d' ) );
				$fixed = true;
			}
		}

		return $fixed;
	}

	/**
	 * Whether a value must be stored raw: it holds an object other than stdClass (wp_slash()/wp_unslash()
	 * cannot walk such objects safely; __PHP_Incomplete_Class objects cannot be changed at all) or it is
	 * nested too deeply (or refers to itself).
	 *
	 * @param mixed $value Unserialized value.
	 * @param int   $depth Current depth.
	 * @return bool
	 */
	private function needs_raw_insert( $value, $depth = 0 ) {
		if ( $depth > 64 ) {
			return true;
		}
		if ( is_object( $value ) ) {
			if ( 'stdClass' !== get_class( $value ) ) {
				return true;
			}
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( ( is_array( $item ) || is_object( $item ) ) && $this->needs_raw_insert( $item, $depth + 1 ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Inserts one meta row with an exact raw value. The caller clears the meta cache.
	 *
	 * @param string      $meta_type 'post', 'term', 'user' or 'comment'.
	 * @param int         $object_id Object ID.
	 * @param string      $key       Meta key.
	 * @param string|null $raw       Value exactly as stored in the database.
	 * @return int ID of the new row, 0 on failure.
	 */
	private function insert_raw_meta( $meta_type, $object_id, $key, $raw ) {
		global $wpdb;

		$table = $this->get_meta_table( $meta_type );
		if ( ! $table ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- add_metadata() would change these values (see needs_raw_insert()).
		$result = $wpdb->insert(
			$table['table'],
			array(
				$table['object_column'] => $object_id,
				'meta_key'              => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'            => $raw, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			),
			array( '%d', '%s', '%s' )
		);

		return $result ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Raw meta rows of a post, term, user or comment, in the order they were added.
	 *
	 * @param string $meta_type 'post', 'term', 'user' or 'comment'.
	 * @param int    $object_id Object ID.
	 * @return object[] Rows with meta_id (umeta_id for users), meta_key and meta_value.
	 */
	private function fetch_meta_rows( $meta_type, $object_id ) {
		global $wpdb;

		$object_id = is_numeric( $object_id ) ? (int) $object_id : 0;
		if ( $object_id <= 0 || ! $this->get_meta_table( $meta_type ) ) {
			return array();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the raw rows are needed for a byte-identical copy.
		switch ( $meta_type ) {
			case 'comment':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->commentmeta} WHERE comment_id = %d ORDER BY meta_id ASC", $object_id ) );
				break;
			case 'term':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE term_id = %d ORDER BY meta_id ASC", $object_id ) );
				break;
			case 'user':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id AS meta_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d ORDER BY umeta_id ASC", $object_id ) );
				break;
			default:
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id ASC", $object_id ) );
		}
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Table and columns of a meta type.
	 *
	 * @param string $meta_type 'post', 'term', 'user' or 'comment'.
	 * @return array|null { table, object_column, id_column }, or null for an unknown type (or term meta before
	 *                    WordPress 4.4).
	 */
	private function get_meta_table( $meta_type ) {
		global $wpdb;

		switch ( $meta_type ) {
			case 'post':
				return array(
					'table'         => $wpdb->postmeta,
					'object_column' => 'post_id',
					'id_column'     => 'meta_id',
				);
			case 'comment':
				return array(
					'table'         => $wpdb->commentmeta,
					'object_column' => 'comment_id',
					'id_column'     => 'meta_id',
				);
			case 'term':
				return empty( $wpdb->termmeta ) ? null : array(
					'table'         => $wpdb->termmeta,
					'object_column' => 'term_id',
					'id_column'     => 'meta_id',
				);
			case 'user':
				return array(
					'table'         => $wpdb->usermeta,
					'object_column' => 'user_id',
					'id_column'     => 'umeta_id',
				);
		}

		return null;
	}

	/**
	 * Copies the terms of every taxonomy that is switched on (F2). Post formats are handled by
	 * copy_post_format(), Polylang translation groups are never copied (the copy is not a translation).
	 *
	 * @param WP_Post $post     Original post.
	 * @param int     $new_id   Copy.
	 * @param array   $args     Normalized arguments.
	 * @param array   $settings Settings.
	 */
	private function copy_taxonomies( $post, $new_id, $args, $settings ) {
		$excluded   = is_array( $settings['exclude_taxonomies'] ) ? $settings['exclude_taxonomies'] : array();
		$taxonomies = array();

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			if ( in_array( $taxonomy, array( 'post_format', 'post_translations' ), true ) || in_array( $taxonomy, $excluded, true ) ) {
				continue;
			}
			if ( 'category' === $taxonomy ) {
				$wanted = $this->is_on( $settings, 'copy_categories' );
			} elseif ( 'post_tag' === $taxonomy ) {
				$wanted = $this->is_on( $settings, 'copy_tags' );
			} else {
				$wanted = $this->is_on( $settings, 'copy_taxonomies' );
			}
			if ( $wanted ) {
				$taxonomies[] = $taxonomy;
			}
		}

		/**
		 * Filters the taxonomies whose terms are copied.
		 *
		 * @param string[] $taxonomies Taxonomy names.
		 * @param WP_Post  $post       Original post.
		 * @param array    $args       Duplication arguments.
		 */
		$taxonomies = apply_filters( 'wpda_duplicate_taxonomies', $taxonomies, $post, $args );
		$new_type   = get_post_type( $new_id );

		foreach ( (array) $taxonomies as $taxonomy ) {
			if ( ! is_string( $taxonomy ) || ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( $new_type, $taxonomy ) ) {
				continue;
			}
			$term_ids = wp_get_object_terms(
				$post->ID,
				$taxonomy,
				array(
					'fields'  => 'ids',
					'orderby' => 'term_order',
				)
			);
			// No terms: keep what WordPress gave the copy (the default category, as 1.6.7 did).
			if ( is_wp_error( $term_ids ) || empty( $term_ids ) ) {
				continue;
			}
			wp_set_object_terms( $new_id, array_map( 'intval', $term_ids ), $taxonomy );
		}
	}

	/**
	 * Copies the post format.
	 *
	 * @param WP_Post $post     Original post.
	 * @param int     $new_id   Copy.
	 * @param array   $settings Settings.
	 */
	private function copy_post_format( $post, $new_id, $settings ) {
		if ( ! $this->is_on( $settings, 'copy_format' ) ) {
			return;
		}
		$format = get_post_format( $post );
		if ( $format ) {
			set_post_format( $new_id, $format );
		}
	}

	/**
	 * Makes the copy sticky when the original post is sticky (F9). With enforce_caps on, only for users who
	 * may make posts sticky in WordPress itself (edit_others_posts and publish_posts of the type).
	 *
	 * @param WP_Post $post     Original post.
	 * @param int     $new_id   Copy.
	 * @param array   $args     Normalized arguments.
	 * @param array   $settings Settings.
	 */
	private function copy_sticky( $post, $new_id, $args, $settings ) {
		if ( ! $this->is_on( $settings, 'copy_sticky' )
			|| 'post' !== $post->post_type
			|| 'post' !== get_post_type( $new_id )
			|| ! is_sticky( $post->ID )
		) {
			return;
		}

		if ( $args['enforce_caps'] ) {
			$type_object = get_post_type_object( 'post' );
			$edit_others = $type_object ? $type_object->cap->edit_others_posts : 'edit_others_posts';
			$publish     = $type_object ? $type_object->cap->publish_posts : 'publish_posts';
			if ( ! current_user_can( $edit_others ) || ! current_user_can( $publish ) ) {
				return;
			}
		}

		stick_post( $new_id );
	}

	/**
	 * Copies approved and pending comments with their type, thread structure and meta (A6).
	 *
	 * @param WP_Post $post   Original post.
	 * @param int     $new_id Copy.
	 */
	private function copy_comments( $post, $new_id ) {
		global $wpdb;

		$comments = get_comments(
			array(
				'post_id'                   => $post->ID,
				'orderby'                   => array(
					'comment_date_gmt' => 'ASC',
					'comment_ID'       => 'ASC',
				),
				'update_comment_meta_cache' => false,
			)
		);
		if ( empty( $comments ) || ! is_array( $comments ) ) {
			return;
		}

		$map     = array(); // Old comment ID => new comment ID.
		$orphans = array(); // New comment ID => old parent ID, for replies older than their parent.

		wp_defer_comment_counting( true );

		foreach ( $comments as $comment ) {
			$old_parent = (int) $comment->comment_parent;
			$data       = array(
				'comment_post_ID'      => $new_id,
				'comment_author'       => $comment->comment_author,
				'comment_author_email' => $comment->comment_author_email,
				'comment_author_url'   => $comment->comment_author_url,
				'comment_author_IP'    => $comment->comment_author_IP,
				'comment_date'         => $comment->comment_date,
				'comment_date_gmt'     => $comment->comment_date_gmt,
				'comment_content'      => $comment->comment_content,
				'comment_karma'        => $comment->comment_karma,
				'comment_approved'     => $comment->comment_approved,
				'comment_agent'        => $comment->comment_agent,
				'comment_type'         => $comment->comment_type,
				'comment_parent'       => isset( $map[ $old_parent ] ) ? $map[ $old_parent ] : 0,
				'user_id'              => (int) $comment->user_id,
			);

			// wp_insert_comment() unslashes its input.
			$new_comment_id = (int) wp_insert_comment( $this->slash_deep( $data ) );
			if ( ! $new_comment_id ) {
				continue;
			}

			$map[ (int) $comment->comment_ID ] = $new_comment_id;
			if ( $old_parent && ! $data['comment_parent'] ) {
				$orphans[ $new_comment_id ] = $old_parent;
			}

			$meta_rows = $this->fetch_meta_rows( 'comment', $comment->comment_ID );
			if ( $meta_rows ) {
				$this->copy_meta_rows( 'comment', $new_comment_id, $meta_rows );
				clean_comment_cache( $new_comment_id );
			}
		}

		foreach ( $orphans as $new_comment_id => $old_parent ) {
			if ( isset( $map[ $old_parent ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- links a reply to its copied parent; the cache is cleared below.
				$wpdb->update( $wpdb->comments, array( 'comment_parent' => $map[ $old_parent ] ), array( 'comment_ID' => $new_comment_id ), array( '%d' ), array( '%d' ) );
				clean_comment_cache( $new_comment_id );
			}
		}

		wp_defer_comment_counting( false );
	}

	/**
	 * Copies the child pages of a hierarchical post under the copy, recursively (F15).
	 *
	 * Each original is copied at most once per operation, and posts created by the operation are never
	 * copied again (parent loops made through imports or direct database edits stay bounded). With
	 * enforce_caps on, a child the current user may not edit is skipped together with its own children,
	 * so nobody gets a copy of a private page, draft or password they could not open.
	 *
	 * @param WP_Post $post     Original post.
	 * @param int     $new_id   Copy.
	 * @param array   $args     Normalized arguments.
	 * @param array   $settings Settings.
	 */
	private function copy_children( $post, $new_id, $args, $settings ) {
		$wanted = null === $args['copy_children'] ? $this->is_on( $settings, 'copy_children' ) : $args['copy_children'];
		if ( ! $wanted ) {
			return;
		}

		$new_type = get_post_type( $new_id );
		if ( ! is_post_type_hierarchical( $post->post_type ) || ! $new_type || ! is_post_type_hierarchical( $new_type ) ) {
			return;
		}

		$root = ( null === $this->children_run );
		if ( $root ) {
			$this->children_run = array(
				'originals' => array( (int) $post->ID => true ),
				'created'   => array( (int) $new_id => true ),
				'copied'    => 0,
				'skipped'   => 0,
				'truncated' => false,
			);
		}

		// At the depth limit, only find out whether pages are left out (for the notice).
		$children = $this->get_child_posts( $post, $args['depth'] >= self::MAX_DEPTH ? 2 : -1 );
		if ( $args['depth'] >= self::MAX_DEPTH ) {
			foreach ( $children as $child ) {
				if ( ! $this->is_in_children_run( $child->ID ) ) {
					$this->children_run['truncated'] = true;
				}
			}
			$children = array();
		}

		foreach ( $children as $child ) {
			$child_id = (int) $child->ID;
			// Already copied in this operation, or a copy made by it (a copy created under its own original).
			if ( $this->is_in_children_run( $child_id ) ) {
				continue;
			}
			$this->children_run['originals'][ $child_id ] = true;

			// No current user (cron, CLI): there is nobody to hand other users' content to.
			if ( $args['enforce_caps'] && get_current_user_id() && ! current_user_can( 'edit_post', $child_id ) ) {
				++$this->children_run['skipped'];
				continue;
			}

			// A child that cannot be copied does not stop the others. It inherits the (filtered) arguments:
			// status, author, post type, enforce_caps, setting overrides and any add-on keys.
			$copy = $this->duplicate(
				$child,
				array_merge(
					$args,
					array(
						'title'         => null,
						'parent'        => $new_id,
						'copy_children' => true,
						'context'       => 'children',
						'depth'         => $args['depth'] + 1,
					)
				)
			);
			if ( is_int( $copy ) && $copy > 0 ) {
				$this->children_run['created'][ $copy ] = true;
				++$this->children_run['copied'];
			}
		}

		if ( $root ) {
			$this->children_report = array(
				'copied'    => $this->children_run['copied'],
				'skipped'   => $this->children_run['skipped'],
				'truncated' => $this->children_run['truncated'],
			);
			$this->children_run    = null;
		}
	}

	/**
	 * Direct children of a post (every status except trash and auto-draft), in menu order.
	 *
	 * @param WP_Post $post  Parent post.
	 * @param int     $limit Most children to return; -1 = all.
	 * @return WP_Post[]
	 */
	private function get_child_posts( $post, $limit = -1 ) {
		return get_posts(
			array(
				'post_type'   => $post->post_type,
				'post_parent' => $post->ID,
				'post_status' => array_values( array_diff( get_post_stati(), array( 'trash', 'auto-draft' ) ) ),
				'numberposts' => -1 === $limit ? -1 : max( 1, (int) $limit ),
				'orderby'     => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'lang'        => '', // Polylang: children in every language. get_posts() suppresses filters.
			)
		);
	}

	/**
	 * Whether a post was copied or created by the running child-page copy.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_in_children_run( $post_id ) {
		$post_id = (int) $post_id;

		return isset( $this->children_run['originals'][ $post_id ] ) || isset( $this->children_run['created'][ $post_id ] );
	}

	/**
	 * Fills in and cleans the duplication arguments.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	private function normalize_args( $args ) {
		$args = array_merge(
			array(
				'status'        => null,
				'title'         => null,
				'author'        => null,
				'post_type'     => null,
				'parent'        => null,
				'copy_children' => null,
				'context'       => 'api',
				'enforce_caps'  => true,
				'depth'         => 0,
				'settings'      => array(),
			),
			is_array( $args ) ? $args : array()
		);

		$args['status']        = ( is_string( $args['status'] ) || is_int( $args['status'] ) ) && '' !== (string) $args['status'] ? (string) $args['status'] : null;
		$args['title']         = is_string( $args['title'] ) || is_numeric( $args['title'] ) ? (string) $args['title'] : null;
		$args['author']        = is_numeric( $args['author'] ) && (int) $args['author'] > 0 ? (int) $args['author'] : null;
		$args['post_type']     = is_string( $args['post_type'] ) && '' !== $args['post_type'] ? sanitize_key( $args['post_type'] ) : null;
		$args['parent']        = is_numeric( $args['parent'] ) && (int) $args['parent'] >= 0 ? (int) $args['parent'] : null;
		$args['copy_children'] = null === $args['copy_children'] ? null : (bool) $args['copy_children'];
		$args['context']       = is_string( $args['context'] ) && '' !== $args['context'] ? sanitize_key( $args['context'] ) : 'api';
		$args['enforce_caps']  = null === $args['enforce_caps'] ? true : (bool) $args['enforce_caps'];
		$args['depth']         = absint( $args['depth'] );
		$args['settings']      = $this->sanitize_overrides( $args['settings'] );

		return $args;
	}

	/**
	 * Runs the wpda_duplicate_args filter and cleans the result again. The internal depth counter is kept, so a
	 * filter cannot lift the child-page depth limit.
	 *
	 * @param array   $args Normalized arguments.
	 * @param WP_Post $post Original post.
	 * @return array Normalized arguments.
	 */
	private function filter_args( $args, $post ) {
		/**
		 * Filters the duplication arguments (see the top of this file), for example to apply setting overrides
		 * ($args['settings']) per post type. Child pages run it again with context 'children'.
		 *
		 * @param array   $args Normalized duplication arguments.
		 * @param WP_Post $post Original post.
		 */
		$filtered = apply_filters( 'wpda_duplicate_args', $args, $post );
		if ( ! is_array( $filtered ) || $filtered === $args ) {
			return $args;
		}
		$filtered['depth'] = $args['depth'];

		return $this->normalize_args( $filtered );
	}

	/**
	 * Per-call setting overrides ($args['settings']), sanitized like the settings page does (see
	 * WPDA_Duplicate_Settings::sanitize_overrides()).
	 *
	 * @param mixed $overrides Setting key => value.
	 * @return array
	 */
	private function sanitize_overrides( $overrides ) {
		if ( ! is_array( $overrides ) || ! $overrides ) {
			return array();
		}
		if ( null !== $this->overrides_memo && ( $overrides === $this->overrides_memo[0] || $overrides === $this->overrides_memo[1] ) ) {
			return $this->overrides_memo[1];
		}

		if ( class_exists( 'WPDA_Duplicate_Settings' ) && method_exists( 'WPDA_Duplicate_Settings', 'sanitize_overrides' ) ) {
			$clean = WPDA_Duplicate_Settings::sanitize_overrides( $overrides );
		} else {
			$clean = array_intersect_key( $overrides, self::$fallback_settings );
		}
		$clean = is_array( $clean ) ? $clean : array();

		$this->overrides_memo = array( $overrides, $clean );

		return $clean;
	}

	/**
	 * The post type of the copy.
	 *
	 * @param WP_Post|null $post Original post.
	 * @param array        $args Normalized arguments.
	 * @return string
	 */
	private function get_target_type( $post, $args ) {
		if ( null !== $args['post_type'] ) {
			return $args['post_type'];
		}

		return $post ? $post->post_type : 'post';
	}

	/**
	 * Loads a post by ID or object; never falls back to the global post.
	 *
	 * @param mixed $post Post ID or object.
	 * @return WP_Post|null
	 */
	private function load_post( $post ) {
		if ( is_object( $post ) && isset( $post->ID ) ) {
			$post = $post->ID;
		}
		$post_id = is_numeric( $post ) ? (int) $post : 0;

		return $post_id > 0 ? get_post( $post_id ) : null;
	}

	/**
	 * Plugin settings, with the engine defaults for any missing value and the call's setting overrides on top.
	 *
	 * @param array $args Normalized arguments.
	 * @return array
	 */
	private function get_settings( $args = array() ) {
		$settings = class_exists( 'WPDA_Duplicate_Settings' ) ? WPDA_Duplicate_Settings::get_all() : array();
		$settings = array_merge( self::$fallback_settings, is_array( $settings ) ? $settings : array() );

		if ( ! empty( $args['settings'] ) && is_array( $args['settings'] ) ) {
			$settings = array_merge( $settings, $args['settings'] );
		}

		return $settings;
	}

	/**
	 * Whether a Yes/No setting is "Yes".
	 *
	 * @param array  $settings Settings.
	 * @param string $key      Setting key.
	 * @return bool
	 */
	private function is_on( $settings, $key ) {
		return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) && '1' === (string) $settings[ $key ];
	}

	/**
	 * A text setting as a string.
	 *
	 * @param array  $settings Settings.
	 * @param string $key      Setting key.
	 * @return string
	 */
	private function setting_text( $settings, $key ) {
		return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
	}

	/**
	 * Whether a short-circuit value is a post ID.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function is_post_id( $value ) {
		if ( is_string( $value ) && preg_match( '/^\d+$/', $value ) ) {
			$value = (int) $value;
		}

		return is_int( $value ) && $value > 0;
	}

	/**
	 * Adds slashes to every string in a value (arrays and stdClass objects included), the counterpart of
	 * wp_unslash(). wp_slash() does not walk objects.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private function slash_deep( $value ) {
		return map_deep(
			$value,
			static function ( $item ) {
				return is_string( $item ) ? addslashes( $item ) : $item;
			}
		);
	}
}

/**
 * Duplicates a post (public API).
 *
 * Does not check permissions: check WPDA_Duplicate_Settings::user_can_duplicate() first when acting for a user.
 *
 * @param int|WP_Post $post Post ID or object.
 * @param array       $args Optional arguments: status, title, author, post_type, parent, copy_children,
 *                          context, enforce_caps, settings (see the top of this file).
 * @return int|WP_Error ID of the copy, or the error.
 */
function wpda_duplicate_post( $post, $args = array() ) {
	return WPDA_Duplicate_Engine::instance()->duplicate( $post, $args );
}
