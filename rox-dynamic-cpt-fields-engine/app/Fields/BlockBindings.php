<?php
/**
 * Block Bindings source for DFE fields.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Fields;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BlockBindings
 *
 * Registers the `rdcfe/field` Block Bindings source (WordPress 6.5+), so core
 * blocks (Paragraph, Heading, Button, Image and others) can show a field of the
 * post they belong to:
 *
 *     <!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"rdcfe/field","args":{"key":"tour_price"}}}}} -->
 *
 * `key` is a field name, or `group.sub_field` for a sub-field of a Group field.
 * Only fields defined for the post are read, never other post meta, and only
 * fields whose "Use in blocks" setting (`allow_in_blocks`) is on; a field without
 * the setting counts as on. Password, Repeater and Group fields are not offered
 * (a block attribute holds one value).
 * Choices show their labels, toggles their On / Off label, relational fields the
 * names of what they point to; as a link, they give its URL.
 */
final class BlockBindings {

	/**
	 * Source name.
	 */
	public const SOURCE = 'rdcfe/field';

	/**
	 * Editor script handle.
	 */
	private const SCRIPT = 'rdcfe-block-bindings';

	/**
	 * Field types never shown through a binding.
	 */
	private const EXCLUDED_TYPES = array( 'password', 'repeater', 'group' );

	/**
	 * Field types whose value is one or more attachment IDs.
	 */
	private const ATTACHMENT_TYPES = array( 'image', 'gallery', 'file' );

	/**
	 * A field name, or `group.sub_field` (DFE field names never contain a dot).
	 * The field editor allows letters, digits, `_` and `-`.
	 */
	private const KEY_PATTERN = '/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/';

	/**
	 * Wire the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}

		add_action( 'init', array( self::class, 'register_source' ) );
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor_script' ) );
	}

	/**
	 * Register the source.
	 *
	 * @return void
	 */
	public static function register_source(): void {
		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'Dynamic Fields Engine', 'rox-dynamic-cpt-fields-engine' ),
				'get_value_callback' => array( self::class, 'get_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * Value of a bound attribute on the front end.
	 *
	 * @param array<string, mixed> $source_args    Binding args (`key`).
	 * @param \WP_Block            $block_instance Block.
	 * @param string               $attribute_name Bound attribute.
	 * @return string|int|null Null keeps the block's own content.
	 */
	public static function get_value( array $source_args, $block_instance, string $attribute_name ): string|int|null {
		$post_id = (int) ( $block_instance->context['postId'] ?? get_the_ID() );
		$values  = self::values( (string) ( $source_args['key'] ?? '' ), $post_id );

		if ( null === $values ) {
			return null;
		}

		$kind  = self::kind( $attribute_name );
		$value = $values[ $kind ] ?? null;
		if ( null === $value || '' === $value ) {
			return null;
		}

		// Rich text and HTML attributes are HTML: plain field text is escaped, a WYSIWYG
		// field is HTML already (core runs wp_kses_post() on it either way).
		$rich = in_array( $block_instance->block_type->attributes[ $attribute_name ]['source'] ?? '', array( 'rich-text', 'html' ), true );

		return $rich && 'text' === $kind && ! $values['html'] ? esc_html( (string) $value ) : $value;
	}

	/**
	 * Values of one field of a post, in each form a block attribute may need.
	 *
	 * @param string $key     Field name or `group.sub_field`.
	 * @param int    $post_id Post ID.
	 * @param bool   $preview For the block editor: a password-protected post's values are
	 *                        shown to a user who can edit it.
	 * @return array{text: string, url: string, alt: string, title: string, id: int|null, html: bool}|null
	 *         Null when the field cannot be shown.
	 */
	public static function values( string $key, int $post_id, bool $preview = false ): ?array {
		if ( $post_id <= 0 || ! preg_match( self::KEY_PATTERN, $key ) || ! function_exists( 'rdcfe_find_field_definition' ) ) {
			return null;
		}

		$post = get_post( $post_id );
		if ( ! $post || ! self::can_read( $post, $preview ) ) {
			return null;
		}

		// A Group's "Use in blocks" setting covers its sub-fields.
		$top    = explode( '.', $key )[0];
		$parent = $top !== $key ? rdcfe_find_field_definition( $top, $post_id ) : null;
		if ( null !== $parent && ! self::allowed_in_blocks( $parent ) ) {
			return null;
		}

		// A name that is a password field anywhere is never shown: which definition a
		// post uses can depend on the viewer (Pro's user role rules).
		if ( FieldResolver::is_password_field_name( $top ) ) {
			return null;
		}

		$definition = rdcfe_find_field_definition( $key, $post_id );
		if ( ! self::is_bindable( $definition ) ) {
			return null;
		}

		$raw = self::raw( $key, $post_id );
		if ( '' === $raw || null === $raw || array() === $raw ) {
			return null;
		}

		$type = (string) ( $definition['type'] ?? 'text' );
		$text = self::text( $raw, $definition );
		$url  = self::url( $raw, $definition );
		$id   = null;
		$alt  = $text;
		$name = $text;

		if ( in_array( $type, array( 'image', 'gallery' ), true ) ) {
			$id   = self::ids( $raw )[0] ?? null;
			$alt  = $id ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : '';
			$name = $id ? get_the_title( $id ) : '';
		}

		return array(
			'text'  => $text,
			'url'   => $url,
			'alt'   => $alt,
			'title' => $name,
			'id'    => $id,
			'html'  => 'wysiwyg' === $type,
		);
	}

	/**
	 * Fields a block can bind to, by post type, for the editor's field picker.
	 *
	 * Groups whose rules name one post, a page template or a page type match no
	 * post type as a whole; pass the post being edited to list them for it.
	 *
	 * @param int $post_id Optional. Post being edited.
	 * @return array<string, array<int, array{key: string, label: string, type: string}>>
	 */
	public static function fields_by_post_type( int $post_id = 0 ): array {
		$out     = array();
		$current = $post_id > 0 ? get_post( $post_id ) : null;

		foreach ( get_post_types( array( 'show_ui' => true ) ) as $post_type ) {
			if ( in_array( $post_type, array( 'attachment', 'wp_block', 'wp_navigation', \RDCFE\Config\ConfigPostType::POST_TYPE ), true ) ) {
				continue;
			}

			$definitions = FieldResolver::for_post_type( (string) $post_type );
			if ( $current && $current->post_type === $post_type ) {
				$definitions += FieldResolver::for_post_screen( $current->ID );
			}

			$fields = self::picker_fields( $definitions );
			if ( array() !== $fields ) {
				$out[ (string) $post_type ] = $fields;
			}
		}

		return $out;
	}

	/**
	 * Picker entries of some field definitions: bindable fields and the bindable
	 * sub-fields of Group fields.
	 *
	 * @param array<string, array<string, mixed>> $definitions Definitions by name.
	 * @return array<int, array{key: string, label: string, type: string}>
	 */
	private static function picker_fields( array $definitions ): array {
		$fields = array();

		foreach ( $definitions as $name => $definition ) {
			$label = (string) ( $definition['label'] ?? $name );

			if ( ! self::allowed_in_blocks( $definition ) || FieldResolver::is_password_field_name( (string) $name ) ) {
				continue;
			}

			if ( 'group' === ( $definition['type'] ?? '' ) ) {
				foreach ( (array) ( $definition['sub_fields'] ?? array() ) as $sub ) {
					if ( is_array( $sub ) && self::is_bindable( $sub ) ) {
						$fields[] = array(
							'key'   => $name . '.' . $sub['name'],
							'label' => $label . ' › ' . (string) ( $sub['label'] ?? $sub['name'] ),
							'type'  => (string) ( $sub['type'] ?? 'text' ),
						);
					}
				}
				continue;
			}

			if ( self::is_bindable( $definition ) ) {
				$fields[] = array(
					'key'   => (string) $name,
					'label' => $label,
					'type'  => (string) ( $definition['type'] ?? 'text' ),
				);
			}
		}

		return $fields;
	}

	/**
	 * REST route the editor reads values from, to show them in bound blocks.
	 *
	 * @return void
	 */
	public static function register_route(): void {
		register_rest_route(
			'rdcfe/v1',
			'/block-bindings/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'rest_values' ),
				'permission_callback' => array( self::class, 'can_preview' ),
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may read a post's values in the editor: a user who
	 * edits posts, for a post they can edit or one anyone can view. `read_post`
	 * alone is not enough: it lets any logged-in user read published posts of a
	 * post type that is not public.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_preview( \WP_REST_Request $request ): bool {
		$post_id = (int) $request['id'];

		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		return current_user_can( 'edit_post', $post_id ) || ( is_post_publicly_viewable( $post_id ) && ! post_password_required( $post_id ) );
	}

	/**
	 * Values of every bindable field of a post, for the editor.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_values( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );
		$out     = array();

		if ( $post ) {
			$keys = array_column( self::fields_by_post_type( $post_id )[ $post->post_type ] ?? array(), 'key' );
			foreach ( $keys as $key ) {
				$values = self::values( $key, $post_id, true );
				if ( null !== $values ) {
					$values['text'] = $values['html'] ? $values['text'] : esc_html( $values['text'] );
					$out[ $key ]    = $values;
				}
			}
		}

		return new \WP_REST_Response( (object) $out );
	}

	/**
	 * Load the editor side: the source with its field picker and value preview.
	 *
	 * @return void
	 */
	public static function enqueue_editor_script(): void {
		wp_enqueue_script(
			self::SCRIPT,
			RDCFE_PLUGIN_URL . 'assets/js/rdcfe-block-bindings.js',
			array( 'wp-blocks', 'wp-data', 'wp-api-fetch', 'wp-i18n' ),
			RDCFE_VERSION,
			true
		);

		// The post edit screen sets the global post; the Site Editor has none.
		$post = get_post();

		wp_add_inline_script(
			self::SCRIPT,
			'window.rdcfeBlockBindings = ' . wp_json_encode(
				array(
					'source' => self::SOURCE,
					'label'  => __( 'Dynamic Fields Engine', 'rox-dynamic-cpt-fields-engine' ),
					'fields' => (object) self::fields_by_post_type( $post ? (int) $post->ID : 0 ),
				)
			) . ';',
			'before'
		);

		wp_set_script_translations( self::SCRIPT, 'rox-dynamic-cpt-fields-engine', RDCFE_PLUGIN_DIR . 'languages' );
	}

	/**
	 * Which value an attribute takes.
	 *
	 * @param string $attribute_name Attribute.
	 * @return string `text`, `url`, `alt`, `title` or `id`.
	 */
	private static function kind( string $attribute_name ): string {
		return match ( $attribute_name ) {
			'url', 'href' => 'url',
			'alt'         => 'alt',
			'title'       => 'title',
			'id'          => 'id',
			default       => 'text',
		};
	}

	/**
	 * Whether the visitor may see the post's fields.
	 *
	 * @param \WP_Post $post    Post.
	 * @param bool     $preview Block editor preview: a user who can edit a password-protected
	 *                          post sees its values.
	 * @return bool
	 */
	private static function can_read( \WP_Post $post, bool $preview = false ): bool {
		if ( post_password_required( $post ) && ! ( $preview && current_user_can( 'edit_post', $post->ID ) ) ) {
			return false;
		}

		return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Whether a field definition may be shown through a binding.
	 *
	 * @param mixed $definition Field definition.
	 * @return bool
	 */
	private static function is_bindable( mixed $definition ): bool {
		return is_array( $definition )
			&& '' !== (string) ( $definition['name'] ?? '' )
			&& self::allowed_in_blocks( $definition )
			&& ! in_array( (string) ( $definition['type'] ?? 'text' ), self::EXCLUDED_TYPES, true )
			&& FieldTypeRegistry::get_instance()->is_field_storable( $definition );
	}

	/**
	 * Whether a field's "Use in blocks" setting is on. A field without it is.
	 *
	 * @param array<string, mixed> $definition Field definition.
	 * @return bool
	 */
	private static function allowed_in_blocks( array $definition ): bool {
		return ! isset( $definition['allow_in_blocks'] ) || filter_var( $definition['allow_in_blocks'], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Stored value of a field or Group sub-field.
	 *
	 * @param string $key     Field name or `group.sub_field`.
	 * @param int    $post_id Post ID.
	 * @return mixed
	 */
	private static function raw( string $key, int $post_id ): mixed {
		$path  = explode( '.', $key );
		$value = get_post_meta( $post_id, (string) array_shift( $path ), true );

		foreach ( $path as $sub ) {
			if ( is_string( $value ) ) {
				$value = class_exists( '\RDCFE_Pro\Fields\FieldJson' )
					? \RDCFE_Pro\Fields\FieldJson::decode( $value )
					: json_decode( $value, true );
			}
			$value = is_array( $value ) ? ( $value[ $sub ] ?? '' ) : '';
		}

		return $value;
	}

	/**
	 * A value formatted by its field type, with some settings replaced.
	 *
	 * @param mixed                $raw        Stored value.
	 * @param array<string, mixed> $definition Field definition.
	 * @param array<string, mixed> $override   Settings to use instead.
	 * @return mixed
	 */
	private static function formatted( mixed $raw, array $definition, array $override = array() ): mixed {
		$type = FieldTypeRegistry::get_instance()->get( (string) ( $definition['type'] ?? 'text' ) );

		return $type ? $type->format( $raw, array_merge( $definition, $override ) ) : $raw;
	}

	/**
	 * The value as text.
	 *
	 * @param mixed                $raw        Stored value.
	 * @param array<string, mixed> $definition Field definition.
	 * @return string
	 */
	private static function text( mixed $raw, array $definition ): string {
		switch ( (string) ( $definition['type'] ?? 'text' ) ) {
			case 'select':
			case 'radio':
			case 'checkbox':
			case 'toggle':
				return self::join( self::formatted( $raw, $definition, array( 'return_format' => 'label' ) ) );

			case 'icon':
				return self::join( self::formatted( $raw, $definition, array( 'return_format' => 'name' ) ) );

			case 'image':
			case 'gallery':
			case 'file':
				return self::join( array_filter( array_map( 'wp_get_attachment_url', self::ids( $raw ) ) ) );

			case 'relationship':
				return self::join( array_map( 'get_the_title', self::readable_posts( $raw ) ) );

			case 'taxonomy':
				$taxonomy = (string) ( $definition['taxonomy'] ?? '' );
				return self::join(
					array_filter(
						array_map(
							static function ( int $id ) use ( $taxonomy ): string {
								$term = get_term( $id, $taxonomy );
								return $term instanceof \WP_Term ? $term->name : '';
							},
							self::ids( $raw )
						)
					)
				);

			case 'user':
				return self::join(
					array_filter(
						array_map(
							static function ( int $id ): string {
								$user = get_userdata( $id );
								return $user ? $user->display_name : '';
							},
							self::ids( $raw )
						)
					)
				);

			case 'wysiwyg':
				return is_scalar( $raw ) ? (string) $raw : '';

			case 'color':
				// The colour code; the field's swatch setting gives HTML.
				return is_scalar( $raw ) ? (string) $raw : '';
		}

		return self::join( self::formatted( $raw, $definition, array( 'return_format' => '' ) ) );
	}

	/**
	 * The value as a link, or ''.
	 *
	 * @param mixed                $raw        Stored value.
	 * @param array<string, mixed> $definition Field definition.
	 * @return string
	 */
	private static function url( mixed $raw, array $definition ): string {
		$type  = (string) ( $definition['type'] ?? 'text' );
		$first = self::ids( $raw )[0] ?? 0;

		if ( in_array( $type, self::ATTACHMENT_TYPES, true ) ) {
			return $first ? (string) wp_get_attachment_url( $first ) : '';
		}

		switch ( $type ) {
			case 'relationship':
				$post = self::readable_posts( $raw )[0] ?? null;
				return $post ? (string) get_permalink( $post ) : '';

			case 'taxonomy':
				$link = $first ? get_term_link( $first, (string) ( $definition['taxonomy'] ?? '' ) ) : '';
				return is_string( $link ) ? $link : '';

			case 'user':
				return $first && get_userdata( $first ) ? get_author_posts_url( $first ) : '';

			case 'email':
				return is_scalar( $raw ) && is_email( (string) $raw ) ? 'mailto:' . (string) $raw : '';

			case 'url':
			case 'text':
				// Only what is written as a link (plain text would become `http://Some%20text`),
				// and allowed protocols only: never a `javascript:` link.
				$link = is_scalar( $raw ) ? trim( (string) $raw ) : '';
				return preg_match( '#^(https?://|/|\#|mailto:|tel:)#i', $link ) ? esc_url_raw( $link ) : '';
		}

		return '';
	}

	/**
	 * Posts of a relationship value the viewer may see.
	 *
	 * @param mixed $raw Stored value.
	 * @return array<int, \WP_Post>
	 */
	private static function readable_posts( mixed $raw ): array {
		return array_values(
			array_filter(
				array_map( 'get_post', self::ids( $raw ) ),
				static function ( $post ): bool {
					return $post instanceof \WP_Post && ! post_password_required( $post ) && ( is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID ) );
				}
			)
		);
	}

	/**
	 * IDs in a stored value: one ID, a comma-separated list, a JSON list, or a list
	 * of IDs or of arrays with `id`.
	 *
	 * @param mixed $raw Stored value.
	 * @return array<int, int>
	 */
	private static function ids( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$trim = trim( $raw );
			$raw  = str_starts_with( $trim, '[' ) ? json_decode( $trim, true ) : explode( ',', $trim );
		}

		$ids = array();
		foreach ( is_array( $raw ) ? $raw : array( $raw ) as $item ) {
			$id = is_array( $item ) ? ( $item['id'] ?? $item['ID'] ?? 0 ) : $item;
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$ids[] = (int) $id;
			}
		}

		return $ids;
	}

	/**
	 * A value as one line of text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function join( mixed $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}

		if ( is_array( $value ) ) {
			return implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}
}
