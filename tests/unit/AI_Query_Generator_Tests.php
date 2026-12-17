<?php
/**
 * Tests for the aql/generate-query ability: the tool-calling loop and the
 * attribute sanitizer.
 */

namespace AdvancedQueryLoop\UnitTests;

use AdvancedQueryLoop\AI\Query_Generator;
use PHPUnit\Framework\TestCase;

/**
 * Test the generate-query loop and sanitizer.
 *
 * The AI-client doubles it drives (wp_ai_client_prompt,
 * WP_AI_Client_Ability_Function_Resolver, and the AQL_Test_* result classes)
 * live in the global namespace in tests/unit/bootstrap.php and read the model's
 * scripted turns from `$GLOBALS['aql_ai_turns']`.
 */
class AI_Query_Generator_Tests extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['aql_ai_turns']          = array();
		$GLOBALS['aql_ai_generate_calls'] = 0;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['aql_ai_turns'], $GLOBALS['aql_ai_generate_calls'] );
		parent::tearDown();
	}

	/**
	 * Invokes a private static method on the Query_Generator.
	 *
	 * @param string            $method Method name.
	 * @param array<int, mixed> $args   Arguments.
	 * @return mixed
	 */
	private function invoke_private( string $method, array $args = array() ) {
		$reflection = new \ReflectionMethod( Query_Generator::class, $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( null, $args );
	}

	public function test_loop_returns_final_attributes_after_a_tool_turn() {
		$GLOBALS['aql_ai_turns'] = array(
			array( 'tool' => true ),
			array( 'json' => '{"postType":"post","perPage":5}' ),
		);

		$result = $this->invoke_private( 'run_tool_loop', array( 'the five most recent posts' ) );

		$this->assertSame(
			array(
				'postType' => 'post',
				'perPage'  => 5,
			),
			$result
		);
		$this->assertSame( 2, $GLOBALS['aql_ai_generate_calls'] );
	}

	public function test_loop_terminates_at_the_iteration_ceiling() {
		// Every turn asks for a tool, so the model never settles.
		$GLOBALS['aql_ai_turns'] = array_fill( 0, Query_Generator::MAX_ITERATIONS + 3, array( 'tool' => true ) );

		$result = $this->invoke_private( 'run_tool_loop', array( 'never resolves' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'aql_ai_no_result', $result->get_error_code() );
		$this->assertSame( Query_Generator::MAX_ITERATIONS, $GLOBALS['aql_ai_generate_calls'] );
	}

	public function test_loop_reports_provider_errors() {
		// No scripted turns: the builder returns a WP_Error on first generate.
		$result = $this->invoke_private( 'run_tool_loop', array( 'anything' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'aql_ai_generation_failed', $result->get_error_code() );
		$this->assertSame( 1, $GLOBALS['aql_ai_generate_calls'] );
	}

	public function test_invalid_json_final_turn_is_reported() {
		$GLOBALS['aql_ai_turns'] = array( array( 'json' => 'not json at all' ) );

		$result = $this->invoke_private( 'run_tool_loop', array( 'anything' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'aql_ai_invalid_response', $result->get_error_code() );
	}

	public function test_tax_query_resolves_known_terms_and_injects_uuid() {
		$attributes = array(
			'tax_query' => array(
				'relation' => 'AND',
				'queries'  => array(
					array(
						'taxonomy' => 'category',
						'terms'    => array( 'News', 'Technology' ),
						'operator' => 'IN',
					),
				),
			),
		);

		$result = $this->invoke_private( 'sanitize_attributes', array( $attributes ) );

		$this->assertArrayHasKey( 'tax_query', $result );
		$this->assertSame( 'AND', $result['tax_query']['relation'] );
		$query = $result['tax_query']['queries'][0];

		// Names are preserved with their original casing (AQL resolves by name).
		$this->assertSame( array( 'News', 'Technology' ), $query['terms'] );
		$this->assertSame( 'category', $query['taxonomy'] );
		$this->assertSame( 'IN', $query['operator'] );
		$this->assertTrue( $query['include_children'] );
		$this->assertArrayHasKey( 'id', $query );
		$this->assertNotEmpty( $query['id'] );
	}

	public function test_tax_query_defaults_relation_and_operator() {
		$attributes = array(
			'tax_query' => array(
				'queries' => array(
					array(
						'taxonomy' => 'category',
						'terms'    => array( 'Sports' ),
					),
				),
			),
		);

		$result = $this->invoke_private( 'sanitize_attributes', array( $attributes ) );

		$this->assertSame( 'OR', $result['tax_query']['relation'] );
		$this->assertSame( 'IN', $result['tax_query']['queries'][0]['operator'] );
		$this->assertTrue( $result['tax_query']['queries'][0]['include_children'] );
	}

	public function test_unresolvable_term_produces_an_error_not_a_silent_drop() {
		$attributes = array(
			'tax_query' => array(
				'queries' => array(
					array(
						'taxonomy' => 'category',
						'terms'    => array( 'Nonexistent Category' ),
					),
				),
			),
		);

		$result = $this->invoke_private( 'sanitize_attributes', array( $attributes ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'aql_ai_unknown_term', $result->get_error_code() );
	}

	public function test_unknown_taxonomy_produces_an_error() {
		$attributes = array(
			'tax_query' => array(
				'queries' => array(
					array(
						'taxonomy' => 'no_such_taxonomy',
						'terms'    => array( 'Whatever' ),
					),
				),
			),
		);

		$result = $this->invoke_private( 'sanitize_attributes', array( $attributes ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'aql_ai_unknown_taxonomy', $result->get_error_code() );
	}
}
