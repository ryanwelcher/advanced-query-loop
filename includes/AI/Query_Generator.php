<?php
/**
 * Registers the AI query generation ability.
 *
 * @package AdvancedQueryLoop
 */

namespace AdvancedQueryLoop\AI;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Registers and executes the `aql/generate-query` ability.
 *
 * The ability turns a plain-language description into Query Loop block
 * attributes. It is registered only when the Abilities API is present, and
 * only executes when an AI provider connector has been configured.
 */
class Query_Generator {

	/**
	 * The ability category slug.
	 */
	const CATEGORY = 'advanced-query-loop';

	/**
	 * The ability name.
	 */
	const ABILITY = 'aql/generate-query';

	/**
	 * The capability required to generate a query.
	 *
	 * Inference is billed per call, so this is gated rather than public.
	 */
	const CAPABILITY = 'edit_posts';

	/**
	 * Registers the ability category.
	 *
	 * Hooked to `wp_abilities_api_categories_init`. Categories must exist
	 * before any ability referencing them is registered.
	 */
	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		\wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Advanced Query Loop', 'advanced-query-loop' ),
				'description' => __( 'Abilities for building Advanced Query Loop queries.', 'advanced-query-loop' ),
			)
		);
	}

	/**
	 * Registers the ability.
	 *
	 * Hooked to `wp_abilities_api_init`.
	 */
	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		\wp_register_ability(
			self::ABILITY,
			array(
				'label'               => __( 'Generate query', 'advanced-query-loop' ),
				// Consumed by the model to decide when to call this ability.
				'description'         => __( 'Converts a plain-language description of a set of posts into Advanced Query Loop block attributes. Use when a user describes which posts they want listed, such as "the five most recent posts".', 'advanced-query-loop' ),
				'category'            => self::CATEGORY,
				'input_schema'        => self::get_input_schema(),
				'output_schema'       => self::get_output_schema(),
				'execute_callback'    => array( __CLASS__, 'execute' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(

						/*
						 * `readonly => false` is deliberate, and yields POST.
						 *
						 * The REST run controller derives the HTTP method from
						 * these annotations and rejects a mismatch with a 405:
						 * readonly => GET, destructive + idempotent => DELETE,
						 * everything else => POST. Under GET the input travels
						 * in an `input` query parameter, which a free-text
						 * prompt would overflow.
						 *
						 * It is also honest: this ability makes an external
						 * network call and costs money. `destructive => false`
						 * keeps it out of DELETE.
						 */
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);
	}

	/**
	 * The input schema.
	 *
	 * @return array<string, mixed> JSON Schema definition.
	 */
	private static function get_input_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'A description of the posts to query for.', 'advanced-query-loop' ),
			'properties'           => array(
				'prompt' => array(
					'type'        => 'string',
					'description' => __( 'A plain-language description of the query, e.g. "the five most recent posts".', 'advanced-query-loop' ),
					'minLength'   => 1,
					'maxLength'   => 1000,
					'required'    => true,
				),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * The output schema.
	 *
	 * Phase 1 covers only the core `core/query` attributes. This is
	 * deliberately narrow: it proves the round trip before the full AQL
	 * attribute surface is modelled.
	 *
	 * @return array<string, mixed> JSON Schema definition.
	 */
	private static function get_output_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'Query Loop block attributes.', 'advanced-query-loop' ),
			'properties'           => array(
				'postType' => array(
					'type'        => 'string',
					'description' => __( 'The post type slug to query.', 'advanced-query-loop' ),
				),
				'perPage'  => array(
					'type'        => 'integer',
					'description' => __( 'How many posts to show per page.', 'advanced-query-loop' ),
					'minimum'     => 1,
					'maximum'     => 100,
				),
				'order'    => array(
					'type'        => 'string',
					'description' => __( 'Sort direction.', 'advanced-query-loop' ),
					'enum'        => array( 'asc', 'desc' ),
				),
				'orderBy'  => array(
					'type'        => 'string',
					'description' => __( 'The field to sort by.', 'advanced-query-loop' ),
					'enum'        => array( 'date', 'modified', 'title', 'menu_order', 'rand', 'ID' ),
				),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * The output schema as sent to the AI provider.
	 *
	 * Providers enforce a narrower JSON Schema dialect than WordPress does for
	 * structured output. Anthropic, for one, rejects `minimum`/`maximum` on
	 * integer properties outright with a 400. The numeric bounds therefore live
	 * only in the WordPress-side schema and in `sanitize_attributes()`, which is
	 * what actually enforces them.
	 *
	 * @return array<string, mixed> JSON Schema definition.
	 */
	private static function get_response_schema(): array {
		$schema = self::get_output_schema();

		unset(
			$schema['properties']['perPage']['minimum'],
			$schema['properties']['perPage']['maximum']
		);

		return $schema;
	}

	/**
	 * Checks whether the current user may generate a query.
	 *
	 * @return bool True if the user can generate a query.
	 */
	public static function check_permission(): bool {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Generates block attributes from a prompt.
	 *
	 * @param array<string, mixed> $input The validated input.
	 *
	 * @return array<string, mixed>|\WP_Error Block attributes, or an error.
	 */
	public static function execute( $input ) {
		if ( ! is_available() ) {
			return new \WP_Error(
				'aql_ai_unavailable',
				__( 'AI query generation is unavailable. Configure an AI provider under Settings → Connectors.', 'advanced-query-loop' ),
				array( 'status' => 503 )
			);
		}

		$prompt = is_array( $input ) ? ( $input['prompt'] ?? '' ) : '';
		if ( ! is_string( $prompt ) || '' === trim( $prompt ) ) {
			return new \WP_Error(
				'aql_ai_empty_prompt',
				__( 'Describe the query you want to build.', 'advanced-query-loop' ),
				array( 'status' => 400 )
			);
		}

		$result = \wp_ai_client_prompt( $prompt )
			->using_system_instruction( self::get_system_instruction() )
			->as_json_response( self::get_response_schema() )
			->generate_text();

		if ( is_wp_error( $result ) ) {
			return new \WP_Error(
				'aql_ai_generation_failed',
				__( 'The AI provider could not generate a query. Try rephrasing your description.', 'advanced-query-loop' ),
				array(
					'status'   => 502,
					'provider' => $result->get_error_message(),
				)
			);
		}

		$attributes = json_decode( $result, true );
		if ( ! is_array( $attributes ) ) {
			return new \WP_Error(
				'aql_ai_invalid_response',
				__( 'The AI provider returned a response that could not be understood.', 'advanced-query-loop' ),
				array( 'status' => 502 )
			);
		}

		return self::sanitize_attributes( $attributes );
	}

	/**
	 * Filters generated attributes down to known, valid values.
	 *
	 * The output schema is the only validation in the stack, so anything the
	 * model invents that is not recognised here is dropped rather than passed
	 * through to the block.
	 *
	 * @param array<string, mixed> $attributes The decoded model response.
	 *
	 * @return array<string, mixed> The sanitized attributes.
	 */
	private static function sanitize_attributes( array $attributes ): array {
		$clean      = array();
		$properties = self::get_output_schema()['properties'];

		if ( isset( $attributes['postType'] ) && post_type_exists( (string) $attributes['postType'] ) ) {
			$clean['postType'] = (string) $attributes['postType'];
		}

		if ( isset( $attributes['perPage'] ) && is_numeric( $attributes['perPage'] ) ) {
			$per_page = (int) $attributes['perPage'];
			if ( $per_page >= 1 && $per_page <= 100 ) {
				$clean['perPage'] = $per_page;
			}
		}

		foreach ( array( 'order', 'orderBy' ) as $key ) {
			if ( isset( $attributes[ $key ] ) && in_array( $attributes[ $key ], $properties[ $key ]['enum'], true ) ) {
				$clean[ $key ] = $attributes[ $key ];
			}
		}

		return $clean;
	}

	/**
	 * Builds the system instruction sent with every prompt.
	 *
	 * @return string The system instruction.
	 */
	private static function get_system_instruction(): string {
		$post_types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'names'
		);

		return sprintf(
			/* translators: %s: Comma-separated list of post type slugs. */
			__( 'You configure a WordPress Query Loop block. Convert the user\'s description into block attributes. Available post types: %s. Default to the "post" post type and newest-first ordering unless the description says otherwise. Only include attributes the description actually implies. Respond with JSON only.', 'advanced-query-loop' ),
			implode( ', ', $post_types )
		);
	}
}
