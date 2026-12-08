<?php
/**
 * Front end: shows an unpublished page or post to a visitor holding a valid token.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PTPL_Front {

	/**
	 * ID of the link that unlocked the current request, or ''.
	 *
	 * @var string
	 */
	private static $active = '';

	public static function init(): void {
		add_filter( 'posts_results', array( __CLASS__, 'maybe_reveal' ), 10, 2 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'stop_canonical_redirect' ) );
		add_action( 'template_redirect', array( __CLASS__, 'send_headers' ), 0 );
	}

	/**
	 * WordPress checks whether a visitor may see a draft after this filter runs, so presenting
	 * the single main-query post as published is enough. Only that one post is affected, and
	 * only when the token in the URL is valid for it.
	 *
	 * @param WP_Post[] $posts Query results.
	 * @param WP_Query  $query The query.
	 * @return WP_Post[]
	 */
	public static function maybe_reveal( $posts, $query ) {
		if ( empty( $_GET['pt_preview'] ) || ! is_string( $_GET['pt_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential.
			return $posts;
		}
		if ( is_admin() || ! $query->is_main_query() || 1 !== count( $posts ) ) {
			return $posts;
		}

		$post = $posts[0];
		if ( ! in_array( $post->post_status, PTPL_Links::statuses(), true )
			|| ! in_array( $post->post_type, PTPL_Links::allowed_post_types(), true ) ) {
			return $posts;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['pt_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id    = PTPL_Links::find_valid( (int) $post->ID, $token );
		if ( null === $id ) {
			return $posts;
		}

		$post->post_status = 'publish';
		self::$active      = $id;
		PTPL_Links::record_view( $id );

		return $posts;
	}

	/**
	 * A draft has no public permalink, so WordPress would otherwise redirect away from the token URL.
	 */
	public static function stop_canonical_redirect( $redirect_url ) {
		return '' !== self::$active ? false : $redirect_url;
	}

	/**
	 * Preview responses are never cached, indexed, or passed on in a Referer header.
	 */
	public static function send_headers(): void {
		$has_token_param = isset( $_GET['pt_preview'] ) && '' !== $_GET['pt_preview']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check for privacy headers only.
		if ( '' === self::$active && ! $has_token_param ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		// A host or security plugin may add its own Referrer-Policy header, so state it in the page as well.
		add_action(
			'wp_head',
			static function () {
				echo '<meta name="referrer" content="no-referrer" />' . "\n";
			},
			1
		);
	}
}
