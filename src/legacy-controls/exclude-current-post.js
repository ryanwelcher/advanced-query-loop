/**
 * Legacy Exclude Current Post control.
 *
 * Core's Query Loop block ships its own Exclude current toggle
 * (`query.excludeCurrent`) as of WordPress 7.1. On sites without it this fill
 * keeps AQL's original toggle available inside the "AQL: Extensions" panel.
 * It is gated on the block attribute rather than a version number so
 * Gutenberg-plugin sites with the compat shim also count as supported.
 *
 * Where core does have support, the toggle still renders for blocks that keep
 * the legacy `exclude_current` key because it can't be migrated, so the setting
 * can still be seen and turned off.
 */

/**
 * WordPress dependencies
 */
import { registerPlugin } from '@wordpress/plugins';

/**
 * Internal dependencies
 */
import AQLLegacyControls from '../slots/aql-legacy-controls';
import { ExcludeCurrentPostToggle } from '../components/post-exclude-controls';
import {
	hasLegacyExcludeCurrent,
	useHasCoreExcludeCurrent,
} from '../hooks/useCoreExcludeCurrent';

const LegacyExcludeCurrentPostFill = () => {
	const hasCoreExcludeCurrent = useHasCoreExcludeCurrent();
	return (
		<AQLLegacyControls>
			{ ( props ) =>
				! hasCoreExcludeCurrent ||
				hasLegacyExcludeCurrent( props.attributes.query ) ? (
					<ExcludeCurrentPostToggle { ...props } />
				) : null
			}
		</AQLLegacyControls>
	);
};

registerPlugin( 'aql-legacy-exclude-current-post', {
	render: LegacyExcludeCurrentPostFill,
} );
