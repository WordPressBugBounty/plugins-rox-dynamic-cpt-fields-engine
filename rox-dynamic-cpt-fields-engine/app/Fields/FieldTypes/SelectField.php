<?php
/**
 * Select Field Type
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Fields\FieldTypes;

/**
 * Class SelectField
 *
 * Dropdown select field.
 */
class SelectField extends AbstractFieldType {

	/**
	 * Field type identifier.
	 *
	 * @var string
	 */
	protected string $type = 'select';

	/**
	 * Field type label.
	 *
	 * @var string
	 */
	protected string $label = 'Select';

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
				$attrs          = $this->get_input_attrs( $field );
				$attrs['class'] = 'rdcfe-select';
				$choices        = $this->get_field_choices( $field );
				$multiple       = ! empty( $field['multiple'] );

				if ( $multiple ) {
					$attrs['multiple'] = 'multiple';
					$attrs['name']    .= '[]';
					$value             = is_array( $value ) ? $value : array( $value );
				}

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_attrs() escapes all values.
				echo '<select ' . $this->render_attrs( $attrs ) . '>';

				// Add empty option if allow_null.
				if ( ! empty( $field['allow_null'] ) ) {
					echo '<option value="">' . esc_html( $field['null_label'] ?? '— Select —' ) . '</option>';
				}

				foreach ( $choices as $choice_value => $choice_label ) {
					$selected = $multiple
						? ( in_array( (string) $choice_value, array_map( 'strval', (array) $value ), true ) ? 'selected' : '' )
						: selected( $value, $choice_value, false );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $selected is either empty or 'selected'.
					echo '<option value="' . esc_attr( (string) $choice_value ) . '" ' . $selected . '>';
					echo esc_html( $choice_label );
					echo '</option>';
				}

				echo '</select>';
			}
		);
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed                $value The value to sanitize.
	 * @param array<string, mixed> $field The field configuration.
	 * @return string|array<string> The sanitized value.
	 */
	public function sanitize( mixed $value, array $field ): string|array {
		$choices = $this->get_field_choices( $field );

		if ( ! empty( $field['multiple'] ) ) {
			// Multiple select: a list of known choices, re-indexed so no gaps are left.
			$values = is_array( $value ) ? $value : ( '' === $this->scalar_string( $value ) ? array() : array( $value ) );

			return array_values(
				array_filter(
					array_map( fn( $v ) => sanitize_text_field( $this->scalar_string( $v ) ), $values ),
					static fn( $v ) => '' !== $v && array_key_exists( $v, $choices )
				)
			);
		}

		// Single select: one value, even if an array was sent.
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		$value = sanitize_text_field( $this->scalar_string( $value ) );

		if ( '' !== $value && ! array_key_exists( $value, $choices ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Format the field value: the stored key, the choice's label, or both,
	 * per the field's `return_format`.
	 *
	 * @param mixed                $value The raw value.
	 * @param array<string, mixed> $field The field configuration.
	 * @return mixed
	 */
	public function format( mixed $value, array $field ): mixed {
		return $this->format_choice_value( $value, $field );
	}

	/**
	 * The `return_format` values `format()` knows; the first is the default.
	 *
	 * @since 1.2.6
	 *
	 * @return array<string, string>
	 */
	public function get_return_formats(): array {
		return $this->choice_return_formats();
	}
}
