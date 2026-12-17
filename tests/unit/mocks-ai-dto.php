<?php
/**
 * Namespaced doubles for the core AI client's message DTOs.
 *
 * `Query_Generator::run_tool_loop()` seeds its conversation history with a real
 * `WordPress\AiClient\Messages\DTO\UserMessage`. These stand-ins let the loop be
 * exercised in the plain-PHP test harness, where the AI client is absent. They
 * only need to be constructable — the prompt-builder double ignores history.
 *
 * Kept in its own file because it declares classes in the SDK's namespace, which
 * cannot be mixed with the global-namespace doubles in mocks-ai.php. Excluded
 * from phpcs (see phpcs.xml).
 *
 * @package AdvancedQueryLoop
 */

namespace WordPress\AiClient\Messages\DTO;

if ( ! class_exists( __NAMESPACE__ . '\\MessagePart' ) ) {
	class MessagePart {
		public $content;

		public function __construct( $content ) {
			$this->content = $content;
		}
	}
}

if ( ! class_exists( __NAMESPACE__ . '\\UserMessage' ) ) {
	class UserMessage {
		public $parts;

		public function __construct( array $parts ) {
			$this->parts = $parts;
		}
	}
}
