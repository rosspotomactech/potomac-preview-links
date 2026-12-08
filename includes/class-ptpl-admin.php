<?php
/**
 * Administrative interface: edit-screen box, Tools > Preview Links, and settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PTPL_Admin {

	const SLUG = 'potomac-preview-links';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );

		add_action( 'admin_post_ptpl_create', array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_ptpl_renew', array( __CLASS__, 'handle_renew' ) );
		add_action( 'admin_post_ptpl_revoke', array( __CLASS__, 'handle_revoke' ) );
		add_action( 'admin_post_ptpl_settings', array( __CLASS__, 'handle_settings' ) );

		add_filter( 'page_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( PTPL_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	private static function page_url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'tools.php?page=' . self::SLUG ) );
	}

	/**
	 * A nonce-protected admin-post.php URL for links and buttons.
	 */
	private static function action_url( string $action, array $args, string $nonce_action ): string {
		$args['action'] = $action;
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $nonce_action );
	}

	/**
	 * @return int[] Day choices up to the configured maximum.
	 */
	private static function day_options(): array {
		$settings = PTPL_Links::settings();
		$days     = array_filter(
			array( 1, 3, 7, 14, 30, 60, 90 ),
			static function ( $d ) use ( $settings ) {
				return $d <= $settings['max_days'];
			}
		);
		$days[]   = $settings['default_days'];
		$days[]   = $settings['max_days'];
		$days     = array_values( array_unique( $days ) );
		sort( $days );
		return $days;
	}

	private static function day_select( string $name, string $id = '' ): string {
		$default = PTPL_Links::settings()['default_days'];
		$out     = '<select name="' . esc_attr( $name ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		foreach ( self::day_options() as $days ) {
			/* translators: %d: number of days */
			$out .= '<option value="' . (int) $days . '"' . selected( $days, $default, false ) . '>' . esc_html( sprintf( _n( '%d day', '%d days', $days, 'potomac-preview-links' ), $days ) ) . '</option>';
		}
		return $out . '</select>';
	}

	private static function expiry_text( array $link ): string {
		$expires = (int) $link['expires'];
		$now     = time();
		if ( $expires <= $now ) {
			/* translators: %s: time span such as "3 days" */
			return sprintf( __( 'Expired %s ago', 'potomac-preview-links' ), human_time_diff( $expires, $now ) );
		}
		/* translators: 1: date and time, 2: time span such as "3 days" */
		return sprintf( __( '%1$s (in %2$s)', 'potomac-preview-links' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expires ), human_time_diff( $now, $expires ) );
	}

	private static function url_field( array $link ): string {
		return '<span class="ptpl-url"><input type="text" class="ptpl-url-input" readonly value="' . esc_attr( PTPL_Links::url( $link ) ) . '" aria-label="' . esc_attr__( 'Preview link', 'potomac-preview-links' ) . '" /> <button type="button" class="button button-small ptpl-copy" data-copied="' . esc_attr__( 'Copied', 'potomac-preview-links' ) . '">' . esc_html__( 'Copy', 'potomac-preview-links' ) . '</button></span>';
	}

	private static function finish( string $message ): void {
		$default = self::page_url();
		$return  = isset( $_REQUEST['return'] ) ? wp_validate_redirect( wp_unslash( (string) $_REQUEST['return'] ), $default ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked by the caller.
		wp_safe_redirect( add_query_arg( 'ptpl_msg', $message, $return ) );
		exit;
	}

	private static function deny(): void {
		wp_die( esc_html__( 'You are not allowed to manage preview links for this item.', 'potomac-preview-links' ), 403 );
	}

	/* ---------------------------------------------------------------------
	 * Menu, assets, notices, shortcuts
	 * ------------------------------------------------------------------ */

	public static function menu(): void {
		add_management_page(
			__( 'Preview Links', 'potomac-preview-links' ),
			__( 'Preview Links', 'potomac-preview-links' ),
			'edit_pages',
			self::SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function assets( $hook ): void {
		if ( ! in_array( $hook, array( 'tools_page_' . self::SLUG, 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'ptpl-admin', PTPL_URL . 'assets/admin.css', array(), PTPL_VERSION );
		wp_enqueue_script( 'ptpl-admin', PTPL_URL . 'assets/admin.js', array(), PTPL_VERSION, true );
		wp_localize_script( 'ptpl-admin', 'ptplAdmin', array( 'confirmRevoke' => __( 'Revoke this preview link? Anyone using it will lose access immediately.', 'potomac-preview-links' ) ) );
	}

	public static function notices(): void {
		if ( empty( $_GET['ptpl_msg'] ) || ! is_string( $_GET['ptpl_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		$messages = array(
			'created'      => array( 'success', __( 'Preview link created. Use Copy to get the link, then send it to the reviewer.', 'potomac-preview-links' ) ),
			'renewed'      => array( 'success', __( 'Preview link renewed. The link itself has not changed.', 'potomac-preview-links' ) ),
			'revoked'      => array( 'success', __( 'Preview link revoked.', 'potomac-preview-links' ) ),
			'saved'        => array( 'success', __( 'Settings saved.', 'potomac-preview-links' ) ),
			'err_missing'  => array( 'error', __( 'That page or post does not exist.', 'potomac-preview-links' ) ),
			'err_type'     => array( 'error', __( 'Preview links are not enabled for this content type.', 'potomac-preview-links' ) ),
			'err_status'   => array( 'error', __( 'Preview links can only be created for drafts, pending items and scheduled items.', 'potomac-preview-links' ) ),
			'err_missing_link' => array( 'error', __( 'That preview link no longer exists.', 'potomac-preview-links' ) ),
		);
		$key      = sanitize_key( wp_unslash( $_GET['ptpl_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $messages[ $key ] ) ) {
			return;
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
	}

	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Preview Links', 'potomac-preview-links' ) . '</a>' );
		return $links;
	}

	public static function row_actions( $actions, $post ) {
		if ( in_array( $post->post_status, PTPL_Links::statuses(), true )
			&& in_array( $post->post_type, PTPL_Links::allowed_post_types(), true )
			&& current_user_can( 'edit_post', $post->ID ) ) {
			$actions['ptpl'] = '<a href="' . esc_url( self::page_url( array( 'post_id' => $post->ID ) ) ) . '">' . esc_html__( 'Preview link', 'potomac-preview-links' ) . '</a>';
		}
		return $actions;
	}

	/* ---------------------------------------------------------------------
	 * Request handlers
	 * ------------------------------------------------------------------ */

	public static function handle_create(): void {
		check_admin_referer( 'ptpl_create' );

		$post_id = isset( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			self::deny();
		}
		$days  = isset( $_REQUEST['days'] ) ? absint( $_REQUEST['days'] ) : 0;
		$label = isset( $_REQUEST['label'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['label'] ) ) : '';

		$link = PTPL_Links::create( $post_id, $days, $label, get_current_user_id() );
		self::finish( is_wp_error( $link ) ? 'err_' . $link->get_error_code() : 'created' );
	}

	public static function handle_renew(): void {
		$id = isset( $_REQUEST['link'] ) ? sanitize_key( wp_unslash( $_REQUEST['link'] ) ) : '';
		check_admin_referer( 'ptpl_renew_' . $id );

		$link = PTPL_Links::get( $id );
		if ( ! $link ) {
			if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
				self::deny();
			}
			self::finish( 'err_missing_link' );
		}
		if ( ! current_user_can( 'edit_post', (int) $link['post_id'] ) ) {
			self::deny();
		}
		$days   = isset( $_REQUEST['days'] ) ? absint( $_REQUEST['days'] ) : 0;
		$result = PTPL_Links::renew( $id, $days );
		self::finish( is_wp_error( $result ) ? 'err_' . $result->get_error_code() : 'renewed' );
	}

	public static function handle_revoke(): void {
		$id = isset( $_REQUEST['link'] ) ? sanitize_key( wp_unslash( $_REQUEST['link'] ) ) : '';
		check_admin_referer( 'ptpl_revoke_' . $id );

		$link = PTPL_Links::get( $id );
		if ( ! $link ) {
			if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
				self::deny();
			}
			self::finish( 'err_missing_link' );
		}
		if ( ! current_user_can( 'edit_post', (int) $link['post_id'] ) ) {
			self::deny();
		}
		PTPL_Links::revoke( $id );
		self::finish( 'revoked' );
	}

	public static function handle_settings(): void {
		check_admin_referer( 'ptpl_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			self::deny();
		}

		$max     = isset( $_POST['max_days'] ) ? absint( $_POST['max_days'] ) : 30;
		$max     = max( 1, min( PTPL_Links::HARD_MAX_DAYS, $max ) );
		$default = isset( $_POST['default_days'] ) ? absint( $_POST['default_days'] ) : 14;
		$default = max( 1, min( $max, $default ) );
		$public  = array_keys( get_post_types( array( 'public' => true ) ) );
		$types   = isset( $_POST['post_types'] ) && is_array( $_POST['post_types'] )
			? array_values( array_intersect( array_map( 'sanitize_key', wp_unslash( $_POST['post_types'] ) ), $public ) )
			: array();

		update_option(
			PTPL_Links::OPTION_SETTINGS,
			array(
				'default_days' => $default,
				'max_days'     => $max,
				'post_types'   => $types,
			),
			true
		);
		self::finish( 'saved' );
	}

	/* ---------------------------------------------------------------------
	 * Edit-screen box
	 * ------------------------------------------------------------------ */

	public static function meta_boxes(): void {
		$types = PTPL_Links::allowed_post_types();
		if ( ! $types ) {
			return;
		}
		add_meta_box( 'ptpl-links', __( 'Preview links', 'potomac-preview-links' ), array( __CLASS__, 'render_metabox' ), $types, 'side', 'default' );
	}

	public static function render_metabox( $post ): void {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save a draft to create a preview link.', 'potomac-preview-links' ) . '</p>';
			return;
		}
		if ( ! in_array( $post->post_status, PTPL_Links::statuses(), true ) ) {
			echo '<p>' . esc_html__( 'Preview links apply to drafts, pending items and scheduled items. This item is not in one of those states.', 'potomac-preview-links' ) . '</p>';
			return;
		}

		$return = rawurlencode( (string) get_edit_post_link( $post->ID, 'raw' ) );
		$links  = PTPL_Links::for_post( (int) $post->ID );

		if ( $links ) {
			foreach ( $links as $link ) {
				echo '<div class="ptpl-box-link">';
				if ( '' !== $link['label'] ) {
					echo '<strong>' . esc_html( $link['label'] ) . '</strong><br />';
				}
				echo self::url_field( $link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in url_field().
				echo '<span class="ptpl-meta">' . esc_html( self::expiry_text( $link ) ) . '</span>';
				echo '<span class="ptpl-box-actions">';
				echo '<a href="' . esc_url( self::action_url( 'ptpl_renew', array( 'link' => $link['id'], 'days' => PTPL_Links::settings()['default_days'], 'return' => $return ), 'ptpl_renew_' . $link['id'] ) ) . '">' . esc_html__( 'Renew', 'potomac-preview-links' ) . '</a> | ';
				echo '<a href="' . esc_url( self::action_url( 'ptpl_revoke', array( 'link' => $link['id'], 'return' => $return ), 'ptpl_revoke_' . $link['id'] ) ) . '" class="ptpl-revoke">' . esc_html__( 'Revoke', 'potomac-preview-links' ) . '</a>';
				echo '</span></div>';
			}
		} else {
			echo '<p>' . esc_html__( 'No preview links yet. A preview link lets someone view this draft without logging in.', 'potomac-preview-links' ) . '</p>';
		}

		echo '<p><a class="button" href="' . esc_url( self::action_url( 'ptpl_create', array( 'post_id' => $post->ID, 'return' => $return ), 'ptpl_create' ) ) . '">' . esc_html__( 'Create preview link', 'potomac-preview-links' ) . '</a></p>';
		echo '<p class="description"><a href="' . esc_url( self::page_url( array( 'post_id' => $post->ID ) ) ) . '">' . esc_html__( 'Choose a label and expiry', 'potomac-preview-links' ) . '</a></p>';
	}

	/* ---------------------------------------------------------------------
	 * Tools > Preview Links
	 * ------------------------------------------------------------------ */

	/**
	 * Unpublished items the current user can edit.
	 *
	 * @return WP_Post[]
	 */
	private static function candidate_posts(): array {
		$types = PTPL_Links::allowed_post_types();
		if ( ! $types ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => PTPL_Links::statuses(),
				'posts_per_page'   => 200,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => true,
			)
		);
		return array_values(
			array_filter(
				$posts,
				static function ( $p ) {
					return current_user_can( 'edit_post', $p->ID );
				}
			)
		);
	}

	/**
	 * Links the current user may manage, active ones first.
	 *
	 * @return array[]
	 */
	private static function visible_links(): array {
		$rows = array();
		$now  = time();
		foreach ( PTPL_Links::all() as $link ) {
			$post = get_post( (int) $link['post_id'] );
			if ( $post && current_user_can( 'edit_post', $post->ID ) ) {
				$link['_post'] = $post;
				$rows[]        = $link;
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) use ( $now ) {
				$a_live = (int) $a['expires'] > $now;
				$b_live = (int) $b['expires'] > $now;
				if ( $a_live !== $b_live ) {
					return $a_live ? -1 : 1;
				}
				return (int) $a['expires'] <=> (int) $b['expires'];
			}
		);
		return $rows;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'potomac-preview-links' ), 403 );
		}

		$settings = PTPL_Links::settings();
		$selected = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- preselects a menu item only.
		$posts    = self::candidate_posts();
		$links    = self::visible_links();
		?>
		<div class="wrap ptpl-wrap">
			<h1><?php esc_html_e( 'Preview Links', 'potomac-preview-links' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'A preview link lets anyone who has it view an unpublished page or post without logging in. The content stays a draft, links expire automatically, and a link is removed when its content is published or deleted. Anyone holding a link can view the draft, so send it only to the intended reviewer.', 'potomac-preview-links' ); ?>
			</p>

			<h2><?php esc_html_e( 'Create a preview link', 'potomac-preview-links' ); ?></h2>
			<?php if ( ! $posts ) : ?>
				<p><?php esc_html_e( 'There are no drafts, pending items or scheduled items available for preview links.', 'potomac-preview-links' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ptpl_create" />
					<?php wp_nonce_field( 'ptpl_create' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="ptpl-post"><?php esc_html_e( 'Page or post', 'potomac-preview-links' ); ?></label></th>
							<td>
								<select name="post_id" id="ptpl-post">
									<?php foreach ( $posts as $p ) : ?>
										<?php
										$type       = get_post_type_object( $p->post_type );
										$status_obj = get_post_status_object( $p->post_status );
										?>
										<option value="<?php echo (int) $p->ID; ?>" <?php selected( $selected, $p->ID ); ?>>
											<?php echo esc_html( sprintf( '%1$s (%2$s, %3$s)', get_the_title( $p ) ?: __( '(no title)', 'potomac-preview-links' ), $type ? $type->labels->singular_name : $p->post_type, $status_obj ? $status_obj->label : $p->post_status ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="ptpl-label"><?php esc_html_e( 'Label', 'potomac-preview-links' ); ?></label></th>
							<td>
								<input type="text" id="ptpl-label" name="label" class="regular-text" maxlength="60" />
								<p class="description"><?php esc_html_e( 'Optional. A note about who the link is for, such as a reviewer name. Visitors never see it.', 'potomac-preview-links' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="ptpl-days"><?php esc_html_e( 'Expires after', 'potomac-preview-links' ); ?></label></th>
							<td><?php echo self::day_select( 'days', 'ptpl-days' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in day_select(). ?></td>
						</tr>
					</table>
					<?php submit_button( __( 'Create preview link', 'potomac-preview-links' ) ); ?>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Active and recent links', 'potomac-preview-links' ); ?></h2>
			<?php if ( ! $links ) : ?>
				<p><?php esc_html_e( 'No preview links have been created yet.', 'potomac-preview-links' ); ?></p>
			<?php else : ?>
				<table class="widefat striped ptpl-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Page or post', 'potomac-preview-links' ); ?></th>
							<th><?php esc_html_e( 'Label', 'potomac-preview-links' ); ?></th>
							<th><?php esc_html_e( 'Preview link', 'potomac-preview-links' ); ?></th>
							<th><?php esc_html_e( 'Expires', 'potomac-preview-links' ); ?></th>
							<th><?php esc_html_e( 'Views', 'potomac-preview-links' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'potomac-preview-links' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $links as $link ) : ?>
							<?php
							$post    = $link['_post'];
							$expired = (int) $link['expires'] <= time();
							$stats   = PTPL_Links::stats( $link['id'] );
							?>
							<tr class="<?php echo $expired ? 'ptpl-expired' : ''; ?>">
								<td>
									<a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( get_the_title( $post ) ?: __( '(no title)', 'potomac-preview-links' ) ); ?></a><br />
									<?php $status_obj = get_post_status_object( $post->post_status ); ?>
									<span class="ptpl-meta"><?php echo esc_html( $status_obj ? $status_obj->label : $post->post_status ); ?></span>
								</td>
								<td><?php echo esc_html( $link['label'] ); ?></td>
								<td><?php echo self::url_field( $link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in url_field(). ?></td>
								<td><?php echo esc_html( self::expiry_text( $link ) ); ?></td>
								<td>
									<?php
									echo (int) $stats['views'];
									if ( $stats['last'] ) {
										/* translators: %s: time span such as "3 hours" */
										echo '<br /><span class="ptpl-meta">' . esc_html( sprintf( __( 'Last viewed %s ago', 'potomac-preview-links' ), human_time_diff( $stats['last'], time() ) ) ) . '</span>';
									}
									?>
								</td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ptpl-inline">
										<input type="hidden" name="action" value="ptpl_renew" />
										<input type="hidden" name="link" value="<?php echo esc_attr( $link['id'] ); ?>" />
										<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'ptpl_renew_' . $link['id'] ) ); ?>" />
										<?php echo self::day_select( 'days' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in day_select(). ?>
										<button type="submit" class="button button-small"><?php esc_html_e( 'Renew', 'potomac-preview-links' ); ?></button>
									</form>
									<a href="<?php echo esc_url( self::action_url( 'ptpl_revoke', array( 'link' => $link['id'] ), 'ptpl_revoke_' . $link['id'] ) ); ?>" class="ptpl-revoke"><?php esc_html_e( 'Revoke', 'potomac-preview-links' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'View counts include visits from link scanners and chat or email previews, so treat them as approximate. At most one view is counted per minute.', 'potomac-preview-links' ); ?></p>
			<?php endif; ?>

			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<?php $public = get_post_types( array( 'public' => true ), 'objects' ); ?>
				<h2><?php esc_html_e( 'Settings', 'potomac-preview-links' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ptpl_settings" />
					<?php wp_nonce_field( 'ptpl_settings' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="ptpl-default-days"><?php esc_html_e( 'Default expiry (days)', 'potomac-preview-links' ); ?></label></th>
							<td><input type="number" id="ptpl-default-days" name="default_days" min="1" max="<?php echo (int) PTPL_Links::HARD_MAX_DAYS; ?>" value="<?php echo (int) $settings['default_days']; ?>" class="small-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="ptpl-max-days"><?php esc_html_e( 'Longest allowed expiry (days)', 'potomac-preview-links' ); ?></label></th>
							<td>
								<input type="number" id="ptpl-max-days" name="max_days" min="1" max="<?php echo (int) PTPL_Links::HARD_MAX_DAYS; ?>" value="<?php echo (int) $settings['max_days']; ?>" class="small-text" />
								<p class="description"><?php /* translators: %d: maximum number of days */ echo esc_html( sprintf( __( 'No link can be set to last longer than this. The upper limit is %d days.', 'potomac-preview-links' ), PTPL_Links::HARD_MAX_DAYS ) ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Content types', 'potomac-preview-links' ); ?></th>
							<td>
								<?php foreach ( $public as $slug => $obj ) : ?>
									<?php if ( 'attachment' === $slug ) { continue; } ?>
									<label>
										<input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $settings['post_types'], true ) ); ?> />
										<?php echo esc_html( $obj->labels->name ); ?>
									</label><br />
								<?php endforeach; ?>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save settings', 'potomac-preview-links' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
