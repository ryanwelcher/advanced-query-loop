/* eslint-disable @wordpress/no-unsafe-wp-apis */
/**
 * WordPress dependencies
 */
import { registerPlugin } from '@wordpress/plugins';
import { PluginSidebar } from '@wordpress/editor';
import { useState } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { createBlock } from '@wordpress/blocks';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Notice,
	TextareaControl,
	ExternalLink,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { AQL } from '../constants';
import AQLIcon from '../components/icons';

/**
 * The ability's REST run route.
 *
 * The Abilities API derives the HTTP method from the ability's annotations and
 * returns a 405 on a mismatch. `aql/generate-query` is annotated
 * `readonly: false`, so it must be called with POST and its input sent in the
 * JSON body.
 */
const GENERATE_QUERY_ROUTE =
	'/wp-abilities/v1/abilities/aql/generate-query/run';

/**
 * The sidebar's registered name.
 *
 * @type {string}
 */
const SIDEBAR_NAME = 'aql-ai-query-generator';

/**
 * Query defaults for a block created by this panel.
 *
 * `inherit` is false because core/query defaults it to true, under which a
 * generated postType or perPage would be silently ignored.
 */
const DEFAULT_QUERY = {
	perPage: 5,
	pages: 0,
	offset: 0,
	postType: 'post',
	order: 'desc',
	orderBy: 'date',
	author: '',
	search: '',
	exclude: [],
	sticky: '',
	inherit: false,
	taxQuery: null,
	parents: [],
};

/**
 * Determines whether a block is an Advanced Query Loop block.
 *
 * @param {Object} block A block object.
 * @return {boolean} True if the block is an AQL block.
 */
const isAQLBlock = ( block ) =>
	block?.name === 'core/query' && block?.attributes?.namespace === AQL;

/**
 * Builds the inner blocks for a newly inserted query.
 *
 * Without these, the block renders as an empty pattern picker.
 *
 * @return {Object[]} The inner blocks.
 */
const createInnerBlocks = () => [
	createBlock( 'core/post-template', {}, [
		createBlock( 'core/post-title', { isLink: true } ),
		createBlock( 'core/post-date' ),
	] ),
];

/**
 * Explains that an AI provider still needs connecting.
 *
 * Only links to the Connectors screen when the user can actually use it;
 * it requires `manage_options`, which an author or editor will not have.
 *
 * @return {Element} The notice.
 */
const NeedsConnector = () => {
	const settingsUrl = window?.aqlAI?.settingsUrl;

	return (
		<VStack spacing={ 3 }>
			<p>
				{ __(
					'Generate Advanced Query Loop settings by describing the posts you want, in your own words.',
					'advanced-query-loop'
				) }
			</p>
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'This needs an AI provider to be connected first.',
					'advanced-query-loop'
				) }
			</Notice>
			{ settingsUrl ? (
				<ExternalLink href={ settingsUrl }>
					{ __( 'Connect a provider', 'advanced-query-loop' ) }
				</ExternalLink>
			) : (
				<p>
					{ __(
						'Ask a site administrator to connect one under Settings → Connectors.',
						'advanced-query-loop'
					) }
				</p>
			) }
		</VStack>
	);
};

/**
 * A sidebar that turns a description into an Advanced Query Loop block.
 *
 * The panel is document-level rather than block-level: it updates the AQL block
 * containing the current selection, or inserts a new one when there isn't one.
 *
 * @return {Element} The sidebar.
 */
const AIQueryGeneratorSidebar = () => {
	const [ prompt, setPrompt ] = useState( '' );
	const [ isGenerating, setIsGenerating ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ notice, setNotice ] = useState( null );

	// The AQL block containing the selection, walking up from the selected block.
	const targetClientId = useSelect( ( select ) => {
		const { getSelectedBlockClientId, getBlockParents, getBlock } =
			select( blockEditorStore );

		const selectedClientId = getSelectedBlockClientId();
		if ( ! selectedClientId ) {
			return null;
		}

		const candidates = [
			selectedClientId,
			...getBlockParents( selectedClientId ).reverse(),
		];

		return (
			candidates.find( ( clientId ) =>
				isAQLBlock( getBlock( clientId ) )
			) ?? null
		);
	}, [] );

	const { updateBlockAttributes, insertBlock } =
		useDispatch( blockEditorStore );
	const { getBlock } = useSelect( blockEditorStore );

	/*
	 * PHP only enqueues this script where the AI platform exists, so the
	 * remaining question is whether a provider is connected. `window.aqlAI` is
	 * printed by an inline script attached to this handle with position
	 * `before`, so it always exists by the time this runs.
	 */
	const hasConnector = !! window?.aqlAI?.hasConnector;

	const generate = async () => {
		setIsGenerating( true );
		setError( null );
		setNotice( null );

		try {
			const generated = await apiFetch( {
				path: GENERATE_QUERY_ROUTE,
				method: 'POST',
				data: { input: { prompt } },
			} );

			if ( ! generated || ! Object.keys( generated ).length ) {
				setError(
					__(
						'No query settings could be determined from that description. Try being more specific.',
						'advanced-query-loop'
					)
				);
				return;
			}

			// Both paths are normal editor actions, so both are undoable.
			if ( targetClientId ) {
				const { query } = getBlock( targetClientId ).attributes;
				updateBlockAttributes( targetClientId, {
					query: { ...query, ...generated },
				} );
				setNotice(
					__(
						'Updated the selected Advanced Query Loop block.',
						'advanced-query-loop'
					)
				);
			} else {
				await insertBlock(
					createBlock(
						'core/query',
						{
							namespace: AQL,
							query: { ...DEFAULT_QUERY, ...generated },
						},
						createInnerBlocks()
					)
				);
				setNotice(
					__(
						'Added a new Advanced Query Loop block.',
						'advanced-query-loop'
					)
				);
			}

			setPrompt( '' );
		} catch ( requestError ) {
			setError(
				requestError?.message ??
					__(
						'Something went wrong generating the query.',
						'advanced-query-loop'
					)
			);
		} finally {
			setIsGenerating( false );
		}
	};

	return (
		<PluginSidebar
			name={ SIDEBAR_NAME }
			title={ __( 'Generate query with AI', 'advanced-query-loop' ) }
			icon={ AQLIcon }
		>
			<div style={ { padding: '16px' } }>
				{ ! hasConnector ? (
					<NeedsConnector />
				) : (
					<VStack spacing={ 4 }>
						<TextareaControl
							label={ __(
								'Describe your query',
								'advanced-query-loop'
							) }
							value={ prompt }
							onChange={ setPrompt }
							disabled={ isGenerating }
							rows={ 4 }
							placeholder={ __(
								'e.g. the five most recent posts',
								'advanced-query-loop'
							) }
							help={
								targetClientId
									? __(
											'Updates the selected Advanced Query Loop block.',
											'advanced-query-loop'
									  )
									: __(
											'Adds a new Advanced Query Loop block.',
											'advanced-query-loop'
									  )
							}
							__nextHasNoMarginBottom
						/>
						{ error && (
							<Notice status="error" isDismissible={ false }>
								{ error }
							</Notice>
						) }
						{ notice && (
							<Notice
								status="success"
								onRemove={ () => setNotice( null ) }
							>
								{ notice }
							</Notice>
						) }
						<Button
							variant="primary"
							onClick={ generate }
							isBusy={ isGenerating }
							disabled={ isGenerating || ! prompt.trim() }
							__next40pxDefaultSize
						>
							{ isGenerating
								? __( 'Generating…', 'advanced-query-loop' )
								: __( 'Generate', 'advanced-query-loop' ) }
						</Button>
					</VStack>
				) }
			</div>
		</PluginSidebar>
	);
};

registerPlugin( SIDEBAR_NAME, {
	render: AIQueryGeneratorSidebar,
} );
