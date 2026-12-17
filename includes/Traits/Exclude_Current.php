<?php
/**
 * Exclude_Current
 */

namespace AdvancedQueryLoop\Traits;

/**
 * Legacy trait.
 *
 * Core's Query Loop block resolves its own `excludeCurrent` query property as
 * of WordPress 7.1, and the editor migrates AQL's `exclude_current` key to it
 * the next time a block is edited. This trait remains for content saved before
 * that migration, for blocks where core would discard `excludeCurrent` (e.g. in
 * synced patterns), and for sites without core support. It should not be
 * extended with new behaviour.
 *
 * @deprecated 6.0.0 Superseded by core's `excludeCurrent`.
 */
trait Exclude_Current {

	/**
	 * Main processing function.
	 */
	public function process_exclude_current(): void {
		$this->custom_args['post__not_in'] = $this->get_exclude_ids( $this->custom_params['exclude_current'] );
	}

	/**
	 * Helper to generate the array
	 *
	 * @param int $exclude_current_post The value to be excluded.
	 *
	 * @return array The ids to exclude
	 */
	public function get_exclude_ids( $exclude_current_post ) {
		$exclude_ids     = $this->get_existing_excluded_ids();
		$post_to_exclude = 0;
		if ( true !== $exclude_current_post && is_numeric( $exclude_current_post ) && $exclude_current_post >= 1 ) {
			$post_to_exclude = intval( $exclude_current_post );
		} else {
			$is_listing = $this->is_listing_view();

			// Try to get the queried object ID (frontend context). On a listing
			// it's a term or author ID, which could match an unrelated post.
			if ( ! $is_listing && function_exists( 'get_queried_object_id' ) ) {
				$post_to_exclude = get_queried_object_id();
			}

			// Fallback to global $post (editor, unit tests, etc.). On a listing
			// it's only the current post while the main loop is running.
			if ( ! $post_to_exclude && ( ! $is_listing || in_the_loop() ) ) {
				global $post;
				if ( $post && isset( $post->ID ) ) {
					$post_to_exclude = $post->ID;
				}
			}
		}

		if ( $post_to_exclude > 0 && ! in_array( intval( $post_to_exclude ), $exclude_ids, true ) ) {
			array_push( $exclude_ids, intval( $post_to_exclude ) );
		}

		return $exclude_ids;
	}

	/**
	 * Whether the main query is a list of posts (an archive, search results or
	 * the latest posts), so the page itself has no current post.
	 *
	 * @return bool
	 */
	private function is_listing_view(): bool {
		return function_exists( 'is_archive' )
			&& ( is_archive() || is_search() || ( is_home() && is_front_page() ) );
	}
}
