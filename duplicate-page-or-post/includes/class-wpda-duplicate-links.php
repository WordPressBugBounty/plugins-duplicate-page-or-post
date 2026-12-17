<?php
/**
 * Entry points of Duplicate Page or Post: the duplicate request handler, list row links, the bulk action,
 * the admin bar node, the classic and block editor buttons, "Copy of" post states and success notices.
 *
 * The legacy hooks `post_row_actions`, `page_row_actions` and `admin_action_wpdevart_duplicate_post_page`
 * stay registered in admin/admin.php (so third-party remove_filter() calls keep working); their wrappers
 * call filter_row_actions() and handle_duplicate_request() of this class.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the duplicate links and buttons and handles duplicate requests.
 */
class WPDA_Duplicate_Links {

	/**
	 * Admin action of the duplicate URL (unchanged since 1.x).
	 */
	const ACTION = 'wpdevart_duplicate_post_page';

	/**
	 * Nonce action of the duplicate URL (unchanged since 1.x).
	 */
	const NONCE_ACTION = 'wpdevart_clone_post_page_nonce';

	/**
	 * Key of the bulk action.
	 */
	const BULK_ACTION = 'wpda_duplicate';

	/**
	 * Post meta that points a copy to its original (defined by the engine).
	 */
	const ORIGINAL_META = WPDA_Duplicate_Engine::ORIGINAL_META;

	/**
	 * Handle of the block editor script and of the stylesheet.
	 */
	const HANDLE = 'wpda-duplicate-links';

	/**
	 * Contexts a duplicate URL may carry (see the engine's `context` argument).
	 *
	 * @var string[]
	 */
	private static $url_contexts = array( 'row', 'edit', 'editor', 'admin_bar' );

	/**
	 * Query arguments of the result notices on list screens.
	 *
	 * @var string[]
	 */
	private static $notice_args = array( 'wpda_duplicated', 'wpda_new', 'wpda_failed', 'wpda_children', 'wpda_children_skipped', 'wpda_children_deep' );

	/**
	 * The single instance.
	 *
	 * @var WPDA_Duplicate_Links|null
	 */
	private static $instance = null;

	/**
	 * Whether the originals of the listed posts were loaded in one query already.
	 *
	 * @var bool
	 */
	private $originals_primed = false;

	/**
	 * Returns the single instance (created on first call).
	 *
	 * @return WPDA_Duplicate_Links
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers the hooks. Settings and post types are read later, when the hooks run.
	 */
	private function __construct() {
		add_action( 'load-edit.php', array( $this, 'register_bulk_actions' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
		// The admin bar node is added on 'admin_bar_menu' (priority 80) once core has added its own menus,
		// so that "Duplicate" comes right after core's "Edit" node.
		add_action( 'add_admin_bar_menus', array( $this, 'register_admin_bar_node' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'render_classic_original' ) );
		add_action( 'post_submitbox_start', array( $this, 'render_classic_button' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_edit_screen_style' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
		add_filter( 'display_post_states', array( $this, 'filter_post_states' ), 10, 2 );
		// Yoast Duplicate Post copies every meta key it does not exclude, our "Copy of" marker included.
		add_filter( 'duplicate_post_excludelist_filter', array( $this, 'filter_yoast_excludelist' ) );
	}

	/**
	 * Keeps our "Copy of" marker out of copies made by Yoast Duplicate Post, so such a copy is not labelled
	 * as a copy of the post our copy was made from (the engine drops Yoast's markers the same way).
	 *
	 * @param array $meta_keys Meta keys (and patterns) Yoast Duplicate Post does not copy.
	 * @return array
	 */
	public function filter_yoast_excludelist( $meta_keys ) {
		$meta_keys   = is_array( $meta_keys ) ? $meta_keys : array();
		$meta_keys[] = self::ORIGINAL_META;

		return $meta_keys;
	}

	/*
	 * ---------------------------------------------------------------------------------------------
	 * URLs.
	 * ---------------------------------------------------------------------------------------------
	 */

	/**
	 * Duplicate URL of a post (raw, not HTML-escaped: escape it on output with esc_url()).
	 *
	 * Format: admin.php?action=wpdevart_duplicate_post_page&post_id=ID[&wpda_redirect=edit|list][&wpda_context=…]&_wpnonce=…
	 *
	 * @param int|WP_Post $post     Post ID or object.
	 * @param string      $redirect '' = use the "After duplicating" setting, 'edit' = open the copy, 'list' = back to the list.
	 * @param string      $context  Optional entry point passed to the engine: 'row', 'edit', 'editor' or 'admin_bar'.
	 * @return string URL, or '' when the post does not exist.
	 */
	public function get_duplicate_url( $post, $redirect = '', $context = '' ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}

		$args = array(
			'action'  => self::ACTION,
			'post_id' => $post->ID,
		);
		if ( 'edit' === $redirect || 'list' === $redirect ) {
			$args['wpda_redirect'] = $redirect;
		}
		if ( in_array( $context, self::$url_contexts, true ) && 'row' !== $context ) {
			$args['wpda_context'] = $context;
		}
		$args['_wpnonce'] = wp_create_nonce( self::NONCE_ACTION );

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * List screen URL of a post type. Reuses the referer when it is that same list, so that its filters,
	 * search and paging survive the duplicate request.
	 *
	 * @param string $post_type Post type slug.
	 * @return string
	 */
	public function get_list_url( $post_type ) {
		$list = admin_url( 'edit.php' );
		if ( 'post' !== $post_type ) {
			$list = add_query_arg( 'post_type', $post_type, $list );
		}

		$referer = wp_get_referer();
		if ( $referer && $this->is_list_url( $referer, $post_type ) ) {
			$list = remove_query_arg( $this->get_stale_list_args(), $referer );
		}

		return $list;
	}

	/**
	 * Where to send the user after a single duplicate.
	 *
	 * @param int     $new_id   ID of the copy.
	 * @param WP_Post $post     The original.
	 * @param string  $context  Entry point.
	 * @param string  $redirect 'edit', 'list' or '' (= the "After duplicating" setting).
	 * @param array   $notice   Extra notice arguments for the list (child pages copied or left out).
	 * @return string
	 */
	public function get_redirect_url( $new_id, $post, $context = 'row', $redirect = '', $notice = array() ) {
		if ( 'edit' !== $redirect && 'list' !== $redirect ) {
			$redirect = ( 'edit' === WPDA_Duplicate_Settings::get( 'after_duplicate' ) ) ? 'edit' : 'list';
		}

		$url = '';
		if ( 'edit' === $redirect ) {
			// Null when the user cannot edit the copy; the list is used then.
			$url = (string) get_edit_post_link( $new_id, 'raw' );
		}
		if ( '' === $url ) {
			$url = add_query_arg(
				array_merge(
					array(
						'wpda_duplicated' => 1,
						'wpda_new'        => (int) $new_id,
					),
					is_array( $notice ) ? $notice : array()
				),
				$this->get_list_url( $post->post_type )
			);
		}

		/**
		 * Filters the URL the user is sent to after duplicating one post.
		 *
		 * @param string  $url     Redirect URL.
		 * @param int     $new_id  ID of the copy.
		 * @param WP_Post $post    The original.
		 * @param string  $context Entry point: 'row', 'edit', 'editor' or 'admin_bar'.
		 */
		$url = apply_filters( 'wpda_duplicate_redirect_url', $url, (int) $new_id, $post, $context );

		return ( is_string( $url ) && '' !== $url ) ? $url : admin_url();
	}

	/*
	 * ---------------------------------------------------------------------------------------------
	 * Request handler (A5, A6).
	 * ---------------------------------------------------------------------------------------------
	 */

	/**
	 * Handles admin.php?action=wpdevart_duplicate_post_page: checks the nonce and the user's permission,
	 * duplicates the post and redirects. Called by wpda_duplicate_post_admin_panel::duplicate_post_or_page().
	 */
	public function handle_duplicate_request() {
		check_admin_referer( self::NONCE_ACTION );

		// Only a plain positive number is a post ID (an array or "-5" must not turn into post 1 or post 5).
		$raw_id  = isset( $_REQUEST['post_id'] ) ? wp_unslash( $_REQUEST['post_id'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as digits on the next line.
		$post_id = ( is_scalar( $raw_id ) && preg_match( '/^\d+$/', trim( (string) $raw_id ) ) ) ? absint( trim( (string) $raw_id ) ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			wp_die(
				esc_html__( 'The item you want to duplicate does not exist or is in the Trash.', 'duplicate-page-or-post' ),
				esc_html__( 'Item not found', 'duplicate-page-or-post' ),
				array(
					'response'  => 404,
					'back_link' => true,
				)
			);
		}

		if ( ! WPDA_Duplicate_Settings::user_can_duplicate( $post ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to duplicate this item.', 'duplicate-page-or-post' ),
				esc_html__( 'Not allowed', 'duplicate-page-or-post' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		$context  = $this->get_request_context();
		$redirect = isset( $_REQUEST['wpda_redirect'] ) ? sanitize_key( wp_unslash( $_REQUEST['wpda_redirect'] ) ) : '';
		$engine   = WPDA_Duplicate_Engine::instance();
		$new_id   = $engine->duplicate( $post, array( 'context' => $context ) );

		if ( is_wp_error( $new_id ) ) {
			wp_die(
				esc_html( $new_id->get_error_message() ),
				esc_html__( 'Duplicate failed', 'duplicate-page-or-post' ),
				array( 'back_link' => true )
			);
		}
		if ( ! $new_id ) {
			wp_die(
				esc_html__( 'The item could not be duplicated.', 'duplicate-page-or-post' ),
				esc_html__( 'Duplicate failed', 'duplicate-page-or-post' ),
				array( 'back_link' => true )
			);
		}

		$children = $this->get_children_args( $engine->get_children_report() );
		wp_safe_redirect( $this->get_redirect_url( (int) $new_id, $post, $context, $redirect, $children ) );
		exit;
	}

	/**
	 * Notice arguments for the child pages of a duplicate (see WPDA_Duplicate_Engine::get_children_report()).
	 *
	 * @param array $report Children report, or the sum of several.
	 * @return array Query arguments (none when no child page was involved).
	 */
	private function get_children_args( $report ) {
		$args = array();
		if ( ! empty( $report['copied'] ) ) {
			$args['wpda_children'] = (int) $report['copied'];
		}
		if ( ! empty( $report['skipped'] ) ) {
			$args['wpda_children_skipped'] = (int) $report['skipped'];
		}
		if ( ! empty( $report['truncated'] ) ) {
			$args['wpda_children_deep'] = 1;
		}

		return $args;
	}

	/*
	 * ---------------------------------------------------------------------------------------------
	 * List screens: row links (F8, F11), bulk action (F6), notices.
	 * ---------------------------------------------------------------------------------------------
	 */

	/**
	 * Adds "Duplicate" (key `copy`) and "Duplicate & Edit" (key `wpda_duplicate_edit`) to the row actions.
	 * Called by wpda_duplicate_post_admin_panel::duplicate_post_page_link() on post_row_actions/page_row_actions.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post of the row.
	 * @return array
	 */
	public function filter_row_actions( $actions, $post ) {
		$post = get_post( $post );
		if ( ! is_array( $actions ) || ! $post || ! WPDA_Duplicate_Settings::is_post_type_enabled( $post->post_type ) ) {
			return $actions;
		}

		$show_copy = $this->is_on( 'show_row_link' );
		$show_edit = $this->is_on( 'show_duplicate_edit_link' );

		if ( ( $show_copy || $show_edit ) && WPDA_Duplicate_Settings::user_can_duplicate( $post ) ) {
			$title = $this->get_plain_title( $post );

			if ( $show_copy ) {
				// With both links shown, "Duplicate" always returns to the list so the two links differ.
				$actions['copy'] = $this->get_row_link(
					$this->get_duplicate_url( $post, $show_edit ? 'list' : '', 'row' ),
					WPDA_Duplicate_Settings::get_link_text(),
					$title
				);
			}
			if ( $show_edit ) {
				$actions['wpda_duplicate_edit'] = $this->get_row_link(
					$this->get_duplicate_url( $post, 'edit', 'edit' ),
					__( 'Duplicate & Edit', 'duplicate-page-or-post' ),
					$title
				);
			}
		}

		/**
		 * Filters the row actions of a post whose type can be duplicated.
		 *
		 * @param array   $actions Row actions (HTML links keyed by action name).
		 * @param WP_Post $post    The post.
		 */
		return apply_filters( 'wpda_duplicate_row_actions', $actions, $post );
	}

	/**
	 * Hooks the bulk action into the list of every enabled post type (runs on load-edit.php, after init).
	 */
	public function register_bulk_actions() {
		// handle_bulk_actions-{screen} exists since WordPress 4.7; older versions cannot add bulk actions.
		if ( version_compare( get_bloginfo( 'version' ), '4.7', '<' ) || ! $this->is_on( 'show_bulk_action' ) ) {
			return;
		}

		foreach ( WPDA_Duplicate_Settings::get_enabled_post_types() as $post_type ) {
			add_filter( 'bulk_actions-edit-' . $post_type, array( $this, 'add_bulk_action' ) );
			add_filter( 'handle_bulk_actions-edit-' . $post_type, array( $this, 'handle_bulk_action' ), 10, 3 );
		}
	}

	/**
	 * Adds "Duplicate" to the Bulk actions menu (not in the Trash view, and only for users who may duplicate).
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public function add_bulk_action( $actions ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which list view is shown.
		$status = isset( $_REQUEST['post_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_status'] ) ) : '';
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! is_array( $actions ) || 'trash' === $status || ! $screen || ! $this->current_user_may_bulk_duplicate( $screen->post_type ) ) {
			return $actions;
		}

		// Core prints the labels without escaping.
		$actions[ self::BULK_ACTION ] = esc_html( WPDA_Duplicate_Settings::get_link_text() );

		return $actions;
	}

	/**
	 * Duplicates the selected posts. Each post is checked with user_can_duplicate(); posts that fail are
	 * counted and reported, the others are copied.
	 *
	 * @param string $sendback Redirect URL built by edit.php.
	 * @param string $doaction Selected bulk action.
	 * @param array  $post_ids Selected post IDs.
	 * @return string
	 */
	public function handle_bulk_action( $sendback, $doaction, $post_ids ) {
		if ( self::BULK_ACTION !== $doaction ) {
			return $sendback;
		}

		// edit.php checks this nonce before it applies the filter; checked again in case another caller applies it.
		check_admin_referer( 'bulk-posts' );

		$ids      = array_unique( array_filter( array_map( 'absint', (array) $post_ids ) ) );
		$engine   = WPDA_Duplicate_Engine::instance();
		$done     = 0;
		$failed   = 0;
		$last_id  = 0;
		$children = array(
			'copied'    => 0,
			'skipped'   => 0,
			'truncated' => false,
		);

		wp_defer_term_counting( true );
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || ! WPDA_Duplicate_Settings::user_can_duplicate( $post ) ) {
				++$failed;
				continue;
			}

			$new_id = $engine->duplicate( $post, array( 'context' => 'bulk' ) );
			if ( is_wp_error( $new_id ) || ! $new_id ) {
				++$failed;
				continue;
			}

			++$done;
			$last_id = (int) $new_id;

			$report                 = $engine->get_children_report();
			$children['copied']    += (int) $report['copied'];
			$children['skipped']   += (int) $report['skipped'];
			$children['truncated']  = $children['truncated'] || ! empty( $report['truncated'] );
		}
		wp_defer_term_counting( false );

		$args = array( 'wpda_duplicated' => $done );
		if ( 1 === $done ) {
			$args['wpda_new'] = $last_id;
		}
		if ( $failed ) {
			$args['wpda_failed'] = $failed;
		}
		$args = array_merge( $args, $this->get_children_args( $children ) );

		return add_query_arg( $args, remove_query_arg( self::$notice_args, $sendback ) );
	}

	/**
	 * Shows the result of a duplicate on list screens ("1 item duplicated. Edit the copy").
	 */
	public function render_notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: counts from our own redirect.
		if ( ! isset( $_GET['wpda_duplicated'] ) && ! isset( $_GET['wpda_failed'] ) ) {
			return;
		}
		$count    = isset( $_GET['wpda_duplicated'] ) ? absint( wp_unslash( $_GET['wpda_duplicated'] ) ) : 0;
		$failed   = isset( $_GET['wpda_failed'] ) ? absint( wp_unslash( $_GET['wpda_failed'] ) ) : 0;
		$new_id   = isset( $_GET['wpda_new'] ) ? absint( wp_unslash( $_GET['wpda_new'] ) ) : 0;
		$children = isset( $_GET['wpda_children'] ) ? absint( wp_unslash( $_GET['wpda_children'] ) ) : 0;
		$skipped  = isset( $_GET['wpda_children_skipped'] ) ? absint( wp_unslash( $_GET['wpda_children_skipped'] ) ) : 0;
		$deep     = ! empty( $_GET['wpda_children_deep'] );
		// phpcs:enable

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base ) {
			return;
		}

		if ( $count > 0 ) {
			$edit_url = ( 1 === $count && $new_id ) ? get_edit_post_link( $new_id, 'raw' ) : '';
			/* translators: %s: number of duplicated items. */
			$message = sprintf( _n( '%s item duplicated.', '%s items duplicated.', $count, 'duplicate-page-or-post' ), number_format_i18n( $count ) );
			?>
			<div class="notice notice-success is-dismissible wpda-duplicate-notice">
				<p>
					<?php echo esc_html( $message ); ?>
					<?php if ( $edit_url ) : ?>
						<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit the copy', 'duplicate-page-or-post' ); ?></a>
					<?php endif; ?>
				</p>
				<?php if ( $children > 0 ) : ?>
					<p>
						<?php
						/* translators: %s: number of child pages. */
						echo esc_html( sprintf( _n( '%s child page was copied too.', '%s child pages were copied too.', $children, 'duplicate-page-or-post' ), number_format_i18n( $children ) ) );
						?>
					</p>
				<?php endif; ?>
			</div>
			<?php
		}

		if ( $failed > 0 ) {
			/* translators: %s: number of items that were not duplicated. */
			$message = sprintf( _n( '%s item could not be duplicated.', '%s items could not be duplicated.', $failed, 'duplicate-page-or-post' ), number_format_i18n( $failed ) );
			?>
			<div class="notice notice-warning is-dismissible wpda-duplicate-notice">
				<p><?php echo esc_html( $message ); ?></p>
			</div>
			<?php
		}

		if ( $count > 0 && ( $skipped > 0 || $deep ) ) {
			?>
			<div class="notice notice-warning is-dismissible wpda-duplicate-notice">
				<?php if ( $skipped > 0 ) : ?>
					<p>
						<?php
						/* translators: %s: number of child pages. */
						echo esc_html( sprintf( _n( '%s child page was not copied because you are not allowed to edit it. Its own child pages were not copied either.', '%s child pages were not copied because you are not allowed to edit them. Their own child pages were not copied either.', $skipped, 'duplicate-page-or-post' ), number_format_i18n( $skipped ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( $deep ) : ?>
					<p>
						<?php
						/* translators: %d: maximum number of child page levels that are copied. */
						echo esc_html( sprintf( __( 'Child pages more than %d levels deep were not copied.', 'duplicate-page-or-post' ), WPDA_Duplicate_Engine::MAX_DEPTH ) );
						?>
					</p>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	/**
	 * Lets WordPress remove our notice arguments from the address bar, so a reload does not repeat the notice.
	 *
	 * @param string[] $args Removable query arguments.
	 * @return string[]
	 */
	public function removable_query_args( $args ) {
		$args = is_array( $args ) ? $args : array();

		return array_merge( $args, self::$notice_args );
	}

	/**
	 * Adds "Copy of: {original title}" to the post states of a copy (F12).
	 *
	 * @param array   $post_states Post states.
	 * @param WP_Post $post        The post.
	 * @return array
	 */
	public function filter_post_states( $post_states, $post ) {
		if ( ! is_array( $post_states ) || ! $post instanceof WP_Post || ! $this->is_on( 'show_original' ) ) {
			return $post_states;
		}

		// Post lists only: Appearance > Menus and the Customizer show post states instead of the item type.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base ) {
			return $post_states;
		}

		$this->prime_original_posts();
		$original = $this->get_original_post( $post );
		if ( $original ) {
			/* translators: %s: title of the original post. */
			$post_states['wpda_duplicate_original'] = esc_html( sprintf( __( 'Copy of: %s', 'duplicate-page-or-post' ), $this->get_plain_title( $original ) ) );
		}

		return $post_states;
	}

	/*
	 * ---------------------------------------------------------------------------------------------
	 * Admin bar (F5).
	 * ---------------------------------------------------------------------------------------------
	 */

	/**
	 * Hooks add_admin_bar_node() on 'admin_bar_menu' after core registered its menus.
	 */
	public function register_admin_bar_node() {
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_node' ), 80 );
	}

	/**
	 * Adds the "Duplicate" node on a single post view (front end) and on the post edit screen.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar.
	 */
	public function add_admin_bar_node( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) || ! $this->is_on( 'show_admin_bar' ) ) {
			return;
		}

		$post = $this->get_admin_bar_post();
		if ( ! $post || ! WPDA_Duplicate_Settings::user_can_duplicate( $post ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'wpda-duplicate',
				// Core prints the title as HTML and escapes the href itself.
				'title' => esc_html( WPDA_Duplicate_Settings::get_link_text() ),
				// Like the row and editor links: with "Duplicate & Edit" shown, plain Duplicate goes back to the list.
				'href'  => $this->get_duplicate_url( $post, $this->is_on( 'show_duplicate_edit_link' ) ? 'list' : '', 'admin_bar' ),
			)
		);
	}

	/*
	 * ---------------------------------------------------------------------------------------------
	 * Classic editor (F5, F12).
	 * ---------------------------------------------------------------------------------------------
	 */

	/**
	 * Prints the Duplicate link(s) at the top of the Publish box's actions.
	 *
	 * @param WP_Post|null $post Post being edited (WordPress 4.9+ passes it; null on the link screen).
	 */
	public function render_classic_button( $post = null ) {
		$post = $this->get_editor_post( $post );
		if ( ! $post || 'auto-draft' === $post->post_status || ! $this->can_show_editor_button( $post ) ) {
			return;
		}

		$show_edit = $this->is_on( 'show_duplicate_edit_link' );
		?>
		<div id="wpda-duplicate-action">
			<a class="wpda-duplicate-link" href="<?php echo esc_url( $this->get_duplicate_url( $post, $show_edit ? 'list' : '', 'editor' ) ); ?>"><?php echo esc_html( WPDA_Duplicate_Settings::get_link_text() ); ?></a>
			<?php if ( $show_edit ) : ?>
				<span class="wpda-duplicate-separator" aria-hidden="true">|</span>
				<a class="wpda-duplicate-edit-link" href="<?php echo esc_url( $this->get_duplicate_url( $post, 'edit', 'editor' ) ); ?>"><?php esc_html_e( 'Duplicate & Edit', 'duplicate-page-or-post' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Prints "Copy of: <original>" in the Publish box of a copy.
	 *
	 * @param WP_Post|null $post Post being edited.
	 */
	public function render_classic_original( $post = null ) {
		if ( ! $this->is_on( 'show_original' ) ) {
			return;
		}
		$original = $this->get_original_post( $this->get_editor_post( $post ) );
		if ( ! $original ) {
			return;
		}

		$url   = $this->get_original_url( $original );
		$title = $this->get_plain_title( $original );
		$label = $url
			? '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>'
			: '<strong>' . esc_html( $title ) . '</strong>';
		?>
		<div class="misc-pub-section misc-pub-wpda-original">
			<?php
			/* translators: %s: title of the original post. */
			echo wp_kses_post( sprintf( esc_html__( 'Copy of: %s', 'duplicate-page-or-post' ), $label ) );
			?>
		</div>
		<?php
	}

	/**
	 * Loads the small stylesheet on the post edit screen when the classic Publish box shows our button or the
	 * "Copy of" line (the block editor loads it in enqueue_block_editor_assets()).
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_edit_screen_style( $hook_suffix ) {
		// Add New: a new post has neither (render_classic_button() skips auto-drafts).
		if ( 'post.php' !== $hook_suffix
			|| ( ! $this->is_on( 'show_editor_button' ) && ! $this->is_on( 'show_original' ) )
		) {
			return;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post || 'auto-draft' === $post->post_status ) {
			return;
		}
		if ( $this->can_show_editor_button( $post ) || ( $this->is_on( 'show_original' ) && $this->get_original_post( $post ) ) ) {
			$this->enqueue_style();
		}
	}

	/*
	 * ---------------------------------------------------------------------------------------------
	 * Block editor (F5, F12).
	 * ---------------------------------------------------------------------------------------------
	 */

	/**
	 * Loads admin/js/wpda-block-editor.js in the post editor when there is something to show:
	 * the Duplicate button (type enabled + user permitted + setting on) and/or the "Copy of" line.
	 */
	public function enqueue_block_editor_assets() {
		// The hook also runs in the site, widgets and Customizer editors; only the post editor is wanted.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen || 'post' !== $screen->base || ! $post ) {
			return;
		}

		$show_button = $this->can_show_editor_button( $post );
		$original    = $this->is_on( 'show_original' ) ? $this->get_original_post( $post ) : null;
		if ( ! $show_button && ! $original ) {
			return;
		}

		$show_edit = $show_button && $this->is_on( 'show_duplicate_edit_link' );
		$path      = 'admin/js/wpda-block-editor.js';
		/* translators: %s: title of the original post. */
		$copy_label = str_replace( '%1$s', '%s', __( 'Copy of: %s', 'duplicate-page-or-post' ) );

		wp_enqueue_script(
			self::HANDLE,
			$this->asset_url( $path ),
			array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-edit-post', 'wp-data' ),
			$this->asset_version( $path ),
			true
		);
		wp_localize_script(
			self::HANDLE,
			'wpdaDuplicateEditor',
			array(
				'postId'           => (int) $post->ID,
				'duplicateUrl'     => $show_button ? $this->get_duplicate_url( $post, $show_edit ? 'list' : '', 'editor' ) : '',
				'duplicateEditUrl' => $show_edit ? $this->get_duplicate_url( $post, 'edit', 'editor' ) : '',
				'linkText'         => WPDA_Duplicate_Settings::get_link_text(),
				'editLinkText'     => __( 'Duplicate & Edit', 'duplicate-page-or-post' ),
				'copyOfText'       => false !== strpos( $copy_label, '%s' ) ? $copy_label : $copy_label . ' %s',
				'original'         => $original ? array(
					'title' => $this->decode_text( $this->get_plain_title( $original ) ),
					'url'   => $this->get_original_url( $original ),
				) : null,
				// Button style prop: `isDefault` before WordPress 5.4, `variant`/`isSecondary` after.
				'legacyButton'     => version_compare( get_bloginfo( 'version' ), '5.4', '<' ) ? '1' : '',
			)
		);
		$this->enqueue_style();
	}

	/*
	 * ---------------------------------------------------------------------------------------------
	 * Helpers.
	 * ---------------------------------------------------------------------------------------------
	 */

	/**
	 * Whether a yes/no setting is on.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	private function is_on( $key ) {
		return '1' === (string) WPDA_Duplicate_Settings::get( $key );
	}

	/**
	 * Whether the editor buttons are shown for a post (setting, permission, filter).
	 * A new post (auto-draft) is checked as if it were a saved draft: in the block editor it becomes one
	 * without a page reload, and the script shows the button once it is saved.
	 *
	 * @param WP_Post $post The post being edited.
	 * @return bool
	 */
	private function can_show_editor_button( $post ) {
		$show = false;
		if ( $this->is_on( 'show_editor_button' ) ) {
			$check = $post;
			if ( 'auto-draft' === $post->post_status ) {
				$check              = new WP_Post( $post );
				$check->post_status = 'draft';
			}
			$show = WPDA_Duplicate_Settings::user_can_duplicate( $check );
		}

		/**
		 * Filters whether the Duplicate button is shown in the classic and block editors.
		 *
		 * @param bool    $show Whether to show the button.
		 * @param WP_Post $post The post being edited.
		 */
		return (bool) apply_filters( 'wpda_duplicate_show_editor_button', $show, $post );
	}

	/**
	 * The post a classic editor hook refers to (WordPress before 4.9 passes no post to post_submitbox_start).
	 *
	 * @param mixed $post Hook argument.
	 * @return WP_Post|null
	 */
	private function get_editor_post( $post ) {
		if ( $post instanceof WP_Post ) {
			return $post;
		}
		if ( empty( $post ) && isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) {
			return $GLOBALS['post'];
		}

		return null;
	}

	/**
	 * The post the admin bar node is for: the single post shown on the front end, or the post on post.php.
	 *
	 * @return WP_Post|null
	 */
	private function get_admin_bar_post() {
		if ( is_admin() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || 'post' !== $screen->base || 'add' === $screen->action ) {
				return null;
			}
			$post = get_post();
		} else {
			if ( ! is_singular() ) {
				return null;
			}
			$post = get_queried_object();
		}

		return ( $post instanceof WP_Post ) ? $post : null;
	}

	/**
	 * The original of a copy, when the copy's meta points to a post that exists, is not trashed, and that
	 * the current user may read (titles of other people's private posts are never revealed).
	 *
	 * @param WP_Post|null $post The copy.
	 * @return WP_Post|null
	 */
	public function get_original_post( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		$original_id = absint( get_post_meta( $post->ID, self::ORIGINAL_META, true ) );
		if ( ! $original_id || $original_id === (int) $post->ID ) {
			return null;
		}

		$original = get_post( $original_id );
		if ( ! $original
			|| in_array( $original->post_status, array( 'trash', 'auto-draft', 'inherit' ), true )
			|| ! post_type_exists( $original->post_type )
			|| ! current_user_can( 'read_post', $original->ID )
		) {
			return null;
		}

		return $original;
	}

	/**
	 * Link to the original: its edit screen when the user may edit it, else its public URL when it has one.
	 *
	 * @param WP_Post $original The original post.
	 * @return string Raw URL or ''.
	 */
	private function get_original_url( $original ) {
		$url = get_edit_post_link( $original->ID, 'raw' );
		if ( ! $url ) {
			$viewable = function_exists( 'is_post_publicly_viewable' )
				? is_post_publicly_viewable( $original )
				: ( 'publish' === $original->post_status && is_post_type_viewable( $original->post_type ) );
			$url      = $viewable ? get_permalink( $original ) : '';
		}

		return $url ? (string) $url : '';
	}

	/**
	 * Loads the originals of the copies on a list screen with one query (instead of one per row).
	 *
	 * Only flat lists, whose $wp_query->posts are the rows shown with their meta cached already, and only from
	 * that cache. On hierarchical lists such as Pages, $wp_query->posts holds every page of the type as
	 * ID/parent pairs; loading their meta would cost one query per page and a lot of memory, so each copy shown
	 * there loads its original on its own.
	 */
	private function prime_original_posts() {
		if ( $this->originals_primed ) {
			return;
		}
		$this->originals_primed = true;

		global $wp_query;
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base || ! function_exists( '_prime_post_caches' )
			|| ! isset( $wp_query->posts ) || ! is_array( $wp_query->posts )
		) {
			return;
		}

		$ids = array();
		foreach ( $wp_query->posts as $listed ) {
			if ( ! $listed instanceof WP_Post ) {
				return;
			}
			$meta = wp_cache_get( (int) $listed->ID, 'post_meta' );
			if ( ! is_array( $meta ) || empty( $meta[ self::ORIGINAL_META ][0] ) || ! is_scalar( $meta[ self::ORIGINAL_META ][0] ) ) {
				continue;
			}
			$original = absint( $meta[ self::ORIGINAL_META ][0] );
			if ( $original ) {
				$ids[] = $original;
			}
		}
		if ( $ids ) {
			_prime_post_caches( array_unique( $ids ), false, false );
		}
	}

	/**
	 * Title of a post as WordPress shows it in admin lists (filtered; may contain entities); "(no title)" when empty.
	 *
	 * @param WP_Post $post The post.
	 * @return string Unescaped text; escape it on output.
	 */
	private function get_plain_title( $post ) {
		$title = wp_strip_all_tags( get_the_title( $post ) );

		return '' !== trim( $title ) ? $title : __( '(no title)', 'duplicate-page-or-post' );
	}

	/**
	 * Decodes HTML entities (for text rendered by React, which escapes on its own).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function decode_text( $text ) {
		return html_entity_decode( $text, ENT_QUOTES, get_bloginfo( 'charset' ) );
	}

	/**
	 * Row action link with an accessible label naming the post.
	 *
	 * @param string $url   Raw URL.
	 * @param string $text  Link text.
	 * @param string $title Post title.
	 * @return string HTML.
	 */
	private function get_row_link( $url, $text, $title ) {
		/* translators: 1: link text, for example "Duplicate", 2: post title. */
		$label = sprintf( __( '%1$s &#8220;%2$s&#8221;', 'duplicate-page-or-post' ), $text, $title );

		return sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr( $label ),
			esc_html( $text )
		);
	}

	/**
	 * Whether the current user may see the bulk action on a list (create cap for the type and an allowed role).
	 * Every selected post is still checked with user_can_duplicate() when the action runs.
	 *
	 * @param string $post_type Post type of the list.
	 * @return bool
	 */
	private function current_user_may_bulk_duplicate( $post_type ) {
		$type = get_post_type_object( $post_type );
		if ( ! $type || ! WPDA_Duplicate_Settings::is_post_type_enabled( $post_type ) ) {
			return false;
		}
		$create_cap = isset( $type->cap->create_posts ) ? $type->cap->create_posts : $type->cap->edit_posts;
		if ( ! current_user_can( $create_cap ) ) {
			return false;
		}

		// Same role rule as WPDA_Duplicate_Settings::user_can_duplicate().
		return WPDA_Duplicate_Settings::user_role_allowed();
	}

	/**
	 * Entry point named by the request (whitelisted), 'row' by default.
	 *
	 * @return string
	 */
	private function get_request_context() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked in handle_duplicate_request().
		$context = isset( $_REQUEST['wpda_context'] ) ? sanitize_key( wp_unslash( $_REQUEST['wpda_context'] ) ) : '';

		return in_array( $context, self::$url_contexts, true ) ? $context : 'row';
	}

	/**
	 * Whether a URL is the admin list screen of a post type.
	 *
	 * @param string $url       URL (absolute or root-relative).
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	private function is_list_url( $url, $post_type ) {
		$parts = wp_parse_url( $url );
		$list  = wp_parse_url( admin_url( 'edit.php' ) );
		if ( empty( $parts['path'] ) || empty( $list['path'] ) || $parts['path'] !== $list['path'] ) {
			return false;
		}
		if ( ! empty( $parts['host'] ) && ! empty( $list['host'] ) && strtolower( $parts['host'] ) !== strtolower( $list['host'] ) ) {
			return false;
		}

		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $query );
		}
		$type = ( isset( $query['post_type'] ) && is_string( $query['post_type'] ) && '' !== $query['post_type'] ) ? $query['post_type'] : 'post';

		return $type === $post_type;
	}

	/**
	 * Query arguments of a list URL that must not be carried over (old notices, bulk leftovers, nonces).
	 *
	 * @return string[]
	 */
	private function get_stale_list_args() {
		$args = function_exists( 'wp_removable_query_args' ) ? wp_removable_query_args() : array( 'ids', 'locked', 'message', 'skipped', 'trashed', 'untrashed', 'updated', 'deleted' );

		return array_merge( $args, self::$notice_args, array( 'action', 'action2', '_wpnonce', '_wp_http_referer', 'post', 'bulk_edit' ) );
	}

	/**
	 * Enqueues admin/css/wpda-duplicate-links.css.
	 */
	private function enqueue_style() {
		$path = 'admin/css/wpda-duplicate-links.css';
		wp_enqueue_style( self::HANDLE, $this->asset_url( $path ), array(), $this->asset_version( $path ) );
	}

	/**
	 * URL of a plugin file.
	 *
	 * @param string $path Path relative to the plugin folder.
	 * @return string
	 */
	private function asset_url( $path ) {
		if ( defined( 'WPDA_DUPLICATE_POST_FILE' ) ) {
			return plugins_url( $path, WPDA_DUPLICATE_POST_FILE );
		}

		return wpda_duplicate_post_plugin_url . $path;
	}

	/**
	 * Cache-busting version of a plugin file (its modification time).
	 *
	 * @param string $path Path relative to the plugin folder.
	 * @return string|false
	 */
	private function asset_version( $path ) {
		$file = dirname( dirname( __FILE__ ) ) . '/' . $path;

		return is_readable( $file ) ? (string) filemtime( $file ) : false;
	}
}
