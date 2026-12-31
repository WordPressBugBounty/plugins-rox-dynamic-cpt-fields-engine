<?php
/**
 * Field Resolver
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Fields;

use RDCFE\Config\ConfigRepository;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class FieldResolver
 *
 * Which field definitions apply to one object: a post, a term, a user or an
 * options page. A field name is unique only inside one object, so a user field
 * and a post field may share a name; a value must be formatted with the
 * definition of the object it was read from.
 *
 * For an object the order is:
 *   1. the object type's own fields (post type, taxonomy, options page),
 *   2. fields of field groups whose location rules match the object, as on its
 *      edit screen,
 *   3. fields of any field group that can show on that kind of object. Some
 *      rules depend on the viewer (Pro's current user role), so a visitor may
 *      not "match" a group whose values the post holds.
 *
 * The first definition with a name wins. Only top-level fields count: a
 * sub-field of a group or repeater has no stored value of its own.
 */
class FieldResolver {

	/**
	 * Location params that make a rule group target terms, users or options pages.
	 */
	private const SCOPE_PARAMS = array(
		'taxonomy'     => 'term',
		'term'         => 'term',
		'user_form'    => 'user',
		'user_role'    => 'user',
		'options_page' => 'option',
	);

	/**
	 * Entries that only lay out the edit screen.
	 */
	private const LAYOUT_OBJECT_TYPES = array( 'tab', 'accordion', 'endpoint' );

	/**
	 * Most objects kept in the cache. A request that reads thousands of posts
	 * (WP-CLI, imports) drops the oldest half when it is full.
	 */
	private const CACHE_LIMIT = 500;

	/**
	 * Definitions per object, by cache key.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private static array $cache = array();

	/**
	 * Whether a post field group has a rule on more than the post type, so a
	 * post's own details (terms, template, parent) decide whether it matches.
	 */
	private static ?bool $post_detail_rules = null;

	/**
	 * Top-level field names that are a password field in some configuration.
	 *
	 * @var array<string, true>|null
	 */
	private static ?array $password_names = null;

	/**
	 * Published and PHP field groups (data only).
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $groups = null;

	/**
	 * Published configurations by type.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private static array $configs = array();

	/**
	 * Definition of a top-level field of an object, or null.
	 *
	 * @param string               $field_name Field name.
	 * @param array<string, mixed> $context    Parsed context (rdcfe_parse_field_context()).
	 * @return array<string, mixed>|null
	 */
	public static function find( string $field_name, array $context ): ?array {
		return self::for_context( $context )[ $field_name ] ?? null;
	}

	/**
	 * Top-level field definitions of an object, by name.
	 *
	 * @param array<string, mixed> $context Parsed context: type `post`, `term`, `user` or `option`, with `id` / `slug`.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_context( array $context ): array {
		$type = (string) ( $context['type'] ?? 'post' );
		$id   = (int) ( $context['id'] ?? 0 );
		$slug = (string) ( $context['slug'] ?? '' );
		// Rules can depend on the viewer (Pro's current user role).
		$key = $type . ':' . $id . ':' . $slug . ':' . get_current_user_id();

		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		if ( count( self::$cache ) >= self::CACHE_LIMIT ) {
			self::$cache = array_slice( self::$cache, (int) ( self::CACHE_LIMIT / 2 ), null, true );
		}

		switch ( $type ) {
			case 'term':
				$definitions = self::for_term( $id );
				break;
			case 'user':
				$definitions = self::for_user( $id );
				break;
			case 'option':
				$definitions = self::for_options_page( $slug );
				break;
			default:
				$definitions = self::for_post( $id );
		}

		self::$cache[ $key ] = $definitions;

		return $definitions;
	}

	/**
	 * Top-level field definitions that posts of a type can have, by name: the
	 * type's own fields and those of groups that can show on it. Used where no
	 * single post is known (the block editor's field list).
	 *
	 * @param string $post_type Post type slug.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_post_type( string $post_type ): array {
		$key = 'post_type:' . $post_type;

		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		$out = array();
		self::add( $out, self::own_fields( 'post_type', $post_type ) );

		// A published post of the type: groups ruled on other post details (status,
		// terms, author) still count when their post type rule names it.
		$matcher = new LocationMatcher();
		$context = array(
			'post_id'       => 0,
			'post_type'     => $post_type,
			'post_status'   => 'publish',
			'post_template' => '',
			'post_format'   => 'standard',
			'page_parent'   => 0,
			'current_user'  => get_current_user_id(),
		);

		foreach ( self::groups() as $group ) {
			if ( self::names_post_type( $group, $post_type ) || $matcher->matches( $group, $context ) ) {
				self::add( $out, (array) ( $group['fields'] ?? array() ) );
			}
		}

		self::$cache[ $key ] = $out;

		return $out;
	}

	/**
	 * Kinds of object a field group can show on: `post`, `term`, `user`, `option`.
	 *
	 * Each OR group of rules targets terms, users or options pages when it has a
	 * rule on them, and posts otherwise.
	 *
	 * @param array<string, mixed> $group Field group data.
	 * @return array<int, string>
	 */
	public static function scopes( array $group ): array {
		$scopes = array();

		foreach ( LocationMatcher::normalize_location_groups( (array) ( $group['location'] ?? array() ) ) as $rules ) {
			$scope = 'post';

			foreach ( $rules as $rule ) {
				$param = (string) ( $rule['param'] ?? '' );
				if ( isset( self::SCOPE_PARAMS[ $param ] ) ) {
					$scope = self::SCOPE_PARAMS[ $param ];
					break;
				}
			}

			$scopes[ $scope ] = $scope;
		}

		return array_values( $scopes );
	}

	/**
	 * Fields shown on a post's edit screen: the post type's own fields and those of
	 * groups whose rules match the post. Unlike for_context(), no other group's
	 * fields are added.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_post_screen( int $post_id ): array {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return array();
		}

		$out = array();
		self::add( $out, self::own_fields( 'post_type', $post->post_type ) );
		self::add_matching( $out, ( new LocationMatcher() )->build_post_context( $post ) );

		return $out;
	}

	/**
	 * Whether a top-level field name is a password field in any configuration.
	 *
	 * @param string $field_name Field name.
	 * @return bool
	 */
	public static function is_password_field_name( string $field_name ): bool {
		if ( null === self::$password_names ) {
			self::$password_names = array();

			$lists = array();
			foreach ( self::groups() as $group ) {
				$lists[] = (array) ( $group['fields'] ?? array() );
			}
			foreach ( array( 'post_type', 'taxonomy', 'options_page' ) as $config_type ) {
				foreach ( self::configs( $config_type ) as $config ) {
					$data    = (array) ( $config['data'] ?? array() );
					$lists[] = (array) ( $data['meta_fields'] ?? $data['fields'] ?? array() );
				}
			}
			if ( class_exists( '\RDCFE_Local_Store' ) ) {
				foreach ( array( \RDCFE_Local_Store::get_post_types(), \RDCFE_Local_Store::get_taxonomies(), \RDCFE_Local_Store::get_options_pages() ) as $local ) {
					foreach ( $local as $config ) {
						$lists[] = is_array( $config ) ? (array) ( $config['meta_fields'] ?? $config['fields'] ?? array() ) : array();
					}
				}
			}

			foreach ( $lists as $fields ) {
				foreach ( $fields as $field ) {
					if ( is_array( $field ) && 'password' === ( $field['type'] ?? '' ) && '' !== (string) ( $field['name'] ?? '' ) ) {
						self::$password_names[ (string) $field['name'] ] = true;
					}
				}
			}
		}

		return isset( self::$password_names[ $field_name ] );
	}

	/**
	 * Forget everything read in this request (after a configuration is saved, and in tests).
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache             = array();
		self::$groups            = null;
		self::$configs           = array();
		self::$post_detail_rules = null;
		self::$password_names    = null;

		// The definition caches of the public API functions.
		if ( function_exists( 'rdcfe_definition_cache_generation' ) ) {
			rdcfe_definition_cache_generation( true );
		}
	}

	/**
	 * Field definitions of a post.
	 *
	 * When every post field group is ruled on the post type only, posts of one type
	 * share their definitions: no terms or other post details are read.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, array<string, mixed>>
	 */
	private static function for_post( int $post_id ): array {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return self::by_scope( 'post' );
		}

		if ( ! self::has_post_detail_rules() ) {
			return self::for_post_of_type( $post->post_type );
		}

		$out = array();
		self::add( $out, self::own_fields( 'post_type', $post->post_type ) );
		self::add_matching( $out, ( new LocationMatcher() )->build_post_context( $post ) );
		self::add( $out, self::by_scope( 'post' ) );

		return $out;
	}

	/**
	 * Field definitions of any post of a type, when groups are ruled on the post
	 * type only.
	 *
	 * @param string $post_type Post type slug.
	 * @return array<string, array<string, mixed>>
	 */
	private static function for_post_of_type( string $post_type ): array {
		$key = 'post_of_type:' . $post_type;

		if ( ! isset( self::$cache[ $key ] ) ) {
			$out = array();
			self::add( $out, self::own_fields( 'post_type', $post_type ) );
			self::add_matching(
				$out,
				array(
					'post_type'    => $post_type,
					'current_user' => get_current_user_id(),
				)
			);
			self::add( $out, self::by_scope( 'post' ) );
			self::$cache[ $key ] = $out;
		}

		return self::$cache[ $key ];
	}

	/**
	 * Whether a field group that can show on posts has a rule on anything but the
	 * post type.
	 *
	 * @return bool
	 */
	private static function has_post_detail_rules(): bool {
		if ( null === self::$post_detail_rules ) {
			self::$post_detail_rules = false;

			foreach ( self::groups() as $group ) {
				foreach ( LocationMatcher::normalize_location_groups( (array) ( $group['location'] ?? array() ) ) as $rules ) {
					$params = array_map( static fn( $rule ): string => (string) ( $rule['param'] ?? '' ), $rules );

					// Rules for terms, users or options pages never match a post.
					if ( array() !== array_intersect( $params, array_keys( self::SCOPE_PARAMS ) ) ) {
						continue;
					}

					if ( array() !== array_diff( $params, array( 'post_type' ) ) ) {
						self::$post_detail_rules = true;
						return true;
					}
				}
			}
		}

		return self::$post_detail_rules;
	}

	/**
	 * Field definitions of a term.
	 *
	 * @param int $term_id Term ID.
	 * @return array<string, array<string, mixed>>
	 */
	private static function for_term( int $term_id ): array {
		$term = $term_id > 0 ? get_term( $term_id ) : null;
		if ( ! $term instanceof \WP_Term ) {
			return self::by_scope( 'term' );
		}

		$out = array();
		self::add( $out, self::own_fields( 'taxonomy', $term->taxonomy ) );
		self::add_matching( $out, ( new LocationMatcher() )->build_term_context( $term ) );
		self::add( $out, self::by_scope( 'term' ) );

		return $out;
	}

	/**
	 * Field definitions of a user.
	 *
	 * A `user_form` rule names a screen (add, edit, profile); a value read later
	 * belongs to the user whichever screen saved it, so every screen counts.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, array<string, mixed>>
	 */
	private static function for_user( int $user_id ): array {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return self::by_scope( 'user' );
		}

		$out     = array();
		$matcher = new LocationMatcher();
		foreach ( array( 'edit', 'profile', 'add' ) as $form ) {
			self::add_matching( $out, $matcher->build_user_context( $user, $form ) );
		}
		self::add( $out, self::by_scope( 'user' ) );

		return $out;
	}

	/**
	 * Field definitions of an options page.
	 *
	 * @param string $menu_slug Options page menu slug.
	 * @return array<string, array<string, mixed>>
	 */
	private static function for_options_page( string $menu_slug ): array {
		if ( '' === $menu_slug ) {
			return self::by_scope( 'option' );
		}

		$out = array();
		self::add( $out, self::own_fields( 'options_page', $menu_slug ) );
		self::add_matching( $out, ( new LocationMatcher() )->build_options_context( $menu_slug ) );
		self::add( $out, self::by_scope( 'option' ) );

		return $out;
	}

	/**
	 * Fields of the groups whose rules match a context.
	 *
	 * @param array<string, array<string, mixed>> $out     Definitions so far.
	 * @param array<string, mixed>                $context Location context.
	 * @return void
	 */
	private static function add_matching( array &$out, array $context ): void {
		if ( array() === $context ) {
			return;
		}

		$matcher = new LocationMatcher();
		foreach ( self::groups() as $group ) {
			if ( $matcher->matches( $group, $context ) ) {
				self::add( $out, (array) ( $group['fields'] ?? array() ) );
			}
		}
	}

	/**
	 * Fields of every group that can show on a kind of object.
	 *
	 * @param string $scope `post`, `term`, `user` or `option`.
	 * @return array<string, array<string, mixed>>
	 */
	private static function by_scope( string $scope ): array {
		$key = 'scope:' . $scope;

		if ( ! isset( self::$cache[ $key ] ) ) {
			$out = array();
			foreach ( self::groups() as $group ) {
				if ( in_array( $scope, self::scopes( $group ), true ) ) {
					self::add( $out, (array) ( $group['fields'] ?? array() ) );
				}
			}
			self::$cache[ $key ] = $out;
		}

		return self::$cache[ $key ];
	}

	/**
	 * Add top-level value fields whose name is not listed yet.
	 *
	 * @param array<string, array<string, mixed>> $out    Definitions so far.
	 * @param array<int|string, mixed>            $fields Field rows.
	 * @return void
	 */
	private static function add( array &$out, array $fields ): void {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$name = (string) ( $field['name'] ?? '' );
			if ( '' === $name || isset( $out[ $name ] ) || in_array( (string) ( $field['object_type'] ?? 'field' ), self::LAYOUT_OBJECT_TYPES, true ) ) {
				continue;
			}

			$out[ $name ] = $field;
		}
	}

	/**
	 * Own fields of a post type, taxonomy or options page: saved and PHP-registered.
	 *
	 * @param string $config_type `post_type`, `taxonomy` or `options_page`.
	 * @param string $slug        Its slug (menu slug for an options page).
	 * @return array<int|string, mixed>
	 */
	private static function own_fields( string $config_type, string $slug ): array {
		foreach ( self::configs( $config_type ) as $config ) {
			$data = (array) ( $config['data'] ?? array() );
			$own  = 'options_page' === $config_type && function_exists( 'rdcfe_resolve_options_page_menu_slug' )
				? rdcfe_resolve_options_page_menu_slug( $config, $data )
				: (string) ( $data['slug'] ?? '' );

			if ( $own === $slug ) {
				return (array) ( $data['meta_fields'] ?? $data['fields'] ?? array() );
			}
		}

		if ( class_exists( '\RDCFE_Local_Store' ) ) {
			$local = match ( $config_type ) {
				'post_type'    => \RDCFE_Local_Store::get_post_types(),
				'taxonomy'     => \RDCFE_Local_Store::get_taxonomies(),
				default        => \RDCFE_Local_Store::get_options_pages(),
			};

			if ( isset( $local[ $slug ] ) && is_array( $local[ $slug ] ) ) {
				return (array) ( $local[ $slug ]['meta_fields'] ?? $local[ $slug ]['fields'] ?? array() );
			}
		}

		return array();
	}

	/**
	 * Whether a field group has a rule "post type is <slug>" in any OR group.
	 *
	 * @param array<string, mixed> $group     Field group data.
	 * @param string               $post_type Post type slug.
	 * @return bool
	 */
	private static function names_post_type( array $group, string $post_type ): bool {
		foreach ( LocationMatcher::normalize_location_groups( (array) ( $group['location'] ?? array() ) ) as $rules ) {
			foreach ( $rules as $rule ) {
				if ( 'post_type' === ( $rule['param'] ?? '' ) && '==' === ( $rule['operator'] ?? '' ) && in_array( (string) ( $rule['value'] ?? '' ), array( $post_type, 'all' ), true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Published field groups first, then PHP-registered ones (data only).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function groups(): array {
		if ( null === self::$groups ) {
			self::$groups = array();

			foreach ( self::configs( 'field_group' ) as $config ) {
				self::$groups[] = (array) ( $config['data'] ?? array() );
			}

			if ( class_exists( '\RDCFE_Local_Store' ) ) {
				foreach ( \RDCFE_Local_Store::get_field_groups() as $group ) {
					if ( is_array( $group ) ) {
						self::$groups[] = $group;
					}
				}
			}
		}

		return self::$groups;
	}

	/**
	 * Published configurations of a type.
	 *
	 * @param string $config_type Config type.
	 * @return array<int, array<string, mixed>>
	 */
	private static function configs( string $config_type ): array {
		if ( ! isset( self::$configs[ $config_type ] ) ) {
			self::$configs[ $config_type ] = ( new ConfigRepository() )->get_all( $config_type, 'publish' );
		}

		return self::$configs[ $config_type ];
	}
}
