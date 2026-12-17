/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Visual grouping of the built-in placeholders. Purely an editor concern:
 * placeholders not listed here (e.g. third-party ones) fall into "Other".
 */
const GROUPS = [
	{
		key: 'content',
		label: __( 'Content & users', 'advanced-query-loop' ),
		names: [
			'current_post_id',
			'current_post_parent_id',
			'author_id',
			'user_id',
			'current_term_id',
		],
	},
	{
		key: 'now',
		label: __( 'Current date & time', 'advanced-query-loop' ),
		names: [
			'current_date',
			'current_date_compact',
			'current_datetime',
			'current_time',
			'current_timestamp',
			'current_year',
			'current_month',
			'current_day',
			'current_hour',
			'current_week',
		],
	},
	{
		key: 'relative',
		label: __( 'Relative dates', 'advanced-query-loop' ),
		names: [
			'date_minus_1_month',
			'date_minus_3_months',
			'date_minus_6_months',
			'date_minus_12_months',
			'date_plus_1_month',
			'date_plus_3_months',
			'date_plus_6_months',
			'date_plus_12_months',
		],
	},
];

/**
 * Split placeholders into the display groups, in group order, dropping any
 * group that ends up empty and appending an "Other" group for the rest.
 *
 * @param {Array} placeholders Registered placeholders.
 * @return {Array} Groups of { key, label, items }.
 */
export const groupPlaceholders = ( placeholders ) => {
	const byName = new Map( placeholders.map( ( p ) => [ p.name, p ] ) );
	const grouped = GROUPS.map( ( { key, label, names } ) => ( {
		key,
		label,
		items: names.map( ( name ) => byName.get( name ) ).filter( Boolean ),
	} ) );
	const known = new Set( GROUPS.flatMap( ( { names } ) => names ) );
	const other = placeholders.filter( ( { name } ) => ! known.has( name ) );
	if ( other.length ) {
		grouped.push( {
			key: 'other',
			label: __( 'Other', 'advanced-query-loop' ),
			items: other,
		} );
	}
	return grouped.filter( ( { items } ) => items.length );
};
