<?php
/**
 * MCP Tool: update-config
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Config\ConfigRepository;
use RDCFE\Mcp\Services\ConfigTypes;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class UpdateConfig
 *
 * The plugin's update route replaces the whole data object, so a partial update
 * sent straight to it would wipe every setting it leaves out. This tool loads
 * what is saved, applies only the requested changes on top, validates the
 * result and saves the whole object.
 */
class UpdateConfig extends AbstractConfigWriteAbility {

	/**
	 * Keys that hold a list of fields; changes to them are described by field name.
	 */
	private const FIELD_LISTS = array( 'fields', 'meta_fields' );

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'update-config';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Update a configuration', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Changes a saved configuration. Send only what changes in `changes`: every other setting is kept as saved. An object such as labels or rewrite is merged key by key, so {"labels": {"menu_name": "Books"}} changes only that label. A key set to null is removed, at any depth; an empty object {} changes nothing (send null to remove the whole object). For a type that shows a name from its data (for example data.title of a field group or data.page_title of an options page), a new `title` also renames it, and a new value for that key alone renames the title too. A list (such as fields, meta_fields or supports) is replaced as a whole, so send the full new list; removed fields are pointed out. `title` and `status` can be changed too. Works in two calls: the first returns a preview with before and after for every changed key, side effects, warnings and a confirm_token, and saves nothing. Show that to the user; if they agree, call again with the same arguments plus confirm_token. If the configuration is changed by someone else in between, the token stops working and you preview again. Use get-config first to see what is saved.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array( 'type' => $this->type_property() )
			+ $this->identifier_properties()
			+ array(
				'changes' => array(
					'type'        => 'object',
					'description' => 'Only the data keys that change, with their new values. null removes a key.',
				),
				'title'   => array(
					'type'        => 'string',
					'description' => 'New name shown in the plugin.',
				),
				'status'  => array(
					'type'        => 'string',
					'enum'        => array( 'publish', 'draft' ),
					'description' => 'New status. set-config-status does the same and says more about the effect.',
				),
			)
			+ $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'type' );
	}

	/**
	 * Work out the update.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$base = $this->rest_base( $input );

		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$type = (string) $input['type'];
		$id   = $this->resolve_id( $input );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$changes   = (array) ( $input['changes'] ?? array() );
		$new_title = isset( $input['title'] ) ? trim( (string) $input['title'] ) : null;
		$new_state = isset( $input['status'] ) ? (string) $input['status'] : null;

		if ( '' === $new_title ) {
			return new WP_Error( 'rdcfe_mcp_empty_title', __( 'Nothing was saved. The title cannot be empty; leave title out to keep it.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		if ( array() === $changes && null === $new_title && null === $new_state ) {
			return new WP_Error( 'rdcfe_mcp_no_changes', __( 'Nothing to do: give changes, title or status.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$unknown = $this->check_keys( $type, $changes );

		if ( null !== $unknown ) {
			return $unknown;
		}

		$stored = $this->dispatch( 'GET', $base . '/' . $id );

		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		$before   = is_array( $stored['data'] ?? null ) ? $stored['data'] : array();
		$after    = $before;
		$warnings = array();

		$after = self::merge( $before, $changes );

		// Some types show a heading from their data, not the post title (ConfigTypes "heading":
		// field group title, options page page_title, a Pro relation's name), so a new title
		// moves that heading too, unless the changes set it themselves. The admin forms keep
		// the two in step the same way.
		$heading = ConfigTypes::heading( $type );

		if (
			null !== $heading
			&& null !== $new_title
			&& $new_title !== (string) ( $stored['title'] ?? '' )
			&& ! array_key_exists( $heading, $changes )
		) {
			$after[ $heading ] = $new_title;
		}

		// And the other way: a new heading with no new title renames the title too, as the
		// admin forms do, so the list and the edit screen do not show two different names.
		if (
			null !== $heading
			&& null === $new_title
			&& is_string( $changes[ $heading ] ?? null )
			&& '' !== trim( $changes[ $heading ] )
		) {
			$new_title = trim( $changes[ $heading ] );
		}

		// The repository keeps stored meta_fields when the new value is missing or empty.
		// Apply its own rule here, so the preview matches what will really be saved.
		$kept = ConfigRepository::keep_meta_fields( $before, $after );

		if ( $kept !== $after ) {
			$after      = $kept;
			$warnings[] = 'meta_fields cannot be emptied by an update: the saved fields are kept. Remove fields by sending the list without them, keeping at least one.';
		}

		$validation = $this->validate_data( $type, $after );

		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$warnings = array_merge( $warnings, $validation );

		$old_title  = (string) ( $stored['title'] ?? '' );
		$old_status = (string) ( $stored['status'] ?? '' );
		$old_slug   = self::registered_slug( $stored );
		$warnings   = array_merge( $warnings, self::slug_mismatch( $stored ) );
		$new_slug   = (string) ( $after['slug'] ?? $old_slug );
		$impact     = array();

		if ( array_key_exists( 'slug', $changes ) && $new_slug !== $old_slug ) {
			if ( $this->slug_taken( $type, $new_slug, $id ) ) {
				return new WP_Error(
					'rdcfe_mcp_slug_taken',
					sprintf(
						/* translators: 1: config type, 2: slug */
						__( 'Nothing was saved. Another %1$s already uses the slug "%2$s".', 'rox-dynamic-cpt-fields-engine' ),
						$type,
						$new_slug
					)
				);
			}

			$conflict = $this->slug_conflict( $new_slug, $id );

			if ( null !== $conflict ) {
				return new WP_Error( 'rdcfe_mcp_slug_taken', __( 'Nothing was saved.', 'rox-dynamic-cpt-fields-engine' ) . ' ' . $conflict );
			}

			$impact = array_merge( $impact, $this->impact_slug_change( $type, $old_slug, $new_slug, $id ) );
		}

		$diff = $this->diff( $before, $after, $warnings );

		if ( null !== $new_title && $new_title !== $old_title ) {
			$diff['(title)'] = array(
				'before' => $old_title,
				'after'  => $new_title,
			);
		} else {
			$new_title = null;
		}

		if ( null !== $new_state && $new_state !== $old_status ) {
			$diff['(status)'] = array(
				'before' => $old_status,
				'after'  => $new_state,
			);
			$impact           = array_merge( $impact, $this->impact_status( $type, $old_slug, $after, $new_state, $id ) );
		} else {
			$new_state = null;
		}

		if ( array() === $diff ) {
			return new WP_Error( 'rdcfe_mcp_no_changes', __( 'Nothing to do: the requested values are already saved.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return array(
			'summary'     => sprintf( 'Update %s "%s" (id %d): %s.', strtolower( $this->type_label( $type ) ), $old_title, $id, implode( ', ', array_keys( $diff ) ) ),
			'preview'     => array(
				'action'  => 'update',
				'type'    => $type,
				'id'      => $id,
				'slug'    => $old_slug,
				'changes' => $diff,
			),
			'impact'      => $impact,
			'warnings'    => array_values( array_unique( $warnings ) ),
			// The plan stands only while the saved configuration is the one it was built from.
			'fingerprint' => md5( (string) wp_json_encode( array( $before, $old_title, $old_status, $stored['updated_at'] ?? '' ) ) ),
			'base'        => $base,
			'id'          => $id,
			'data'        => $after,
			'title'       => $new_title,
			'status'      => $new_state,
		);
	}

	/**
	 * Save the merged data through the plugin's own route.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$body = array( 'data' => $plan['data'] );

		if ( null !== $plan['title'] ) {
			$body['title'] = $plan['title'];
		}

		if ( null !== $plan['status'] ) {
			$body['status'] = $plan['status'];
		}

		return $this->dispatch( 'PUT', $plan['base'] . '/' . $plan['id'], $body );
	}

	/**
	 * Apply changes over saved data.
	 *
	 * An object (for example `labels` or `rewrite`) is merged key by key, so changing one
	 * label keeps the others. A list (for example `fields` or `supports`) is replaced as a
	 * whole. null removes a key, at any depth.
	 *
	 * @param array<string, mixed> $saved   Saved data.
	 * @param array<string, mixed> $changes Changes.
	 * @return array<string, mixed>
	 */
	private static function merge( array $saved, array $changes ): array {
		foreach ( $changes as $key => $value ) {
			$saved_object = isset( $saved[ $key ] ) && self::is_object( $saved[ $key ] );

			if ( null === $value ) {
				unset( $saved[ $key ] );
			} elseif ( array() === $value && $saved_object ) {
				// `{}` and `[]` both decode to an empty array. Over a saved object that means
				// "change nothing" (send null to remove the object); over a list it empties the list.
				continue;
			} elseif ( self::is_object( $value ) ) {
				// Merged into the saved object, or into nothing, so a null inside a new object
				// removes that key instead of being saved as null.
				$saved[ $key ] = self::merge( $saved_object ? $saved[ $key ] : array(), $value );
			} else {
				$saved[ $key ] = $value;
			}
		}

		return $saved;
	}

	/**
	 * Whether a value is a JSON object (an array with string keys), not a list.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_object( mixed $value ): bool {
		return is_array( $value ) && array() !== $value && ! array_is_list( $value );
	}

	/**
	 * Before and after of every data key that changes. Field lists are described by field name.
	 *
	 * @param array<string, mixed> $before   Saved data.
	 * @param array<string, mixed> $after    Data to save.
	 * @param array<int, string>   $warnings Warnings, added to when fields are removed.
	 * @return array<string, mixed>
	 */
	private function diff( array $before, array $after, array &$warnings ): array {
		$diff = array();
		$keys = array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) );

		foreach ( $keys as $key ) {
			$old = $before[ $key ] ?? null;
			$new = $after[ $key ] ?? null;

			if ( wp_json_encode( $old ) === wp_json_encode( $new ) ) {
				continue;
			}

			if ( in_array( $key, self::FIELD_LISTS, true ) && is_array( $old ?? array() ) && is_array( $new ?? array() ) ) {
				$diff[ $key ] = $this->field_list_diff( (array) $old, (array) $new );

				if ( array() !== $diff[ $key ]['removed'] ) {
					$warnings[] = sprintf(
						'Removes the field(s) %s from %s. Their saved values stay in the database but are no longer shown or editable.',
						implode( ', ', $diff[ $key ]['removed'] ),
						$key
					);
				}

				continue;
			}

			$diff[ $key ] = array(
				'before' => $old,
				'after'  => $new,
			);
		}

		return $diff;
	}

	/**
	 * Added, removed and changed fields, by field name.
	 *
	 * @param array<int, mixed> $old Saved fields.
	 * @param array<int, mixed> $new New fields.
	 * @return array{added: array<int, string>, removed: array<int, string>, changed: array<int, string>}
	 */
	private function field_list_diff( array $old, array $new ): array {
		$index = static function ( array $fields ): array {
			$out = array();

			foreach ( $fields as $position => $field ) {
				$name         = is_array( $field ) ? (string) ( $field['name'] ?? $field['id'] ?? '#' . $position ) : '#' . $position;
				$out[ $name ] = $field;
			}

			return $out;
		};

		$old_fields = $index( $old );
		$new_fields = $index( $new );
		$changed    = array();

		foreach ( array_intersect_key( $new_fields, $old_fields ) as $name => $field ) {
			if ( wp_json_encode( $field ) !== wp_json_encode( $old_fields[ $name ] ) ) {
				$changed[] = (string) $name;
			}
		}

		return array(
			'added'   => array_map( 'strval', array_keys( array_diff_key( $new_fields, $old_fields ) ) ),
			'removed' => array_map( 'strval', array_keys( array_diff_key( $old_fields, $new_fields ) ) ),
			'changed' => $changed,
		);
	}
}
