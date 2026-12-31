/**
 * Dynamic Fields Engine: Block Bindings source `rdcfe/field` in the block editor.
 *
 * The server registers the source and gives the front-end values
 * (app/Fields/BlockBindings.php). This file adds the editor side:
 * - the field picker in a block's "Attributes" panel (getFieldsList),
 * - the field's value inside the bound block (getValues), read per post from
 *   `rdcfe/v1/block-bindings/<post id>`, and read again after the post (with its
 *   meta boxes) is saved, or a while after a failed request.
 * Values are shown, not edited: they are changed on the post's own screen.
 *
 * Plain script (no build step); the field list comes from `window.rdcfeBlockBindings`.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

/* global wp, rdcfeBlockBindings */

( function ( wp, settings ) {
	'use strict';

	// The public API for client-side sources exists from WordPress 6.7.
	if ( ! wp || ! wp.blocks || ! wp.blocks.registerBlockBindingsSource || ! wp.data || ! settings ) {
		return;
	}

	const STORE = 'rdcfe/block-bindings';
	const RETRY_AFTER = 15000;
	const fieldsByType = settings.fields || {};

	// Values per post ID, fetched when a bound block first asks for them.
	const store = wp.data.createReduxStore( STORE, {
		reducer( state = {}, action ) {
			if ( 'SET_VALUES' === action.type ) {
				return { ...state, [ action.postId ]: action.values };
			}
			return state;
		},
		actions: {
			setValues( postId, values ) {
				return { type: 'SET_VALUES', postId, values };
			},
		},
		selectors: {
			getValues( state, postId ) {
				return state[ postId ];
			},
		},
		resolvers: {
			getValues:
				( postId ) =>
				async ( { dispatch } ) => {
					let values = {};
					try {
						values = await wp.apiFetch( { path: '/rdcfe/v1/block-bindings/' + postId } );
					} catch ( error ) {
						// Show nothing for now and ask again later, not on every render.
						setTimeout( () => wp.data.dispatch( STORE ).invalidateResolution( 'getValues', [ postId ] ), RETRY_AFTER );
					}
					dispatch.setValues( postId, values || {} );
				},
		},
	} );
	wp.data.register( store );

	// Field values are saved with the post (meta boxes save right after it): read
	// them again once both are done.
	let wasSaving = false;
	wp.data.subscribe( () => {
		const editor = wp.data.select( 'core/editor' );
		if ( ! editor || ! editor.isSavingPost ) {
			return;
		}

		const editPost = wp.data.select( 'core/edit-post' );
		const saving = editor.isSavingPost() || !! ( editPost && editPost.isSavingMetaBoxes && editPost.isSavingMetaBoxes() );

		if ( wasSaving && ! saving ) {
			wp.data.dispatch( STORE ).invalidateResolutionForStoreSelector( 'getValues' );
		}
		wasSaving = saving;
	} );

	// The fields of a post type; in a template (no single post type), every field once.
	const fieldsFor = ( postType ) => {
		if ( postType && fieldsByType[ postType ] ) {
			return fieldsByType[ postType ];
		}

		const seen = {};
		const all = [];
		Object.keys( fieldsByType ).forEach( ( type ) => {
			fieldsByType[ type ].forEach( ( field ) => {
				if ( ! seen[ field.key ] ) {
					seen[ field.key ] = true;
					all.push( field );
				}
			} );
		} );
		return all;
	};

	// Which value an attribute takes, as on the server (BlockBindings::kind()).
	const kindOf = ( attribute ) => {
		switch ( attribute ) {
			case 'url':
			case 'href':
				return 'url';
			case 'alt':
			case 'title':
			case 'id':
				return attribute;
			default:
				return 'text';
		}
	};

	wp.blocks.registerBlockBindingsSource( {
		name: settings.source,
		label: settings.label,
		usesContext: [ 'postId', 'postType' ],

		getValues( { select, context, bindings } ) {
			const postId = Number( context && context.postId );
			const values = Number.isInteger( postId ) && postId > 0 ? select( STORE ).getValues( postId ) || {} : {};
			const out = {};

			Object.keys( bindings ).forEach( ( attribute ) => {
				const args = bindings[ attribute ].args || {};
				const field = values[ args.key ];
				const value = field ? field[ kindOf( attribute ) ] : undefined;

				// Nothing to show: an empty value lets the editor show the field's name.
				out[ attribute ] = undefined === value || null === value ? '' : value;
			} );

			return out;
		},

		canUserEditValue() {
			return false;
		},

		getFieldsList( { context } ) {
			const list = [];

			fieldsFor( context && context.postType ).forEach( ( field ) => {
				list.push( { label: field.label, type: 'string', args: { key: field.key } } );

				// An image's attachment ID, for the Image block's `id`.
				if ( 'image' === field.type || 'gallery' === field.type ) {
					list.push( { label: field.label, type: 'number', args: { key: field.key } } );
				}
			} );

			return list;
		},
	} );
} )( window.wp, window.rdcfeBlockBindings );
