<?php
/**
 * MCP Tool: list-field-types
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\System;

use RDCFE\Fields\FieldTypeRegistry;
use RDCFE\Mcp\Abilities\AbstractAbility;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ListFieldTypes
 */
class ListFieldTypes extends AbstractAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'list-field-types';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'List field types', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Lists the field types a field can have (text, select, image, repeater and so on) with their label and category. A field\'s `type` must be one of these. Types that belong to the Pro plugin appear only while it is active. A type that can be read in more than one way also lists `return_formats`: the values its `return_format` key takes and what each gives; the first is the default, used when the key is left out.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'category' => array(
				'type'        => 'string',
				'description' => 'Only types in this category, for example "basic" or "choice". Omit for all.',
			),
		);
	}

	/**
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		$wanted     = trim( (string) ( $input['category'] ?? '' ) );
		$types      = array();
		$categories = array();

		foreach ( FieldTypeRegistry::get_instance()->get_all() as $instance ) {
			$category = $instance->get_category();

			if ( ! in_array( $category, $categories, true ) ) {
				$categories[] = $category;
			}

			if ( '' !== $wanted && $category !== $wanted ) {
				continue;
			}

			$type = array(
				'type'     => $instance->get_type(),
				'label'    => $instance->get_label(),
				'category' => $category,
			);

			// Not part of FieldTypeInterface: a type from an add-on may not have it.
			$formats = method_exists( $instance, 'get_return_formats' ) ? (array) $instance->get_return_formats() : array();
			if ( array() !== $formats ) {
				$type['return_formats'] = $formats;
			}

			$types[] = $type;
		}

		return array(
			'types'      => $types,
			'categories' => $categories,
		);
	}
}
