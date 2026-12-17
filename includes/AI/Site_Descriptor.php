<?php
/**
 * Registers the `aql/describe-site` ability.
 *
 * @package AdvancedQueryLoop
 */

namespace AdvancedQueryLoop\AI;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Describes the current site to the AI model.
 *
 * The ability returns the site's queryable post types, its taxonomies with a
 * sample of their terms, and the registered post meta keys. `generate-query`
 * exposes this to the model as a tool so it can name the site's *actual*
 * categories, post types, and meta keys rather than guessing — the single
 * worst silent-failure mode, since AQL drops unresolvable term names without a
 * warning.
 */
class Site_Descriptor {

	/**
	 * The ability name.
	 */
	const ABILITY = 'aql/describe-site';

	/**
	 * Maximum number of terms returned per taxonomy.
	 *
	 * A ceiling that keeps the payload — and the tokens spent describing it —
	 * bounded on large sites. When a taxonomy has more terms than this, the
	 * response flags the taxonomy as truncated so the model knows the list is
	 * partial. Sites with thousands of terms will need a lookup tool rather
	 * than a full dump; that is deferred (see the plan's open questions).
	 */
	const MAX_TERMS_PER_TAXONOMY = 100;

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
				'label'               => __( 'Describe site', 'advanced-query-loop' ),
				// Consumed by the model to decide when to call this ability.
				'description'         => __( 'Returns the site\'s available post types, taxonomies with their terms, and registered post meta keys. Call this before generating a query whenever the request refers to specific categories, tags, post types, or custom fields, so real names and slugs are used instead of guesses.', 'advanced-query-loop' ),
				'category'            => Query_Generator::CATEGORY,
				'input_schema'        => self::get_input_schema(),
				'output_schema'       => self::get_output_schema(),
				'execute_callback'    => array( __CLASS__, 'execute' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						// Genuinely read-only: returns data, writes nothing, and
						// the same call yields the same result. Yields GET.
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * The input schema.
	 *
	 * The ability takes no arguments — it describes the whole site. The schema
	 * is deliberately a bare object with **no** `properties` key: an empty
	 * `properties => array()` serialises to a JSON array (`[]`) rather than an
	 * object (`{}`), and providers that receive this schema as a tool
	 * declaration reject it (Anthropic: "input_schema.properties: Input should
	 * be an object"). Omitting it entirely sends `{"type":"object"}`, which is
	 * a valid no-argument tool schema.
	 *
	 * @return array<string, mixed> JSON Schema definition.
	 */
	private static function get_input_schema(): array {
		return array(
			'type'        => 'object',
			'description' => __( 'No input is required.', 'advanced-query-loop' ),
		);
	}

	/**
	 * The output schema.
	 *
	 * @return array<string, mixed> JSON Schema definition.
	 */
	private static function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'post_types' => array(
					'type'        => 'array',
					'description' => __( 'Post types that can be queried.', 'advanced-query-loop' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'slug'  => array( 'type' => 'string' ),
							'label' => array( 'type' => 'string' ),
						),
					),
				),
				'taxonomies' => array(
					'type'        => 'array',
					'description' => __( 'Taxonomies with a sample of their terms.', 'advanced-query-loop' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'slug'            => array( 'type' => 'string' ),
							'label'           => array( 'type' => 'string' ),
							'post_types'      => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'terms'           => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'name' => array( 'type' => 'string' ),
										'slug' => array( 'type' => 'string' ),
									),
								),
							),
							'terms_truncated' => array(
								'type'        => 'boolean',
								'description' => __( 'True when the taxonomy has more terms than are listed here.', 'advanced-query-loop' ),
							),
						),
					),
				),
				'meta_keys'  => array(
					'type'        => 'array',
					'description' => __( 'Registered post meta keys available for meta queries.', 'advanced-query-loop' ),
					'items'       => array( 'type' => 'string' ),
				),
			),
		);
	}

	/**
	 * Checks whether the current user may describe the site.
	 *
	 * Matches `generate-query`: the site description is only meaningful to
	 * someone who can build a query, and it enumerates content structure.
	 *
	 * @return bool True if the user can describe the site.
	 */
	public static function check_permission(): bool {
		return current_user_can( Query_Generator::CAPABILITY );
	}

	/**
	 * Returns a description of the current site.
	 *
	 * @return array<string, mixed> The site description.
	 */
	public static function execute() {
		return array(
			'post_types' => self::get_post_types(),
			'taxonomies' => self::get_taxonomies(),
			'meta_keys'  => self::get_meta_keys(),
		);
	}

	/**
	 * Returns the queryable post types the current user may see.
	 *
	 * Restricted to public, UI-visible types the user can actually edit, so the
	 * description never leaks the existence of a post type the user has no
	 * access to.
	 *
	 * @return array<int, array<string, string>> Post type slug/label pairs.
	 */
	private static function get_post_types(): array {
		$objects = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);

		$post_types = array();
		foreach ( $objects as $object ) {
			$edit_cap = $object->cap->edit_posts ?? 'edit_posts';
			if ( ! current_user_can( $edit_cap ) ) {
				continue;
			}

			$post_types[] = array(
				'slug'  => $object->name,
				'label' => $object->labels->name ?? $object->name,
			);
		}

		return $post_types;
	}

	/**
	 * Returns the site's taxonomies, each with a bounded sample of terms.
	 *
	 * @return array<int, array<string, mixed>> Taxonomy descriptions.
	 */
	private static function get_taxonomies(): array {
		$objects = get_taxonomies(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);

		$taxonomies = array();
		foreach ( $objects as $object ) {
			// Fetch one more than the cap so we can detect truncation.
			$terms = get_terms(
				array(
					'taxonomy'   => $object->name,
					'hide_empty' => false,
					'number'     => self::MAX_TERMS_PER_TAXONOMY + 1,
				)
			);

			if ( is_wp_error( $terms ) ) {
				$terms = array();
			}

			$truncated = count( $terms ) > self::MAX_TERMS_PER_TAXONOMY;
			if ( $truncated ) {
				$terms = array_slice( $terms, 0, self::MAX_TERMS_PER_TAXONOMY );
			}

			$taxonomies[] = array(
				'slug'            => $object->name,
				'label'           => $object->labels->name ?? $object->name,
				'post_types'      => array_values( (array) $object->object_type ),
				'terms'           => array_map(
					static function ( $term ) {
						return array(
							'name' => $term->name,
							'slug' => $term->slug,
						);
					},
					$terms
				),
				'terms_truncated' => $truncated,
			);
		}

		return $taxonomies;
	}

	/**
	 * Returns the registered post meta keys across queryable post types.
	 *
	 * Only registered keys are reported — arbitrary, unregistered meta is not
	 * discoverable and would only invite the model to invent keys.
	 *
	 * @return array<int, string> Sorted, unique meta keys.
	 */
	private static function get_meta_keys(): array {
		$keys = array();

		// Meta registered against all posts, regardless of subtype.
		$keys = array_merge( $keys, array_keys( get_registered_meta_keys( 'post' ) ) );

		$post_types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'names'
		);
		foreach ( $post_types as $post_type ) {
			$keys = array_merge( $keys, array_keys( get_registered_meta_keys( 'post', $post_type ) ) );
		}

		$keys = array_values( array_unique( $keys ) );
		sort( $keys );

		return $keys;
	}
}
