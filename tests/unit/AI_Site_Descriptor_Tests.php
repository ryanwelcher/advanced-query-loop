<?php
/**
 * Tests for the aql/describe-site ability.
 */

namespace AdvancedQueryLoop\UnitTests;

use AdvancedQueryLoop\AI\Site_Descriptor;
use PHPUnit\Framework\TestCase;

/**
 * Test the Site_Descriptor ability.
 *
 * The WordPress function doubles it relies on (current_user_can, get_post_types,
 * get_taxonomies, get_terms, get_registered_meta_keys) live in the global
 * namespace in tests/unit/bootstrap.php and read from `$GLOBALS['aql_test_*']`.
 */
class AI_Site_Descriptor_Tests extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['aql_test_caps']       = array();
		$GLOBALS['aql_test_post_types'] = array(
			'post' => array( 'label' => 'Posts' ),
			'page' => array( 'label' => 'Pages' ),
		);
		$GLOBALS['aql_test_taxonomies'] = array(
			'category' => array(
				'label'       => 'Categories',
				'object_type' => array( 'post' ),
			),
		);
		$GLOBALS['aql_test_terms']      = array( 'category' => 3 );
		$GLOBALS['aql_test_meta_keys']  = array(
			'post'      => array( 'global_key' => array() ),
			'post:post' => array( 'subtype_key' => array() ),
		);
	}

	protected function tearDown(): void {
		unset(
			$GLOBALS['aql_test_caps'],
			$GLOBALS['aql_test_post_types'],
			$GLOBALS['aql_test_taxonomies'],
			$GLOBALS['aql_test_terms'],
			$GLOBALS['aql_test_meta_keys']
		);
		parent::tearDown();
	}

	public function test_execute_returns_expected_top_level_shape() {
		$result = Site_Descriptor::execute();

		$this->assertArrayHasKey( 'post_types', $result );
		$this->assertArrayHasKey( 'taxonomies', $result );
		$this->assertArrayHasKey( 'meta_keys', $result );
	}

	public function test_post_types_carry_slug_and_label() {
		$result = Site_Descriptor::execute();

		$this->assertSame(
			array(
				array(
					'slug'  => 'post',
					'label' => 'Posts',
				),
				array(
					'slug'  => 'page',
					'label' => 'Pages',
				),
			),
			$result['post_types']
		);
	}

	public function test_post_types_the_user_cannot_edit_are_omitted() {
		$GLOBALS['aql_test_post_types'] = array(
			'post'   => array( 'label' => 'Posts' ),
			'secret' => array(
				'label'    => 'Secret',
				'edit_cap' => 'edit_secrets',
			),
		);
		$GLOBALS['aql_test_caps']       = array( 'edit_secrets' => false );

		$result = Site_Descriptor::execute();
		$slugs  = array_column( $result['post_types'], 'slug' );

		$this->assertContains( 'post', $slugs );
		$this->assertNotContains( 'secret', $slugs );
	}

	public function test_taxonomy_includes_terms_and_post_types() {
		$result   = Site_Descriptor::execute();
		$category = $result['taxonomies'][0];

		$this->assertSame( 'category', $category['slug'] );
		$this->assertSame( 'Categories', $category['label'] );
		$this->assertSame( array( 'post' ), $category['post_types'] );
		$this->assertCount( 3, $category['terms'] );
		$this->assertSame(
			array(
				'name' => 'Term 1',
				'slug' => 'term-1',
			),
			$category['terms'][0]
		);
		$this->assertFalse( $category['terms_truncated'] );
	}

	public function test_terms_are_capped_and_flagged_on_large_taxonomies() {
		$GLOBALS['aql_test_terms'] = array( 'category' => Site_Descriptor::MAX_TERMS_PER_TAXONOMY + 50 );

		$result   = Site_Descriptor::execute();
		$category = $result['taxonomies'][0];

		$this->assertCount( Site_Descriptor::MAX_TERMS_PER_TAXONOMY, $category['terms'] );
		$this->assertTrue( $category['terms_truncated'] );
	}

	public function test_meta_keys_are_merged_unique_and_sorted() {
		$GLOBALS['aql_test_meta_keys'] = array(
			'post'      => array(
				'zeta'   => array(),
				'shared' => array(),
			),
			'post:post' => array(
				'alpha'  => array(),
				'shared' => array(),
			),
			'post:page' => array( 'beta' => array() ),
		);

		$result = Site_Descriptor::execute();

		$this->assertSame( array( 'alpha', 'beta', 'shared', 'zeta' ), $result['meta_keys'] );
	}
}
