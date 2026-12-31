<?php
/**
 * Toggle Field Type
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Fields\FieldTypes;

/**
 * Class ToggleField
 *
 * Boolean toggle switch field.
 */
class ToggleField extends AbstractFieldType {

	/**
	 * Field type identifier.
	 *
	 * @var string
	 */
	protected string $type = 'toggle';

	/**
	 * Field type label.
	 *
	 * @var string
	 */
	protected string $label = 'Toggle';

	/**
	 * Field category.
	 *
	 * @var string
	 */
	protected string $category = 'choice';

	/**
	 * Render the field input.
	 *
	 * @param array<string, mixed> $field The field configuration.
	 * @param mixed                $value The current value.
	 * @param int                  $object_id The object ID.
	 * @return void
	 */
	public function render( array $field, mixed $value, int $object_id ): void {
		$this->render_wrapper(
			$field,
			function () use ( $field, $value ) {
				$checked   = (bool) $value;
				// A cleared label is saved as ''.
				$on_label  = (string) ( $field['on_label'] ?? '' ) ?: __( 'On', 'rox-dynamic-cpt-fields-engine' );
				$off_label = (string) ( $field['off_label'] ?? '' ) ?: __( 'Off', 'rox-dynamic-cpt-fields-engine' );

				echo '<label class="rdcfe-toggle">';
				echo '<input type="hidden" name="' . esc_attr( $field['name'] ) . '" value="0" />';
				echo '<input type="checkbox" ';
				echo 'id="' . esc_attr( $field['name'] ) . '" ';
				echo 'name="' . esc_attr( $field['name'] ) . '" ';
				echo 'value="1" ';
				checked( $checked );
				echo 'class="rdcfe-toggle__input" />';
				echo '<span class="rdcfe-toggle__slider"></span>';
				echo '<span class="rdcfe-toggle__labels">';
				echo '<span class="rdcfe-toggle__on">' . esc_html( $on_label ) . '</span>';
				echo '<span class="rdcfe-toggle__off">' . esc_html( $off_label ) . '</span>';
				echo '</span>';
				echo '</label>';
			}
		);
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed                $value The value to sanitize.
	 * @param array<string, mixed> $field The field configuration.
	 * Stored as '1' / '0', never empty: an empty value means "never set" and
	 * shows the default again, so a toggle defaulting to On could not be
	 * switched off.
	 *
	 * @return string '1' (on) or '0' (off).
	 */
	public function sanitize( mixed $value, array $field ): string {
		if ( is_array( $value ) ) {
			$value = end( $value ); // Hidden "0" + checkbox "1" posted under one name.
		}

		return ( is_scalar( $value ) && filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ) ? '1' : '0';
	}

	/**
	 * Get the default value.
	 *
	 * @param array<string, mixed> $field The field configuration.
	 * @return bool
	 */
	public function get_default_value( array $field ): bool {
		return (bool) ( $field['default_value'] ?? false );
	}

	/**
	 * Format the field value.
	 *
	 * `return_format`: `bool` (default) gives true / false; `label` gives the
	 * field's On / Off label ("On" / "Off" when none is set). Any other value
	 * means `bool`.
	 *
	 * @param mixed                $value The raw value.
	 * @param array<string, mixed> $field The field configuration.
	 * @return bool|string
	 */
	public function format( mixed $value, array $field ): bool|string {
		$on = is_scalar( $value ) && filter_var( $value, FILTER_VALIDATE_BOOLEAN );

		if ( 'label' !== ( $field['return_format'] ?? 'bool' ) ) {
			return $on;
		}

		$label = $on ? ( $field['on_label'] ?? '' ) : ( $field['off_label'] ?? '' );

		return '' !== (string) $label ? (string) $label : ( $on ? __( 'On', 'rox-dynamic-cpt-fields-engine' ) : __( 'Off', 'rox-dynamic-cpt-fields-engine' ) );
	}

	/**
	 * The `return_format` values `format()` knows; the first is the default.
	 *
	 * @since 1.2.6
	 *
	 * @return array<string, string>
	 */
	public function get_return_formats(): array {
		return array(
			'bool'  => 'true or false.',
			'label' => 'The field\'s on_label or off_label text ("On" / "Off" when they are empty).',
		);
	}
}

