<?php
/**
 * Location Values Endpoint
 *
 * Feeds the value pickers of the Location Rules builder: the rule stores an
 * ID (post, parent page, term, author) or a template file, and the builder
 * needs titles to search and to show the saved value.
 *
 * GET /location-values?type=post|post_parent|term|user|template&search=&include=
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\REST\Endpoints;

use RDCFE\REST\RestController;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LocationValuesEndpoint
 */
class LocationValuesEndpoint extends RestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected string $rest_base = 'location-values';

	/**
	 * Most results one search returns.
	 */
	private const LIMIT = 20;

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_values' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'type'    => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'post', 'post_parent', 'term', 'user', 'template' ),
						),
						'search'  => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'include' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * GET /location-values handler.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response
	 */
	public function get_values( WP_REST_Request $request ): WP_REST_Response {
		$type    = (string) $request->get_param( 'type' );
		$search  = trim( (string) $request->get_param( 'search' ) );
		$include = array_values(
			array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'include' ) ) ) )
		);

		$items = match ( $type ) {
			'post'        => $this->get_posts( $search, $include, false ),
			'post_parent' => $this->get_posts( $search, $include, true ),
			'term'        => $this->get_terms( $search, $include ),
			'user'        => $this->get_users( $search, $include ),
			'template'    => $this->get_templates(),
			default       => array(),
		};

		return $this->success(
			array(
				'success' => true,
				'data'    => $items,
			)
		);
	}

	/**
	 * Posts of every post type that has an edit screen.
	 *
	 * @param string    $search       Title search.
	 * @param array<int> $include     IDs to load instead of searching.
	 * @param bool      $hierarchical Only post types that can have a parent (Post Parent rule).
	 * @return array<int, array<string, string>>
	 */
	private function get_posts( string $search, array $include, bool $hierarchical ): array {
		$args = array( 'show_ui' => true );
		if ( $hierarchical ) {
			$args['hierarchical'] = true;
		}
		$post_types = array_values( array_diff( get_post_types( $args ), array( 'attachment', 'wp_block', 'wp_navigation' ) ) );
		if ( empty( $post_types ) ) {
			return array();
		}

		$query_args = array(
			'post_type'              => $post_types,
			'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page'         => self::LIMIT,
			// Newest first when browsing (untitled drafts would top a title sort); a search orders by relevance.
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'suppress_filters'       => false,
		);

		if ( ! empty( $include ) ) {
			$query_args['post__in']       = $include;
			$query_args['posts_per_page'] = count( $include );
			$query_args['orderby']        = 'post__in';
		} elseif ( '' !== $search ) {
			$query_args['s']       = $search;
			$query_args['orderby'] = 'relevance';
		}

		$items = array();
		// Post Parent == 0 is "top level", != 0 is "a child page".
		if ( $hierarchical && empty( $include ) && '' === $search ) {
			$items[] = array(
				'value' => '0',
				'label' => __( 'No parent (top level)', 'rox-dynamic-cpt-fields-engine' ),
				'meta'  => '',
			);
		}
		foreach ( get_posts( $query_args ) as $post ) {
			$type_object = get_post_type_object( $post->post_type );
			$meta        = $type_object ? (string) $type_object->labels->singular_name : $post->post_type;
			if ( 'publish' !== $post->post_status ) {
				$status_object = get_post_status_object( $post->post_status );
				$meta         .= ' · ' . ( $status_object ? (string) $status_object->label : $post->post_status );
			}

			$items[] = array(
				'value' => (string) $post->ID,
				'label' => '' !== $post->post_title
					? wp_strip_all_tags( $post->post_title )
					/* translators: %d: post ID */
					: sprintf( __( '(no title) #%d', 'rox-dynamic-cpt-fields-engine' ), $post->ID ),
				'meta'  => $meta,
			);
		}

		return $items;
	}

	/**
	 * Terms of every taxonomy that has an edit screen.
	 *
	 * @param string     $search  Name search.
	 * @param array<int> $include IDs to load instead of searching.
	 * @return array<int, array<string, string>>
	 */
	private function get_terms( string $search, array $include ): array {
		$taxonomies = array_values( get_taxonomies( array( 'show_ui' => true ) ) );
		if ( empty( $taxonomies ) ) {
			return array();
		}

		$args = array(
			'taxonomy'   => $taxonomies,
			'hide_empty' => false,
			'number'     => self::LIMIT,
			'orderby'    => 'name',
		);
		if ( ! empty( $include ) ) {
			$args['include'] = $include;
			$args['number']  = count( $include );
		} elseif ( '' !== $search ) {
			$args['search'] = $search;
		}

		$terms = get_terms( $args );
		if ( ! is_array( $terms ) ) {
			return array();
		}

		$items = array();
		foreach ( $terms as $term ) {
			if ( ! ( $term instanceof \WP_Term ) ) {
				continue;
			}
			$tax_object = get_taxonomy( $term->taxonomy );
			$items[]    = array(
				'value' => (string) $term->term_id,
				'label' => $term->name,
				'meta'  => $tax_object ? (string) $tax_object->labels->singular_name : $term->taxonomy,
			);
		}

		return $items;
	}

	/**
	 * Users, for the Post Author rule.
	 *
	 * @param string     $search  Name / login / email search.
	 * @param array<int> $include IDs to load instead of searching.
	 * @return array<int, array<string, string>>
	 */
	private function get_users( string $search, array $include ): array {
		$args = array(
			'number'  => self::LIMIT,
			'orderby' => 'display_name',
			'fields'  => array( 'ID', 'display_name', 'user_login' ),
		);
		if ( ! empty( $include ) ) {
			$args['include'] = $include;
			$args['number']  = count( $include );
		} elseif ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_nicename', 'user_email', 'display_name' );
		}

		$items = array();
		foreach ( get_users( $args ) as $user ) {
			$items[] = array(
				'value' => (string) $user->ID,
				'label' => (string) $user->display_name,
				'meta'  => (string) $user->user_login,
			);
		}

		return $items;
	}

	/**
	 * Page templates of the active theme (and those other plugins add, such
	 * as Elementor Canvas). The value is what `get_page_template_slug()`
	 * returns, so the default template is an empty string.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function get_templates(): array {
		$items = array(
			array(
				'value' => '',
				'label' => __( 'Default Template', 'rox-dynamic-cpt-fields-engine' ),
				'meta'  => '',
			),
		);

		$theme     = wp_get_theme();
		$templates = array();
		foreach ( get_post_types( array( 'show_ui' => true ) ) as $post_type ) {
			foreach ( $theme->get_page_templates( null, $post_type ) as $file => $name ) {
				$file = (string) $file;
				if ( ! isset( $templates[ $file ] ) ) {
					$templates[ $file ] = array(
						'name'  => (string) $name,
						'types' => array(),
					);
				}
				$type_object                   = get_post_type_object( $post_type );
				$templates[ $file ]['types'][] = $type_object ? (string) $type_object->labels->singular_name : $post_type;
			}
		}

		foreach ( $templates as $file => $template ) {
			$items[] = array(
				'value' => $file,
				'label' => $template['name'],
				'meta'  => implode( ', ', array_unique( $template['types'] ) ),
			);
		}

		return $items;
	}
}
