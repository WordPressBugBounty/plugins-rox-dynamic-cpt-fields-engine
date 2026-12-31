<?php
/**
 * MCP Tool: list-location-values
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Mcp\Abilities\AbstractAbility;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ListLocationValues
 *
 * The values a field group location rule can take for the params whose value is
 * an id or a template file. Same lookup as the location rule pickers in the admin
 * (`GET rdcfe/v1/location-values`).
 *
 * @since 1.2.6
 */
class ListLocationValues extends AbstractAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'list-location-values';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'List location rule values', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Looks up the value a field group location rule needs when it is an id or a template file. type: post (any post or page, for the "post" param), post_parent (pages and other hierarchical posts, for "post_parent"; "0" is top level), term (for "term" and "post_taxonomy"), user (for "post_author"), template (page template files, for "page_template"). Gives up to 20 matches as {value, label, meta}: put `value` in the rule. Search by title, name or email; include takes comma-separated values to look up instead.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'type'    => array(
				'type'        => 'string',
				'description' => 'What to look up.',
				'enum'        => array( 'post', 'post_parent', 'term', 'user', 'template' ),
			),
			'search'  => array(
				'type'        => 'string',
				'description' => 'Words to look for. Omit for the most recent ones (all templates for template).',
			),
			'include' => array(
				'type'        => 'string',
				'description' => 'Comma-separated ids to look up, for example to name the values of an existing rule.',
			),
		);
	}

	/**
	 * Required input properties.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'type' );
	}

	/**
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		$params = array( 'type' => (string) ( $input['type'] ?? '' ) );

		foreach ( array( 'search', 'include' ) as $key ) {
			$value = trim( (string) ( $input[ $key ] ?? '' ) );
			if ( '' !== $value ) {
				$params[ $key ] = $value;
			}
		}

		$result = $this->dispatch( 'GET', 'location-values', $params );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'type'   => $params['type'],
			'values' => array_values( (array) ( $result['data'] ?? array() ) ),
		);
	}
}
