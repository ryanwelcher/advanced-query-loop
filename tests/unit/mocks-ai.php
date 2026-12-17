<?php
/**
 * WordPress and AI-client doubles for the AI test suites.
 *
 * Excluded from phpcs (see phpcs.xml): it intentionally mixes function and
 * class declarations and mirrors core's camelCase result API, neither of which
 * fits the plugin coding standard. All doubles live in the global namespace so
 * the plugin's `AdvancedQueryLoop\AI` code resolves to them, and they read
 * their data from `$GLOBALS['aql_test_*']` so each test can shape the site (or
 * the model's turns) it exercises.
 *
 * @package AdvancedQueryLoop
 */

// The AI classes bail unless they believe they run inside WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;

		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'taxonomy_exists' ) ) {
	function taxonomy_exists( $taxonomy ) {
		// Mirrors the taxonomies the get_term_by() mock knows about.
		return in_array( $taxonomy, array( 'category', 'post_tag', 'custom_tax' ), true );
	}
}

if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	function wp_generate_uuid4() {
		return sprintf( 'uuid-%s', substr( md5( uniqid( '', true ) ), 0, 12 ) );
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		$caps = $GLOBALS['aql_test_caps'] ?? array();
		return $caps[ $cap ] ?? true;
	}
}

if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( $post_type ) {
		return in_array( $post_type, array( 'post', 'page' ), true );
	}
}

if ( ! function_exists( 'get_post_types' ) ) {
	function get_post_types( $args = array(), $output = 'names' ) {
		$defined = $GLOBALS['aql_test_post_types'] ?? array();
		$result  = array();
		foreach ( $defined as $slug => $data ) {
			if ( 'names' === $output ) {
				$result[ $slug ] = $slug;
				continue;
			}
			$result[ $slug ] = (object) array(
				'name'   => $slug,
				'cap'    => (object) array( 'edit_posts' => $data['edit_cap'] ?? 'edit_posts' ),
				'labels' => (object) array( 'name' => $data['label'] ?? $slug ),
			);
		}
		return $result;
	}
}

if ( ! function_exists( 'get_taxonomies' ) ) {
	function get_taxonomies( $args = array(), $output = 'names' ) {
		$defined = $GLOBALS['aql_test_taxonomies'] ?? array();
		$result  = array();
		foreach ( $defined as $slug => $data ) {
			if ( 'names' === $output ) {
				$result[ $slug ] = $slug;
				continue;
			}
			$result[ $slug ] = (object) array(
				'name'        => $slug,
				'labels'      => (object) array( 'name' => $data['label'] ?? $slug ),
				'object_type' => $data['object_type'] ?? array( 'post' ),
			);
		}
		return $result;
	}
}

if ( ! function_exists( 'get_terms' ) ) {
	function get_terms( $args = array() ) {
		$taxonomy = is_array( $args ) ? ( $args['taxonomy'] ?? '' ) : '';
		$number   = is_array( $args ) ? ( $args['number'] ?? 0 ) : 0;
		$counts   = $GLOBALS['aql_test_terms'] ?? array();
		$count    = $counts[ $taxonomy ] ?? 0;

		$terms = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$terms[] = (object) array(
				'name' => "Term {$i}",
				'slug' => "term-{$i}",
			);
		}

		if ( $number > 0 && count( $terms ) > $number ) {
			$terms = array_slice( $terms, 0, $number );
		}

		return $terms;
	}
}

if ( ! function_exists( 'get_registered_meta_keys' ) ) {
	function get_registered_meta_keys( $object_type, $object_subtype = '' ) {
		$map = $GLOBALS['aql_test_meta_keys'] ?? array();
		$key = '' === $object_subtype ? $object_type : "{$object_type}:{$object_subtype}";
		return $map[ $key ] ?? array();
	}
}

/*
 * Doubles for the core AI client. Query_Generator::run_tool_loop() drives the
 * model through wp_ai_client_prompt() and executes tool calls through
 * WP_AI_Client_Ability_Function_Resolver; these let a test script the model's
 * turns deterministically via $GLOBALS['aql_ai_turns']. The camelCase
 * toMessage()/toText() mirror core's GenerativeAiResult and cannot be renamed.
 */

if ( ! class_exists( 'AQL_Test_Message' ) ) {
	class AQL_Test_Message {
		public $has_calls = false;
	}
}

if ( ! class_exists( 'AQL_Test_Result' ) ) {
	class AQL_Test_Result {
		public $message;
		public $text = '';

		public function toMessage() {
			return $this->message;
		}

		public function toText() {
			return $this->text;
		}
	}
}

if ( ! class_exists( 'AQL_Test_Prompt_Builder' ) ) {
	class AQL_Test_Prompt_Builder {
		public function __call( $name, $arguments ) {
			// Every fluent configuration method is a no-op that chains.
			return $this;
		}

		public function generate_text_result() {
			++$GLOBALS['aql_ai_generate_calls'];

			$turn = array_shift( $GLOBALS['aql_ai_turns'] );
			if ( null === $turn ) {
				return new WP_Error( 'aql_test_no_turns', 'No scripted turns remain.' );
			}

			$message = new AQL_Test_Message();
			$result  = new AQL_Test_Result();

			if ( ! empty( $turn['tool'] ) ) {
				$message->has_calls = true;
			} else {
				$result->text = $turn['json'];
			}

			$result->message = $message;
			return $result;
		}
	}
}

if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
	function wp_ai_client_prompt( $prompt = null ) {
		return new AQL_Test_Prompt_Builder();
	}
}

if ( ! class_exists( 'WP_AI_Client_Ability_Function_Resolver' ) ) {
	class WP_AI_Client_Ability_Function_Resolver {
		public function __construct( ...$abilities ) {}

		public function has_ability_calls( $message ) {
			return ! empty( $message->has_calls );
		}

		public function execute_abilities( $message ) {
			// The response message just needs to be appendable to history.
			return new AQL_Test_Message();
		}
	}
}
