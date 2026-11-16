<?php
/**
 * WP-CLI commands: wp preview-links <create|list|renew|revoke>
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) ) {
	exit;
}

/**
 * Manage preview links for unpublished content.
 */
class PTPL_CLI {

	/**
	 * Create a preview link and print its URL.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : ID of the draft, pending or scheduled item.
	 *
	 * [--days=<days>]
	 * : Days until the link expires. Defaults to the plugin setting.
	 *
	 * [--label=<label>]
	 * : Optional note about who the link is for.
	 *
	 * ## EXAMPLES
	 *
	 *     wp preview-links create 6676 --days=14 --label="Kate"
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function create( $args, $assoc_args ) {
		$link = PTPL_Links::create( (int) $args[0], (int) ( $assoc_args['days'] ?? 0 ), (string) ( $assoc_args['label'] ?? '' ) );
		if ( is_wp_error( $link ) ) {
			WP_CLI::error( $link->get_error_message() );
		}
		WP_CLI::line( PTPL_Links::url( $link ) );
		WP_CLI::success( sprintf( 'Link %s expires %s.', $link['id'], gmdate( 'Y-m-d H:i', (int) $link['expires'] ) . ' UTC' ) );
	}

	/**
	 * List preview links.
	 *
	 * ## OPTIONS
	 *
	 * [--post=<post_id>]
	 * : Only links for this post.
	 *
	 * [--format=<format>]
	 * : Output format: table, csv, json, yaml, ids. Default table.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function list( $args, $assoc_args ) {
		$links = empty( $assoc_args['post'] ) ? PTPL_Links::all() : PTPL_Links::for_post( (int) $assoc_args['post'] );
		$rows  = array();
		foreach ( $links as $link ) {
			$stats  = PTPL_Links::stats( $link['id'] );
			$rows[] = array(
				'id'      => $link['id'],
				'post_id' => (int) $link['post_id'],
				'label'   => $link['label'],
				'expires' => gmdate( 'Y-m-d H:i', (int) $link['expires'] ) . ' UTC',
				'active'  => (int) $link['expires'] > time() ? 'yes' : 'no',
				'views'   => $stats['views'],
				'url'     => PTPL_Links::url( $link ),
			);
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'id', 'post_id', 'label', 'expires', 'active', 'views', 'url' ) );
	}

	/**
	 * Extend a link from now. The URL stays the same.
	 *
	 * ## OPTIONS
	 *
	 * <link_id_or_post_id>
	 * : A link ID, or a post ID to renew every link for that post.
	 *
	 * [--days=<days>]
	 * : Days until the link expires. Defaults to the plugin setting.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function renew( $args, $assoc_args ) {
		$days = (int) ( $assoc_args['days'] ?? 0 );
		$ids  = $this->resolve( $args[0] );
		if ( ! $ids ) {
			WP_CLI::error( 'No matching preview link.' );
		}
		foreach ( $ids as $id ) {
			$link = PTPL_Links::renew( $id, $days );
			if ( is_wp_error( $link ) ) {
				WP_CLI::error( $link->get_error_message() );
			}
			WP_CLI::line( PTPL_Links::url( $link ) );
		}
		WP_CLI::success( sprintf( 'Renewed %d link(s).', count( $ids ) ) );
	}

	/**
	 * Revoke a link, or every link for a post.
	 *
	 * ## OPTIONS
	 *
	 * <link_id_or_post_id>
	 * : A link ID, or a post ID to revoke every link for that post.
	 *
	 * @param array $args Positional arguments.
	 */
	public function revoke( $args ) {
		$ids = $this->resolve( $args[0] );
		if ( ! $ids ) {
			WP_CLI::error( 'No matching preview link.' );
		}
		foreach ( $ids as $id ) {
			PTPL_Links::revoke( $id );
		}
		WP_CLI::success( sprintf( 'Revoked %d link(s).', count( $ids ) ) );
	}

	/**
	 * @return string[] Link IDs for a link ID or a numeric post ID.
	 */
	private function resolve( string $arg ): array {
		if ( ctype_digit( $arg ) ) {
			return array_map( 'strval', array_keys( PTPL_Links::for_post( (int) $arg ) ) );
		}
		return PTPL_Links::get( $arg ) ? array( $arg ) : array();
	}
}
