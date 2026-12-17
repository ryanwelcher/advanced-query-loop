<?php
/**
 * Tests for the Query_Params_Generator class.
 */

namespace AdvancedQueryLoop\UnitTests;

use AdvancedQueryLoop\Query_Params_Generator;
use PHPUnit\Framework\TestCase;

/**
 * Test the generator class
 */
class Exclude_Current_Tests extends TestCase {

	/**
	 * Data provider for the empty array tests
	 *
	 * @return array
	 */
	public function data_returns_empty_array() {
		return array(
			array(
				// Default values.
				array(),
				// Custom data.
				array(),
			),
			array(
				// Default values.
				array(),
				// Custom data.
				array(
					'exclude_current' => '',
				),
			),
		);
	}

	/**
	 * All of these tests will return empty arrays
	 *
	 * @param array $default_data The params coming from the default block.
	 * @param array $custom_data  The params coming from AQL.
	 *
	 * @dataProvider data_returns_empty_array
	 */
	public function test_exclude_current_returns_empty( $default_data, $custom_data ) {

		$qpg = new Query_Params_Generator( $default_data, $custom_data );
		$qpg->process_all();

		// Empty arrays return empty.
		$this->assertEquals( [ 'is_aql' => true ], $qpg->get_query_args() );
	}


	/**
	 * Data provider for the empty array tests
	 *
	 * @return array
	 */
	public function data_basic_exclude_current() {
		return array(
			array(
				// Default values.
				array(),
				// Custom data.
				array( 'exclude_current' => '1' ),
			),
			array(
				// Default values.
				array(),
				// Custom data.
				array(
					'exclude_current' => 1,
				),
			),
		);
	}

	/**
	 * Test that basics of setting an ID
	 *
	 * @param array $default_data The params coming from the default block.
	 * @param array $custom_data  The params coming from AQL.
	 *
	 * @dataProvider data_basic_exclude_current
	 */
	public function test_basic_exclude_current( $default_data, $custom_data ) {
		$qpg = new Query_Params_Generator( $default_data, $custom_data );
		$qpg->process_all();

		$this->assertEquals(
			array(
				'post__not_in' => array( 1 ),
				'is_aql'       => true,
			),
			$qpg->get_query_args()
		);
	}


	/**
	 * Exclusions core already placed on the query must be kept.
	 */
	public function test_exclude_current_merges_with_default_post_not_in() {
		$default_data = array( 'post__not_in' => array( 99 ) );
		$custom_data  = array( 'exclude_current' => 10 );

		$qpg = new Query_Params_Generator( $default_data, $custom_data );
		$qpg->process_all();

		$this->assertEquals(
			array(
				'post__not_in' => array( 99, 10 ),
				'is_aql'       => true,
			),
			$qpg->get_query_args()
		);
	}

	/**
	 * Core's `excludeCurrent` may already have added the current post; it must not be duplicated.
	 */
	public function test_exclude_current_does_not_duplicate_default_id() {
		$default_data = array( 'post__not_in' => array( 10 ) );
		$custom_data  = array( 'exclude_current' => 10 );

		$qpg = new Query_Params_Generator( $default_data, $custom_data );
		$qpg->process_all();

		$this->assertEquals( array( 10 ), $qpg->get_query_args()['post__not_in'] );
	}

	/**
	 * When Exclude current post is set on a template, it receives a string of the template name.
	 */
	public function test_exclude_current_receives_a_string() {

		// We need to mock a global post object
		$GLOBALS['post'] = (object) array( 'ID' => '1337' );

		$default_data = array();
		$custom_data  = array( 'exclude_current' => 'twentytwentyfour//single' );

		$qpg = new Query_Params_Generator( $default_data, $custom_data );
		$qpg->process_all();

		$this->assertEquals(
			array(
				'post__not_in' => array( 1337 ),
				'is_aql'       => true,
			),
			$qpg->get_query_args()
		);
	}

	/**
	 * Data provider for the view tests.
	 *
	 * @return array
	 */
	public function data_exclude_current_by_view() {
		return array(
			'single post'                   => array( array(), 20, array( 20 ) ),
			'category archive'              => array( array( 'is_archive' ), 1, array() ),
			'date archive'                  => array( array( 'is_archive' ), 0, array() ),
			'search results'                => array( array( 'is_search' ), 0, array() ),
			'latest posts'                  => array( array( 'is_home', 'is_front_page' ), 0, array() ),
			'static posts page'             => array( array( 'is_home' ), 30, array( 30 ) ),
			'inside the loop of an archive' => array( array( 'is_archive', 'in_the_loop' ), 1, array( 1337 ) ),
		);
	}

	/**
	 * A listing has no current post, so neither its queried ID nor the first
	 * post in its results should be excluded.
	 *
	 * @param array $view       The conditional tags that are true.
	 * @param int   $queried_id The queried object ID.
	 * @param array $expected   The expected excluded IDs.
	 *
	 * @dataProvider data_exclude_current_by_view
	 */
	public function test_exclude_current_by_view( $view, $queried_id, $expected ) {
		$GLOBALS['post']                       = (object) array( 'ID' => '1337' );
		$GLOBALS['aql_test_view']              = $view;
		$GLOBALS['aql_test_queried_object_id'] = $queried_id;

		$qpg = new Query_Params_Generator( array(), array( 'exclude_current' => true ) );
		$qpg->process_all();

		unset( $GLOBALS['post'], $GLOBALS['aql_test_view'], $GLOBALS['aql_test_queried_object_id'] );

		$this->assertSame( $expected, $qpg->get_query_args()['post__not_in'] );
	}
}
