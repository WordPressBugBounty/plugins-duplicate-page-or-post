<?php
/**
 * "Pro look" of the free plugin (API level 2): the upgrade banner, the locked "(pro)" option rows of the
 * settings page and the locked previews of the Premium pages.
 *
 * The rows and pages are shown only while Duplicate Page or Post Premium is not active (filter
 * wpda_duplicate_show_premium_upsell). They are static HTML with sample values: nothing here reads Premium
 * code or saves anything. The previews have no form, and no locked control has a name attribute, so nothing is
 * ever submitted. admin/js/wpda-duplicate-pro-lock.js shows the "Pro version" alert on any click, change or
 * typing inside an element with the class wpda_duplicate_pro_locked (Tab and Shift+Tab still move the focus).
 *
 * Premium registers its real pages with the same slugs (see get_pages()), so bookmarks keep working after an
 * upgrade. The labels, help texts and defaults of the locked rows follow the Premium setting definitions.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Banner, locked settings rows and locked page previews.
 */
class WPDA_Duplicate_Pro_Preview {

	/**
	 * CSS class that the lock script watches.
	 */
	const LOCKED_CLASS = 'wpda_duplicate_pro_locked';

	/**
	 * Methods that print the previews: page slug => method.
	 *
	 * @var array
	 */
	private static $renderers = array(
		'wpda_duplicate_premium_generator' => 'render_generator',
		'wpda_duplicate_premium_transfer'  => 'render_transfer',
		'wpda_duplicate_premium_presets'   => 'render_presets',
		'wpda_duplicate_premium_log'       => 'render_log',
		'wpda_duplicate_premium_schedules' => 'render_schedules',
	);

	/**
	 * Premium pages shown as locked previews, in menu order.
	 *
	 * @return array Page slug => title (plain text).
	 */
	public static function get_pages() {
		return array(
			'wpda_duplicate_premium_generator' => __( 'Page Generator', 'duplicate-page-or-post' ),
			'wpda_duplicate_premium_transfer'  => __( 'Copy to Site', 'duplicate-page-or-post' ),
			'wpda_duplicate_premium_presets'   => __( 'Presets & Rules', 'duplicate-page-or-post' ),
			'wpda_duplicate_premium_log'       => __( 'Activity Log', 'duplicate-page-or-post' ),
			'wpda_duplicate_premium_schedules' => __( 'Schedules', 'duplicate-page-or-post' ),
		);
	}

	/**
	 * Text of the alert shown when a locked control is used.
	 *
	 * @return string
	 */
	public static function get_alert_text() {
		return __( 'This feature is available only in the Pro version. Click the Upgrade button at the top of the page to learn more.', 'duplicate-page-or-post' );
	}

	/*###################### Banner and badge ##################*/

	/**
	 * Banner at the top of the plugin's pages: the Premium box with the Upgrade button (only while Premium is
	 * not active) and the support link.
	 *
	 * @param bool   $show_upgrade Whether to show the Premium box.
	 * @param string $upgrade_url  Address of the Premium add-on's page.
	 */
	public static function render_banner( $show_upgrade, $upgrade_url ) {
		$new_tab = __( '(opens in a new tab)', 'duplicate-page-or-post' );
		?>
		<div class="wpda_duplicate_pro_header<?php echo $show_upgrade ? '' : ' wpda_duplicate_pro_header_support_only'; ?>">
			<?php if ( $show_upgrade ) : ?>
				<div class="wpda_duplicate_pro_get">
					<div class="wpda_duplicate_pro_get_info">
						<p class="wpda_duplicate_pro_title"><?php esc_html_e( 'Duplicate Page or Post Premium', 'duplicate-page-or-post' ); ?></p>
						<p class="wpda_duplicate_pro_text"><?php esc_html_e( 'Powerful duplication tools for posts, pages and WooCommerce', 'duplicate-page-or-post' ); ?></p>
					</div>
					<a class="wpda_duplicate_pro_upgrade" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span></a>
				</div>
			<?php endif; ?>
			<a class="wpda_duplicate_pro_support" href="<?php echo esc_url( wpdevart_duplicate_post_support_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Have any Questions? Get quick support!', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span></a>
		</div>
		<?php
	}

	/**
	 * Prints the "(pro)" badge.
	 */
	public static function badge() {
		echo '<span class="wpda_duplicate_pro_badge">' . esc_html__( '(pro)', 'duplicate-page-or-post' ) . '</span>';
	}

	/*###################### Locked rows of the settings page ##################*/

	/**
	 * Prints the locked rows of a settings page slot (table rows for the free panel markup).
	 *
	 * @param string     $slot   Slot id (see get_slot_fields()).
	 * @param array|null $fields Fields of the slot when already read with get_slot_fields().
	 */
	public static function render_locked_rows( $slot, $fields = null ) {
		$fields = is_array( $fields ) ? $fields : self::get_slot_fields( $slot );
		foreach ( $fields as $key => $field ) {
			self::locked_row( $key, $field );
		}
	}

	/**
	 * Premium settings shown as locked rows in a slot of the settings page: key => field. Labels, help texts,
	 * types and defaults follow WPDA_Duplicate_Premium_Settings::register() calls of the Premium modules.
	 *
	 * @param string $slot Slot id: woocommerce, content_media, terms_users, transfer, display_links or log.
	 * @return array
	 */
	public static function get_slot_fields( $slot ) {
		switch ( $slot ) {
			case 'woocommerce':
				if ( ! class_exists( 'WPDA_Duplicate_WooCommerce' ) || ! WPDA_Duplicate_WooCommerce::is_woocommerce_active() ) {
					return array();
				}
				return array(
					'woo_sku_pattern'     => self::field(
						'text',
						__( 'SKU of product copies', 'duplicate-page-or-post' ),
						__( 'Leave empty to let WooCommerce choose (it adds -1, -2 and so on). Use <code>{sku}</code> for the original SKU and <code>{n}</code> for the lowest number that makes the SKU unique, for example <code>{sku}-{n}</code> or <code>{sku}-copy</code>. Products without a SKU get no SKU.', 'duplicate-page-or-post' ),
						'',
						array( 'placeholder' => '{sku}-{n}' )
					),
					'woo_reset_stock'     => self::field( 'yesno', __( 'Reset stock quantity', 'duplicate-page-or-post' ), __( 'Yes: copies start with a stock quantity of 0 (products and variations that track stock).', 'duplicate-page-or-post' ), '0' ),
					'woo_reset_sale'      => self::field( 'yesno', __( 'Remove sale price', 'duplicate-page-or-post' ), __( 'Yes: copies get no sale price and no sale dates.', 'duplicate-page-or-post' ), '0' ),
					'woo_copy_reviews'    => self::field( 'yesno', __( 'Copy reviews', 'duplicate-page-or-post' ), __( 'Yes: approved reviews (with their star ratings and replies) are copied, and the copy\'s rating is calculated again. No: copies start without reviews.', 'duplicate-page-or-post' ), '0' ),
					'woo_target_category' => self::field( 'select', __( 'Category of product copies', 'duplicate-page-or-post' ), __( 'Put product copies in this category instead of the original\'s categories.', 'duplicate-page-or-post' ), '', array( 'choices' => self::get_product_category_choices() ) ),
					'woo_order_prices'    => self::field(
						'select',
						__( 'Prices in order copies', 'duplicate-page-or-post' ),
						__( 'Duplicated orders get the products\' prices of today, or the prices paid in the original order. Taxes and totals are always calculated again.', 'duplicate-page-or-post' ),
						'current',
						array(
							'choices' => array(
								'current'  => __( 'Today\'s prices', 'duplicate-page-or-post' ),
								'original' => __( 'Prices of the original order', 'duplicate-page-or-post' ),
							),
						)
					),
				);

			case 'content_media':
				return array(
					'copy_media_files' => self::field( 'yesno', __( 'Copy images as new files', 'duplicate-page-or-post' ), __( 'When you duplicate, the copy gets its own copies of the featured image, the product gallery and the images and files used in the content. Changing or deleting an image of one then never changes the other. Uses more disk space.', 'duplicate-page-or-post' ), '0' ),
				);

			case 'terms_users':
				return array(
					'term_assign_posts'  => self::field( 'yesno', __( 'Add the copy to the same posts', 'duplicate-page-or-post' ), __( 'When you duplicate a category, tag or other term. Yes: every post (or product) that has the original also gets the copy. No: the copy starts empty.', 'duplicate-page-or-post' ), '0' ),
					'user_excluded_meta' => self::field( 'textarea', __( 'User fields not to copy', 'duplicate-page-or-post' ), __( 'Advanced. Names of other user fields (meta keys) that are never copied, one per line. * matches any characters. Passwords, logins, security keys and payment IDs are never copied anyway.', 'duplicate-page-or-post' ), '', array( 'rows' => 3 ) ),
				);

			case 'transfer':
				return array(
					'transfer_status'   => self::field( 'select', __( 'Status of copies on other sites', 'duplicate-page-or-post' ), __( 'The status a post gets on the site you copy it to. You can change it each time you copy.', 'duplicate-page-or-post' ), 'draft', array( 'choices' => self::get_transfer_status_choices() ) ),
					'transfer_media'    => self::field( 'yesno', __( 'Copy images and files', 'duplicate-page-or-post' ), __( 'Copies the featured image, gallery images and the images and files used in the content to the other site, so the copy does not depend on this site.', 'duplicate-page-or-post' ), '1' ),
					'transfer_children' => self::field( 'yesno', __( 'Copy child pages too', 'duplicate-page-or-post' ), __( 'Pages placed under the page you copy are copied with it.', 'duplicate-page-or-post' ), '0' ),
					'transfer_comments' => self::field( 'yesno', __( 'Copy comments', 'duplicate-page-or-post' ), __( 'Approved and pending comments are copied with the post.', 'duplicate-page-or-post' ), '0' ),
					'remote_receive'    => self::field( 'yesno', __( 'Receive copies from other sites', 'duplicate-page-or-post' ), __( 'Other WordPress sites with Premium can send copies to this site with an Application Password of a user of this site. Each copy is made with the rights of that user. Turn this on only on sites that should receive copies.', 'duplicate-page-or-post' ), '0' ),
				);

			case 'display_links':
				$taxonomies = self::get_term_taxonomy_choices();
				return array(
					'options_row_link'      => self::field( 'yesno', __( 'Show “Duplicate with options…” in lists', 'duplicate-page-or-post' ), __( 'Adds the link under each item in the lists of posts, pages and the other types you can duplicate.', 'duplicate-page-or-post' ), '1' ),
					'options_editor_button' => self::field( 'yesno', __( 'Show “Duplicate with options…” in the editor', 'duplicate-page-or-post' ), __( 'Adds a button to the block editor and to the Publish box of the classic editor.', 'duplicate-page-or-post' ), '1' ),
					'republish_enabled'     => self::field( 'yesno', __( 'Show “Rewrite & Republish”', 'duplicate-page-or-post' ), __( 'For published posts and pages. You edit a private copy, and when you publish the copy, it replaces the original. The original keeps its address, date and comments, and you can undo the change from its Revisions.', 'duplicate-page-or-post' ), '1' ),
					'term_taxonomies'       => self::field(
						'checkboxes',
						__( 'Show a Duplicate link for', 'duplicate-page-or-post' ),
						__( 'Adds “Duplicate” to the lists of these categories, tags and other terms, and to their Bulk actions.', 'duplicate-page-or-post' ),
						$taxonomies['default'],
						array(
							'choices'    => $taxonomies['choices'],
							'empty_text' => __( 'Your site has no categories or tags to duplicate.', 'duplicate-page-or-post' ),
						)
					),
					'user_duplicate'        => self::field( 'yesno', __( 'Duplicate link on the Users list', 'duplicate-page-or-post' ), __( 'Makes a new user with the same role and settings. Passwords and logins are never copied.', 'duplicate-page-or-post' ), '1' ),
				);

			case 'log':
				return array(
					'log_enabled'        => self::field(
						'yesno',
						__( 'Keep an activity log', 'duplicate-page-or-post' ),
						/* translators: %s: name of the Activity Log page. */
						sprintf( __( 'Records who duplicated what, when and how. See %s.', 'duplicate-page-or-post' ), __( 'Activity Log', 'duplicate-page-or-post' ) ),
						'1'
					),
					'log_retention_days' => self::field(
						'number',
						__( 'Keep log entries for', 'duplicate-page-or-post' ),
						__( 'Older entries are deleted once a day. 0 keeps them forever.', 'duplicate-page-or-post' ),
						'90',
						array(
							'min'    => 0,
							'max'    => 3650,
							'suffix' => __( 'days', 'duplicate-page-or-post' ),
						)
					),
				);
		}

		return array();
	}

	/**
	 * A locked field definition.
	 *
	 * @param string       $type        yesno, select, text, number, textarea or checkboxes.
	 * @param string       $label       Label.
	 * @param string       $description Help text (<code> allowed).
	 * @param string|array $default     Default value (array for checkboxes).
	 * @param array        $extra       choices, placeholder, rows, min, max, suffix, empty_text.
	 * @return array
	 */
	private static function field( $type, $label, $description, $default, $extra = array() ) {
		return array_merge(
			array(
				'type'        => $type,
				'label'       => $label,
				'description' => $description,
				'default'     => $default,
				'choices'     => array(),
				'placeholder' => '',
				'rows'        => 4,
				'min'         => null,
				'max'         => null,
				'suffix'      => '',
				'empty_text'  => '',
			),
			$extra
		);
	}

	/**
	 * Prints one locked row (same markup as the Premium setting rows, plus the lock class and the badge).
	 *
	 * @param string $key   Setting key.
	 * @param array  $field Field definition.
	 */
	private static function locked_row( $key, $field ) {
		$id       = 'wpda_duplicate_pro_' . $key;
		$is_group = 'checkboxes' === $field['type'];
		?>
		<tr class="<?php echo esc_attr( self::LOCKED_CLASS ); ?> wpda_duplicate_pro_row wpda_duplicate_pro_row_<?php echo esc_attr( $field['type'] ); ?>">
			<td>
				<?php if ( $is_group ) : ?>
					<span class="wpda_duplicate_label" id="<?php echo esc_attr( $id . '_label' ); ?>"><?php echo esc_html( $field['label'] ); ?> <?php self::badge(); ?></span>
				<?php else : ?>
					<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?> <?php self::badge(); ?></label>
				<?php endif; ?>
				<?php if ( '' !== $field['description'] ) : ?>
					<p class="description" id="<?php echo esc_attr( $id . '_description' ); ?>"><?php echo wp_kses( $field['description'], array( 'code' => array() ) ); ?></p>
				<?php endif; ?>
			</td>
			<td>
				<?php self::locked_control( $id, $field ); ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Prints the control of a locked row: its default state, no name, read-only where the browser allows it.
	 *
	 * @param string $id    Element id.
	 * @param array  $field Field definition.
	 */
	private static function locked_control( $id, $field ) {
		$describedby = '' !== $field['description'] ? ' aria-describedby="' . esc_attr( $id . '_description' ) . '"' : '';

		switch ( $field['type'] ) {
			case 'yesno':
			case 'select':
				$choices = 'yesno' === $field['type'] ? self::yes_no_choices() : $field['choices'];
				?>
				<select id="<?php echo esc_attr( $id ); ?>"<?php echo $describedby; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<?php foreach ( $choices as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"<?php selected( (string) $field['default'], (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php
				break;

			case 'number':
				?>
				<span class="wpda_duplicate_pro_number">
					<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( (string) $field['default'] ); ?>"<?php echo null !== $field['min'] ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : ''; ?><?php echo null !== $field['max'] ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : ''; ?> step="1" readonly="readonly"<?php echo $describedby; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<?php if ( '' !== $field['suffix'] ) : ?>
						<span class="wpda_duplicate_pro_suffix"><?php echo esc_html( $field['suffix'] ); ?></span>
					<?php endif; ?>
				</span>
				<?php
				break;

			case 'textarea':
				?>
				<textarea class="large-text" rows="<?php echo esc_attr( (string) $field['rows'] ); ?>" id="<?php echo esc_attr( $id ); ?>" readonly="readonly"<?php echo $describedby; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>><?php echo esc_textarea( (string) $field['default'] ); ?></textarea>
				<?php
				break;

			case 'checkboxes':
				$selected = is_array( $field['default'] ) ? array_map( 'strval', $field['default'] ) : array();
				?>
				<fieldset class="wpda_duplicate_checkbox_list" aria-labelledby="<?php echo esc_attr( $id . '_label' ); ?>"<?php echo $describedby; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<?php foreach ( $field['choices'] as $value => $label ) : ?>
						<label><input type="checkbox" value="<?php echo esc_attr( $value ); ?>"<?php checked( in_array( (string) $value, $selected, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
					<?php if ( ! $field['choices'] && '' !== $field['empty_text'] ) : ?>
						<span class="description"><?php echo esc_html( $field['empty_text'] ); ?></span>
					<?php endif; ?>
				</fieldset>
				<?php
				break;

			default:
				?>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( (string) $field['default'] ); ?>"<?php echo '' !== $field['placeholder'] ? ' placeholder="' . esc_attr( $field['placeholder'] ) . '"' : ''; ?> readonly="readonly"<?php echo $describedby; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
				<?php
		}
	}

	/**
	 * Yes / No choices.
	 *
	 * @return array
	 */
	private static function yes_no_choices() {
		return array(
			'1' => __( 'Yes', 'duplicate-page-or-post' ),
			'0' => __( 'No', 'duplicate-page-or-post' ),
		);
	}

	/**
	 * Choices of "Category of product copies": "Same as the original" and the product categories.
	 *
	 * @return array
	 */
	private static function get_product_category_choices() {
		$choices = array( '' => __( 'Same as the original', 'duplicate-page-or-post' ) );
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return $choices;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'number'     => 100,
			)
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( isset( $term->term_id, $term->name ) ) {
					$choices[ (string) $term->term_id ] = $term->name;
				}
			}
		}

		return $choices;
	}

	/**
	 * Status choices of copies on other sites.
	 *
	 * @return array
	 */
	private static function get_transfer_status_choices() {
		return array(
			'draft'   => __( 'Draft', 'duplicate-page-or-post' ),
			'pending' => __( 'Pending review', 'duplicate-page-or-post' ),
			'publish' => __( 'Published', 'duplicate-page-or-post' ),
			'private' => __( 'Private', 'duplicate-page-or-post' ),
			'same'    => __( 'Same as the original', 'duplicate-page-or-post' ),
		);
	}

	/**
	 * Taxonomies offered for the term Duplicate link (same list and default as Premium: every taxonomy with an
	 * admin screen except menus, link categories, post formats, theme and language taxonomies; public ones ticked).
	 *
	 * @return array array( 'choices' => name => label, 'default' => names ).
	 */
	private static function get_term_taxonomy_choices() {
		$excluded = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'language', 'term_language', 'post_translations', 'term_translations' );
		$choices  = array();
		$default  = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
			if ( in_array( $taxonomy->name, $excluded, true ) ) {
				continue;
			}
			$types = array();
			foreach ( (array) $taxonomy->object_type as $type ) {
				$object = get_post_type_object( $type );
				if ( $object && ! in_array( $object->labels->name, $types, true ) ) {
					$types[] = $object->labels->name;
				}
			}
			$choices[ $taxonomy->name ] = $taxonomy->labels->name;
			if ( $types ) {
				/* translators: 1: taxonomy name, for example "Categories", 2: content types, for example "Posts, Pages". */
				$choices[ $taxonomy->name ] = sprintf( _x( '%1$s (%2$s)', 'taxonomy name (content types)', 'duplicate-page-or-post' ), $taxonomy->labels->name, implode( ', ', $types ) );
			}
			if ( ! empty( $taxonomy->public ) ) {
				$default[] = $taxonomy->name;
			}
		}

		return array(
			'choices' => $choices,
			'default' => $default,
		);
	}

	/*###################### Locked page previews ##################*/

	/**
	 * Prints the locked preview of a Premium page.
	 *
	 * @param string $slug        Page slug (see get_pages()).
	 * @param string $upgrade_url Address of the Premium add-on's page.
	 */
	public static function render_page( $slug, $upgrade_url ) {
		$pages = self::get_pages();
		if ( ! isset( $pages[ $slug ], self::$renderers[ $slug ] ) ) {
			return;
		}
		$method  = self::$renderers[ $slug ];
		$actions = array(
			'wpda_duplicate_premium_presets'   => __( 'Add a preset', 'duplicate-page-or-post' ),
			'wpda_duplicate_premium_schedules' => __( 'Add a schedule', 'duplicate-page-or-post' ),
		);
		?>
		<div class="wrap wpda_duplicate_pro_preview_wrap wpda_duplicate_pro_page_<?php echo esc_attr( substr( $slug, strlen( 'wpda_duplicate_premium_' ) ) ); ?>">
			<?php self::render_banner( true, $upgrade_url ); ?>
			<h1<?php echo isset( $actions[ $slug ] ) ? ' class="wp-heading-inline"' : ''; ?>><?php echo esc_html( $pages[ $slug ] ); ?> <?php self::badge(); ?></h1>
			<?php if ( isset( $actions[ $slug ] ) ) : ?>
				<span class="<?php echo esc_attr( self::LOCKED_CLASS ); ?>"><a href="#" class="page-title-action"><?php echo esc_html( $actions[ $slug ] ); ?></a></span>
			<?php endif; ?>
			<hr class="wp-header-end">
			<div class="<?php echo esc_attr( self::LOCKED_CLASS ); ?> wpda_duplicate_pro_locked_page">
				<p class="screen-reader-text"><?php esc_html_e( 'This is a preview of a Premium feature. Its buttons and fields do not work in the free version.', 'duplicate-page-or-post' ); ?></p>
				<?php self::$method(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Preview of Page Generator (Premium module: generator).
	 */
	private static function render_generator() {
		$rows = array(
			array( __( 'Berlin', 'duplicate-page-or-post' ), '030 123 456' ),
			array( __( 'Munich', 'duplicate-page-or-post' ), '089 987 654' ),
			array( __( 'Hamburg', 'duplicate-page-or-post' ), '040 555 111' ),
		);
		$list = 'city,phone';
		foreach ( $rows as $row ) {
			$list .= "\n" . $row[0] . ',' . $row[1];
		}
		/* translators: %s: a city name, or the placeholder {city} (keep it as it is). */
		$title_pattern = sprintf( __( 'Plumber in %s', 'duplicate-page-or-post' ), '{city}' );
		?>
		<p class="wpda_duplicate_pro_intro"><?php esc_html_e( 'Make many pages from one template and a list. Each row of the list becomes a new page, in which placeholders such as {city} are replaced with the values of that row.', 'duplicate-page-or-post' ); ?></p>

		<section class="wpda_duplicate_pro_card" aria-labelledby="wpda-pro-gen-step-1">
			<h2 id="wpda-pro-gen-step-1"><span class="wpda_duplicate_pro_step" aria-hidden="true">1</span> <?php esc_html_e( 'Choose the template', 'duplicate-page-or-post' ); ?></h2>
			<p><?php esc_html_e( 'Pick the page or post to copy. In it, write placeholders such as {city} or {phone} where the values from your list should go: in the title, the text, custom fields, page builder layouts and SEO texts.', 'duplicate-page-or-post' ); ?></p>
			<div class="wpda_duplicate_pro_chosen">
				<p><span class="wpda_duplicate_pro_muted"><?php esc_html_e( 'Template:', 'duplicate-page-or-post' ); ?></span> <strong><?php echo esc_html( $title_pattern ); ?></strong> <span class="wpda_duplicate_pro_muted">(<?php esc_html_e( 'Page', 'duplicate-page-or-post' ); ?>)</span></p>
				<p>
					<?php
					/* translators: %s: placeholders such as {city}, {phone}. */
					echo esc_html( sprintf( __( 'Placeholders found in the template: %s', 'duplicate-page-or-post' ), '{city}, {phone}' ) );
					?>
				</p>
				<p class="wpda_duplicate_pro_inline">
					<button type="button" class="button-link"><?php esc_html_e( 'Choose another', 'duplicate-page-or-post' ); ?></button>
					<a href="#"><?php esc_html_e( 'Edit the template', 'duplicate-page-or-post' ); ?></a>
				</p>
			</div>
		</section>

		<section class="wpda_duplicate_pro_card" aria-labelledby="wpda-pro-gen-step-2">
			<h2 id="wpda-pro-gen-step-2"><span class="wpda_duplicate_pro_step" aria-hidden="true">2</span> <?php esc_html_e( 'Add your list', 'duplicate-page-or-post' ); ?></h2>
			<p id="wpda-pro-gen-rows-help">
				<?php
				/* translators: %s: most rows per job. */
				echo esc_html( sprintf( __( 'Write the placeholder names in the first row, then one row per page. Separate the values with commas, semicolons or tabs (rows copied from a spreadsheet work too). At most %s rows.', 'duplicate-page-or-post' ), number_format_i18n( 1000 ) ) );
				?>
			</p>
			<label for="wpda-pro-gen-rows" class="wpda_duplicate_pro_field_label"><?php esc_html_e( 'Your list', 'duplicate-page-or-post' ); ?></label>
			<textarea id="wpda-pro-gen-rows" rows="6" class="large-text code" spellcheck="false" readonly="readonly" aria-describedby="wpda-pro-gen-rows-help"><?php echo esc_textarea( $list ); ?></textarea>
			<p class="wpda_duplicate_pro_inline">
				<label for="wpda-pro-gen-file"><?php esc_html_e( 'Or load a CSV file:', 'duplicate-page-or-post' ); ?></label>
				<input type="file" id="wpda-pro-gen-file" accept=".csv,.txt,text/csv,text/plain">
			</p>
		</section>

		<section class="wpda_duplicate_pro_card" aria-labelledby="wpda-pro-gen-step-3">
			<h2 id="wpda-pro-gen-step-3"><span class="wpda_duplicate_pro_step" aria-hidden="true">3</span> <?php esc_html_e( 'Settings for the new pages', 'duplicate-page-or-post' ); ?></h2>
			<div class="wpda_duplicate_pro_field">
				<label for="wpda-pro-gen-title"><?php esc_html_e( 'Title', 'duplicate-page-or-post' ); ?></label>
				<input type="text" id="wpda-pro-gen-title" class="large-text" value="<?php echo esc_attr( $title_pattern ); ?>" readonly="readonly" aria-describedby="wpda-pro-gen-title-help">
				<p class="description" id="wpda-pro-gen-title-help"><?php esc_html_e( 'Use the placeholders here too, for example “Plumber in {city}”. Leave it empty to use the template’s title.', 'duplicate-page-or-post' ); ?></p>
			</div>
			<div class="wpda_duplicate_pro_field">
				<label for="wpda-pro-gen-slug"><?php esc_html_e( 'Slug (end of the web address)', 'duplicate-page-or-post' ); ?></label>
				<input type="text" id="wpda-pro-gen-slug" class="large-text" value="plumber-{city}" readonly="readonly" aria-describedby="wpda-pro-gen-slug-help">
				<p class="description" id="wpda-pro-gen-slug-help"><?php esc_html_e( 'For example “plumber-{city}”. Leave it empty to make it from the title. When a slug is already used, a number is added at the end.', 'duplicate-page-or-post' ); ?></p>
			</div>
			<div class="wpda_duplicate_pro_field">
				<label for="wpda-pro-gen-status"><?php esc_html_e( 'Status', 'duplicate-page-or-post' ); ?></label>
				<select id="wpda-pro-gen-status">
					<option value="draft" selected="selected"><?php esc_html_e( 'Draft', 'duplicate-page-or-post' ); ?></option>
					<option value="pending"><?php esc_html_e( 'Pending review', 'duplicate-page-or-post' ); ?></option>
					<option value="private"><?php esc_html_e( 'Private', 'duplicate-page-or-post' ); ?></option>
					<option value="publish"><?php esc_html_e( 'Published', 'duplicate-page-or-post' ); ?></option>
				</select>
			</div>
			<div class="wpda_duplicate_pro_field">
				<label for="wpda-pro-gen-parent"><?php esc_html_e( 'Parent', 'duplicate-page-or-post' ); ?></label>
				<select id="wpda-pro-gen-parent">
					<option value="0" selected="selected"><?php esc_html_e( '(no parent)', 'duplicate-page-or-post' ); ?></option>
				</select>
			</div>
		</section>

		<section class="wpda_duplicate_pro_card" aria-labelledby="wpda-pro-gen-step-4">
			<h2 id="wpda-pro-gen-step-4"><span class="wpda_duplicate_pro_step" aria-hidden="true">4</span> <?php esc_html_e( 'Preview and create', 'duplicate-page-or-post' ); ?></h2>
			<p><?php esc_html_e( 'Check the first pages before you create them all. The pages are created in small steps. If you close this page, come back later to continue.', 'duplicate-page-or-post' ); ?></p>
			<p>
				<?php
				/* translators: %d: number of rows (one page is created per row). */
				echo esc_html( sprintf( __( 'Your list has %d rows, so this many pages will be created. The first ones:', 'duplicate-page-or-post' ), count( $rows ) ) );
				?>
			</p>
			<table class="widefat striped wpda_duplicate_pro_table">
				<thead>
					<tr>
						<th scope="col" class="wpda_duplicate_pro_col_narrow"><?php esc_html_e( 'Row', 'duplicate-page-or-post' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Title', 'duplicate-page-or-post' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Slug', 'duplicate-page-or-post' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'duplicate-page-or-post' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $index => $row ) : ?>
						<tr>
							<td data-colname="<?php esc_attr_e( 'Row', 'duplicate-page-or-post' ); ?>"><?php echo esc_html( number_format_i18n( $index + 1 ) ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Title', 'duplicate-page-or-post' ); ?>"><?php echo esc_html( str_replace( '{city}', $row[0], $title_pattern ) ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Slug', 'duplicate-page-or-post' ); ?>"><code><?php echo esc_html( 'plumber-' . strtolower( remove_accents( $row[0] ) ) ); ?></code></td>
							<td data-colname="<?php esc_attr_e( 'Status', 'duplicate-page-or-post' ); ?>"><?php esc_html_e( 'Draft', 'duplicate-page-or-post' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="wpda_duplicate_pro_buttons">
				<button type="button" class="button"><?php esc_html_e( 'Preview', 'duplicate-page-or-post' ); ?></button>
				<button type="button" class="button button-primary"><?php esc_html_e( 'Create pages', 'duplicate-page-or-post' ); ?></button>
			</p>
		</section>
		<?php
	}

	/**
	 * Preview of Copy to Site (Premium module: remote).
	 */
	private static function render_transfer() {
		$checked = self::format_local( self::local_now() - 2 * HOUR_IN_SECONDS );
		?>
		<p class="wpda_duplicate_pro_intro"><?php esc_html_e( 'Copy posts, pages and products to another WordPress site, with their images, categories and custom fields. The other site needs the free Duplicate Page or Post plugin and Premium too.', 'duplicate-page-or-post' ); ?></p>

		<h2><?php esc_html_e( 'Connected sites', 'duplicate-page-or-post' ); ?></h2>
		<p><?php esc_html_e( 'To copy, open the list of posts, pages or products and choose “Copy to remote site…” under an item, or select several items and use the bulk action.', 'duplicate-page-or-post' ); ?></p>
		<table class="widefat striped wpda_duplicate_pro_table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Site', 'duplicate-page-or-post' ); ?></th>
					<th scope="col"><?php esc_html_e( 'User', 'duplicate-page-or-post' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'duplicate-page-or-post' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'duplicate-page-or-post' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td data-colname="<?php esc_attr_e( 'Site', 'duplicate-page-or-post' ); ?>">
						<strong><?php esc_html_e( 'My shop', 'duplicate-page-or-post' ); ?></strong><br>
						<a href="#">https://shop.example.com</a>
					</td>
					<td data-colname="<?php esc_attr_e( 'User', 'duplicate-page-or-post' ); ?>">editor</td>
					<td data-colname="<?php esc_attr_e( 'Status', 'duplicate-page-or-post' ); ?>">
						<span class="wpda_duplicate_pro_connected"><?php esc_html_e( 'Connected', 'duplicate-page-or-post' ); ?></span>
						<br><span class="description">
							<?php
							/* translators: %s: date and time. */
							echo esc_html( sprintf( __( 'Checked: %s', 'duplicate-page-or-post' ), $checked ) );
							?>
						</span>
					</td>
					<td class="wpda_duplicate_pro_site_actions">
						<button type="button" class="button"><?php esc_html_e( 'Test connection', 'duplicate-page-or-post' ); ?></button>
						<button type="button" class="button button-link-delete"><?php esc_html_e( 'Remove', 'duplicate-page-or-post' ); ?></button>
					</td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Connect a site', 'duplicate-page-or-post' ); ?></h2>
		<ol class="wpda_duplicate_pro_steps">
			<li><?php esc_html_e( 'On the other site, install and activate the free Duplicate Page or Post plugin and Premium. Then turn on “Receive copies from other sites” in Duplicate Post > What to copy.', 'duplicate-page-or-post' ); ?></li>
			<li><?php esc_html_e( 'There, go to Users > Profile, find “Application Passwords”, type a name (for example “Copies from my main site”) and click “Add Application Password”. Copy the password it shows.', 'duplicate-page-or-post' ); ?></li>
			<li><?php esc_html_e( 'Fill in the form below. The connection is tested before it is saved.', 'duplicate-page-or-post' ); ?></li>
		</ol>
		<table class="form-table wpda_duplicate_pro_form_table" role="presentation">
			<tr>
				<th scope="row"><label for="wpda-pro-site-url"><?php esc_html_e( 'Site address', 'duplicate-page-or-post' ); ?></label></th>
				<td>
					<input type="url" id="wpda-pro-site-url" class="regular-text" placeholder="https://example.com" readonly="readonly" aria-describedby="wpda-pro-site-url-help">
					<p class="description" id="wpda-pro-site-url-help"><?php esc_html_e( 'The address of the other site, as shown in its Settings > General (Site Address).', 'duplicate-page-or-post' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpda-pro-site-user"><?php esc_html_e( 'Username', 'duplicate-page-or-post' ); ?></label></th>
				<td>
					<input type="text" id="wpda-pro-site-user" class="regular-text" autocomplete="off" readonly="readonly" aria-describedby="wpda-pro-site-user-help">
					<p class="description" id="wpda-pro-site-user-help"><?php esc_html_e( 'Your username on the other site. The copies are made with the rights of this user there (for example an administrator or editor).', 'duplicate-page-or-post' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpda-pro-site-pass"><?php esc_html_e( 'Application Password', 'duplicate-page-or-post' ); ?></label></th>
				<td>
					<input type="text" id="wpda-pro-site-pass" class="regular-text" autocomplete="off" readonly="readonly" aria-describedby="wpda-pro-site-pass-help">
					<p class="description" id="wpda-pro-site-pass-help"><?php esc_html_e( 'Not your normal password: the Application Password from step 2. It is stored encrypted and never shown again.', 'duplicate-page-or-post' ); ?></p>
				</td>
			</tr>
		</table>
		<p class="submit"><button type="button" class="button button-primary"><?php esc_html_e( 'Connect site', 'duplicate-page-or-post' ); ?></button></p>

		<h2><?php esc_html_e( 'Receive copies on this site', 'duplicate-page-or-post' ); ?></h2>
		<p>
			<?php esc_html_e( 'This site does not accept copies from other sites.', 'duplicate-page-or-post' ); ?>
			<a href="#"><?php esc_html_e( 'Turn it on in Duplicate Post > What to copy', 'duplicate-page-or-post' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Preview of Presets & Rules (Premium module: presets).
	 */
	private static function render_presets() {
		$presets = array(
			array( __( 'Full copy', 'duplicate-page-or-post' ), __( 'Copies everything: title, content, excerpt, date, author, featured image, template, format, password, comments, categories, tags, other taxonomies, slug, parent, order, sticky and every custom field.', 'duplicate-page-or-post' ), true ),
			array( __( 'Layout only', 'duplicate-page-or-post' ), __( 'Copies the content, page template, post format and page builder layout. Leaves out the title, excerpt, comments, categories, tags, date, author and other custom fields.', 'duplicate-page-or-post' ), true ),
			array( __( 'Without SEO', 'duplicate-page-or-post' ), __( 'Copies like your normal settings, but leaves out the SEO title, description and other data of Yoast SEO, Rank Math, SEOPress and All in One SEO.', 'duplicate-page-or-post' ), true ),
			array(
				__( 'Landing pages', 'duplicate-page-or-post' ),
				/* translators: %s: comma-separated list of things that are not copied, for example "title, excerpt". */
				sprintf( __( 'Leaves out: %s.', 'duplicate-page-or-post' ), __( 'date, author, comments', 'duplicate-page-or-post' ) ) . ' ' . __( 'Status: draft.', 'duplicate-page-or-post' ),
				false,
			),
		);
		$types   = array();
		foreach ( WPDA_Duplicate_Settings::get_enabled_post_types() as $slug ) {
			$object = get_post_type_object( $slug );
			if ( $object ) {
				/* translators: 1: post type or taxonomy name, 2: its slug. */
				$types[ $slug ] = sprintf( __( '%1$s (%2$s)', 'duplicate-page-or-post' ), $object->labels->name, $slug );
			}
		}
		?>
		<div class="wpda_duplicate_pro_panel">
			<h2><?php esc_html_e( 'Presets', 'duplicate-page-or-post' ); ?></h2>
			<p class="wpda_duplicate_pro_intro"><?php esc_html_e( 'A preset is a saved set of copy settings. Choose one when you use "Duplicate with options", in a schedule, or as the rule for a post type below. The three built-in presets can\'t be changed, but you can clone them and change the clone.', 'duplicate-page-or-post' ); ?></p>
			<table class="widefat striped wpda_duplicate_pro_table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'duplicate-page-or-post' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What it does', 'duplicate-page-or-post' ); ?></th>
						<th scope="col" class="wpda_duplicate_pro_col_actions"><?php esc_html_e( 'Actions', 'duplicate-page-or-post' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $presets as $preset ) : ?>
						<tr>
							<td data-colname="<?php esc_attr_e( 'Name', 'duplicate-page-or-post' ); ?>">
								<strong><?php echo esc_html( $preset[0] ); ?></strong>
								<?php if ( $preset[2] ) : ?>
									<span class="wpda_duplicate_pro_tag"><?php esc_html_e( 'Built-in', 'duplicate-page-or-post' ); ?></span>
								<?php endif; ?>
							</td>
							<td data-colname="<?php esc_attr_e( 'What it does', 'duplicate-page-or-post' ); ?>"><?php echo esc_html( $preset[1] ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Actions', 'duplicate-page-or-post' ); ?>" class="wpda_duplicate_pro_col_actions">
								<span class="wpda_duplicate_pro_actions">
									<?php if ( ! $preset[2] ) : ?>
										<button type="button" class="button button-small"><?php esc_html_e( 'Edit', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $preset[0] ); ?></span></button>
									<?php endif; ?>
									<button type="button" class="button button-small"><?php esc_html_e( 'Clone', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $preset[0] ); ?></span></button>
									<?php if ( ! $preset[2] ) : ?>
										<button type="button" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $preset[0] ); ?></span></button>
									<?php endif; ?>
								</span>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div class="wpda_duplicate_pro_panel">
			<h2><?php esc_html_e( 'Rules for post types', 'duplicate-page-or-post' ); ?></h2>
			<p class="wpda_duplicate_pro_intro"><?php esc_html_e( 'Choose the preset that every copy of a post type uses, wherever it is duplicated. A preset chosen in "Duplicate with options" or in a schedule wins over the rule. Rewrite & Republish always makes a full copy.', 'duplicate-page-or-post' ); ?></p>
			<?php if ( ! $types ) : ?>
				<p><?php esc_html_e( 'No post type can be duplicated yet. Tick post types in Duplicate Post → Post types first.', 'duplicate-page-or-post' ); ?></p>
			<?php else : ?>
				<table class="form-table wpda_duplicate_pro_form_table" role="presentation">
					<tbody>
						<?php foreach ( $types as $type => $label ) : ?>
							<tr>
								<th scope="row"><label for="wpda-pro-rule-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></label></th>
								<td>
									<select id="wpda-pro-rule-<?php echo esc_attr( $type ); ?>">
										<option value="" selected="selected"><?php esc_html_e( 'Normal settings', 'duplicate-page-or-post' ); ?></option>
										<?php foreach ( $presets as $index => $preset ) : ?>
											<option value="<?php echo esc_attr( (string) $index ); ?>"><?php echo esc_html( $preset[0] ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p><button type="button" class="button button-primary"><?php esc_html_e( 'Save rules', 'duplicate-page-or-post' ); ?></button></p>
			<?php endif; ?>
		</div>

		<div class="wpda_duplicate_pro_panel">
			<h2><?php esc_html_e( 'Export settings', 'duplicate-page-or-post' ); ?></h2>
			<p class="wpda_duplicate_pro_intro"><?php esc_html_e( 'Download a file with all settings of Duplicate Page or Post and Premium, your presets, rules and schedules. Use it as a backup or to set up another site the same way. Passwords of connected sites are never included.', 'duplicate-page-or-post' ); ?></p>
			<p><button type="button" class="button"><?php esc_html_e( 'Download export file', 'duplicate-page-or-post' ); ?></button></p>
		</div>

		<div class="wpda_duplicate_pro_panel">
			<h2><?php esc_html_e( 'Import settings', 'duplicate-page-or-post' ); ?></h2>
			<p class="wpda_duplicate_pro_intro"><?php esc_html_e( 'Choose an export file (or paste its text). You will see every change before anything is saved.', 'duplicate-page-or-post' ); ?></p>
			<table class="form-table wpda_duplicate_pro_form_table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="wpda-pro-import-file"><?php esc_html_e( 'Export file', 'duplicate-page-or-post' ); ?></label></th>
						<td><input type="file" id="wpda-pro-import-file" accept=".json,application/json"></td>
					</tr>
					<tr>
						<th scope="row"><label for="wpda-pro-import-text"><?php esc_html_e( 'Or paste the text', 'duplicate-page-or-post' ); ?></label></th>
						<td><textarea id="wpda-pro-import-text" rows="4" class="large-text code" readonly="readonly"></textarea></td>
					</tr>
				</tbody>
			</table>
			<p><button type="button" class="button"><?php esc_html_e( 'Preview import', 'duplicate-page-or-post' ); ?></button></p>
		</div>
		<?php
	}

	/**
	 * Preview of Activity Log (Premium module: log).
	 */
	private static function render_log() {
		$now  = self::local_now();
		$user = wp_get_current_user();
		$name = ( $user && '' !== (string) $user->display_name ) ? $user->display_name : __( 'Administrator', 'duplicate-page-or-post' );
		$here = __( 'This site', 'duplicate-page-or-post' );
		$rows = array(
			array( $now - 25 * MINUTE_IN_SECONDS, __( 'About us', 'duplicate-page-or-post' ), __( 'About us', 'duplicate-page-or-post' ), __( 'Page', 'duplicate-page-or-post' ), __( 'Duplicate link', 'duplicate-page-or-post' ), $here, true, '' ),
			array( $now - 2 * HOUR_IN_SECONDS, __( 'Summer sale', 'duplicate-page-or-post' ), __( 'Winter sale', 'duplicate-page-or-post' ), __( 'Post', 'duplicate-page-or-post' ), __( 'Duplicate with options', 'duplicate-page-or-post' ), $here, true, '' ),
			array( $now - 5 * HOUR_IN_SECONDS, sprintf( /* translators: %s: a city name, or the placeholder {city} (keep it as it is). */ __( 'Plumber in %s', 'duplicate-page-or-post' ), '{city}' ), sprintf( /* translators: %s: a city name, or the placeholder {city} (keep it as it is). */ __( 'Plumber in %s', 'duplicate-page-or-post' ), __( 'Berlin', 'duplicate-page-or-post' ) ), __( 'Page', 'duplicate-page-or-post' ), __( 'Page generator', 'duplicate-page-or-post' ), $here, true, '' ),
			array( $now - DAY_IN_SECONDS, __( 'Spring collection', 'duplicate-page-or-post' ), '#128', __( 'Post', 'duplicate-page-or-post' ), __( 'Copy to another site', 'duplicate-page-or-post' ), 'https://shop.example.com', true, '' ),
			array( $now - 2 * DAY_IN_SECONDS, __( 'Weekly deals', 'duplicate-page-or-post' ), '', __( 'Post', 'duplicate-page-or-post' ), __( 'Schedule', 'duplicate-page-or-post' ), $here, false, __( 'The original is in the Trash.', 'duplicate-page-or-post' ) ),
		);
		$cols = array(
			'date'     => __( 'Date', 'duplicate-page-or-post' ),
			'user'     => __( 'User', 'duplicate-page-or-post' ),
			'original' => __( 'Original', 'duplicate-page-or-post' ),
			'copy'     => __( 'Copy', 'duplicate-page-or-post' ),
			'type'     => __( 'Type', 'duplicate-page-or-post' ),
			'how'      => __( 'How', 'duplicate-page-or-post' ),
			'where'    => __( 'Where', 'duplicate-page-or-post' ),
			'result'   => __( 'Result', 'duplicate-page-or-post' ),
		);
		/* translators: %s: number of items. */
		$count = sprintf( _n( '%s item', '%s items', count( $rows ), 'duplicate-page-or-post' ), number_format_i18n( count( $rows ) ) );
		?>
		<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e( 'Activity Log sections', 'duplicate-page-or-post' ); ?>">
			<a href="#" class="nav-tab nav-tab-active" aria-current="page"><?php esc_html_e( 'Activity', 'duplicate-page-or-post' ); ?></a>
			<a href="#" class="nav-tab"><?php esc_html_e( 'Leftover copies', 'duplicate-page-or-post' ); ?></a>
		</nav>
		<p class="wpda_duplicate_pro_intro">
			<?php
			/* translators: %d: number of days. */
			echo esc_html( sprintf( _n( 'Who duplicated what, when and how. Entries are kept for %d day.', 'Who duplicated what, when and how. Entries are kept for %d days.', 90, 'duplicate-page-or-post' ), 90 ) );
			?>
			<a href="#"><?php esc_html_e( 'Change the log settings', 'duplicate-page-or-post' ); ?></a>
		</p>
		<p class="search-box wpda_duplicate_pro_search">
			<label class="screen-reader-text" for="wpda-pro-log-search"><?php esc_html_e( 'Search the log', 'duplicate-page-or-post' ); ?></label>
			<input type="search" id="wpda-pro-log-search" readonly="readonly">
			<button type="button" class="button"><?php esc_html_e( 'Search the log', 'duplicate-page-or-post' ); ?></button>
		</p>
		<div class="wpda_duplicate_pro_filters">
			<label class="screen-reader-text" for="wpda-pro-log-user"><?php esc_html_e( 'Filter by user', 'duplicate-page-or-post' ); ?></label>
			<select id="wpda-pro-log-user"><option value="" selected="selected"><?php esc_html_e( 'All users', 'duplicate-page-or-post' ); ?></option><option value="1"><?php echo esc_html( $name ); ?></option></select>
			<label class="screen-reader-text" for="wpda-pro-log-type"><?php esc_html_e( 'Filter by type', 'duplicate-page-or-post' ); ?></label>
			<select id="wpda-pro-log-type"><option value="" selected="selected"><?php esc_html_e( 'All types', 'duplicate-page-or-post' ); ?></option><option value="post"><?php esc_html_e( 'Post', 'duplicate-page-or-post' ); ?></option><option value="page"><?php esc_html_e( 'Page', 'duplicate-page-or-post' ); ?></option></select>
			<label class="screen-reader-text" for="wpda-pro-log-context"><?php esc_html_e( 'Filter by how it was copied', 'duplicate-page-or-post' ); ?></label>
			<select id="wpda-pro-log-context"><option value="" selected="selected"><?php esc_html_e( 'All ways', 'duplicate-page-or-post' ); ?></option><option value="row"><?php esc_html_e( 'Duplicate link', 'duplicate-page-or-post' ); ?></option></select>
			<label class="screen-reader-text" for="wpda-pro-log-status"><?php esc_html_e( 'Filter by result', 'duplicate-page-or-post' ); ?></label>
			<select id="wpda-pro-log-status"><option value="" selected="selected"><?php esc_html_e( 'All results', 'duplicate-page-or-post' ); ?></option><option value="ok"><?php esc_html_e( 'Done', 'duplicate-page-or-post' ); ?></option><option value="error"><?php esc_html_e( 'Failed', 'duplicate-page-or-post' ); ?></option></select>
			<span class="wpda_duplicate_pro_date_range">
				<label for="wpda-pro-log-from"><?php esc_html_e( 'From', 'duplicate-page-or-post' ); ?></label>
				<input type="date" id="wpda-pro-log-from" readonly="readonly">
				<label for="wpda-pro-log-to"><?php esc_html_e( 'to', 'duplicate-page-or-post' ); ?></label>
				<input type="date" id="wpda-pro-log-to" readonly="readonly">
			</span>
			<button type="button" class="button"><?php esc_html_e( 'Filter', 'duplicate-page-or-post' ); ?></button>
			<button type="button" class="button"><?php esc_html_e( 'Download CSV', 'duplicate-page-or-post' ); ?></button>
			<span class="wpda_duplicate_pro_count"><?php echo esc_html( $count ); ?></span>
		</div>
		<table class="widefat striped wpda_duplicate_pro_table wpda_duplicate_pro_log_table">
			<thead>
				<tr>
					<?php foreach ( $cols as $label ) : ?>
						<th scope="col"><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td data-colname="<?php echo esc_attr( $cols['date'] ); ?>"><?php echo esc_html( self::format_local( $row[0] ) ); ?></td>
						<td data-colname="<?php echo esc_attr( $cols['user'] ); ?>"><a href="#"><?php echo esc_html( $name ); ?></a></td>
						<td data-colname="<?php echo esc_attr( $cols['original'] ); ?>"><a href="#"><?php echo esc_html( $row[1] ); ?></a></td>
						<td data-colname="<?php echo esc_attr( $cols['copy'] ); ?>"><?php echo '' !== $row[2] ? '<a href="#">' . esc_html( $row[2] ) . '</a>' : '&#8212;'; ?></td>
						<td data-colname="<?php echo esc_attr( $cols['type'] ); ?>"><?php echo esc_html( $row[3] ); ?></td>
						<td data-colname="<?php echo esc_attr( $cols['how'] ); ?>"><?php echo esc_html( $row[4] ); ?></td>
						<td data-colname="<?php echo esc_attr( $cols['where'] ); ?>"><?php echo esc_html( $row[5] ); ?></td>
						<td data-colname="<?php echo esc_attr( $cols['result'] ); ?>">
							<?php if ( $row[6] ) : ?>
								<span class="wpda_duplicate_pro_status wpda_duplicate_pro_status_ok"><?php esc_html_e( 'Done', 'duplicate-page-or-post' ); ?></span>
							<?php else : ?>
								<span class="wpda_duplicate_pro_status wpda_duplicate_pro_status_error"><?php esc_html_e( 'Failed', 'duplicate-page-or-post' ); ?></span>
								<br><span class="wpda_duplicate_pro_muted"><?php echo esc_html( $row[7] ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Preview of Schedules (Premium module: schedules).
	 */
	private static function render_schedules() {
		global $wp_locale;

		$now     = self::local_now();
		$today   = $now - ( $now % DAY_IN_SECONDS );
		$weekday = (int) gmdate( 'N', $now );
		$monday  = $today + ( 8 - $weekday ) * DAY_IN_SECONDS + 9 * HOUR_IN_SECONDS;
		$monday  = ( $monday - $now > 7 * DAY_IN_SECONDS ) ? $monday - 7 * DAY_IN_SECONDS : $monday;
		$first   = gmmktime( 8, 0, 0, (int) gmdate( 'n', $now ), 1, (int) gmdate( 'Y', $now ) );
		$first   = ( $first > $now ) ? gmmktime( 8, 0, 0, (int) gmdate( 'n', $now ) - 1, 1, (int) gmdate( 'Y', $now ) ) : $first;
		$clock   = (string) get_option( 'time_format', 'H:i' );
		$user    = wp_get_current_user();
		$owner   = ( $user && '' !== (string) $user->display_name ) ? $user->display_name : __( 'Administrator', 'duplicate-page-or-post' );
		$monday1 = ( $wp_locale && method_exists( $wp_locale, 'get_weekday' ) ) ? $wp_locale->get_weekday( 1 ) : 'Monday';
		$rows    = array(
			array(
				'title'  => __( 'Weekly deals', 'duplicate-page-or-post' ),
				'copies' => 1,
				/* translators: 1: list of weekdays, for example "Monday, Thursday", 2: time. */
				'often'  => sprintf( __( 'Every week on %1$s at %2$s', 'duplicate-page-or-post' ), $monday1, date_i18n( $clock, 9 * HOUR_IN_SECONDS ) ),
				'next'   => self::format_local( $monday ),
				'last'   => self::format_local( $monday - 7 * DAY_IN_SECONDS ),
				'paused' => false,
			),
			array(
				'title'  => __( 'Monthly report', 'duplicate-page-or-post' ),
				'copies' => 1,
				/* translators: 1: day of the month (1-31), 2: time. */
				'often'  => sprintf( __( 'Every month on day %1$d at %2$s', 'duplicate-page-or-post' ), 1, date_i18n( $clock, 8 * HOUR_IN_SECONDS ) ),
				'next'   => '',
				'last'   => self::format_local( $first ),
				'paused' => true,
			),
			array(
				'title'  => __( 'Daily specials', 'duplicate-page-or-post' ),
				'copies' => 2,
				/* translators: %s: time. */
				'often'  => sprintf( __( 'Every day at %s', 'duplicate-page-or-post' ), date_i18n( $clock, 6 * HOUR_IN_SECONDS ) ),
				'next'   => self::format_local( $today + DAY_IN_SECONDS + 6 * HOUR_IN_SECONDS ),
				'last'   => '',
				'paused' => false,
			),
		);
		?>
		<p class="wpda_duplicate_pro_intro"><?php esc_html_e( 'Copy a post automatically: every day, on chosen weekdays, once a month or every few days. Each schedule runs with the rights of the user who made it. If your site was asleep at the planned time, the copy is made once, as soon as someone visits the site.', 'duplicate-page-or-post' ); ?></p>
		<table class="widefat striped wpda_duplicate_pro_table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Post to copy', 'duplicate-page-or-post' ); ?></th>
					<th scope="col"><?php esc_html_e( 'How often', 'duplicate-page-or-post' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Next run', 'duplicate-page-or-post' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last run', 'duplicate-page-or-post' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Owner', 'duplicate-page-or-post' ); ?></th>
					<th scope="col" class="wpda_duplicate_pro_col_actions"><?php esc_html_e( 'Actions', 'duplicate-page-or-post' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td data-colname="<?php esc_attr_e( 'Post to copy', 'duplicate-page-or-post' ); ?>">
							<strong><a href="#"><?php echo esc_html( $row['title'] ); ?></a></strong>
							<br><span class="wpda_duplicate_pro_muted">
								<?php
								/* translators: %d: number of copies. */
								echo esc_html( sprintf( _n( '%d copy per run', '%d copies per run', $row['copies'], 'duplicate-page-or-post' ), $row['copies'] ) );
								?>
							</span>
						</td>
						<td data-colname="<?php esc_attr_e( 'How often', 'duplicate-page-or-post' ); ?>"><?php echo esc_html( $row['often'] ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Next run', 'duplicate-page-or-post' ); ?>">
							<?php if ( $row['paused'] ) : ?>
								<span class="wpda_duplicate_pro_status wpda_duplicate_pro_status_paused"><?php esc_html_e( 'Paused', 'duplicate-page-or-post' ); ?></span>
							<?php else : ?>
								<?php echo esc_html( $row['next'] ); ?>
							<?php endif; ?>
						</td>
						<td data-colname="<?php esc_attr_e( 'Last run', 'duplicate-page-or-post' ); ?>">
							<?php if ( '' === $row['last'] ) : ?>
								<?php esc_html_e( 'Not yet', 'duplicate-page-or-post' ); ?>
							<?php else : ?>
								<?php echo esc_html( $row['last'] ); ?>
								<br><span class="wpda_duplicate_pro_status wpda_duplicate_pro_status_ok"><?php esc_html_e( 'Done', 'duplicate-page-or-post' ); ?></span>
								<span class="wpda_duplicate_pro_muted">
									<?php
									/* translators: %d: number of copies. */
									echo esc_html( sprintf( _n( '%d copy made.', '%d copies made.', $row['copies'], 'duplicate-page-or-post' ), $row['copies'] ) );
									?>
								</span>
							<?php endif; ?>
						</td>
						<td data-colname="<?php esc_attr_e( 'Owner', 'duplicate-page-or-post' ); ?>"><?php echo esc_html( $owner ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Actions', 'duplicate-page-or-post' ); ?>" class="wpda_duplicate_pro_col_actions">
							<span class="wpda_duplicate_pro_actions">
								<button type="button" class="button button-small"><?php esc_html_e( 'Edit', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $row['title'] ); ?></span></button>
								<button type="button" class="button button-small"><?php echo $row['paused'] ? esc_html__( 'Resume', 'duplicate-page-or-post' ) : esc_html__( 'Pause', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $row['title'] ); ?></span></button>
								<button type="button" class="button button-small"><?php esc_html_e( 'Run now', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $row['title'] ); ?></span></button>
								<button type="button" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'duplicate-page-or-post' ); ?><span class="screen-reader-text"> <?php echo esc_html( $row['title'] ); ?></span></button>
							</span>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/*###################### Helpers ##################*/

	/**
	 * Current time as a "timestamp with offset" (the site's local time counted as UTC), for date_i18n().
	 *
	 * @return int
	 */
	private static function local_now() {
		return time() + (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	}

	/**
	 * Date and time in the site's formats.
	 *
	 * @param int $local_timestamp Timestamp with offset (see local_now()).
	 * @return string
	 */
	private static function format_local( $local_timestamp ) {
		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $local_timestamp );
	}
}
