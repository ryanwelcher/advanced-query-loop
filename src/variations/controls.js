/* eslint-disable @wordpress/no-unsafe-wp-apis */
/**
 * WordPress dependencies
 */
import { addFilter } from '@wordpress/hooks';
import { InspectorControls } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { PanelBody, Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { createBlock } from '@wordpress/blocks';
import { store as editorStore } from '@wordpress/editor';

/**
 *  Internal dependencies
 */
import { AQL } from '.';
import AQLControls from '../slots/aql-controls';
import AQLControlsInheritedQuery from '../slots/aql-controls-inherited-query';
import AQLLegacyControls from '../slots/aql-legacy-controls';
import { PerformanceControls } from '../components/performance-controls';
import { OrderControls } from '../groups/order';
import { PostParametersControls } from '../groups/post-parameters';
import { TaxonomyQueryGroupControls } from '../groups/taxonomy-query';
import { MetaQueryGroupControls } from '../groups/meta-query';
import { DateQueryControls } from '../groups/date-query';
import { AdvancedControls } from '../groups/advanced';

/**
 * Determines if the active variation is this one
 *
 * @param {*} props
 * @return {boolean} Is this the correct variation?
 */
const isAdvancedQueryLoop = ( props ) => {
	const {
		attributes: { namespace },
	} = props;
	return namespace && namespace === AQL;
};

/**
 * Fallback list of all control identifiers, used when window.aql.allowedControls
 * is not available (e.g. due to script loading order issues from caching plugins).
 */
const ALL_CONTROLS = [
	'additional_post_types',
	'taxonomy_query_builder',
	'post_meta_query',
	'post_order',
	'exclude_current_post',
	'exclude_password_protected',
	'include_posts',
	'child_items_only',
	'date_query_dynamic_range',
	'date_query_relationship',
	'pagination',
	'exclude_posts',
	'enable_caching',
	'query_id',
];

/**
 * Controls hidden when the query is inherited: these override the archive
 * context (post type, pinned post lists) and would recreate the very bug
 * inherit mode exists to avoid. "Exclude current post" is also hidden
 * because an archive has no "current post" — it falls back to the queried
 * object ID, which on a taxonomy archive is a term ID, not a post ID.
 */
const INHERIT_EXCLUDED_CONTROLS = [
	'additional_post_types',
	'include_posts',
	'exclude_current_post',
];

/**
 * Archive templates whose preview can't match the front end, because the
 * term, author, or date isn't known until the archive is visited. Core
 * already filters the preview for templates tied to one category, tag, or
 * post type (e.g. `category-news`), so those are left out.
 */
const GENERIC_ARCHIVE_TEMPLATE =
	/^(archive|category|tag|date|(author|taxonomy)(-.+)?)$/;

/**
 * Trailing "AQL: Extensions" panel for third-party SlotFills.
 * Renders nothing when no fills are registered.
 *
 * @param {Object} props
 * @param {Array}  props.fills Rendered fills to display.
 * @return {Element|null} The panel, or null when empty.
 */
const ExtensionsPanel = ( { fills } ) =>
	fills.length ? (
		<PanelBody title={ __( 'AQL: Extensions', 'advanced-query-loop' ) }>
			{ fills }
		</PanelBody>
	) : null;

/**
 * Custom controls
 *
 * @param {*} BlockEdit
 * @return {Element} BlockEdit instance
 */
const withAdvancedQueryControls = ( BlockEdit ) => ( props ) => {
	const { currentPostId, currentPostType } = useSelect(
		( select ) => {
			if ( ! isAdvancedQueryLoop( props ) ) {
				return {
					currentPostId: undefined,
					currentPostType: undefined,
				};
			}
			const editor = select( editorStore );
			return {
				currentPostId: editor.getCurrentPostId(),
				currentPostType: editor.getCurrentPostType(),
			};
		},
		[ props?.attributes?.namespace ]
	);

	// If the is the correct variation, add the custom controls.
	if ( isAdvancedQueryLoop( props ) ) {
		const { allowedControls } = window?.aql ?? {};
		const { attributes } = props;
		const allowedControlsArray =
			allowedControls?.split( ',' ) ?? ALL_CONTROLS;
		const propsWithControls = {
			...props,
			allowedControls: allowedControlsArray,
			context: {
				...props.context,
				currentPostId,
				currentPostType,
			},
		};
		// If the inherit prop is false or undefined, add all the controls.
		if ( ! attributes.query.inherit ) {
			return (
				<>
					<BlockEdit { ...props } />
					<InspectorControls>
						<PostParametersControls { ...propsWithControls } />
						<TaxonomyQueryGroupControls { ...propsWithControls } />
						<MetaQueryGroupControls { ...propsWithControls } />
						<DateQueryControls { ...propsWithControls } />
						<OrderControls { ...propsWithControls } />
						<PerformanceControls { ...propsWithControls } />
						<AdvancedControls { ...propsWithControls } />
						<AQLLegacyControls.Slot
							fillProps={ { ...propsWithControls } }
						>
							{ ( legacyFills ) => (
								<AQLControls.Slot
									fillProps={ { ...propsWithControls } }
								>
									{ ( fills ) => (
										<ExtensionsPanel
											fills={ [
												...legacyFills,
												...fills,
											] }
										/>
									) }
								</AQLControls.Slot>
							) }
						</AQLLegacyControls.Slot>
					</InspectorControls>
				</>
			);
		}
		// When inheriting, expose the controls that layer onto the
		// inherited query; hide the ones that would override its context.
		const inheritProps = {
			...propsWithControls,
			allowedControls: allowedControlsArray.filter(
				( control ) => ! INHERIT_EXCLUDED_CONTROLS.includes( control )
			),
		};
		return (
			<>
				<BlockEdit { ...props } />
				<InspectorControls>
					{ GENERIC_ARCHIVE_TEMPLATE.test(
						props.context?.templateSlug ?? ''
					) && (
						<PanelBody>
							<Notice status="info" isDismissible={ false }>
								{ __(
									'The posts shown here are a sample. On your site, this block shows posts from the archive being visited, with these settings applied.',
									'advanced-query-loop'
								) }
							</Notice>
						</PanelBody>
					) }
					<PostParametersControls { ...inheritProps } />
					<TaxonomyQueryGroupControls { ...inheritProps } />
					<MetaQueryGroupControls { ...inheritProps } />
					<DateQueryControls { ...inheritProps } />
					<OrderControls { ...inheritProps } />
					<PerformanceControls { ...inheritProps } />
					<AdvancedControls { ...inheritProps } />
					<AQLControlsInheritedQuery.Slot
						fillProps={ { ...inheritProps } }
					>
						{ ( fills ) => <ExtensionsPanel fills={ fills } /> }
					</AQLControlsInheritedQuery.Slot>
				</InspectorControls>
			</>
		);
	}
	return <BlockEdit { ...props } />;
};

addFilter(
	'editor.BlockEdit',
	'aql/add-add-controls/core/query',
	withAdvancedQueryControls
);

/**
 * Filter to add AQL transform to core/query block
 *
 * @param {Object} settings
 * @param {string} name
 * @return {Object} settings
 */
function addAQLTransforms( settings, name ) {
	if ( name !== 'core/query' ) {
		return settings;
	}

	return {
		...settings,
		keywords: [ ...settings.keywords, 'AQL', 'aql' ],
		transforms: {
			to: settings?.transforms?.to || [],
			from: [
				...( settings?.transforms?.from || [] ),
				{
					type: 'enter',
					regExp: /^(AQL|aql)$/,
					transform: () => {
						return createBlock(
							'core/query',
							{
								namespace: 'advanced-query-loop',
							},
							[]
						);
					},
				},
			],
		},
	};
}

addFilter(
	'blocks.registerBlockType',
	'aql/add-transforms/query-block',
	addAQLTransforms
);
