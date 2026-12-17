<?php
/**
 * Settings of Duplicate Page or Post.
 *
 * All settings live in one option, `wpdevart_duplicate_post_admin_parametrs` (the 1.6.7 name). Sites that
 * come from 1.6.7 only have the legacy keys saved; every newer key falls back to its default, and every
 * default reproduces the 1.6.7 behavior.
 *
 * Storage note: `title_prefix` and `title_sufix` are stored slashed, exactly as 1.6.7 stored them (1.6.7
 * saved the raw slashed `$_POST` value). get_all() returns them unslashed, so the values are always plain
 * text for the code that uses them, and going back to 1.6.7 keeps working.
 *
 * `copy_status` is stored with 1.6.7's values only ('1' or '0'). The newer choices 'pending' and 'private'
 * are stored as '0' (draft) plus `copy_status_extended`; get_all() returns them as copy_status. After a
 * downgrade, 1.6.7's settings page then shows (and keeps) "Copy and set as draft", and its save drops the
 * extra key, so copies stay drafts instead of silently taking the original's status.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, sanitizes and saves the plugin settings; decides who may duplicate what.
 */
class WPDA_Duplicate_Settings {

	/**
	 * Option name (unchanged since 1.6.7).
	 */
	const OPTION = 'wpdevart_duplicate_post_admin_parametrs';

	/**
	 * Settings of this request, once WordPress is initialised.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * The raw option value the cache was built from (a changed option rebuilds the cache).
	 *
	 * @var mixed
	 */
	private static $cache_source = null;

	/**
	 * Keys whose value is '1' (yes) or '0' (no).
	 *
	 * @var string[]
	 */
	private static $boolean_keys = array(
		'copy_title',
		'copy_content',
		'copy_excerpt',
		'copy_date',
		'copy_featured_image',
		'copy_template',
		'copy_format',
		'copy_author',
		'copy_password',
		'copy_attachments',
		'copy_comments',
		'copy_categories',
		'copy_tags',
		'copy_taxonomies',
		'copy_menu_order',
		'copy_sticky',
		'copy_parent',
		'copy_slug',
		'copy_children',
		'show_row_link',
		'show_duplicate_edit_link',
		'show_editor_button',
		'show_admin_bar',
		'show_bulk_action',
		'show_original',
	);

	/**
	 * Keys with a fixed list of values.
	 *
	 * @var array
	 */
	private static $choice_keys = array(
		'copy_status'     => array( '1', '0', 'pending', 'private' ),
		'after_duplicate' => array( 'list', 'edit' ),
	);

	/**
	 * Legacy text keys stored slashed (see the file comment).
	 *
	 * @var string[]
	 */
	private static $slashed_keys = array( 'title_prefix', 'title_sufix' );

	/**
	 * Stored key that holds the copy_status values 1.6.7 does not know (see the file comment).
	 */
	const STATUS_EXTENDED_KEY = 'copy_status_extended';

	/**
	 * copy_status values that 1.6.7's settings page cannot show; stored as '0' (draft) + STATUS_EXTENDED_KEY.
	 *
	 * @var string[]
	 */
	private static $extended_statuses = array( 'pending', 'private' );

	/**
	 * Post types that are never offered: internal types, and orders/coupons (Premium features; copying
	 * them as plain posts is unsafe).
	 *
	 * @var string[]
	 */
	private static $excluded_post_types = array(
		'attachment',
		'revision',
		'nav_menu_item',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_font_family',
		'wp_font_face',
		'wp_navigation',
		'product_variation',
		'shop_order',
		'shop_order_refund',
		'shop_order_placehold',
		'shop_coupon',
		'shop_subscription',
		// Advanced Custom Fields internals: a field group's fields are separate posts with unique keys, so a
		// plain copy would be broken (ACF has its own Duplicate link for these).
		'acf-field-group',
		'acf-field',
		'acf-post-type',
		'acf-taxonomy',
		'acf-ui-options-page',
	);

	/**
	 * Default settings. Each default keeps the 1.6.7 behavior.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		$defaults = array(
			// Legacy keys (1.6.7).
			'title_prefix'             => '',
			'copy_title'               => '1',
			'title_sufix'              => '',
			'copy_content'             => '1',
			'copy_excerpt'             => '1',
			'copy_date'                => '1',
			'copy_status'              => '1',
			'copy_featured_image'      => '1',
			'copy_template'            => '1',
			'copy_format'              => '1',
			'copy_author'              => '1',
			'copy_password'            => '1',
			'copy_attachments'         => '1',
			'copy_comments'            => '1',
			'copy_categories'          => '1',
			'copy_tags'                => '1',
			// What to copy.
			'post_types'               => array( 'post', 'page' ),
			'copy_taxonomies'          => '1',
			'exclude_taxonomies'       => array(),
			'exclude_meta'             => '',
			'copy_menu_order'          => '1',
			'copy_sticky'              => '0',
			'copy_parent'              => '1',
			'copy_slug'                => '1',
			'copy_children'            => '0',
			// Behavior and display.
			'after_duplicate'          => 'list',
			'link_text'                => '',
			'show_row_link'            => '1',
			'show_duplicate_edit_link' => '0',
			'show_editor_button'       => '1',
			'show_admin_bar'           => '1',
			'show_bulk_action'         => '1',
			'show_original'            => '1',
			// Permissions: empty = every role (1.6.7 behavior).
			'allowed_roles'            => array(),
		);

		/**
		 * Filters the default settings. Add-ons may add their own keys here; save() then accepts them.
		 *
		 * @param array $defaults Default settings.
		 */
		$defaults = apply_filters( 'wpda_duplicate_default_settings', $defaults );

		return is_array( $defaults ) ? $defaults : array();
	}

	/**
	 * All settings: the defaults merged with the saved option (saved values win for known keys only).
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION );

		if ( null !== self::$cache && self::$cache_source === $saved ) {
			return self::$cache;
		}

		$settings = self::get_defaults();
		if ( is_array( $saved ) ) {
			foreach ( $settings as $key => $default ) {
				if ( array_key_exists( $key, $saved ) ) {
					$settings[ $key ] = self::normalize( $key, $saved[ $key ], $default );
				}
			}
			if ( array_key_exists( 'copy_status', $settings ) ) {
				$settings['copy_status'] = self::read_copy_status( $saved, $settings['copy_status'] );
			}
		}

		/**
		 * Filters the settings used by the plugin (values are plain, unslashed).
		 *
		 * @param array $settings Settings.
		 */
		$settings = apply_filters( 'wpda_duplicate_settings', $settings );
		if ( ! is_array( $settings ) ) {
			$settings = self::get_defaults();
		}

		// Cache only after init, so add-on filters added while plugins load are never missed.
		if ( did_action( 'init' ) ) {
			self::$cache        = $settings;
			self::$cache_source = $saved;
		}

		return $settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed The value, or null for an unknown key.
	 */
	public static function get( $key ) {
		$settings = self::get_all();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : null;
	}

	/**
	 * Forgets the settings cached for this request.
	 */
	public static function reset_cache() {
		self::$cache        = null;
		self::$cache_source = null;
	}

	/**
	 * Sanitizes and saves settings.
	 *
	 * Only known keys (see get_defaults()) are read from $input. Known keys missing from $input keep their
	 * current value, and keys already stored that this version does not know (for example the settings
	 * of an inactive add-on) are kept as they are.
	 *
	 * @param array $input Unslashed input, for example wp_unslash( $_POST ).
	 * @return array The array written to the option.
	 */
	public static function save( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::get_defaults();
		$stored   = get_option( self::OPTION );
		$stored   = is_array( $stored ) ? $stored : array();
		$new      = $stored;

		foreach ( $defaults as $key => $default ) {
			$current = array_key_exists( $key, $stored ) ? $stored[ $key ] : $default;
			if ( 'copy_status' === $key ) {
				$current = self::read_copy_status( $stored, $current );
			}
			if ( array_key_exists( $key, $input ) ) {
				$new[ $key ] = self::sanitize_value( $key, $input[ $key ], $current, $default );
			} else {
				$new[ $key ] = $current;
			}
		}

		// Store copy_status in a form 1.6.7 understands (see the file comment).
		unset( $new[ self::STATUS_EXTENDED_KEY ] );
		if ( isset( $new['copy_status'] ) && in_array( $new['copy_status'], self::$extended_statuses, true ) ) {
			$new[ self::STATUS_EXTENDED_KEY ] = $new['copy_status'];
			$new['copy_status']               = '0';
		}

		/**
		 * Filters the sanitized settings right before they are saved. Add-ons can validate their own keys here.
		 *
		 * @param array $new    Sanitized settings, in storage format.
		 * @param array $input  Unslashed input.
		 * @param array $stored Option value before saving.
		 */
		$new = apply_filters( 'wpda_duplicate_sanitize_settings', $new, $input, $stored );
		if ( ! is_array( $new ) ) {
			$new = $stored;
		}

		update_option( self::OPTION, $new );
		self::reset_cache();

		return $new;
	}

	/**
	 * Sanitizes per-call setting overrides (the engine's $args['settings'], API level 1).
	 *
	 * Only known keys (see get_defaults()) are kept, each sanitized like save() does; an invalid value falls back
	 * to the saved setting. The result has the format of get_all() (plain, unslashed values; copy_status as
	 * '1', '0', 'pending' or 'private'). Nothing is saved.
	 *
	 * @param array $overrides Setting key => value.
	 * @return array
	 */
	public static function sanitize_overrides( $overrides ) {
		if ( ! is_array( $overrides ) || ! $overrides ) {
			return array();
		}

		$defaults = self::get_defaults();
		$current  = self::get_all();
		$clean    = array();

		foreach ( $overrides as $key => $value ) {
			if ( ! is_string( $key ) || ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			$default = $defaults[ $key ];
			$now     = array_key_exists( $key, $current ) ? $current[ $key ] : $default;
			// sanitize_value() works on the storage format, in which the title parts are slashed.
			if ( in_array( $key, self::$slashed_keys, true ) && is_string( $now ) ) {
				$now = wp_slash( $now );
			}
			$clean[ $key ] = self::normalize( $key, self::sanitize_value( $key, $value, $now, $default ), $default );
		}

		/**
		 * Filters sanitized per-call setting overrides. Add-ons that registered keys through
		 * 'wpda_duplicate_default_settings' can sanitize their own values here (from $overrides).
		 *
		 * @param array $clean     Sanitized overrides (known keys only), get_all() format.
		 * @param array $overrides Overrides as given.
		 */
		$clean = apply_filters( 'wpda_duplicate_sanitize_overrides', $clean, $overrides );

		return is_array( $clean ) ? $clean : array();
	}

	/**
	 * Post types offered in the settings (WP_Post_Type objects keyed by slug).
	 *
	 * @return WP_Post_Type[]
	 */
	public static function get_available_post_types() {
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );
		foreach ( self::$excluded_post_types as $excluded ) {
			unset( $types[ $excluded ] );
		}

		/**
		 * Filters the post types offered on the Post types tab.
		 *
		 * @param WP_Post_Type[] $types Post type objects keyed by slug.
		 */
		$types = apply_filters( 'wpda_duplicate_available_post_types', $types );

		return is_array( $types ) ? $types : array();
	}

	/**
	 * Slugs of the post types that can be duplicated: the saved selection that is still available.
	 *
	 * @return string[]
	 */
	public static function get_enabled_post_types() {
		$saved   = self::get( 'post_types' );
		$saved   = is_array( $saved ) ? $saved : array();
		$enabled = array_values( array_intersect( $saved, array_keys( self::get_available_post_types() ) ) );

		/**
		 * Filters the post types that can be duplicated.
		 *
		 * @param string[] $enabled Post type slugs.
		 */
		$enabled = apply_filters( 'wpda_duplicate_enabled_post_types', $enabled );

		return is_array( $enabled ) ? array_values( $enabled ) : array();
	}

	/**
	 * Whether a post type can be duplicated.
	 *
	 * @param string|WP_Post_Type $type Post type slug or object.
	 * @return bool
	 */
	public static function is_post_type_enabled( $type ) {
		if ( is_object( $type ) && isset( $type->name ) ) {
			$type = $type->name;
		}
		if ( ! is_string( $type ) || '' === $type ) {
			return false;
		}

		return in_array( $type, self::get_enabled_post_types(), true );
	}

	/**
	 * Whether a user may duplicate a post.
	 *
	 * The post must exist and not be in the trash or an auto-draft, its type must be enabled, and the user
	 * must be able to create posts of that type, edit this post, and have an allowed role.
	 *
	 * @param int|WP_Post $post    Post ID or object.
	 * @param int         $user_id User ID; 0 = current user.
	 * @return bool
	 */
	public static function user_can_duplicate( $post, $user_id = 0 ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return false;
		}

		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$type    = get_post_type_object( $post->post_type );
		$can     = false;

		if ( $user && $type
			&& ! in_array( $post->post_status, array( 'trash', 'auto-draft' ), true )
			&& self::is_post_type_enabled( $post->post_type )
		) {
			$create_cap = isset( $type->cap->create_posts ) ? $type->cap->create_posts : $type->cap->edit_posts;
			$can        = user_can( $user, $create_cap )
				&& user_can( $user, 'edit_post', $post->ID )
				&& self::user_role_allowed( $user );
		}

		/**
		 * Filters whether a user may duplicate a post.
		 *
		 * @param bool    $can     Whether the user may duplicate the post.
		 * @param WP_Post $post    The post.
		 * @param int     $user_id User ID (0 when nobody is logged in).
		 */
		return (bool) apply_filters( 'wpda_duplicate_user_can_duplicate', $can, $post, $user_id );
	}

	/**
	 * Text of the Duplicate links and buttons.
	 *
	 * @return string
	 */
	public static function get_link_text() {
		$text = self::get( 'link_text' );
		$text = is_string( $text ) ? trim( $text ) : '';

		return '' !== $text ? $text : __( 'Duplicate', 'duplicate-page-or-post' );
	}

	/**
	 * Whether a user's role may duplicate (the `allowed_roles` setting only; no other checks).
	 * Empty list = every role. Administrators and multisite super admins are always allowed.
	 *
	 * @param int|WP_User $user User ID or object; 0 = current user.
	 * @return bool
	 */
	public static function user_role_allowed( $user = 0 ) {
		$allowed = self::get( 'allowed_roles' );
		if ( empty( $allowed ) || ! is_array( $allowed ) ) {
			return true;
		}

		if ( ! $user instanceof WP_User ) {
			$user = $user ? get_userdata( absint( $user ) ) : wp_get_current_user();
		}
		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		$roles = (array) $user->roles;
		if ( in_array( 'administrator', $roles, true ) ) {
			return true;
		}
		if ( is_multisite() && is_super_admin( $user->ID ) ) {
			return true;
		}

		return (bool) array_intersect( $roles, $allowed );
	}

	/**
	 * The copy_status value a stored option means: '0' plus a valid copy_status_extended is that value.
	 * A stored 'pending' or 'private' (saved by an early 1.6.8 build) is read as it is.
	 *
	 * @param array $stored   Stored option.
	 * @param mixed $fallback Value when the option says nothing more specific.
	 * @return mixed
	 */
	private static function read_copy_status( $stored, $fallback ) {
		if ( ! is_array( $stored ) || ! isset( $stored['copy_status'], $stored[ self::STATUS_EXTENDED_KEY ] )
			|| ! is_scalar( $stored['copy_status'] ) || '0' !== (string) $stored['copy_status']
			|| ! is_string( $stored[ self::STATUS_EXTENDED_KEY ] )
			|| ! in_array( $stored[ self::STATUS_EXTENDED_KEY ], self::$extended_statuses, true )
		) {
			return $fallback;
		}

		return $stored[ self::STATUS_EXTENDED_KEY ];
	}

	/**
	 * Turns a stored value into the format get_all() returns.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $value   Stored value.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private static function normalize( $key, $value, $default ) {
		if ( is_array( $default ) ) {
			return is_array( $value ) ? array_values( array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : $default;
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( ! is_scalar( $value ) ) {
			return $default;
		}
		$value = (string) $value;

		return in_array( $key, self::$slashed_keys, true ) ? wp_unslash( $value ) : $value;
	}

	/**
	 * Sanitizes one input value; returns it in storage format.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $value   Unslashed input value.
	 * @param mixed  $current Value stored now (kept when the input is invalid).
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private static function sanitize_value( $key, $value, $current, $default ) {
		if ( in_array( $key, self::$boolean_keys, true ) ) {
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			}
			$value = is_scalar( $value ) ? (string) $value : '';

			return in_array( $value, array( '1', '0' ), true ) ? $value : $current;
		}

		if ( isset( self::$choice_keys[ $key ] ) ) {
			$value = is_scalar( $value ) ? (string) $value : '';

			return in_array( $value, self::$choice_keys[ $key ], true ) ? $value : $current;
		}

		switch ( $key ) {
			case 'title_prefix':
			case 'title_sufix':
				return wp_slash( self::sanitize_title_part( $value ) );

			case 'link_text':
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';

			case 'exclude_meta':
				$value = is_scalar( $value ) ? (string) $value : '';

				if ( function_exists( 'sanitize_textarea_field' ) ) {
					return sanitize_textarea_field( $value );
				}

				// WordPress before 4.7: sanitize line by line; sanitize_text_field() alone joins the lines into one key.
				return implode( "\n", array_map( 'sanitize_text_field', preg_split( '/\r\n|\r|\n/', $value ) ) );

			case 'post_types':
				return self::sanitize_list( $value, array_keys( self::get_available_post_types() ) );

			case 'exclude_taxonomies':
				return self::sanitize_list( $value, array_keys( get_taxonomies() ) );

			case 'allowed_roles':
				return self::sanitize_list( $value, array_keys( wp_roles()->roles ) );
		}

		// A key added by an add-on through 'wpda_duplicate_default_settings'.
		if ( is_array( $default ) ) {
			$value = is_array( $value ) ? $value : array();
			$clean = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) && '' !== (string) $item ) {
					$clean[] = sanitize_text_field( (string) $item );
				}
			}

			return $clean;
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $current;
	}

	/**
	 * Sanitizes a title prefix or suffix like 1.6.7 did, but keeps one space at either end, so that
	 * "Copy of " gives "Copy of My page" (sanitize_text_field() alone trims it to "Copy of").
	 *
	 * @param mixed $value Unslashed input.
	 * @return string
	 */
	private static function sanitize_title_part( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		$clean = sanitize_text_field( $value );
		if ( '' === $clean ) {
			return '';
		}
		if ( preg_match( '/^\s/u', $value ) ) {
			$clean = ' ' . $clean;
		}
		if ( preg_match( '/\s$/u', $value ) ) {
			$clean .= ' ';
		}

		return $clean;
	}

	/**
	 * Keeps the items of a submitted list that are in $valid, without duplicates. An empty string marks
	 * "list sent, nothing ticked" and is dropped.
	 *
	 * @param mixed    $value Submitted list (array, or a single scalar).
	 * @param string[] $valid Allowed values.
	 * @return string[]
	 */
	private static function sanitize_list( $value, $valid ) {
		if ( ! is_array( $value ) ) {
			$value = ( is_scalar( $value ) && '' !== (string) $value ) ? array( $value ) : array();
		}
		$valid = array_map( 'strval', $valid );
		$clean = array();
		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = (string) $item;
			if ( in_array( $item, $valid, true ) && ! in_array( $item, $clean, true ) ) {
				$clean[] = $item;
			}
		}

		return $clean;
	}
}
