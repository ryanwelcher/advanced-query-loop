<?php
/**
 * Bootstrap and runtime feature gate for AI query generation.
 *
 * The plugin supports WordPress 6.2+. The AI feature requires the Abilities
 * API (6.9+), the AI Client (7.0+), and a configured AI provider connector, so
 * everything here is gated at runtime rather than by the plugin header.
 *
 * @package AdvancedQueryLoop/AI
 */

namespace AdvancedQueryLoop\AI;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

// Bail on unit tests.
if ( ! function_exists( 'add_action' ) ) {
	return;
}

/**
 * Determines whether an AI provider connector has usable credentials.
 *
 * "Configured" here means a credential is present via one of the sources core
 * resolves — environment variable, then constant, then option — which is the
 * signal core's own `_wp_connectors_pass_default_keys_to_ai_client()` relies on
 * to decide whether to hand a key to the AI client.
 *
 * It deliberately does **not** use the AI client's provider registry
 * (`hasProvider()` / `isProviderConfigured()`). Providers are only registered
 * into that registry lazily, when an inference call is built, so at
 * enqueue time the registry is empty and those checks return false even for a
 * fully configured, working provider. Core's own connector `isConnected` flag
 * has the same limitation and is meaningful only on the Connectors screen.
 *
 * Where core's key-source resolver is available it is called directly; the
 * inline resolution is a fallback for the (private) function being renamed.
 *
 * @return bool True if at least one AI provider is configured.
 */
function has_configured_connector(): bool {
	if ( ! function_exists( 'wp_get_connectors' ) ) {
		return false;
	}

	foreach ( \wp_get_connectors() as $connector ) {
		if ( 'ai_provider' !== ( $connector['type'] ?? '' ) ) {
			continue;
		}

		$auth = $connector['authentication'] ?? array();

		// A provider that needs no credentials is usable as-is.
		if ( 'none' === ( $auth['method'] ?? '' ) ) {
			return true;
		}

		$setting_name  = $auth['setting_name'] ?? '';
		$env_var_name  = $auth['env_var_name'] ?? '';
		$constant_name = $auth['constant_name'] ?? '';

		// Prefer core's own resolver so this stays identical to core.
		if ( function_exists( '_wp_connectors_get_api_key_source' ) ) {
			if ( 'none' !== \_wp_connectors_get_api_key_source( $setting_name, $env_var_name, $constant_name ) ) {
				return true;
			}
			continue;
		}

		// Fallback: replicate core's env -> constant -> option resolution.
		if ( '' !== $env_var_name ) {
			$env_value = getenv( $env_var_name );
			if ( false !== $env_value && '' !== $env_value ) {
				return true;
			}
		}

		if ( '' !== $constant_name && defined( $constant_name ) ) {
			$constant_value = constant( $constant_name );
			if ( is_string( $constant_value ) && '' !== $constant_value ) {
				return true;
			}
		}

		if ( '' !== $setting_name && '' !== get_option( $setting_name, '' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Determines whether this site has the AI platform at all.
 *
 * This is the structural gate: below WordPress 7.0, or where the site has
 * switched AI off, nothing about this feature can work and no interface for it
 * is meaningful. It decides whether the editor script is enqueued.
 *
 * Deliberately does *not* consider connector state. Whether a provider is
 * configured is a UI concern, resolved in JavaScript, so that toggling a
 * connector does not change which scripts a page enqueues.
 *
 * @return bool True if the AI platform is present.
 */
function has_platform(): bool {
	if ( ! function_exists( 'wp_ai_client_prompt' ) || ! function_exists( 'wp_supports_ai' ) ) {
		return false;
	}

	if ( ! function_exists( 'wp_register_ability' ) ) {
		return false;
	}

	return \wp_supports_ai();
}

/**
 * Determines whether AI query generation can actually run.
 *
 * @return bool True if the feature is available.
 */
function is_available(): bool {
	return has_platform() && has_configured_connector();
}

/*
 * Abilities register regardless of connector state so that the REST route
 * reports a configuration problem rather than a missing ability. The
 * `function_exists` guards keep this inert below WordPress 6.9.
 */
\add_action( 'wp_abilities_api_categories_init', __NAMESPACE__ . '\\Query_Generator::register_category' );
\add_action( 'wp_abilities_api_init', __NAMESPACE__ . '\\Query_Generator::register' );
\add_action( 'wp_abilities_api_init', __NAMESPACE__ . '\\Site_Descriptor::register' );
