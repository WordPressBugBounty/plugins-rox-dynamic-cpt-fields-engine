<?php
/**
 * Public API Functions
 *
 * These functions provide a developer-friendly API for registering
 * Post Types, Taxonomies, Field Groups, and Options Pages programmatically.
 *
 * These functions provide a developer-friendly API for registering
 * Post Types, Taxonomies, Field Groups, and Options Pages programmatically.
 * They require the RDCFE plugin to be active.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store for local configurations registered via PHP.
 */
class RDCFE_Local_Store {

	/**
	 * Registered post types.
	 *
	 * @var array
	 */
	private static array $post_types = array();

	/**
	 * Registered taxonomies.
	 *
	 * @var array
	 */
	private static array $taxonomies = array();

	/**
	 * Registered field groups.
	 *
	 * @var array
	 */
	private static array $field_groups = array();

	/**
	 * Registered options pages.
	 *
	 * @var array
	 */
	private static array $options_pages = array();

	/**
	 * Add a post type configuration.
	 *
	 * @param array $config Post type configuration.
	 * @return bool
	 */
	public static function add_post_type( array $config ): bool {
		if ( empty( $config['slug'] ) ) {
			return false;
		}
		self::$post_types[ $config['slug'] ] = $config;
		return true;
	}

	/**
	 * Get all registered post types.
	 *
	 * @return array
	 */
	public static function get_post_types(): array {
		return self::$post_types;
	}

	/**
	 * Add a taxonomy configuration.
	 *
	 * @param array $config Taxonomy configuration.
	 * @return bool
	 */
	public static function add_taxonomy( array $config ): bool {
		if ( empty( $config['slug'] ) ) {
			return false;
		}
		self::$taxonomies[ $config['slug'] ] = $config;
		return true;
	}

	/**
	 * Get all registered taxonomies.
	 *
	 * @return array
	 */
	public static function get_taxonomies(): array {
		return self::$taxonomies;
	}

	/**
	 * Add a field group configuration.
	 *
	 * @param array $config Field group configuration.
	 * @return bool
	 */
	public static function add_field_group( array $config ): bool {
		$key = $config['key'] ?? $config['slug'] ?? '';
		if ( empty( $key ) ) {
			return false;
		}
		self::$field_groups[ $key ] = $config;
		return true;
	}

	/**
	 * Get all registered field groups.
	 *
	 * @return array
	 */
	public static function get_field_groups(): array {
		return self::$field_groups;
	}

	/**
	 * Add an options page configuration.
	 *
	 * @param array $config Options page configuration.
	 * @return bool
	 */
	public static function add_options_page( array $config ): bool {
		$key = $config['menu_slug'] ?? '';
		if ( empty( $key ) ) {
			return false;
		}
		self::$options_pages[ $key ] = $config;
		return true;
	}

	/**
	 * Get all registered options pages.
	 *
	 * @return array
	 */
	public static function get_options_pages(): array {
		return self::$options_pages;
	}

	/**
	 * Check if there are any local configurations.
	 *
	 * @return bool
	 */
	public static function has_local_configs(): bool {
		return ! empty( self::$post_types ) ||
			   ! empty( self::$taxonomies ) ||
			   ! empty( self::$field_groups ) ||
			   ! empty( self::$options_pages );
	}
}

/**
 * Register a custom post type with RDCFE.
 *
 * @since 1.0.0
 *
 * @param array $config {
 *     Post type configuration array.
 *
 *     @type string $slug           Required. Post type slug (max 20 chars, no capital letters or spaces).
 *     @type string $label          Required. Plural label for the post type.
 *     @type string $singular_label Required. Singular label for the post type.
 *     @type string $description    Optional. Post type description.
 *     @type bool   $public         Optional. Whether the post type is public. Default true.
 *     @type bool   $hierarchical   Optional. Whether the post type is hierarchical. Default false.
 *     @type bool   $has_archive    Optional. Whether to enable archives. Default true.
 *     @type bool   $show_in_rest   Optional. Whether to show in REST API. Default true.
 *     @type string $menu_icon      Optional. Dashicon or custom icon URL. Default 'dashicons-admin-post'.
 *     @type int    $menu_position  Optional. Menu position. Default 20.
 *     @type array  $supports       Optional. Features the post type supports. Default array('title', 'editor', 'thumbnail').
 *     @type array  $taxonomies     Optional. Taxonomies to associate with the post type.
 *     @type array  $fields         Optional. Embedded field definitions for this post type.
 * }
 * @return bool True on success, false on failure.
 */
function rdcfe_register_post_type( array $config ): bool {
	if ( ! function_exists( 'RDCFE_Local_Store' ) && ! class_exists( 'RDCFE_Local_Store' ) ) {
		return false;
	}
	return RDCFE_Local_Store::add_post_type( $config );
}

/**
 * Register a custom taxonomy with RDCFE.
 *
 * @since 1.0.0
 *
 * @param array $config {
 *     Taxonomy configuration array.
 *
 *     @type string $slug              Required. Taxonomy slug (max 32 chars, no capital letters or spaces).
 *     @type string $label             Required. Plural label for the taxonomy.
 *     @type string $singular_label    Required. Singular label for the taxonomy.
 *     @type string $description       Optional. Taxonomy description.
 *     @type array  $post_types        Required. Post types to attach this taxonomy to.
 *     @type bool   $public            Optional. Whether the taxonomy is public. Default true.
 *     @type bool   $hierarchical      Optional. Whether the taxonomy is hierarchical (like categories). Default false.
 *     @type bool   $show_in_rest      Optional. Whether to show in REST API. Default true.
 *     @type bool   $show_admin_column Optional. Whether to show in admin list table. Default true.
 *     @type array  $fields            Optional. Embedded field definitions for this taxonomy.
 * }
 * @return bool True on success, false on failure.
 */
function rdcfe_register_taxonomy( array $config ): bool {
	if ( ! class_exists( 'RDCFE_Local_Store' ) ) {
		return false;
	}
	return RDCFE_Local_Store::add_taxonomy( $config );
}

/**
 * Add a local field group.
 *
 * This function allows you to register field groups via PHP code,
 * This function allows you to register field groups via PHP code.
 *
 * @since 1.0.0
 *
 * @param array $config {
 *     Field group configuration array.
 *
 *     @type string $key        Required. Unique key for the field group.
 *     @type string $title      Required. Field group title.
 *     @type array  $fields     Required. Array of field definitions.
 *     @type array  $location   Required. Location rules determining where the field group appears.
 *     @type string $position   Optional. Position of the meta box. 'normal', 'side', or 'acf_after_title' (after title). Default 'normal'.
 *     @type string $style      Optional. Style of the meta box. 'default' or 'seamless'. Default 'default'.
 *     @type int    $menu_order Optional. Order of the field group. Default 0.
 *     @type bool   $active     Optional. Whether the field group is active. Default true.
 * }
 * @return bool True on success, false on failure.
 */
function rdcfe_add_local_field_group( array $config ): bool {
	if ( ! class_exists( 'RDCFE_Local_Store' ) ) {
		return false;
	}
	return RDCFE_Local_Store::add_field_group( $config );
}

/**
 * Alias for rdcfe_add_local_field_group for convenience.
 *
 * @since 1.0.0
 *
 * @param array $config Field group configuration.
 * @return bool True on success, false on failure.
 */
function rdcfe_add_field_group( array $config ): bool {
	return rdcfe_add_local_field_group( $config );
}

/**
 * Add an options page.
 *
 * @since 1.0.0
 *
 * @param array $config {
 *     Options page configuration array.
 *
 *     @type string $page_title  Required. The page title displayed in the browser tab.
 *     @type string $menu_title  Required. The menu title displayed in the admin menu.
 *     @type string $menu_slug   Required. The URL slug for the options page.
 *     @type string $capability  Optional. The capability required to access. Default 'manage_options'.
 *     @type string $parent_slug Optional. Parent menu slug for submenu pages.
 *     @type string $icon_url    Optional. Menu icon (dashicon or URL). Default 'dashicons-admin-generic'.
 *     @type int    $position    Optional. Menu position. Default 80.
 *     @type bool   $redirect    Optional. Whether to redirect to the first child page. Default false.
 *     @type array  $fields      Optional. Field groups to display on this page.
 * }
 * @return bool True on success, false on failure.
 */
function rdcfe_add_options_page( array $config ): bool {
	if ( ! class_exists( 'RDCFE_Local_Store' ) ) {
		return false;
	}
	return RDCFE_Local_Store::add_options_page( $config );
}

/**
 * Walk a field definition tree and return the first matching field config.
 *
 * @param array<int, mixed> $definitions Field rows.
 * @param string            $field_name  Target field name.
 * @param bool              $deep        Also search the sub-fields of groups and repeaters.
 * @return array<string, mixed>|null
 */
function rdcfe_walk_field_definitions( array $definitions, string $field_name, bool $deep = true ): ?array {
	foreach ( $definitions as $field ) {
		if ( ! is_array( $field ) ) {
			continue;
		}

		$object_type = (string) ( $field['object_type'] ?? 'field' );
		if ( in_array( $object_type, array( 'tab', 'accordion', 'endpoint' ), true ) ) {
			continue;
		}

		if ( ( $field['name'] ?? '' ) === $field_name ) {
			return $field;
		}

		if ( $deep && ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
			$found = rdcfe_walk_field_definitions( $field['sub_fields'], $field_name );
			if ( null !== $found ) {
				return $found;
			}
		}
	}

	return null;
}

/**
 * Resolve an options page menu slug from a config row.
 *
 * @param array<string, mixed> $config Config row.
 * @param array<string, mixed> $data   Config data.
 * @return string
 */
function rdcfe_resolve_options_page_menu_slug( array $config, array $data ): string {
	$menu_slug = sanitize_key( (string) ( $data['menu_slug'] ?? '' ) );
	if ( '' !== $menu_slug ) {
		return $menu_slug;
	}

	$schema = isset( $config['schema'] ) && is_array( $config['schema'] )
		? $config['schema']
		: array();

	$menu_slug = sanitize_key( (string) ( $schema['menu_slug'] ?? '' ) );
	if ( '' !== $menu_slug ) {
		return $menu_slug;
	}

	return sanitize_key( (string) ( $config['slug'] ?? '' ) );
}

/**
 * Check whether an options page defines a field.
 *
 * @param array<string, mixed> $config     Config row.
 * @param array<string, mixed> $data       Config data.
 * @param string               $field_name Field name.
 * @return bool
 */
function rdcfe_options_page_has_field( array $config, array $data, string $field_name ): bool {
	// Top-level fields only, as rdcfe_find_field_definition(): a sub-field has no stored value of its own.
	$definitions = $data['meta_fields'] ?? $data['fields'] ?? array();
	if ( rdcfe_walk_field_definitions( (array) $definitions, $field_name, false ) ) {
		return true;
	}

	if ( ! class_exists( '\RDCFE\Config\ConfigRepository' ) || ! class_exists( '\RDCFE\Fields\LocationMatcher' ) ) {
		return false;
	}

	$menu_slug = rdcfe_resolve_options_page_menu_slug( $config, $data );
	if ( '' === $menu_slug ) {
		return false;
	}

	$repo    = new \RDCFE\Config\ConfigRepository();
	$matcher = new \RDCFE\Fields\LocationMatcher();
	$context = $matcher->build_options_context( $menu_slug );

	foreach ( $repo->get_all( 'field_group', 'publish' ) as $group ) {
		$group_data = (array) ( $group['data'] ?? array() );
		if ( ! $matcher->matches( $group_data, $context ) ) {
			continue;
		}

		if ( rdcfe_walk_field_definitions( (array) ( $group_data['fields'] ?? array() ), $field_name, false ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Find the options page menu slug that owns a field.
 *
 * @param string $field_name Field name.
 * @return string
 */
function rdcfe_find_options_page_slug_for_field( string $field_name ): string {
	foreach ( RDCFE_Local_Store::get_options_pages() as $slug => $config ) {
		if ( rdcfe_options_page_has_field( array(), $config, $field_name ) ) {
			return sanitize_key( (string) ( $config['menu_slug'] ?? $slug ) );
		}
	}

	if ( ! class_exists( '\RDCFE\Config\ConfigRepository' ) ) {
		return '';
	}

	$repo = new \RDCFE\Config\ConfigRepository();

	foreach ( $repo->get_all( 'options_page', 'publish' ) as $config ) {
		$data = (array) ( $config['data'] ?? array() );
		if ( ! rdcfe_options_page_has_field( $config, $data, $field_name ) ) {
			continue;
		}

		return rdcfe_resolve_options_page_menu_slug( $config, $data );
	}

	return '';
}

/**
 * Find a field definition by name.
 *
 * Pass the object the value belongs to, the same as the second argument of
 * rdcfe_get_field(): a post ID, `'user_2'`, `'term_5'`, `'option'` or an options
 * page menu slug. A field name is unique only inside one object, so without it
 * a user, term or options page field with the same name as a post field may be
 * returned. `group.sub_field` finds a sub-field of a Group field.
 *
 * Without a context, the first top-level field with the name is returned,
 * searching options pages, field groups, post types and taxonomies.
 *
 * @since 1.0.0
 * @since 1.2.6 Added `$context`; sub-fields are no longer returned for a bare name.
 *
 * @param string                                $field_name Field name, or `group.sub_field`.
 * @param int|string|array<string, mixed>|null  $context    Optional. Object the value belongs to,
 *                                                          or a context from rdcfe_parse_field_context().
 * @return array<string, mixed>|null
 */
function rdcfe_find_field_definition( string $field_name, int|string|array|null $context = null ): ?array {
	$path       = explode( '.', $field_name );
	$field_name = (string) array_shift( $path );

	if ( null === $context ) {
		$definition = rdcfe_find_field_definition_by_name( $field_name );
	} else {
		$context = is_array( $context ) ? $context : rdcfe_parse_field_context( $context );

		// `'option'` names no page: use the page that has the field, as the value read does.
		if ( 'option' === ( $context['type'] ?? '' ) && '' === (string) ( $context['slug'] ?? '' ) ) {
			$context['slug'] = rdcfe_find_options_page_slug_for_field( $field_name );
		}

		$definition = class_exists( '\RDCFE\Fields\FieldResolver' )
			? \RDCFE\Fields\FieldResolver::find( $field_name, $context )
			: rdcfe_find_field_definition_by_name( $field_name );
	}

	foreach ( $path as $sub_name ) {
		if ( null === $definition || 'group' !== ( $definition['type'] ?? '' ) ) {
			return null;
		}

		$definition = rdcfe_walk_field_definitions( (array) ( $definition['sub_fields'] ?? array() ), $sub_name, false );
	}

	return $definition;
}

/**
 * First top-level field with a name in any configuration, whatever object it is for.
 *
 * @internal Use rdcfe_find_field_definition() with a context.
 *
 * @param string $field_name Field name.
 * @return array<string, mixed>|null
 */
function rdcfe_find_field_definition_by_name( string $field_name ): ?array {
	static $cache      = array();
	static $generation = -1;

	if ( rdcfe_definition_cache_generation() !== $generation ) {
		$cache      = array();
		$generation = rdcfe_definition_cache_generation();
	}

	if ( array_key_exists( $field_name, $cache ) ) {
		return $cache[ $field_name ];
	}

	foreach ( RDCFE_Local_Store::get_options_pages() as $config ) {
		$definitions = $config['meta_fields'] ?? $config['fields'] ?? array();
		$found       = rdcfe_walk_field_definitions( (array) $definitions, $field_name, false );
		if ( null !== $found ) {
			$cache[ $field_name ] = $found;
			return $found;
		}
	}

	foreach ( RDCFE_Local_Store::get_field_groups() as $group ) {
		$found = rdcfe_walk_field_definitions( (array) ( $group['fields'] ?? array() ), $field_name, false );
		if ( null !== $found ) {
			$cache[ $field_name ] = $found;
			return $found;
		}
	}

	if ( ! class_exists( '\RDCFE\Config\ConfigRepository' ) ) {
		$cache[ $field_name ] = null;
		return null;
	}

	$repo = new \RDCFE\Config\ConfigRepository();

	foreach ( $repo->get_all( 'options_page', 'publish' ) as $config ) {
		$data        = (array) ( $config['data'] ?? array() );
		$definitions = $data['meta_fields'] ?? $data['fields'] ?? array();
		$found       = rdcfe_walk_field_definitions( (array) $definitions, $field_name, false );
		if ( null !== $found ) {
			$cache[ $field_name ] = $found;
			return $found;
		}
	}

	foreach ( $repo->get_all( 'field_group', 'publish' ) as $group ) {
		$data  = (array) ( $group['data'] ?? array() );
		$found = rdcfe_walk_field_definitions( (array) ( $data['fields'] ?? array() ), $field_name, false );
		if ( null !== $found ) {
			$cache[ $field_name ] = $found;
			return $found;
		}
	}

	foreach ( $repo->get_all( 'post_type', 'publish' ) as $post_type ) {
		$data  = (array) ( $post_type['data'] ?? array() );
		$found = rdcfe_walk_field_definitions( (array) ( $data['meta_fields'] ?? array() ), $field_name, false );
		if ( null !== $found ) {
			$cache[ $field_name ] = $found;
			return $found;
		}
	}

	foreach ( $repo->get_all( 'taxonomy', 'publish' ) as $taxonomy ) {
		$data  = (array) ( $taxonomy['data'] ?? array() );
		$found = rdcfe_walk_field_definitions( (array) ( $data['meta_fields'] ?? array() ), $field_name, false );
		if ( null !== $found ) {
			$cache[ $field_name ] = $found;
			return $found;
		}
	}

	$cache[ $field_name ] = null;
	return null;
}

/**
 * Version of the field definition caches of this file. Saving, deleting or
 * changing the status of a configuration moves it on (FieldResolver::flush()),
 * and the caches start again.
 *
 * @since 1.2.6
 * @internal
 *
 * @param bool $next Move to a new version.
 * @return int
 */
function rdcfe_definition_cache_generation( bool $next = false ): int {
	static $generation = 0;

	if ( $next ) {
		++$generation;
	}

	return $generation;
}

/**
 * Apply a field type's return format to a raw stored value.
 *
 * @since 1.0.0
 * @since 1.2.6 Added `$context`.
 *
 * @param string                               $field_name Field name.
 * @param mixed                                $value      Raw stored value.
 * @param mixed                                $default    Default when empty.
 * @param int|string|array<string, mixed>|null $context    Optional. Object the value was read from,
 *                                                         as in rdcfe_find_field_definition().
 * @return mixed
 */
function rdcfe_format_field_value( string $field_name, mixed $value, mixed $default = '', int|string|array|null $context = null ): mixed {
	if ( '' === $value || null === $value ) {
		return $default;
	}

	$field_config = rdcfe_find_field_definition( $field_name, $context );
	if ( null === $field_config || ! class_exists( '\RDCFE\Fields\FieldTypeRegistry' ) ) {
		return $value;
	}

	$field_type = \RDCFE\Fields\FieldTypeRegistry::get_instance()->get( $field_config['type'] ?? 'text' );
	if ( ! $field_type ) {
		return $value;
	}

	return $field_type->format( $value, $field_config );
}

/**
 * Whether a string is the menu slug of an options page (saved or registered with PHP).
 *
 * @since 1.2.6
 *
 * @param string $slug Menu slug.
 * @return bool
 */
function rdcfe_is_options_page_slug( string $slug ): bool {
	$slug = sanitize_key( $slug );
	if ( '' === $slug ) {
		return false;
	}

	if ( isset( RDCFE_Local_Store::get_options_pages()[ $slug ] ) ) {
		return true;
	}

	if ( ! class_exists( '\RDCFE\Config\ConfigRepository' ) ) {
		return false;
	}

	static $slugs      = null;
	static $generation = -1;
	if ( null === $slugs || rdcfe_definition_cache_generation() !== $generation ) {
		$generation = rdcfe_definition_cache_generation();
		$slugs = array();
		foreach ( ( new \RDCFE\Config\ConfigRepository() )->get_all( 'options_page', 'publish' ) as $config ) {
			$slugs[ rdcfe_resolve_options_page_menu_slug( $config, (array) ( $config['data'] ?? array() ) ) ] = true;
		}
	}

	return isset( $slugs[ $slug ] );
}

/**
 * Parse the second argument passed to rdcfe_get_field().
 *
 * Accepts post IDs and context strings (`option`, `user_2`, `term_5`,
 * `<taxonomy>_<id>`), numeric strings, and options page menu slugs. Any other
 * string is read as an options page slug.
 *
 * When the ID comes from a request, a block attribute or other input, cast it
 * to `(int)` first: a string such as `option` or `user_1` reads another object.
 *
 * @param int|string|null $context Context identifier.
 * @return array{type:string, id:int, slug:string}
 */
function rdcfe_parse_field_context( int|string|null $context ): array {
	if ( is_int( $context ) ) {
		return array(
			'type' => 'post',
			'id'   => $context,
			'slug' => '',
		);
	}

	if ( null === $context ) {
		return array(
			'type' => 'post',
			'id'   => (int) get_the_ID(),
			'slug' => '',
		);
	}

	$context = trim( (string) $context );

	if ( '' === $context ) {
		return array(
			'type' => 'post',
			'id'   => (int) get_the_ID(),
			'slug' => '',
		);
	}

	if ( ctype_digit( $context ) ) {
		return array(
			'type' => 'post',
			'id'   => (int) $context,
			'slug' => '',
		);
	}

	if ( in_array( $context, array( 'option', 'options' ), true ) ) {
		return array(
			'type' => 'option',
			'id'   => 0,
			'slug' => '',
		);
	}

	if ( preg_match( '/^user_(?<id>\d+)$/i', $context, $matches ) ) {
		return array(
			'type' => 'user',
			'id'   => (int) $matches['id'],
			'slug' => '',
		);
	}

	// `<taxonomy>_<id>` or `term_<id>`. An options page slug can end in a number too
	// (`settings_2`), so a prefix that names no taxonomy stays an options page.
	if (
		preg_match( '/^(?<prefix>[a-z0-9_-]+)_(?<id>\d+)$/i', $context, $matches )
		&& ! rdcfe_is_options_page_slug( $context )
		&& ( in_array( strtolower( $matches['prefix'] ), array( 'term', 'category', 'post_tag' ), true ) || taxonomy_exists( strtolower( $matches['prefix'] ) ) )
	) {
		return array(
			'type' => 'term',
			'id'   => (int) $matches['id'],
			'slug' => '',
		);
	}

	return array(
		'type' => 'option',
		'id'   => 0,
		'slug' => sanitize_key( $context ),
	);
}

/**
 * Read a raw field value from the requested storage context.
 *
 * @param string               $field_name Field name.
 * @param array<string, mixed> $context    Parsed context from rdcfe_parse_field_context().
 * @param mixed                $default    Default value.
 * @return mixed
 */
function rdcfe_read_raw_field_value( string $field_name, array $context, mixed $default = '' ): mixed {
	switch ( $context['type'] ?? 'post' ) {
		case 'user':
			if ( empty( $context['id'] ) ) {
				return $default;
			}
			return get_user_meta( (int) $context['id'], $field_name, true );

		case 'term':
			if ( empty( $context['id'] ) ) {
				return $default;
			}
			return get_term_meta( (int) $context['id'], $field_name, true );

		case 'option':
			$menu_slug = (string) ( $context['slug'] ?? '' );
			if ( '' === $menu_slug ) {
				$menu_slug = rdcfe_find_options_page_slug_for_field( $field_name );
			}

			if ( '' !== $menu_slug && class_exists( '\RDCFE\Admin\OptionsPageRegistrar' ) ) {
				return \RDCFE\Admin\OptionsPageRegistrar::get_option( $menu_slug, $field_name, $default );
			}

			if ( '' !== $menu_slug && class_exists( '\RDCFE\Admin\OptionsPageStorage' ) && class_exists( '\RDCFE\Config\ConfigRepository' ) ) {
				$page_data = array();
				$repo      = new \RDCFE\Config\ConfigRepository();
				foreach ( $repo->get_all( 'options_page', 'publish' ) as $config ) {
					$data = (array) ( $config['data'] ?? array() );
					if ( rdcfe_resolve_options_page_menu_slug( $config, $data ) === $menu_slug ) {
						$page_data = $data;
						break;
					}
				}

				$values = \RDCFE\Admin\OptionsPageStorage::read( $menu_slug, $page_data );
				return $values[ $field_name ] ?? $default;
			}

			return $default;

		case 'post':
		default:
			if ( empty( $context['id'] ) ) {
				return $default;
			}
			return get_post_meta( (int) $context['id'], $field_name, true );
	}
}

/**
 * Get a field value.
 *
 * @since 1.0.0
 *
 * The value is formatted with the field's settings (return format and so on), using
 * the field defined for that object: a user field with the same name as a post
 * field does not change how the post value is formatted.
 *
 * @since 1.0.0
 * @since 1.2.6 `group.sub_field` reads one sub-field of a Group field.
 *
 * @param string            $field_name The field name/key, or `group.sub_field`.
 * @param int|string|null   $post_id    Optional. Post ID, options page slug, or context string.
 *                                       Use `null` for the current post, `'option'` for an
 *                                       options page field, `'user_2'` / `'term_5'` /
 *                                       `'<taxonomy>_5'` for user or term meta, or the options
 *                                       page menu slug directly. Cast an ID that comes from a
 *                                       request or block attribute to `(int)`.
 * @param mixed             $default    Optional. Default value if field is empty.
 * @return mixed The field value.
 */
function rdcfe_get_field( string $field_name, int|string|null $post_id = null, mixed $default = '' ): mixed {
	return rdcfe_get_field_in_context( $field_name, rdcfe_parse_field_context( $post_id ), $default );
}

/**
 * Read and format a field of a parsed context.
 *
 * @since 1.2.6
 * @internal Use rdcfe_get_field(), rdcfe_get_term_field() or rdcfe_get_option().
 *
 * @param string               $field_name Field name, or `group.sub_field`.
 * @param array<string, mixed> $context    Parsed context from rdcfe_parse_field_context().
 * @param mixed                $default    Default when empty.
 * @return mixed
 */
function rdcfe_get_field_in_context( string $field_name, array $context, mixed $default = '' ): mixed {
	$path = explode( '.', $field_name );
	$name = (string) array_shift( $path );

	if ( 'option' === ( $context['type'] ?? '' ) && '' === (string) ( $context['slug'] ?? '' ) ) {
		$context['slug'] = rdcfe_find_options_page_slug_for_field( $name );
	}

	$value = rdcfe_read_raw_field_value( $name, $context, $default );

	if ( array() === $path ) {
		return rdcfe_format_field_value( $name, $value, $default, $context );
	}

	// A Group field's value holds its sub-fields, each formatted with its own settings.
	if ( 'group' !== ( rdcfe_find_field_definition( $name, $context )['type'] ?? '' ) ) {
		return $default;
	}

	$value = rdcfe_format_field_value( $name, $value, null, $context );
	foreach ( $path as $key ) {
		$value = is_array( $value ) ? ( $value[ $key ] ?? null ) : null;
	}

	return ( null === $value || '' === $value || array() === $value ) ? $default : $value;
}

/**
 * Update a field value.
 *
 * @since 1.0.0
 *
 * @param string $field_name The field name/key.
 * @param mixed  $value      The value to save.
 * @param int    $post_id    The post ID.
 * @return bool True on success, false on failure.
 */
function rdcfe_update_field( string $field_name, mixed $value, int $post_id ): bool {
	// wp_slash(): update_post_meta() unslashes, which would strip the
	// backslashes out of JSON / escaped values passed in by callers.
	return (bool) update_post_meta( $post_id, $field_name, wp_slash( $value ) );
}

/**
 * Delete a field value.
 *
 * @since 1.0.0
 *
 * @param string $field_name The field name/key.
 * @param int    $post_id    The post ID.
 * @return bool True on success, false on failure.
 */
function rdcfe_delete_field( string $field_name, int $post_id ): bool {
	return delete_post_meta( $post_id, $field_name );
}

/**
 * Get a term meta field value.
 *
 * @since 1.0.0
 * @since 1.2.6 The value is formatted with the field's settings, as rdcfe_get_field() does.
 *
 * @param string   $field_name The field name/key, or `group.sub_field`.
 * @param int      $term_id    The term ID.
 * @param mixed    $default    Optional. Default value if field is empty.
 * @return mixed The field value.
 */
function rdcfe_get_term_field( string $field_name, int $term_id, mixed $default = '' ): mixed {
	return rdcfe_get_field_in_context(
		$field_name,
		array(
			'type' => 'term',
			'id'   => $term_id,
			'slug' => '',
		),
		$default
	);
}

/**
 * Get an option value from an options page.
 *
 * @since 1.0.0
 * @since 1.2.6 Values are formatted with the field settings, as rdcfe_get_field() does.
 *
 * @param string $menu_slug  The options page menu slug.
 * @param string $field_name The field name within the options page, or `group.sub_field`.
 *                           Empty for all values of the page.
 * @param mixed  $default    Optional. Default value if not set.
 * @return mixed The option value.
 */
function rdcfe_get_option( string $menu_slug, string $field_name = '', mixed $default = '' ): mixed {
	$context = array(
		'type' => 'option',
		'id'   => 0,
		'slug' => sanitize_key( $menu_slug ),
	);

	if ( '' !== $field_name ) {
		return rdcfe_get_field_in_context( $field_name, $context, $default );
	}

	if ( class_exists( '\RDCFE\Admin\OptionsPageStorage' ) && class_exists( '\RDCFE\Config\ConfigRepository' ) ) {
		$page_data = array();
		$repo      = new \RDCFE\Config\ConfigRepository();
		foreach ( $repo->get_all( 'options_page', 'publish' ) as $config ) {
			$data = (array) ( $config['data'] ?? array() );
			if ( rdcfe_resolve_options_page_menu_slug( $config, $data ) === sanitize_key( $menu_slug ) ) {
				$page_data = $data;
				break;
			}
		}

		$values = \RDCFE\Admin\OptionsPageStorage::read( sanitize_key( $menu_slug ), $page_data );
	} else {
		$prefix     = class_exists( '\RDCFE\Admin\OptionsPageStorage' )
			? \RDCFE\Admin\OptionsPageStorage::KEY_PREFIX
			: 'rdcfe_options_';
		$legacy_key = 0 === strpos( $menu_slug, $prefix )
			? $menu_slug
			: $prefix . sanitize_key( $menu_slug );
		$values     = get_option( $legacy_key, array() );
	}

	if ( ! is_array( $values ) ) {
		return array();
	}

	// An empty value stays as stored, as before.
	foreach ( $values as $name => $value ) {
		$values[ $name ] = rdcfe_format_field_value( (string) $name, $value, $value, $context );
	}

	return $values;
}

/**
 * Check if RDCFE plugin is active.
 *
 * @since 1.0.0
 *
 * @return bool True if RDCFE is active.
 */
function rdcfe_is_active(): bool {
	return defined( 'RDCFE_VERSION' );
}

/**
 * Published configurations of a type, saved in the DFE admin, keyed by their key or slug.
 *
 * @since 1.2.6
 * @internal Use rdcfe_get_post_types(), rdcfe_get_taxonomies() or rdcfe_get_field_groups().
 *
 * @param string $config_type `post_type`, `taxonomy` or `field_group`.
 * @return array<string, array<string, mixed>> Key => configuration data.
 */
function rdcfe_get_saved_configs( string $config_type ): array {
	if ( ! class_exists( '\RDCFE\Plugin' ) ) {
		return array();
	}

	$out = array();
	foreach ( \RDCFE\Plugin::get_instance()->get_config_repository()->get_all( $config_type, 'publish' ) as $config ) {
		$data = (array) ( $config['data'] ?? array() );
		$key  = (string) ( $data['key'] ?? '' );
		$key  = '' !== $key ? $key : (string) ( $data['slug'] ?? '' );
		$key  = '' !== $key ? $key : (string) ( $config['slug'] ?? '' );

		$out[ '' !== $key ? $key : (string) $config['id'] ] = $data;
	}

	return $out;
}

/**
 * Get all registered post types: registered with PHP and saved in the admin (published).
 *
 * @since 1.0.0
 * @since 1.2.6 Saved post types are included.
 *
 * @return array Array of post type configurations, by slug. A saved one replaces a PHP one with the same slug.
 */
function rdcfe_get_post_types(): array {
	return array_replace( RDCFE_Local_Store::get_post_types(), rdcfe_get_saved_configs( 'post_type' ) );
}

/**
 * Get all registered taxonomies: registered with PHP and saved in the admin (published).
 *
 * @since 1.0.0
 * @since 1.2.6 Saved taxonomies are included.
 *
 * @return array Array of taxonomy configurations, by slug. A saved one replaces a PHP one with the same slug.
 */
function rdcfe_get_taxonomies(): array {
	return array_replace( RDCFE_Local_Store::get_taxonomies(), rdcfe_get_saved_configs( 'taxonomy' ) );
}

/**
 * Get all field groups: registered with PHP and saved in the admin (published).
 *
 * @since 1.0.0
 * @since 1.2.6 Saved field groups are included.
 *
 * @return array Array of field group configurations, by key (saved groups: by slug). A saved
 *               one replaces a PHP one with the same key.
 */
function rdcfe_get_field_groups(): array {
	return array_replace( RDCFE_Local_Store::get_field_groups(), rdcfe_get_saved_configs( 'field_group' ) );
}

/**
 * Fire action to include field groups.
 * This is called by the plugin after init.
 *
 * @since 1.0.0
 * @internal
 *
 * @return void
 */
function rdcfe_include_fields(): void {
	/**
	 * Fires when field groups should be included.
	 *
	 * Use this hook to register your field groups via rdcfe_add_local_field_group().
	 *
	 * @since 1.0.0
	 */
	do_action( 'rdcfe/include_fields' );

	/**
	 * Alternative hook name for familiarity.
	 *
	 * @since 1.0.0
	 */
	do_action( 'rdcfe/init' );
}

/**
 * Fire action to include post types.
 *
 * @since 1.0.0
 * @internal
 *
 * @return void
 */
function rdcfe_include_post_types(): void {
	/**
	 * Fires when post types should be registered.
	 *
	 * Use this hook to register your post types via rdcfe_register_post_type().
	 *
	 * @since 1.0.0
	 */
	do_action( 'rdcfe/include_post_types' );
}

/**
 * Fire action to include taxonomies.
 *
 * @since 1.0.0
 * @internal
 *
 * @return void
 */
function rdcfe_include_taxonomies(): void {
	/**
	 * Fires when taxonomies should be registered.
	 *
	 * Use this hook to register your taxonomies via rdcfe_register_taxonomy().
	 *
	 * @since 1.0.0
	 */
	do_action( 'rdcfe/include_taxonomies' );
}

/**
 * Fire action to include options pages.
 *
 * @since 1.0.0
 * @internal
 *
 * @return void
 */
function rdcfe_include_options_pages(): void {
	/**
	 * Fires when options pages should be registered.
	 *
	 * Use this hook to register your options pages via rdcfe_add_options_page().
	 *
	 * @since 1.0.0
	 */
	do_action( 'rdcfe/include_options_pages' );
}
