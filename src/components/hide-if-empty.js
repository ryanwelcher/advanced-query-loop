/**
 * WordPress dependencies
 */
import { ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export const HideIfEmptyToggle = ( { attributes, setAttributes } ) => {
	const { query: { hide_if_empty: HideIfEmpty } = {} } = attributes;
	return (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ __( 'Hide block if empty', 'advanced-query-loop' ) }
			help={ __(
				'If the query has no results, hide the entire block, including its wrapper and all inner blocks.',
				'advanced-query-loop'
			) }
			checked={ !! HideIfEmpty }
			onChange={ () =>
				setAttributes( {
					query: {
						...attributes.query,
						hide_if_empty: ! HideIfEmpty,
					},
				} )
			}
		/>
	);
};
