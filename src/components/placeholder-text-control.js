/**
 * WordPress dependencies
 */
import {
	Button,
	Dropdown,
	NavigableMenu,
	SearchControl,
	TextControl,
} from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import usePlaceholders from '../hooks/usePlaceholders';
import { groupPlaceholders } from '../utils/placeholder-groups';

/**
 * The least space, in pixels, the picker needs below its button. With less
 * than this it opens on whichever side has more room.
 */
const MIN_SPACE_BELOW = 320;

/**
 * A searchable, grouped list of placeholders. The focused or hovered one's
 * description shows at the bottom, and the search matches descriptions too.
 *
 * @param {Object}   props
 * @param {Function} props.onSelect Called with the chosen placeholder's name.
 */
const PlaceholderPicker = ( { onSelect } ) => {
	const [ search, setSearch ] = useState( '' );
	const [ activeName, setActiveName ] = useState( null );
	const groupsRef = useRef();
	const term = search.trim().toLowerCase();
	const matches = usePlaceholders().filter( ( { label, description } ) =>
		`${ label } ${ description ?? '' }`.toLowerCase().includes( term )
	);
	const active = matches.find( ( { name } ) => name === activeName );

	let status = '';
	if ( ! matches.length ) {
		status = __( 'No matching values.', 'advanced-query-loop' );
	} else if ( term ) {
		status = sprintf(
			/* translators: %d: number of matching values */
			_n(
				'%d matching value.',
				'%d matching values.',
				matches.length,
				'advanced-query-loop'
			),
			matches.length
		);
	}

	return (
		<div className="aql-placeholder-picker">
			<SearchControl
				__nextHasNoMarginBottom
				label={ __( 'Search dynamic values', 'advanced-query-loop' ) }
				placeholder={ __( 'Search', 'advanced-query-loop' ) }
				value={ search }
				onChange={ setSearch }
				onKeyDown={ ( event ) => {
					if ( event.key === 'ArrowDown' ) {
						event.preventDefault();
						groupsRef.current?.querySelector( 'button' )?.focus();
					}
				} }
			/>
			{ /* Not speak(): its live regions are hidden while a modal is open. */ }
			<p
				role="status"
				className={
					matches.length
						? 'screen-reader-text'
						: 'aql-placeholder-picker__empty'
				}
			>
				{ status }
			</p>
			<NavigableMenu
				ref={ groupsRef }
				role="presentation"
				className="aql-placeholder-picker__groups"
			>
				{ groupPlaceholders( matches ).map(
					( { key, label: groupLabel, items } ) => (
						<div key={ key }>
							<div
								className="aql-placeholder-picker__heading"
								aria-hidden="true"
							>
								{ groupLabel }
							</div>
							{ /* Safari drops list semantics without bullets. */ }
							{ /* eslint-disable-next-line jsx-a11y/no-redundant-roles */ }
							<ul
								role="list"
								className="aql-placeholder-picker__list"
								aria-label={ groupLabel }
							>
								{ items.map(
									( { name, label, description } ) => (
										<li key={ name }>
											<Button
												size="compact"
												description={ description }
												onFocus={ ( {
													currentTarget,
												} ) => {
													setActiveName( name );
													// Scroll clear of the sticky description.
													currentTarget.scrollIntoView(
														{ block: 'nearest' }
													);
												} }
												onMouseEnter={ () =>
													setActiveName( name )
												}
												onClick={ () =>
													onSelect( name )
												}
											>
												{ label }
											</Button>
										</li>
									)
								) }
							</ul>
						</div>
					)
				) }
			</NavigableMenu>
			{ /* Each button already carries its description for screen readers. */ }
			<div
				className="aql-placeholder-picker__description"
				aria-hidden="true"
			>
				{ active?.description ??
					__(
						'Hover or focus a value to see what it does.',
						'advanced-query-loop'
					) }
			</div>
		</div>
	);
};

/**
 * A text input with an "Insert dynamic value" menu that appends the chosen
 * placeholder's {aql:name} token to the value. The value is stored as typed,
 * so commas (e.g. for IN or BETWEEN compares) are preserved. Any control —
 * including third-party SlotFill controls — can use this to become
 * placeholder-aware.
 *
 * @param {Object}   props
 * @param {string}   props.label    Field label.
 * @param {string}   props.value    Current value.
 * @param {Function} props.onChange Change handler receiving the new value.
 * @param {string}   props.help     Optional help text.
 */
export const PlaceholderTextControl = ( { label, value, onChange, help } ) => {
	const [ placement, setPlacement ] = useState( 'bottom-start' );

	return (
		<div className="aql-placeholder-text-control">
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ label }
				value={ value ?? '' }
				onChange={ onChange }
				help={ help }
			/>
			<Dropdown
				popoverProps={ {
					role: 'dialog',
					'aria-label': __(
						'Insert dynamic value',
						'advanced-query-loop'
					),
					// The side is picked on open and kept, so the picker
					// doesn't switch sides as filtering changes its height.
					placement,
					flip: false,
				} }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						variant="link"
						aria-haspopup="dialog"
						aria-expanded={ isOpen }
						onClick={ ( { currentTarget } ) => {
							const { top, bottom } =
								currentTarget.getBoundingClientRect();
							const below = window.innerHeight - bottom;
							setPlacement(
								below < MIN_SPACE_BELOW && top > below
									? 'top-start'
									: 'bottom-start'
							);
							onToggle();
						} }
					>
						{ __( 'Insert dynamic value', 'advanced-query-loop' ) }
					</Button>
				) }
				renderContent={ ( { onClose } ) => (
					<PlaceholderPicker
						onSelect={ ( name ) => {
							onChange( `${ value ?? '' }{aql:${ name }}` );
							onClose();
						} }
					/>
				) }
			/>
		</div>
	);
};
