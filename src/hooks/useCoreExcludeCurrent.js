/**
 * WordPress dependencies
 */
import { useEffect } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { store as blocksStore } from '@wordpress/blocks';
import { store as blockEditorStore } from '@wordpress/block-editor';

/**
 * Whether core's Query Loop block registers its own `excludeCurrent` query
 * property (WordPress 7.1+, or the Gutenberg plugin's compat shim).
 *
 * The check reads the registered block type rather than sniffing a version so
 * Gutenberg-plugin sites on older core count as having support.
 *
 * @return {boolean} True when core provides the Exclude current toggle.
 */
export const useHasCoreExcludeCurrent = () =>
	useSelect( ( select ) => {
		const queryDefault =
			select( blocksStore ).getBlockType( 'core/query' )?.attributes
				?.query?.default;
		return (
			!! queryDefault &&
			Object.prototype.hasOwnProperty.call(
				queryDefault,
				'excludeCurrent'
			)
		);
	}, [] );

/**
 * Whether a query still carries AQL's legacy `exclude_current` key.
 *
 * @param {Object} query The block's query attribute.
 * @return {boolean} True when the legacy key is present, whatever its value.
 */
export const hasLegacyExcludeCurrent = ( query ) =>
	!! query &&
	Object.prototype.hasOwnProperty.call( query, 'exclude_current' );

/**
 * Template types core treats as singular. Mirrors core's
 * `getQueryContextFromTemplate()`.
 */
const SINGULAR_TEMPLATES = [ '404', 'blank', 'single', 'page', 'custom' ];

/**
 * Whether core would keep `excludeCurrent` on this query.
 *
 * Core resets it to `null` unless the block is in a singular context and its
 * post type matches that context. Mirrors `shouldExcludeCurrentPost` in core's
 * Query Loop edit component, which isn't exported.
 *
 * @param {Object} query   The block's query attribute.
 * @param {Object} context The block context (`postType` and `templateSlug`).
 * @return {boolean} True when core would keep the value.
 */
const coreKeepsExcludeCurrent = ( query, context ) => {
	const { postType, templateSlug } = context ?? {};
	if ( ! query?.postType || query.inherit ) {
		return false;
	}
	// The slug is only available when a template is being rendered.
	if ( ! templateSlug ) {
		return query.postType === postType;
	}
	const templateType =
		templateSlug === 'wp' ? 'custom' : templateSlug.split( '-' )[ 0 ];
	return (
		SINGULAR_TEMPLATES.includes( templateType ) &&
		[ postType, templateType ].includes( query.postType )
	);
};

/**
 * Migrates the legacy AQL `exclude_current` query key to core's
 * `excludeCurrent` when core supports it.
 *
 * Runs once per edit session of a block: a truthy legacy value (true, or the
 * post/template ID older versions stored) becomes `excludeCurrent: true`, a
 * falsy one is simply dropped. The legacy key is deleted so the
 * `Exclude_Current` PHP trait no longer runs for this block.
 *
 * Blocks where core would discard `excludeCurrent` are left alone, otherwise
 * the exclusion would be lost. That includes blocks inside a synced pattern or
 * template part: they are saved separately and core discards the value when
 * they are opened on their own. The PHP trait keeps handling those blocks.
 *
 * The change is marked as not persistent so it doesn't add an undo step,
 * matching core's own query cleanup. The marker is an unstable block-editor
 * action, so the call is guarded: if it is ever missing the migration still
 * runs, it just becomes a regular (undoable) change.
 *
 * @param {Object}   props               Block props.
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Attribute setter.
 * @param {string}   props.clientId      Block client ID.
 * @param {Object}   props.context       Block context.
 * @param {boolean}  isAQL               Whether the block is an AQL block.
 */
export const useMigrateExcludeCurrent = (
	{ attributes, setAttributes, clientId, context },
	isAQL
) => {
	const hasCoreExcludeCurrent = useHasCoreExcludeCurrent();
	const { __unstableMarkNextChangeAsNotPersistent } =
		useDispatch( blockEditorStore );
	const query = attributes?.query;
	const canMigrate =
		isAQL &&
		hasCoreExcludeCurrent &&
		hasLegacyExcludeCurrent( query ) &&
		coreKeepsExcludeCurrent( query, context );
	const needsMigration = useSelect(
		( select ) =>
			canMigrate &&
			! select( blockEditorStore ).getBlockParentsByBlockName( clientId, [
				'core/block',
				'core/template-part',
			] ).length,
		[ canMigrate, clientId ]
	);

	useEffect( () => {
		if ( ! needsMigration ) {
			return;
		}
		const { exclude_current: legacyValue, ...rest } = query;
		const nextQuery = legacyValue
			? { ...rest, excludeCurrent: true }
			: rest;
		__unstableMarkNextChangeAsNotPersistent?.();
		setAttributes( { query: nextQuery } );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ needsMigration ] );
};
