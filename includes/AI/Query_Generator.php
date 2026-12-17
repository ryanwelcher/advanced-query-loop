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
	 * Maximum number of model turns in the tool-calling loop.
	 *
	 * Each iteration is one inference call. The model may spend a turn calling
	 * `describe-site` before it produces the final attributes, so the ceiling
	 * has to allow for tool turns while still guaranteeing termination — a
	 * runaway loop would bill inference on every pass.
	 */
	const MAX_ITERATIONS = 5;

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
				'postType'  => array(
					'type'        => 'string',
					'description' => __( 'The post type slug to query.', 'advanced-query-loop' ),
				),
				'perPage'   => array(
					'type'        => 'integer',
					'description' => __( 'How many posts to show per page.', 'advanced-query-loop' ),
					'minimum'     => 1,
					'maximum'     => 100,
				),
				'order'     => array(
					'type'        => 'string',
					'description' => __( 'Sort direction.', 'advanced-query-loop' ),
					'enum'        => array( 'asc', 'desc' ),
				),
				'orderBy'   => array(
					'type'        => 'string',
					'description' => __( 'The field to sort by.', 'advanced-query-loop' ),
					'enum'        => array( 'date', 'modified', 'title', 'menu_order', 'rand', 'ID' ),
				),
				'tax_query' => array(
					'type'                 => 'object',
					'description'          => __( 'Filter posts by taxonomy terms. Use exact taxonomy slugs and term names from the describe-site tool — never invent them.', 'advanced-query-loop' ),
					'properties'           => array(
						'relation' => array(
							'type'        => 'string',
							'description' => __( 'How to combine multiple filters. Only meaningful with more than one filter.', 'advanced-query-loop' ),
							'enum'        => array( 'AND', 'OR' ),
						),
						'queries'  => array(
							'type'        => 'array',
							'description' => __( 'The taxonomy filters to apply.', 'advanced-query-loop' ),
							'items'       => array(
								'type'                 => 'object',
								'properties'           => array(
									'taxonomy'         => array(
										'type'        => 'string',
										'description' => __( 'The taxonomy slug, e.g. "category".', 'advanced-query-loop' ),
									),
									'terms'            => array(
										'type'        => 'array',
										'description' => __( 'The exact term names to match.', 'advanced-query-loop' ),
										'items'       => array( 'type' => 'string' ),
									),
									'operator'         => array(
										'type'        => 'string',
										'description' => __( 'Whether to include or exclude the terms.', 'advanced-query-loop' ),
										'enum'        => array( 'IN', 'NOT IN', 'AND' ),
									),
									'include_children' => array(
										'type'        => 'boolean',
										'description' => __( 'Whether to also match child terms.', 'advanced-query-loop' ),
									),
								),
								'required'             => array( 'taxonomy', 'terms' ),
								'additionalProperties' => false,
							),
						),
					),
					'required'             => array( 'queries' ),
					'additionalProperties' => false,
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

		return self::run_tool_loop( $prompt );
	}

	/**
	 * Runs the model against the prompt, letting it call `describe-site`.
	 *
	 * Core provides the loop's building blocks but not the loop itself:
	 * `using_abilities()` advertises the tool to the model, and
	 * `WP_AI_Client_Ability_Function_Resolver` executes a call and packages the
	 * result as a message. This method drives them — regenerate, execute any
	 * tool calls, feed the results back, repeat — until the model returns final
	 * attributes or the iteration ceiling is hit.
	 *
	 * The entire conversation lives in `$history`, replayed on every turn via
	 * `with_history()`. It is seeded with the user's prompt as the first message
	 * — the conversation must begin with a user-role message, and the provider
	 * rejects a request whose first message is the model's (which is what a
	 * later turn would start with if only the tool exchange were replayed).
	 *
	 * @param string $prompt The user's plain-language description.
	 *
	 * @return array<string, mixed>|\WP_Error Block attributes, or an error.
	 */
	private static function run_tool_loop( string $prompt ) {
		$resolver = new \WP_AI_Client_Ability_Function_Resolver( Site_Descriptor::ABILITY );
		$history  = array(
			new \WordPress\AiClient\Messages\DTO\UserMessage(
				array( new \WordPress\AiClient\Messages\DTO\MessagePart( $prompt ) )
			),
		);

		for ( $iteration = 0; $iteration < self::MAX_ITERATIONS; $iteration++ ) {
			$result = \wp_ai_client_prompt()
				->using_system_instruction( self::get_system_instruction() )
				->using_abilities( Site_Descriptor::ABILITY )
				->as_json_response( self::get_response_schema() )
				->with_history( ...$history )
				->generate_text_result();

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

			$message   = $result->toMessage();
			$history[] = $message;

			// The model called a tool: run it, hand back the result, loop again.
			if ( $resolver->has_ability_calls( $message ) ) {
				$history[] = $resolver->execute_abilities( $message );
				continue;
			}

			// No tool call: this turn is the final answer.
			$attributes = json_decode( $result->toText(), true );
			if ( ! is_array( $attributes ) ) {
				return new \WP_Error(
					'aql_ai_invalid_response',
					__( 'The AI provider returned a response that could not be understood.', 'advanced-query-loop' ),
					array( 'status' => 502 )
				);
			}

			return self::sanitize_attributes( $attributes );
		}

		// The loop exhausted its turns without the model settling on a query.
		return new \WP_Error(
			'aql_ai_no_result',
			__( 'The AI provider kept gathering information without producing a query. Try a more specific description.', 'advanced-query-loop' ),
			array( 'status' => 502 )
		);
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
	 * @return array<string, mixed>|\WP_Error The sanitized attributes, or an
	 *                                        error when a value cannot be
	 *                                        resolved (e.g. an unknown term).
	 */
	private static function sanitize_attributes( array $attributes ) {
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

		if ( isset( $attributes['tax_query'] ) && is_array( $attributes['tax_query'] ) ) {
			$tax_query = self::sanitize_tax_query( $attributes['tax_query'] );
			if ( is_wp_error( $tax_query ) ) {
				return $tax_query;
			}
			if ( ! empty( $tax_query ) ) {
				$clean['tax_query'] = $tax_query;
			}
		}

		return $clean;
	}

	/**
	 * Validates and normalises a generated taxonomy query.
	 *
	 * The AQL `tax_query` stores term *names*, which the `Tax_Query` trait
	 * resolves at query time via `get_term_by( 'name', ... )` and — crucially —
	 * **silently drops** any name that does not resolve. That silent drop is the
	 * exact failure this feature exists to prevent, so an unresolvable term is
	 * rejected here with an explicit error instead of producing an empty query.
	 *
	 * Each sub-query is given a uuid `id` so the existing builder UI can edit
	 * what the model generated; the model is never asked to invent one.
	 *
	 * @param array<string, mixed> $tax_query The generated taxonomy query.
	 *
	 * @return array<string, mixed>|\WP_Error The normalised query (empty when
	 *                                        there is nothing to apply), or an
	 *                                        error naming the unresolved term.
	 */
	private static function sanitize_tax_query( array $tax_query ) {
		if ( empty( $tax_query['queries'] ) || ! is_array( $tax_query['queries'] ) ) {
			return array();
		}

		$queries = array();
		foreach ( $tax_query['queries'] as $query ) {
			if ( ! is_array( $query ) || empty( $query['taxonomy'] ) || empty( $query['terms'] ) || ! is_array( $query['terms'] ) ) {
				continue;
			}

			$taxonomy = (string) $query['taxonomy'];
			if ( ! taxonomy_exists( $taxonomy ) ) {
				return new \WP_Error(
					'aql_ai_unknown_taxonomy',
					sprintf(
						/* translators: %s: taxonomy slug. */
						__( 'The taxonomy "%s" does not exist on this site.', 'advanced-query-loop' ),
						$taxonomy
					),
					array( 'status' => 400 )
				);
			}

			$terms = array();
			foreach ( $query['terms'] as $term ) {
				$term = (string) $term;
				if ( ! get_term_by( 'name', $term, $taxonomy ) ) {
					return new \WP_Error(
						'aql_ai_unknown_term',
						sprintf(
							/* translators: 1: term name, 2: taxonomy slug. */
							__( 'No "%2$s" term named "%1$s" exists on this site.', 'advanced-query-loop' ),
							$term,
							$taxonomy
						),
						array( 'status' => 400 )
					);
				}
				$terms[] = $term;
			}

			$operator = isset( $query['operator'] ) && in_array( $query['operator'], array( 'IN', 'NOT IN', 'AND' ), true )
				? $query['operator']
				: 'IN';

			$queries[] = array(
				'id'               => wp_generate_uuid4(),
				'taxonomy'         => $taxonomy,
				'terms'            => $terms,
				'operator'         => $operator,
				'include_children' => isset( $query['include_children'] ) ? (bool) $query['include_children'] : true,
			);
		}

		if ( empty( $queries ) ) {
			return array();
		}

		$relation = isset( $tax_query['relation'] ) && in_array( $tax_query['relation'], array( 'AND', 'OR' ), true )
			? $tax_query['relation']
			: 'OR';

		return array(
			'relation' => $relation,
			'queries'  => $queries,
		);
	}

	/**
	 * Builds the system instruction sent with every prompt.
	 *
	 * Site awareness now comes from the `describe-site` tool rather than being
	 * baked into this string, so there is a single source of site context. The
	 * instruction points the model at the tool instead of listing post types
	 * inline.
	 *
	 * @return string The system instruction.
	 */
	private static function get_system_instruction(): string {
		return __( 'You configure a WordPress Query Loop block. Convert the user\'s description into block attributes. When the description refers to specific post types, categories, tags, or custom fields, call the describe-site tool first and use the exact slugs and term names it returns — never guess them. Default to the "post" post type and newest-first ordering unless the description says otherwise. Only include attributes the description actually implies. Respond with JSON only.', 'advanced-query-loop' );
	}
}
