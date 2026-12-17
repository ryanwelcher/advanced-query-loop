<?php
/**
 * Handles enqueueing of assets for the plugin.
 *
 * @package AdvancedQueryLoop
 */

namespace AdvancedQueryLoop;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

// Bail on unit tests.
if ( ! function_exists( 'add_action' ) ) {
	return;
}

/**
 * Enqueue our variations.
*/
\add_action(
	'enqueue_block_editor_assets',
	function () {
		// Variations.
		$variations_assets_file = BUILD_DIR_PATH . 'variations.asset.php';

		if ( file_exists( $variations_assets_file ) ) {
			$assets = include $variations_assets_file;
			\wp_enqueue_script(
				'advanced-query-loop',
				BUILD_DIR_URL . 'variations.js',
				$assets['dependencies'],
				$assets['version'],
				true
			);
			// Allow for translation.
			wp_set_script_translations( 'advanced-query-loop', 'advanced-query-loop' );
			// Add inline script.
			wp_add_inline_script(
				'advanced-query-loop',
				'window.aql = window.aql || {}; window.aql.allowedControls = "' . implode( ',', Query_Params_Generator::get_allowed_controls() ) . '";'
			);
		}

		/*
		 * AI query generation.
		 *
		 * Enqueued only where the AI platform exists, so sites below
		 * WordPress 7.0 never download it. Whether a provider connector is
		 * configured is passed to the script rather than gating the enqueue:
		 * connector state then does not vary which scripts a page loads.
		 */
		if ( AI\has_platform() ) {
			$ai_assets_file = BUILD_DIR_PATH . 'ai-query-generator.asset.php';

			if ( file_exists( $ai_assets_file ) ) {
				$ai_assets = include $ai_assets_file;

				\wp_enqueue_script(
					'advanced-query-loop-ai',
					BUILD_DIR_URL . 'ai-query-generator.js',
					$ai_assets['dependencies'],
					$ai_assets['version'],
					true
				);
				wp_set_script_translations( 'advanced-query-loop-ai', 'advanced-query-loop' );

				/*
				 * Position `before` matters: the script reads this during
				 * render, and an `after` script would not exist yet if the
				 * gate were ever moved to module scope.
				 *
				 * The Connectors screen requires `manage_options`, so only
				 * offer the link to users who can actually use it.
				 */
				wp_add_inline_script(
					'advanced-query-loop-ai',
					'window.aqlAI = ' . wp_json_encode(
						array(
							'hasConnector' => AI\has_configured_connector(),
							'settingsUrl'  => current_user_can( 'manage_options' )
								? admin_url( 'options-connectors.php' )
								: null,
						)
					) . ';',
					'before'
				);
			}
		}
	}
);
