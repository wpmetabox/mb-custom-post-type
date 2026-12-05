<?php
namespace MBCPT;

use WP_Post;
use MetaBox\Support\Arr;

class PostTypeRegister extends Register {
	/**
	 * Endpoint mask constants supported by the endpoint mask setting.
	 *
	 * @var string[]
	 */
	public const EP_MASKS = [
		'EP_NONE',
		'EP_PERMALINK',
		'EP_ATTACHMENT',
		'EP_DATE',
		'EP_YEAR',
		'EP_MONTH',
		'EP_DAY',
		'EP_ROOT',
		'EP_COMMENTS',
		'EP_SEARCH',
		'EP_CATEGORIES',
		'EP_TAGS',
		'EP_AUTHORS',
		'EP_PAGES',
		'EP_ALL_ARCHIVES',
		'EP_ALL',
	];

	private $menu_positions       = [];
	private $font_awesome_classes = [ 'fa', 'fa-classic', 'fa-sharp', 'fas', 'fa-solid', 'far', 'fa-regular', 'fab', 'fa-brands' ];
	private $remove_base_types    = [];

	public function register(): void {
		// Register main post type 'mb-post-type'.
		$labels = [
			'name'               => _x( 'Post Types', 'Post Type General Name', 'mb-custom-post-type' ),
			'singular_name'      => _x( 'Post Type', 'Post Type Singular Name', 'mb-custom-post-type' ),
			'menu_name'          => __( 'Post Types', 'mb-custom-post-type' ),
			'name_admin_bar'     => __( 'Post Type', 'mb-custom-post-type' ),
			'parent_item_colon'  => __( 'Parent Post Type:', 'mb-custom-post-type' ),
			'all_items'          => __( 'Post Types', 'mb-custom-post-type' ),
			'add_new_item'       => __( 'Add New Post Type', 'mb-custom-post-type' ),
			'add_new'            => __( 'New Post Type', 'mb-custom-post-type' ),
			'new_item'           => __( 'New Post Type', 'mb-custom-post-type' ),
			'edit_item'          => __( 'Edit Post Type', 'mb-custom-post-type' ),
			'update_item'        => __( 'Update Post Type', 'mb-custom-post-type' ),
			'view_item'          => __( 'View Post Type', 'mb-custom-post-type' ),
			'search_items'       => __( 'Search Post Type', 'mb-custom-post-type' ),
			'not_found'          => __( 'Not found', 'mb-custom-post-type' ),
			'not_found_in_trash' => __( 'Not found in Trash', 'mb-custom-post-type' ),
		];
		$args   = [
			'label'         => __( 'Post Types', 'mb-custom-post-type' ),
			'labels'        => $labels,
			'supports'      => false,
			'public'        => false,
			'show_ui'       => true,
			'show_in_menu'  => 'meta-box',
			'can_export'    => true,
			'rewrite'       => false,
			'query_var'     => false,
			'menu_position' => 200,
			'map_meta_cap'  => true,
			'capabilities'  => [
				// Meta capabilities.
				'edit_post'              => 'edit_mb_post_type',
				'read_post'              => 'read_mb_post_type',
				'delete_post'            => 'delete_mb_post_type',

				// Primitive capabilities used outside of map_meta_cap():
				'edit_posts'             => 'manage_options',
				'edit_others_posts'      => 'manage_options',
				'publish_posts'          => 'manage_options',
				'read_private_posts'     => 'manage_options',

				// Primitive capabilities used within map_meta_cap():
				'read'                   => 'read',
				'delete_posts'           => 'manage_options',
				'delete_private_posts'   => 'manage_options',
				'delete_published_posts' => 'manage_options',
				'delete_others_posts'    => 'manage_options',
				'edit_private_posts'     => 'manage_options',
				'edit_published_posts'   => 'manage_options',
				'create_posts'           => 'manage_options',
			],
		];

		register_post_type( 'mb-post-type', $args );

		// Get all registered custom post types.
		$post_types = $this->get_post_types();

		foreach ( $post_types as $post_type => $settings ) {
			// Menu position can be float value. In this case, WordPress will ignore the value. We'll need to fix it later.
			if ( ! empty( $settings['menu_position'] ) && ! is_int( $settings['menu_position'] ) ) {
				$this->menu_positions[ $post_type ] = $settings;
			}
			register_post_type( $post_type, $settings );
		}

		// Fix menu position if a post type is set with float value.
		if ( ! empty( $this->menu_positions ) ) {
			add_action( 'admin_menu', [ $this, 'fix_menu_positions' ] );
		}

		// Remove CPT slug base from permalinks when enabled.
		if ( ! empty( $this->remove_base_types ) ) {
			add_filter( 'post_type_link', [ $this, 'remove_cpt_base' ], 10, 2 );
			add_filter( 'request', [ $this, 'request_single_without_base' ] );
		}
	}

	public function get_post_types(): array {
		$post_types = [];

		$posts = get_posts( [
			'posts_per_page'         => -1,
			'post_status'            => 'publish',
			'post_type'              => 'mb-post-type',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		] );

		foreach ( $posts as $post ) {
			$settings = $this->get_post_type_settings( $post );
			if ( empty( $settings ) ) {
				continue;
			}

			// Allow WPML to translate post type labels.
			$settings = apply_filters( 'mbcpt_post_type', $settings, $post );

			$post_types[ $settings['slug'] ] = $settings;
		}

		return $post_types;
	}

	public function get_post_type_settings( WP_Post $post ): array {
		$settings = $post->post_content ? json_decode( $post->post_content, true ) : $this->migrate_data( $post );

		if ( empty( $settings ) || ! is_array( $settings ) ) {
			return [];
		}

		self::sanitize_labels( $settings );
		$this->parse_archive_slug( $settings );
		$this->parse_show_in_menu( $settings );
		$this->parse_ep_mask( $settings );

		if ( $this->has_font_awesome( $settings ) ) {
			$this->add_font_awesome_hooks();
		}
		$this->parse_icon( $settings );

		$this->parse_supports( $settings );
		$this->parse_capabilities( $settings );
		$this->parse_remove_base( $settings );

		return $settings;
	}

	private function migrate_data( WP_Post $post ): array {
		$args        = [ 'labels' => [] ];
		$legacy_keys = [];

		foreach ( get_post_meta( $post->ID ) as $key => $value ) {
			if ( ! str_starts_with( $key, 'label_' ) && ! str_starts_with( $key, 'args_' ) ) {
				continue;
			}

			$legacy_keys[] = $key;
			$this->unarray( $value, $key, [ 'args_taxonomies', 'args_supports' ] );
			$this->normalize_checkbox( $value );

			if ( str_starts_with( $key, 'label_' ) ) {
				$args['labels'][ str_replace( 'label_', '', $key ) ] = $value;
			} else {
				$args[ str_replace( 'args_', '', $key ) ] = $value;
			}
		}
		$this->change_key( $args, 'post_type', 'slug' );

		// Keep current JSON when there is no legacy slug (definition created after 2.0).
		if ( empty( $args['slug'] ) ) {
			$settings = json_decode( $post->post_content, true );
			return is_array( $settings ) ? $settings : [];
		}

		$rewrite = [];
		if ( isset( $args['rewrite_slug'] ) ) {
			$rewrite['slug'] = $args['rewrite_slug'];
		}
		$rewrite['with_front'] = isset( $args['rewrite_no_front'] ) ? ! $args['rewrite_no_front'] : true;
		$args['rewrite']       = $rewrite;
		unset( $args['rewrite_slug'], $args['rewrite_no_front'] );

		wp_update_post( [
			'ID'           => $post->ID,
			'post_content' => wp_json_encode( $args, JSON_UNESCAPED_UNICODE ),
		] );
		$this->delete_legacy_meta( $post->ID, $legacy_keys );

		return $args;
	}

	public function updated_message( $messages ): array {
		$post             = get_post();
		$post_type_object = get_post_type_object( $post->post_type );
		$label            = ucfirst( $post_type_object->labels->singular_name );
		$label_lower      = strtolower( $label );
		$label            = ucfirst( $label_lower );
		$revision         = (int) filter_input( INPUT_GET, 'revision' );

		$add_fields_link = '';
		$settings        = json_decode( $post->post_content, true );
		if ( defined( 'MBB_VER' ) && is_array( $settings ) && ! empty( $settings['slug'] ) ) {
			$link            = add_query_arg( [
				'post_type'              => 'meta-box',
				// Translators: %s - post type singular label.
				'post_title'             => sprintf( __( '%s Fields', 'mb-custom-post-type' ), $post->post_title ),
				'settings[object_type]'  => 'post',
				'settings[post_types][]' => $settings['slug'],
			], admin_url( 'post-new.php' ) );
			$add_fields_link = '<a href=' . esc_url( $link ) . '>' . __( 'Add custom fields to this post type', 'mb-custom-post-type' ) . ' &rarr;</a>';
		}

		$message = [
			0  => '', // Unused. Messages start at index 1.
			// translators: %s - post type singular label.
			1  => sprintf( __( '%s updated.', 'mb-custom-post-type' ), $label ),
			2  => __( 'Custom field updated.', 'mb-custom-post-type' ),
			3  => __( 'Custom field deleted.', 'mb-custom-post-type' ),
			// translators: %s - post type singular label.
			4  => sprintf( __( '%s updated.', 'mb-custom-post-type' ), $label ),
			// translators: %1$s: post type singular label, %2$s - revision title.
			5  => $revision ? sprintf( __( '%1$s restored to revision from %2$s.', 'mb-custom-post-type' ), $label, wp_post_revision_title( $revision, false ) ) : false,
			// translators: %1$s - post type singular label, %2$s - add fields link.
			6  => sprintf( __( '%1$s published. %2$s', 'mb-custom-post-type' ), $label, $add_fields_link ),
			// translators: %s - post type singular label.
			7  => sprintf( __( '%s saved.', 'mb-custom-post-type' ), $label ),
			// translators: %s - post type singular label.
			8  => sprintf( __( '%s submitted.', 'mb-custom-post-type' ), $label ),
			// translators: %1$s: post type singular label, %2$s - revision title.
			9  => sprintf( __( '%1$s scheduled for: <strong>%2$s</strong>.', 'mb-custom-post-type' ), $label, date_i18n( __( 'M j, Y @ G:i', 'mb-custom-post-type' ), strtotime( $post->post_date ) ) ),
			// translators: %s - post type singular label.
			10 => sprintf( __( '%s draft updated.', 'mb-custom-post-type' ), $label ),
		];

		// Get all post where where post_type = mb-post-type.
		$post_types = get_posts( [
			'posts_per_page'         => -1,
			'post_status'            => 'any',
			'post_type'              => 'mb-post-type',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		] );
		foreach ( $post_types as $post_type ) {
			$settings = $this->get_post_type_settings( $post_type );
			$slug     = Arr::get( $settings, 'slug' );

			if ( empty( $slug ) ) {
				continue;
			}

			$messages[ $slug ] = $message;

			if ( ! Arr::get( $settings, 'publicly_queryable' ) ) {
				continue;
			}

			$permalink = get_permalink( $post->ID );

			// Translators: %s - post link, %s - view post text, %s - post type label.
			$view_link             = sprintf( ' <a href="%s">%s</a>.', esc_url( $permalink ), sprintf( __( 'View %s', 'mb-custom-post-type' ), $label_lower ) );
			$messages[ $slug ][1] .= $view_link;
			$messages[ $slug ][6] .= $view_link;
			$messages[ $slug ][9] .= $view_link;

			$preview_permalink = add_query_arg( 'preview', 'true', $permalink );
			// Translators: %s - post link, %s - preview post text, %s - post type label.
			$preview_link           = sprintf( ' <a target="_blank" href="%s">%s</a>.', esc_url( $preview_permalink ), sprintf( __( 'Preview %s', 'mb-custom-post-type' ), $label_lower ) );
			$messages[ $slug ][8]  .= $preview_link;
			$messages[ $slug ][10] .= $preview_link;
		}

		$messages['mb-post-type'] = $message;
		return $messages;
	}

	public function bulk_updated_messages( $bulk_messages, $bulk_counts ): array {
		$labels = [
			'mb-post-type' => [
				'singular' => __( 'post type', 'mb-custom-post-type' ),
				'plural'   => __( 'post types', 'mb-custom-post-type' ),
			],
		];

		// Get all post where where post_type = mb-post-type.
		$post_types = get_posts( [
			'posts_per_page'         => -1,
			'post_status'            => 'any',
			'post_type'              => 'mb-post-type',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		] );
		foreach ( $post_types as $post_type ) {
			$settings = $this->get_post_type_settings( $post_type );
			$slug     = Arr::get( $settings, 'slug' );

			$singular = strtolower( Arr::get( $settings, 'labels.singular_name', '' ) );
			$plural   = strtolower( Arr::get( $settings, 'labels.name', '' ) );

			$bulk_messages[ $slug ] = [
				// Translators: %1$s - number of items, %2$s - post type label in singular or plural forms.
				'updated'   => sprintf( __( '%1$s %2$s updated.', 'mb-custom-post-type' ), $bulk_counts['updated'], $bulk_counts['updated'] > 1 ? $plural : $singular ),
				// Translators: %1$s - number of items, %2$s - post type label in singular or plural forms.
				'locked'    => sprintf( __( '%1$s %2$s not updated, somebody is editing.', 'mb-custom-post-type' ), $bulk_counts['locked'], $bulk_counts['locked'] > 1 ? $plural : $singular ),
				// Translators: %1$s - number of items, %2$s - post type label in singular or plural forms.
				'deleted'   => sprintf( __( '%1$s %2$s permanently deleted.', 'mb-custom-post-type' ), $bulk_counts['deleted'], $bulk_counts['deleted'] > 1 ? $plural : $singular ),
				// Translators: %1$s - number of items, %2$s - post type label in singular or plural forms.
				'trashed'   => sprintf( __( '%1$s %2$s moved to the Trash.', 'mb-custom-post-type' ), $bulk_counts['trashed'], $bulk_counts['trashed'] > 1 ? $plural : $singular ),
				// Translators: %1$s - number of items, %2$s - post type label in singular or plural forms.
				'untrashed' => sprintf( __( '%1$s %2$s restored from the Trash.', 'mb-custom-post-type' ), $bulk_counts['untrashed'], $bulk_counts['untrashed'] > 1 ? $plural : $singular ),
			];
		}

		return $bulk_messages;
	}

	private function parse_archive_slug( array &$settings ): void {
		if ( empty( Arr::get( $settings, 'has_archive' ) ) || empty( Arr::get( $settings, 'archive_slug' ) ) ) {
			return;
		}
		Arr::set( $settings, 'has_archive', $settings['archive_slug'] );
	}

	/**
	 * Convert the endpoint mask constant name to its integer value.
	 *
	 * WordPress does not resolve string constants passed in rewrite['ep_mask'].
	 */
	private function parse_ep_mask( array &$settings ): void {
		$rewrite = Arr::get( $settings, 'rewrite' );
		if ( ! is_array( $rewrite ) ) {
			return;
		}

		$ep_mask = $rewrite['ep_mask'] ?? null;

		// Keep already-resolved integer values from imported data.
		if ( is_int( $ep_mask ) ) {
			return;
		}

		if ( in_array( $ep_mask, self::EP_MASKS, true ) ) {
			Arr::set( $settings, 'rewrite.ep_mask', constant( $ep_mask ) );
			return;
		}

		// Empty or invalid value: let WordPress use its default.
		unset( $settings['rewrite']['ep_mask'] );
	}

	private function parse_show_in_menu( array &$settings ): void {
		$show_in_menu = Arr::get( $settings, 'show_in_menu' );

		if ( 'true' === $show_in_menu || true === $show_in_menu ) {
			Arr::set( $settings, 'show_in_menu', true );
			return;
		}
		if ( 'false' === $show_in_menu || false === $show_in_menu ) {
			Arr::set( $settings, 'show_in_menu', false );
			return;
		}
		if ( 'custom' !== $show_in_menu ) {
			return;
		}

		$parent = Arr::get( $settings, 'parent' );
		Arr::set( $settings, 'show_in_menu', $parent ?: 'index.php' );
		unset( $settings['parent'] );
	}

	private function parse_capabilities( array &$settings ): void {
		if ( 'custom' !== Arr::get( $settings, 'capability_type' ) ) {
			return;
		}
		$plural_name   = $this->get_capability_name( (string) Arr::get( $settings, 'labels.name' ) );
		$singular_name = $this->get_capability_name( (string) Arr::get( $settings, 'labels.singular_name' ) );
		if ( $plural_name === $singular_name ) {
			$plural_name .= 's';
		}

		Arr::set( $settings, 'capability_type', [ $singular_name, $plural_name ] );
		Arr::set( $settings, 'map_meta_cap', true );
	}

	private function get_capability_name( string $name ): string {
		$old = sanitize_key( $name );
		$new = sanitize_key( remove_accents( $name ) );
		// Also check "s" suffix, added when singular and plural names are the same.
		return $old !== $new && ( $this->role_has_cap( "edit_$old" ) || $this->role_has_cap( "edit_{$old}s" ) ) ? $old : $new;
	}

	private function role_has_cap( string $cap ): bool {
		foreach ( wp_roles()->roles as $role ) {
			if ( ! empty( $role['capabilities'][ $cap ] ) ) {
				return true;
			}
		}
		return false;
	}

	private function parse_supports( array &$settings ): void {
		if ( ! empty( Arr::get( $settings, 'supports' ) ) ) {
			return;
		}
		Arr::set( $settings, 'supports', false );
	}

	/**
	 * Remove the post type slug from single URLs when the setting is enabled.
	 *
	 * The setting is stored as "remove_base" in the post content JSON.
	 */
	private function parse_remove_base( array &$settings ): void {
		$remove_base = Arr::get( $settings, 'remove_base' );
		$slug        = Arr::get( $settings, 'slug' );

		// Do not pass unknown arg to register_post_type().
		unset( $settings['remove_base'] );

		if ( $remove_base && $slug ) {
			$this->remove_base_types[ $slug ] = $slug;
		}
	}

	/**
	 * Remove the post type slug from a single post permalink.
	 *
	 * @param string  $post_link The original post permalink URL.
	 * @param WP_Post $post      The post object.
	 */
	public function remove_cpt_base( string $post_link, WP_Post $post ): string {
		if ( empty( $this->remove_base_types[ $post->post_type ] ) ) {
			return $post_link;
		}

		$post_type_object = get_post_type_object( $post->post_type );
		$slug             = is_array( $post_type_object->rewrite ) && ! empty( $post_type_object->rewrite['slug'] ) ? $post_type_object->rewrite['slug'] : $post->post_type;

		// Replace the first occurrence only: it is the post type base.
		$base = "/{$slug}/";
		$pos  = strpos( $post_link, $base );

		return false === $pos ? $post_link : substr_replace( $post_link, '/', $pos, strlen( $base ) );
	}

	private function parse_icon( array &$settings ): void {
		$default = Arr::get( $settings, 'menu_icon', 'dashicons-admin-generic' );

		$icons = [
			'dashicons'    => Arr::get( $settings, 'icon' ),
			'svg'          => Arr::get( $settings, 'icon_svg' ),
			'custom'       => Arr::get( $settings, 'icon_custom' ),
			'font_awesome' => Arr::get( $settings, 'font_awesome' ),
		];
		$type  = Arr::get( $settings, 'icon_type', 'dashicons' );
		$icon  = Arr::get( $icons, $type ) ?: $default;
		if ( $type === 'font_awesome' ) {
			$icon = 'dashicons-' . $icon;
		}
		Arr::set( $settings, 'menu_icon', $icon );

		unset( $settings['icon_type'] );
		unset( $settings['icon'] );
		unset( $settings['icon_svg'] );
		unset( $settings['icon_custom'] );
		unset( $settings['font_awesome'] );
	}

	private function has_font_awesome( array $settings ): bool {
		return Arr::get( $settings, 'icon_type', 'dashicons' ) === 'font_awesome';
	}

	private function add_font_awesome_hooks() {
		add_action( 'admin_init', [ $this, 'enqueue_font_awesome' ] );
		add_action( 'admin_menu', [ $this, 'filter_class_font_awesome' ] );
		add_action( 'adminmenu', [ $this, 'remove_filter_class_font_awesome' ] );
	}

	public function enqueue_font_awesome(): void {
		wp_enqueue_style( 'font-awesome', 'https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css', [], ' 6.7.2' );
		$selectors = [];
		foreach ( $this->font_awesome_classes as $class ) {
			$selectors[] = ".$class:before";
		}
		$selectors = implode( ', ', $selectors );
		wp_add_inline_style(
			'font-awesome',
			$selectors . ' {
				font-size: 16px;
				line-height: 20px;
				font-family: inherit;
				font-weight: inherit;
			}'
		);
	}

	public function filter_class_font_awesome(): void {
		add_filter( 'sanitize_html_class', [ $this, 'sanitize_html_class_font_awesome' ], 10, 2 );
	}

	public function remove_filter_class_font_awesome(): void {
		remove_filter( 'sanitize_html_class', [ $this, 'sanitize_html_class_font_awesome' ] );
	}

	public function sanitize_html_class_font_awesome( $classname, $fallback ): string {
		$fa_classnames = [ 'fa', 'fas', 'fa-solid', 'fab', 'fa-brand', 'far', 'fa-regular' ];
		foreach ( $fa_classnames as $fa_classname ) {
			if ( str_contains( $fallback, $fa_classname ) ) {
				return str_replace( 'dashicons-', '', $fallback );
			}
		}
		return $classname;
	}

	public function fix_menu_positions(): void {
		foreach ( $this->menu_positions as $post_type => $settings ) {
			$this->fix_menu_position_for_post_type( $post_type, $settings );
		}
	}

	private function fix_menu_position_for_post_type( string $post_type, array $settings ): void {
		global $menu;

		$post_type_url = $post_type === 'post' ? 'edit.php' : "edit.php?post_type=$post_type";

		// Find the post type menu.
		foreach ( $menu as $position => $args ) {
			// Only process the menu of the post type.
			if ( $args[2] !== $post_type_url ) {
				continue;
			}

			// Remove the existing menu.
			unset( $menu[ $position ] );

			// Avoid the same position by adding a small number.
			// Same technique as in add_menu_page().
			$collision_avoider = (int) base_convert( substr( md5( serialize( $settings ) ), -4 ), 16, 10 ) * 0.00001; // phpcs:ignore
			$position          = (string) ( $settings['menu_position'] + $collision_avoider );

			// Re-add the menu with new position.
			$menu[ $position ] = $args; // phpcs:ignore
		}
	}

	/**
	 * Resolve a single post URL that has the post type slug removed.
	 *
	 * @param array $query_vars Parsed request query vars.
	 */
	public function request_single_without_base( array $query_vars ): array {
		global $wp, $wp_rewrite;

		if ( is_admin() || ! empty( $query_vars['post_type'] ) ) {
			return $query_vars;
		}

		// Only handle requests that WordPress resolved to a page, a post, an attachment or a category.
		// Query vars can also be empty: some setups (e.g. Valet) make WordPress clear the error flag.
		$is_candidate = empty( $query_vars )
			|| ! empty( $query_vars['error'] )
			|| ! empty( $query_vars['pagename'] )
			|| ! empty( $query_vars['name'] )
			|| ! empty( $query_vars['attachment'] )
			|| ! empty( $query_vars['category_name'] );

		if ( ! $is_candidate ) {
			return $query_vars;
		}

		$path = trim( $wp->request, '/' );
		if ( ! $path ) {
			return $query_vars;
		}

		// Post URLs may start with the permalink front, pages only with the rewrite root.
		$post_path = $this->remove_prefix( $path, $wp_rewrite->front );
		$page_path = $this->remove_prefix( $path, $wp_rewrite->root );

		$found = get_page_by_path( $post_path, OBJECT, array_keys( $this->remove_base_types ) );
		if ( ! ( $found instanceof WP_Post ) || 'publish' !== $found->post_status ) {
			return $query_vars;
		}

		// Keep existing pages and posts at the same path.
		if ( get_page_by_path( $page_path, OBJECT, 'page' ) || get_page_by_path( $post_path, OBJECT, 'post' ) ) {
			return $query_vars;
		}

		// Remove query vars from the failed page/post match.
		unset( $query_vars['error'], $query_vars['pagename'], $query_vars['name'], $query_vars['attachment'], $query_vars['category_name'], $query_vars['page'] );

		$query_vars['post_type'] = $found->post_type;

		// Hierarchical post types need the full path, flat ones use the post name.
		if ( is_post_type_hierarchical( $found->post_type ) ) {
			$query_vars['pagename'] = $post_path;
		} else {
			$query_vars['name'] = $found->post_name;
		}

		return $query_vars;
	}

	/**
	 * Remove a path prefix, such as the permalink front or the rewrite root.
	 */
	private function remove_prefix( string $path, string $prefix ): string {
		$prefix = trim( $prefix, '/' );

		return $prefix && str_starts_with( $path, "{$prefix}/" ) ? substr( $path, strlen( $prefix ) + 1 ) : $path;
	}
}
