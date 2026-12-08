<?php
/**
 * Storage and rules for preview links.
 *
 * Links live in the `ptpl_links` option as [ link_id => [ id, post_id, token, label, created,
 * created_by, expires ] ]. View counts are kept apart in `ptpl_stats` so recording a view can
 * never overwrite a link that was created at the same moment.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PTPL_Links {

	const OPTION_LINKS    = 'ptpl_links';
	const OPTION_STATS    = 'ptpl_stats';
	const OPTION_SETTINGS = 'ptpl_settings';
	const OPTION_LEGACY   = 'ptpl_legacy_imported';
	const CRON_HOOK       = 'ptpl_prune';
	const HARD_MAX_DAYS   = 90;

	/**
	 * Statuses that a preview link can reveal.
	 */
	public static function statuses(): array {
		return array( 'draft', 'pending', 'future' );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public static function default_post_types(): array {
		$types = array_diff( array_keys( get_post_types( array( 'public' => true ) ) ), array( 'attachment', 'elementor_library' ) );
		return array_values( (array) apply_filters( 'ptpl_default_post_types', $types ) );
	}

	/**
	 * @return array{default_days:int,max_days:int,post_types:string[]}
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION_SETTINGS, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$max = isset( $saved['max_days'] ) ? (int) $saved['max_days'] : 30;
		$max = max( 1, min( self::HARD_MAX_DAYS, $max ) );

		$default = isset( $saved['default_days'] ) ? (int) $saved['default_days'] : 14;
		$default = max( 1, min( $max, $default ) );

		$types = ( isset( $saved['post_types'] ) && is_array( $saved['post_types'] ) )
			? array_values( array_map( 'sanitize_key', $saved['post_types'] ) )
			: self::default_post_types();

		return array(
			'default_days' => $default,
			'max_days'     => $max,
			'post_types'   => $types,
		);
	}

	/**
	 * Post types that can have preview links (public types only).
	 */
	public static function allowed_post_types(): array {
		$public = array_keys( get_post_types( array( 'public' => true ) ) );
		return array_values( array_intersect( self::settings()['post_types'], $public ) );
	}

	public static function clamp_days( int $days ): int {
		$settings = self::settings();
		if ( $days < 1 ) {
			$days = $settings['default_days'];
		}
		return min( $days, $settings['max_days'] );
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * @return array<string,array>
	 */
	public static function all(): array {
		$links = get_option( self::OPTION_LINKS, array() );
		return is_array( $links ) ? $links : array();
	}

	public static function get( string $id ): ?array {
		$links = self::all();
		return isset( $links[ $id ] ) ? $links[ $id ] : null;
	}

	/**
	 * All links for one post.
	 *
	 * @return array<string,array>
	 */
	public static function for_post( int $post_id ): array {
		return array_filter(
			self::all(),
			static function ( $link ) use ( $post_id ) {
				return (int) $link['post_id'] === $post_id;
			}
		);
	}

	/**
	 * The shareable URL for a link.
	 */
	public static function url( array $link ): string {
		$post_id = (int) $link['post_id'];
		$post    = get_post( $post_id );
		$args    = array();

		if ( $post && 'page' === $post->post_type ) {
			$args['page_id'] = $post_id;
		} else {
			$args['p'] = $post_id;
			if ( $post && 'post' !== $post->post_type ) {
				$args['post_type'] = $post->post_type;
			}
		}
		$args['pt_preview'] = $link['token'];

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Returns the link ID when the token is valid and unexpired for this post.
	 */
	public static function find_valid( int $post_id, string $token ): ?string {
		if ( '' === $token ) {
			return null;
		}
		$now = time();
		foreach ( self::all() as $id => $link ) {
			if ( (int) $link['post_id'] === $post_id
				&& (int) $link['expires'] > $now
				&& hash_equals( (string) $link['token'], $token ) ) {
				return (string) $id;
			}
		}
		return null;
	}

	/**
	 * @return array{views:int,last:int}
	 */
	public static function stats( string $id ): array {
		$stats = get_option( self::OPTION_STATS, array() );
		$row   = ( is_array( $stats ) && isset( $stats[ $id ] ) ) ? $stats[ $id ] : array();
		return array(
			'views' => isset( $row['views'] ) ? (int) $row['views'] : 0,
			'last'  => isset( $row['last'] ) ? (int) $row['last'] : 0,
		);
	}

	public static function record_view( string $id ): void {
		$stats = get_option( self::OPTION_STATS, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$row   = isset( $stats[ $id ] ) ? $stats[ $id ] : array(
			'views' => 0,
			'last'  => 0,
		);
		$now   = time();
		// Count at most one view per minute so reloads and link scanners do not inflate the total or write on every request.
		if ( $now - (int) $row['last'] < MINUTE_IN_SECONDS ) {
			return;
		}
		$stats[ $id ] = array(
			'views' => (int) $row['views'] + 1,
			'last'  => $now,
		);
		update_option( self::OPTION_STATS, $stats, false );
	}

	/* ---------------------------------------------------------------------
	 * Writing
	 * ------------------------------------------------------------------ */

	private static function save( array $links ): void {
		update_option( self::OPTION_LINKS, $links, false );
	}

	/**
	 * Create a link. Returns the link array or a WP_Error.
	 *
	 * @return array|WP_Error
	 */
	public static function create( int $post_id, int $days = 0, string $label = '', int $user_id = 0 ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'missing', __( 'That page or post does not exist.', 'potomac-preview-links' ) );
		}
		if ( ! in_array( $post->post_type, self::allowed_post_types(), true ) ) {
			return new WP_Error( 'type', __( 'Preview links are not enabled for this content type.', 'potomac-preview-links' ) );
		}
		if ( ! in_array( $post->post_status, self::statuses(), true ) ) {
			return new WP_Error( 'status', __( 'Preview links can only be created for drafts, pending items and scheduled items.', 'potomac-preview-links' ) );
		}

		$links = self::all();
		do {
			$id = strtolower( wp_generate_password( 12, false, false ) );
		} while ( isset( $links[ $id ] ) );

		try {
			$token = bin2hex( random_bytes( 24 ) );
		} catch ( \Exception $e ) {
			$token = wp_generate_password( 40, false, false );
		}

		$clean_label = sanitize_text_field( $label );
		$clean_label = function_exists( 'mb_substr' ) ? mb_substr( $clean_label, 0, 60 ) : substr( $clean_label, 0, 60 );

		$link         = array(
			'id'         => $id,
			'post_id'    => $post_id,
			'token'      => $token,
			'label'      => $clean_label,
			'created'    => time(),
			'created_by' => $user_id,
			'expires'    => time() + self::clamp_days( $days ) * DAY_IN_SECONDS,
		);
		$links[ $id ] = $link;
		self::save( $links );

		return $link;
	}

	/**
	 * Extend a link from now. The URL does not change.
	 *
	 * @return array|WP_Error
	 */
	public static function renew( string $id, int $days = 0 ) {
		$links = self::all();
		if ( ! isset( $links[ $id ] ) ) {
			return new WP_Error( 'missing_link', __( 'That preview link no longer exists.', 'potomac-preview-links' ) );
		}
		$post = get_post( (int) $links[ $id ]['post_id'] );
		if ( ! $post ) {
			return new WP_Error( 'missing', __( 'That page or post does not exist.', 'potomac-preview-links' ) );
		}
		if ( ! in_array( $post->post_type, self::allowed_post_types(), true ) ) {
			return new WP_Error( 'type', __( 'Preview links are not enabled for this content type.', 'potomac-preview-links' ) );
		}
		if ( ! in_array( $post->post_status, self::statuses(), true ) ) {
			return new WP_Error( 'status', __( 'Preview links can only be created for drafts, pending items and scheduled items.', 'potomac-preview-links' ) );
		}
		$links[ $id ]['expires'] = time() + self::clamp_days( $days ) * DAY_IN_SECONDS;
		self::save( $links );
		return $links[ $id ];
	}

	public static function revoke( string $id ): bool {
		$links = self::all();
		if ( ! isset( $links[ $id ] ) ) {
			return false;
		}
		unset( $links[ $id ] );
		self::save( $links );
		return true;
	}

	/**
	 * Revoke every link for a post. Returns the number removed.
	 */
	public static function revoke_post( int $post_id ): int {
		$links   = self::all();
		$removed = 0;
		foreach ( $links as $id => $link ) {
			if ( (int) $link['post_id'] === $post_id ) {
				unset( $links[ $id ] );
				++$removed;
			}
		}
		if ( $removed ) {
			self::save( $links );
		}
		return $removed;
	}

	/* ---------------------------------------------------------------------
	 * Lifecycle
	 * ------------------------------------------------------------------ */

	public static function activate(): void {
		self::import_legacy();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function init(): void {
		if ( false === get_option( self::OPTION_LEGACY ) ) {
			self::import_legacy();
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Bring in links made by the earlier Potomac draft-preview mu-plugin (option `pt_draft_previews`)
	 * so the URLs already shared keep working. The old option is left untouched.
	 */
	public static function import_legacy(): void {
		update_option( self::OPTION_LEGACY, '1', true );

		$legacy = get_option( 'pt_draft_previews', array() );
		if ( ! is_array( $legacy ) || ! $legacy ) {
			return;
		}

		$links  = self::all();
		$tokens = wp_list_pluck( $links, 'token' );
		$now    = time();

		foreach ( $legacy as $post_id => $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['token'] ) || (int) ( $entry['expires'] ?? 0 ) <= $now ) {
				continue;
			}
			if ( ! get_post( (int) $post_id ) || in_array( $entry['token'], $tokens, true ) ) {
				continue;
			}
			do {
				$id = strtolower( wp_generate_password( 12, false, false ) );
			} while ( isset( $links[ $id ] ) );

			$links[ $id ] = array(
				'id'         => $id,
				'post_id'    => (int) $post_id,
				'token'      => (string) $entry['token'],
				'label'      => __( 'Imported', 'potomac-preview-links' ),
				'created'    => $now,
				'created_by' => 0,
				'expires'    => (int) $entry['expires'],
			);
		}
		self::save( $links );
	}

	/**
	 * Remove links that expired more than 30 days ago or whose content is gone.
	 */
	public static function prune(): void {
		$links  = self::all();
		$cutoff = time() - 30 * DAY_IN_SECONDS;
		$keep   = array();
		foreach ( $links as $id => $link ) {
			if ( (int) $link['expires'] >= $cutoff && get_post( (int) $link['post_id'] ) ) {
				$keep[ $id ] = $link;
			}
		}
		if ( count( $keep ) !== count( $links ) ) {
			self::save( $keep );
		}
		$stats = get_option( self::OPTION_STATS, array() );
		if ( is_array( $stats ) && $stats ) {
			$trimmed = array_intersect_key( $stats, $keep );
			if ( count( $trimmed ) !== count( $stats ) ) {
				update_option( self::OPTION_STATS, $trimmed, false );
			}
		}
	}

	/**
	 * Links stop being useful once the content is published, and a stale link must not
	 * work again if the content is later switched back to a draft.
	 */
	public static function on_status_change( $new_status, $old_status, $post ): void {
		if ( 'publish' === $new_status && 'publish' !== $old_status && $post instanceof WP_Post ) {
			self::revoke_post( (int) $post->ID );
		}
	}

	public static function on_delete_post( $post_id ): void {
		self::revoke_post( (int) $post_id );
	}
}
