<?php
/**
 * Terra Firma › Social Accounts, and the feed editor (settings, live preview, hide posts, shop links).
 */

defined( 'ABSPATH' ) || exit;

class TF_Social_Admin {

	const PAGE = 'tf-social';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		foreach ( array( 'connect', 'back', 'add_yt', 'add_woo', 'refresh', 'remove', 'google_key', 'google_search', 'add_google', 'links' ) as $a ) {
			add_action( 'admin_post_tf_social_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
		add_action( 'add_meta_boxes_' . TF_Social::CPT, array( __CLASS__, 'boxes' ) );
		add_action( 'save_post_' . TF_Social::CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'wp_ajax_tf_feed_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_ajax_tf_social_fetch', array( __CLASS__, 'ajax_fetch' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . TF_Social::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . TF_Social::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	public static function menu() {
		add_submenu_page( 'terra-firma', __( 'Social Accounts ‹ Terra Firma', 'terra-firma' ), __( 'Social Accounts', 'terra-firma' ), TF_Social::cap(), self::PAGE, array( __CLASS__, 'page' ) );
	}

	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	private static function action_url( $action, $args = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'tf_social_' . $action ), $args ), admin_url( 'admin-post.php' ) ), 'tf_social_' . $action );
	}

	private static function guard( $action ) {
		if ( ! current_user_can( TF_Social::cap() ) ) {
			wp_die( esc_html__( 'You’re not allowed to do that.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_social_' . $action );
	}

	private static function notice( $type, $text ) {
		set_transient( 'tf_social_notice_' . get_current_user_id(), array( $type, $text ), 120 );
	}

	private static function done() {
		wp_safe_redirect( self::url() );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	public static function do_connect() {
		self::guard( 'connect' );
		$net = isset( $_GET['network'] ) ? sanitize_key( wp_unslash( $_GET['network'] ) ) : '';
		if ( ! in_array( $net, array( 'instagram', 'facebook' ), true ) ) {
			self::done();
		}
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			self::notice( 'error', __( 'Connecting Instagram or Facebook needs your site to use https.', 'terra-firma' ) );
			self::done();
		}
		$url = TF_Social::connect_url( $net );
		if ( is_wp_error( $url ) ) {
			self::notice( 'error', $url->get_error_message() );
			self::done();
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- the Terra Firma Connect hub.
		exit;
	}

	/** The hub sends people back here (no nonce possible; protected by our one-time state instead). */
	public static function do_back() {
		if ( ! current_user_can( TF_Social::cap() ) ) {
			wp_die( esc_html__( 'You’re not allowed to do that.', 'terra-firma' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$err = isset( $_GET['tfc_error'] ) ? sanitize_text_field( wp_unslash( $_GET['tfc_error'] ) ) : '';
		if ( $err ) {
			self::notice( 'cancelled' === $err ? 'warning' : 'error', 'cancelled' === $err ? __( 'Connecting was cancelled.', 'terra-firma' ) : sprintf( /* translators: %s: error */ __( 'Couldn’t connect: %s', 'terra-firma' ), $err ) );
			self::done();
		}
		$res = TF_Social::finish( wp_unslash( $_GET['state'] ?? '' ), wp_unslash( $_GET['tfc_code'] ?? '' ) );
		// phpcs:enable
		if ( is_wp_error( $res ) ) {
			self::notice( 'error', $res->get_error_message() );
		} else {
			$names = array();
			foreach ( $res as $k ) {
				$names[] = TF_Social::label( TF_Social::account( $k ) );
			}
			self::notice( 'success', sprintf( /* translators: %s: account names */ __( 'Connected: %s. Posts appear within a minute.', 'terra-firma' ), implode( ', ', $names ) ) );
		}
		self::done();
	}

	public static function do_add_yt() {
		self::guard( 'add_yt' );
		$r = TF_Social::add_youtube( isset( $_POST['channel'] ) ? sanitize_text_field( wp_unslash( $_POST['channel'] ) ) : '' );
		self::notice( is_wp_error( $r ) ? 'error' : 'success', is_wp_error( $r ) ? $r->get_error_message() : sprintf( /* translators: %s: account */ __( 'Added %s. Videos appear within a minute.', 'terra-firma' ), TF_Social::label( TF_Social::account( $r ) ) ) );
		self::done();
	}

	public static function do_add_woo() {
		self::guard( 'add_woo' );
		$r = TF_Social::add_woo();
		self::notice( is_wp_error( $r ) ? 'error' : 'success', is_wp_error( $r ) ? $r->get_error_message() : __( 'Added your WooCommerce reviews. They appear within a minute.', 'terra-firma' ) );
		self::done();
	}

	public static function do_refresh() {
		self::guard( 'refresh' );
		$key = isset( $_GET['key'] ) ? TF_Social::key( wp_unslash( $_GET['key'] ) ) : '';
		$r   = TF_Social::refresh( $key );
		self::notice( is_wp_error( $r ) ? 'error' : 'success', is_wp_error( $r ) ? $r->get_error_message() : __( 'Updated.', 'terra-firma' ) );
		self::done();
	}

	public static function do_remove() {
		self::guard( 'remove' );
		$key = isset( $_GET['key'] ) ? TF_Social::key( wp_unslash( $_GET['key'] ) ) : '';
		TF_Social::remove_account( $key );
		self::notice( 'success', __( 'Removed. Feeds that used it no longer show its posts.', 'terra-firma' ) );
		self::done();
	}

	public static function do_google_key() {
		self::guard( 'google_key' );
		$key = isset( $_POST['google_key'] ) ? sanitize_text_field( wp_unslash( $_POST['google_key'] ) ) : '';
		if ( ! empty( $_POST['clear'] ) ) {
			TF_Social::set_google_key( '' );
			self::notice( 'success', __( 'Google key removed.', 'terra-firma' ) );
		} elseif ( '' !== $key ) {
			TF_Social::set_google_key( $key );
			self::notice( 'success', __( 'Google key saved. Now find your business.', 'terra-firma' ) );
		}
		self::done();
	}

	public static function do_google_search() {
		self::guard( 'google_search' );
		$q = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$r = '' === $q ? array() : TF_Social::google_search( $q );
		if ( is_wp_error( $r ) ) {
			self::notice( 'error', $r->get_error_message() );
		} else {
			set_transient( 'tf_social_gsearch_' . get_current_user_id(), array( 'q' => $q, 'results' => $r ), 15 * MINUTE_IN_SECONDS );
			if ( ! $r ) {
				self::notice( 'warning', __( 'No businesses found. Try the name exactly as on Google Maps, plus the town.', 'terra-firma' ) );
			}
		}
		self::done();
	}

	public static function do_add_google() {
		self::guard( 'add_google' );
		$r = TF_Social::add_google( isset( $_GET['place'] ) ? wp_unslash( $_GET['place'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned in add_google().
		delete_transient( 'tf_social_gsearch_' . get_current_user_id() );
		self::notice( is_wp_error( $r ) ? 'error' : 'success', is_wp_error( $r ) ? $r->get_error_message() : sprintf( /* translators: %s: business */ __( 'Added Google reviews for %s.', 'terra-firma' ), TF_Social::account( $r )['name'] ) );
		self::done();
	}

	public static function do_links() {
		self::guard( 'links' );
		$r = TF_Social::save_links( isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '' );
		if ( null === $r ) {
			self::notice( 'success', __( 'Hand-picked posts cleared.', 'terra-firma' ) );
		} else {
			$a = TF_Social::account( 'links' );
			self::notice( 'success', sprintf( /* translators: %d: number */ _n( 'Saved %d link. Its post appears in a moment; if it can’t be read, it’s listed under Connected.', 'Saved %d links. Posts appear in a moment; any link that can’t be read is listed under Connected.', count( (array) $a['urls'] ), 'terra-firma' ), count( (array) $a['urls'] ) ) );
		}
		self::done();
	}

	/* ------------------------------------------------------------------ */
	/* Accounts page                                                       */
	/* ------------------------------------------------------------------ */

	private static function ago( $t ) {
		return $t ? sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) $t ) ) : __( 'not yet', 'terra-firma' );
	}

	public static function page() {
		if ( ! current_user_can( TF_Social::cap() ) ) {
			return;
		}
		$hub  = TF_Social::hub_status();
		$acc  = TF_Social::accounts();
		$note = get_transient( 'tf_social_notice_' . get_current_user_id() );
		delete_transient( 'tf_social_notice_' . get_current_user_id() );
		$https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		?>
		<div class="wrap tf-social-wrap">
			<h1><?php esc_html_e( 'Social Accounts', 'terra-firma' ); ?></h1>
			<p class="description" style="max-width:780px"><?php esc_html_e( 'Connect the accounts your feeds show. Instagram and Facebook sign in through Terra Firma’s approved app – you just approve it, there’s no developer app to make. Your sign-in stays on this site; Terra Firma’s server forgets it straight away.', 'terra-firma' ); ?></p>
			<?php if ( $note ) : ?>
				<div class="notice notice-<?php echo esc_attr( $note[0] ); ?> is-dismissible"><p><?php echo esc_html( $note[1] ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Add an account', 'terra-firma' ); ?></h2>
			<div class="tf-social-add">
				<?php
				foreach ( array( 'instagram' => __( 'Connect Instagram', 'terra-firma' ), 'facebook' => __( 'Connect a Facebook Page', 'terra-firma' ) ) as $net => $label ) {
					$ready = $hub[ $net ] && $https;
					echo '<div class="tf-social-tile tf-social-' . esc_attr( $net ) . '">';
					if ( $ready ) {
						echo '<a class="button button-primary button-hero" href="' . esc_url( self::action_url( 'connect', array( 'network' => $net ) ) ) . '">' . esc_html( $label ) . '</a>';
					} else {
						echo '<button class="button button-hero" disabled>' . esc_html( $label ) . '</button>';
					}
					echo '<p class="description">';
					if ( ! $https ) {
						esc_html_e( 'Needs your site on https.', 'terra-firma' );
					} elseif ( ! $hub['reachable'] ) {
						esc_html_e( 'Can’t reach Terra Firma’s sign-in service right now. Try again in a few minutes.', 'terra-firma' );
					} elseif ( ! $ready ) {
						esc_html_e( 'Coming soon – waiting for Meta to approve Terra Firma’s app.', 'terra-firma' );
					} elseif ( 'instagram' === $net ) {
						esc_html_e( 'Business or Creator account. You’ll sign in to Instagram and approve.', 'terra-firma' );
					} else {
						esc_html_e( 'You’ll choose which Pages to share. Each becomes its own account here.', 'terra-firma' );
					}
					echo '</p></div>';
				}
				?>
				<div class="tf-social-tile tf-social-youtube">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="tf_social_add_yt">
						<?php wp_nonce_field( 'tf_social_add_yt' ); ?>
						<label for="tf-yt" class="screen-reader-text"><?php esc_html_e( 'YouTube channel link', 'terra-firma' ); ?></label>
						<input type="text" id="tf-yt" name="channel" class="regular-text" placeholder="https://www.youtube.com/@yourchannel" required>
						<button class="button"><?php esc_html_e( 'Add YouTube channel', 'terra-firma' ); ?></button>
					</form>
					<p class="description"><?php esc_html_e( 'Any public channel – no sign-in. Shows the latest 15 videos.', 'terra-firma' ); ?></p>
				</div>
				<div class="tf-social-tile tf-social-google">
					<?php
					$gkey = '' !== TF_Social::google_key();
					$gs   = get_transient( 'tf_social_gsearch_' . get_current_user_id() );
					?>
					<strong><?php esc_html_e( 'Google reviews', 'terra-firma' ); ?></strong>
					<?php if ( ! $gkey ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
							<input type="hidden" name="action" value="tf_social_google_key">
							<?php wp_nonce_field( 'tf_social_google_key' ); ?>
							<label for="tf-gkey" class="screen-reader-text"><?php esc_html_e( 'Google API key', 'terra-firma' ); ?></label>
							<input type="text" id="tf-gkey" name="google_key" placeholder="<?php esc_attr_e( 'Paste your Google API key', 'terra-firma' ); ?>" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore spellcheck="false" style="-webkit-text-security:disc" required>
							<button class="button"><?php esc_html_e( 'Save key', 'terra-firma' ); ?></button>
						</form>
						<p class="description"><?php esc_html_e( 'In Google Cloud Console: make a project with billing on, enable “Places API (New)”, then create an API key limited to that API. Checking every 6 hours stays inside Google’s free monthly allowance for a business or two.', 'terra-firma' ); ?></p>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="tf_social_google_search">
							<?php wp_nonce_field( 'tf_social_google_search' ); ?>
							<label for="tf-gq" class="screen-reader-text"><?php esc_html_e( 'Business name and town', 'terra-firma' ); ?></label>
							<input type="text" id="tf-gq" name="q" value="<?php echo esc_attr( $gs['q'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Business name and town', 'terra-firma' ); ?>" required>
							<button class="button"><?php esc_html_e( 'Find', 'terra-firma' ); ?></button>
						</form>
						<?php if ( ! empty( $gs['results'] ) ) : ?>
							<ul class="tf-social-results">
								<?php foreach ( $gs['results'] as $g ) : ?>
									<li><span><strong><?php echo esc_html( $g['name'] ); ?></strong><br><small><?php echo esc_html( $g['address'] ); ?><?php echo $g['count'] ? esc_html( ' · ' . number_format_i18n( $g['rating'], 1 ) . '★ (' . number_format_i18n( $g['count'] ) . ')' ) : ''; ?></small></span>
									<a class="button button-small button-primary" href="<?php echo esc_url( self::action_url( 'add_google', array( 'place' => $g['id'] ) ) ); ?>"><?php esc_html_e( 'Add', 'terra-firma' ); ?></a></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-social-inline">
							<input type="hidden" name="action" value="tf_social_google_key">
							<input type="hidden" name="clear" value="1">
							<?php wp_nonce_field( 'tf_social_google_key' ); ?>
							<p class="description"><?php esc_html_e( 'Google key saved.', 'terra-firma' ); ?> <button class="button-link"><?php esc_html_e( 'Remove key', 'terra-firma' ); ?></button></p>
						</form>
					<?php endif; ?>
				</div>
				<div class="tf-social-tile tf-social-links">
					<?php
					$la   = $acc['links'] ?? null;
					$urls = array();
					foreach ( (array) ( $la['urls'] ?? array() ) as $u ) {
						$urls[] = $u['url'];
					}
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:block">
						<input type="hidden" name="action" value="tf_social_links">
						<?php wp_nonce_field( 'tf_social_links' ); ?>
						<label for="tf-links"><strong><?php esc_html_e( 'Hand-picked posts', 'terra-firma' ); ?></strong></label>
						<textarea id="tf-links" name="urls" rows="4" class="large-text code" placeholder="https://www.tiktok.com/@you/video/…&#10;https://x.com/you/status/…"><?php echo esc_textarea( implode( "\n", $urls ) ); ?></textarea>
						<button class="button" style="margin-top:6px"><?php esc_html_e( 'Save links', 'terra-firma' ); ?></button>
					</form>
					<p class="description"><?php esc_html_e( 'One link per line: TikTok, X, YouTube, Vimeo, Threads, Pinterest or any web page. Shown in the order listed. For Instagram and Facebook, connect the account instead.', 'terra-firma' ); ?></p>
				</div>
				<?php if ( class_exists( 'WooCommerce' ) && ! isset( $acc['woo'] ) ) : ?>
					<div class="tf-social-tile tf-social-woo">
						<a class="button" href="<?php echo esc_url( self::action_url( 'add_woo' ) ); ?>"><?php esc_html_e( 'Add WooCommerce reviews', 'terra-firma' ); ?></a>
						<p class="description"><?php esc_html_e( 'Your approved product reviews, as a testimonial wall.', 'terra-firma' ); ?></p>
					</div>
				<?php endif; ?>
			</div>

			<h2><?php esc_html_e( 'Connected', 'terra-firma' ); ?></h2>
			<?php if ( ! $acc ) : ?>
				<p><?php esc_html_e( 'Nothing connected yet.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<table class="widefat striped tf-social-table">
					<thead><tr>
						<th><?php esc_html_e( 'Account', 'terra-firma' ); ?></th>
						<th><?php esc_html_e( 'Posts', 'terra-firma' ); ?></th>
						<th><?php esc_html_e( 'Last update', 'terra-firma' ); ?></th>
						<th><?php esc_html_e( 'Status', 'terra-firma' ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
					<?php
					$pending = array();
					foreach ( $acc as $key => $a ) :
						$status = $a['error'] ? '<span class="tf-social-bad">● ' . esc_html( $a['error'] ) . '</span>' : '<span class="tf-social-ok">● ' . esc_html__( 'Working', 'terra-firma' ) . '</span>';
						if ( ! empty( $a['bad'] ) ) {
							$status .= '<br><span class="description">' . esc_html( sprintf( /* translators: %s: links */ __( 'Couldn’t read: %s', 'terra-firma' ), implode( ', ', (array) $a['bad'] ) ) ) . '</span>';
						}
						if ( ! empty( $a['pending'] ) ) {
							$pending[] = $key;
							$status = '<span class="description">' . esc_html__( 'Fetching…', 'terra-firma' ) . '</span>';
						}
						if ( ! $a['error'] && 'instagram' === $a['network'] && $a['expires'] ) {
							$status .= '<br><span class="description">' . esc_html__( 'Sign-in renews itself automatically.', 'terra-firma' ) . '</span>';
						}
						?>
						<tr>
							<td class="tf-social-acc">
								<?php if ( $a['avatar'] ) : ?>
									<img src="<?php echo esc_url( $a['avatar'] ); ?>" alt="" width="36" height="36">
								<?php else : ?>
									<span class="tf-social-ph tf-social-ph-<?php echo esc_attr( $a['network'] ); ?>"></span>
								<?php endif; ?>
								<span><strong><?php echo esc_html( TF_Social::label( $a ) ); ?></strong><?php if ( $a['link'] ) : ?><br><a href="<?php echo esc_url( $a['link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'terra-firma' ); ?></a><?php endif; ?></span>
							</td>
							<td><?php echo (int) count( TF_Social::posts( $key ) ); ?></td>
							<td><?php echo esc_html( self::ago( $a['fetched'] ) ); ?></td>
							<td><?php echo $status; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?></td>
							<td class="tf-social-actions">
								<a class="button button-small" href="<?php echo esc_url( self::action_url( 'refresh', array( 'key' => $key ) ) ); ?>"><?php esc_html_e( 'Update now', 'terra-firma' ); ?></a>
								<?php if ( $a['error'] && in_array( $a['network'], array( 'instagram', 'facebook' ), true ) && $hub[ $a['network'] ] ) : ?>
									<a class="button button-small button-primary" href="<?php echo esc_url( self::action_url( 'connect', array( 'network' => $a['network'] ) ) ); ?>"><?php esc_html_e( 'Reconnect', 'terra-firma' ); ?></a>
								<?php endif; ?>
								<a class="button button-small button-link-delete" href="<?php echo esc_url( self::action_url( 'remove', array( 'key' => $key ) ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Remove this account? Feeds using it stop showing its posts.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Remove', 'terra-firma' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . TF_Social::CPT ) ); ?>"><?php esc_html_e( 'Make a feed', 'terra-firma' ); ?></a></p>
				<?php if ( $pending && empty( $_GET['tf_fetched'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification -- only stops a second automatic fetch. ?>
					<script>
					(function (keys, nonce) {
						var i = 0;
						function next() {
							// Reload once to show the posts; the flag stops it fetching again if one is still running elsewhere.
							if (i >= keys.length) { location.replace(location.href.split('#')[0] + '&tf_fetched=1'); return; }
							var body = new FormData();
							body.append('action', 'tf_social_fetch');
							body.append('nonce', nonce);
							body.append('key', keys[i++]);
							fetch(ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' }).then(next, next);
						}
						next();
					})(<?php echo wp_json_encode( $pending ); ?>, <?php echo wp_json_encode( wp_create_nonce( 'tf_social_fetch' ) ); ?>);
					</script>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Feed editor                                                         */
	/* ------------------------------------------------------------------ */

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$css = '.tf-social-add{display:flex;flex-wrap:wrap;gap:16px;margin-bottom:24px}.tf-social-tile{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px;min-width:260px;flex:1 1 260px;max-width:440px}.tf-social-tile .description{margin-top:8px}.tf-social-tile form{display:flex;gap:6px;flex-wrap:wrap}.tf-social-tile input{flex:1;min-width:180px}'
			. '.tf-social-table td{vertical-align:middle}.tf-social-acc{display:flex;gap:10px;align-items:center}.tf-social-acc img,.tf-social-ph{width:36px;height:36px;border-radius:50%;object-fit:cover;display:inline-block;background:#dcdcde;flex:none}.tf-social-ph-youtube{background:#f00}.tf-social-ph-woo{background:#7f54b3}.tf-social-ph-facebook{background:#1877f2}'
			. '.tf-social-ok{color:#008a20}.tf-social-bad{color:#b32d2e}.tf-social-actions{white-space:nowrap;text-align:right}.tf-social-tile>strong{display:block;margin-bottom:8px}.tf-social-results{margin:10px 0;border-top:1px solid #f0f0f1}.tf-social-results li{display:flex;gap:8px;align-items:center;justify-content:space-between;padding:8px 0;margin:0;border-bottom:1px solid #f0f0f1}.tf-social-inline{display:block!important}.tf-social-ph-google{background:#34a853}.tf-social-ph-links{background:#50575e}';
		if ( 'terra-firma_page_' . self::PAGE === $hook || ( isset( $_GET['page'] ) && self::PAGE === $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_register_style( 'tf-social-admin', false, array(), TF_VERSION );
			wp_enqueue_style( 'tf-social-admin' );
			wp_add_inline_style( 'tf-social-admin', $css );
		}
		if ( TF_Social::CPT !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		wp_enqueue_style( 'tf-social' );
		wp_enqueue_script( 'tf-social' );
		wp_register_style( 'tf-social-admin', false, array(), TF_VERSION );
		wp_enqueue_style( 'tf-social-admin' );
		wp_add_inline_style(
			'tf-social-admin',
			'#tf_feed_settings .inside{margin:0;padding:0}.tf-fe{display:grid;grid-template-columns:320px 1fr;min-height:420px}.tf-fe-side{border-right:1px solid #dcdcde;padding:12px 16px;max-height:80vh;overflow:auto}.tf-fe-prev{padding:16px;background:#f6f7f7;overflow:auto;max-height:80vh}.tf-fe-prev.is-busy{opacity:.55}'
			. '.tf-fe h4{margin:18px 0 6px;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#50575e}.tf-fe h4:first-child{margin-top:4px}.tf-fe label{display:block;margin:4px 0}.tf-fe .row{display:flex;gap:8px;align-items:center;margin:6px 0}.tf-fe .row span{flex:1}.tf-fe input[type=number]{width:70px}.tf-fe select{max-width:100%}'
			. '.tf-fe-layouts{display:grid;grid-template-columns:repeat(4,1fr);gap:6px}.tf-fe-layouts label{margin:0;text-align:center;border:1px solid #dcdcde;border-radius:6px;padding:8px 2px;cursor:pointer;font-size:12px}.tf-fe-layouts input{position:absolute;opacity:0}.tf-fe-layouts label:has(input:checked){border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;color:#2271b1}'
			. '.tf-fe-mod{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;padding:16px}.tf-fe-mod .p{border:1px solid #dcdcde;border-radius:6px;overflow:hidden;background:#fff}.tf-fe-mod .p.off{opacity:.45}.tf-fe-mod img{width:100%;aspect-ratio:1;object-fit:cover;display:block}.tf-fe-mod .t{height:150px;padding:8px;font-size:12px;overflow:hidden}.tf-fe-mod .c{padding:6px 8px;font-size:12px}.tf-fe-mod input[type=url]{width:100%;font-size:12px}'
			. '@media(max-width:1100px){.tf-fe{grid-template-columns:1fr}.tf-fe-side{border-right:0;border-bottom:1px solid #dcdcde;max-height:none}}'
		);
		wp_add_inline_script(
			'tf-social',
			'jQuery(function($){var $f=$("#post"),$p=$(".tf-fe-prev"),t,x;function go(){clearTimeout(t);t=setTimeout(function(){if(x)x.abort();$p.addClass("is-busy");var d=$f.find("[name^=\'tf_feed\']").serializeArray();d.push({name:"action",value:"tf_feed_preview"},{name:"nonce",value:' . wp_json_encode( wp_create_nonce( 'tf_feed_preview' ) ) . '});x=$.post(ajaxurl,d).done(function(h){$p.html(h);if(window.tfSocialInit)tfSocialInit();}).always(function(){$p.removeClass("is-busy");});},250);}'
			. '$f.on("change input","[name^=\'tf_feed\']",go);$(document).on("change",".tf-fe-mod input[type=checkbox]",function(){$(this).closest(".p").toggleClass("off",this.checked);});'
			. '$(".tf-fe-layout input").on("change",function(){$(".tf-fe-only").each(function(){var l=$(this).data("for").split(" ");$(this).toggle(l.indexOf($(".tf-fe-layout input:checked").val())>-1);});}).trigger("change");'
			. '$("#tf-fe-copy").on("click",function(){var i=document.getElementById("tf-fe-sc");i.select();try{navigator.clipboard.writeText(i.value);}catch(e){document.execCommand("copy");}$(this).text(' . wp_json_encode( __( 'Copied', 'terra-firma' ) ) . ');});});'
		);
	}

	public static function boxes() {
		add_meta_box( 'tf_feed_settings', __( 'Feed', 'terra-firma' ), array( __CLASS__, 'box_settings' ), TF_Social::CPT, 'normal', 'high' );
		add_meta_box( 'tf_feed_posts', __( 'Posts – hide any, or link one to a product', 'terra-firma' ), array( __CLASS__, 'box_posts' ), TF_Social::CPT, 'normal', 'default' );
		add_meta_box( 'tf_feed_use', __( 'Use it', 'terra-firma' ), array( __CLASS__, 'box_use' ), TF_Social::CPT, 'side', 'default' );
	}

	public static function box_use( $post ) {
		echo '<p>' . esc_html__( 'Add the Social Feed block to a page and pick this feed, or paste this shortcode:', 'terra-firma' ) . '</p>';
		echo '<p><input type="text" readonly id="tf-fe-sc" class="widefat code" value="' . esc_attr( '[tf_feed id="' . (int) $post->ID . '"]' ) . '"> <button type="button" class="button" id="tf-fe-copy" style="margin-top:6px">' . esc_html__( 'Copy', 'terra-firma' ) . '</button></p>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Manage social accounts', 'terra-firma' ) . '</a></p>';
	}

	private static function num( $name, $val, $min, $max, $label ) {
		echo '<div class="row"><span>' . esc_html( $label ) . '</span><input type="number" name="tf_feed[' . esc_attr( $name ) . ']" value="' . (int) $val . '" min="' . (int) $min . '" max="' . (int) $max . '"></div>';
	}

	private static function check( $name, $on, $label, $only = '' ) {
		echo '<label' . ( $only ? ' class="tf-fe-only" data-for="' . esc_attr( $only ) . '"' : '' ) . '><input type="hidden" name="tf_feed[' . esc_attr( $name ) . ']" value="0"><input type="checkbox" name="tf_feed[' . esc_attr( $name ) . ']" value="1" ' . checked( $on, 1, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	public static function box_settings( $post ) {
		$f   = TF_Social::feed( $post->ID );
		$acc = TF_Social::accounts();
		if ( ! $acc ) {
			echo '<p style="padding:12px 16px">' . esc_html__( 'Connect an account first.', 'terra-firma' ) . ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Social Accounts', 'terra-firma' ) . '</a></p>';
			return;
		}
		if ( ! $f['sources'] && 'auto-draft' === $post->post_status && 1 === count( $acc ) ) {
			$f['sources'] = array_keys( $acc );
		}
		wp_nonce_field( 'tf_feed_save', 'tf_feed_nonce' );
		echo '<div class="tf-fe"><div class="tf-fe-side">';

		echo '<h4>' . esc_html__( 'Show posts from', 'terra-firma' ) . '</h4>';
		echo '<input type="hidden" name="tf_feed[sources][]" value="">';
		foreach ( $acc as $key => $a ) {
			echo '<label><input type="checkbox" name="tf_feed[sources][]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $f['sources'], true ), true, false ) . '> ' . esc_html( TF_Social::label( $a ) ) . '</label>';
		}
		if ( isset( $acc['woo'] ) ) {
			echo '<div class="row"><span>' . esc_html__( 'Reviews with at least', 'terra-firma' ) . '</span><select name="tf_feed[min_stars]">';
			for ( $i = 5; $i >= 1; $i-- ) {
				echo '<option value="' . (int) $i . '" ' . selected( $f['min_stars'], $i, false ) . '>' . esc_html( str_repeat( '★', $i ) ) . '</option>';
			}
			echo '</select></div>';
		}

		echo '<h4>' . esc_html__( 'Layout', 'terra-firma' ) . '</h4><div class="tf-fe-layouts tf-fe-layout">';
		foreach ( array( 'grid' => __( 'Grid', 'terra-firma' ), 'masonry' => __( 'Masonry', 'terra-firma' ), 'carousel' => __( 'Carousel', 'terra-firma' ), 'list' => __( 'List', 'terra-firma' ) ) as $k => $l ) {
			echo '<label><input type="radio" name="tf_feed[layout]" value="' . esc_attr( $k ) . '" ' . checked( $f['layout'], $k, false ) . '>' . esc_html( $l ) . '</label>';
		}
		echo '</div>';
		echo '<div class="tf-fe-only" data-for="grid masonry carousel">';
		self::num( 'cols][0', $f['cols'][0], 1, 8, __( 'Columns – desktop', 'terra-firma' ) );
		self::num( 'cols][1', $f['cols'][1], 1, 6, __( 'Columns – tablet', 'terra-firma' ) );
		self::num( 'cols][2', $f['cols'][2], 1, 4, __( 'Columns – phone', 'terra-firma' ) );
		echo '</div>';
		self::num( 'count', $f['count'], 1, 60, __( 'Posts to show', 'terra-firma' ) );
		self::num( 'gap', $f['gap'], 0, 40, __( 'Space between (px)', 'terra-firma' ) );
		self::num( 'radius', $f['radius'], 0, 30, __( 'Rounded corners (px)', 'terra-firma' ) );
		echo '<div class="tf-fe-only" data-for="carousel">';
		self::num( 'autoplay', $f['autoplay'], 0, 20, __( 'Slide every … seconds (0 = off)', 'terra-firma' ) );
		echo '</div>';

		echo '<h4>' . esc_html__( 'Details', 'terra-firma' ) . '</h4>';
		echo '<div class="row"><span>' . esc_html__( 'Captions', 'terra-firma' ) . '</span><select name="tf_feed[caption]">';
		foreach ( array( 'hover' => __( 'On hover', 'terra-firma' ), 'below' => __( 'Below each post', 'terra-firma' ), 'none' => __( 'Hidden', 'terra-firma' ) ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $f['caption'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></div>';
		self::check( 'header', $f['header'], __( 'Header with name and picture', 'terra-firma' ) );
		self::check( 'follow', $f['follow'], __( 'Follow button', 'terra-firma' ) );
		self::check( 'stats', $f['stats'], __( 'Likes, comments and views', 'terra-firma' ) );
		self::check( 'lightbox', $f['lightbox'], __( 'Open posts in a lightbox', 'terra-firma' ) );
		self::check( 'more', $f['more'], __( '“Load more” button', 'terra-firma' ), 'grid masonry list' );
		echo '<div class="row"><span>' . esc_html__( 'Shop button text', 'terra-firma' ) . '</span><input type="text" name="tf_feed[shop_text]" value="' . esc_attr( $f['shop_text'] ) . '" style="width:120px"></div>';

		echo '</div><div class="tf-fe-prev" aria-live="polite">' . TF_Social_Render::render( $f, 'tf-feed-preview' ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in render().
	}

	public static function box_posts( $post ) {
		$f     = TF_Social::feed( $post->ID );
		$posts = TF_Social_Render::merged( $f, 60, true );
		if ( ! $posts ) {
			echo '<p>' . esc_html__( 'Posts appear here once the feed has accounts and they’ve been checked. Save the feed after picking accounts.', 'terra-firma' ) . '</p>';
			return;
		}
		echo '<input type="hidden" name="tf_feed[hidden][]" value=""><div class="tf-fe-mod">';
		foreach ( $posts as $p ) {
			$img = $p['thumb'] ? $p['thumb'] : ( $p['image'] ?? '' );
			echo '<div class="p' . ( $p['hidden'] ? ' off' : '' ) . '">';
			if ( $img && 'review' !== $p['type'] ) {
				echo '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">';
			} else {
				echo '<div class="t">' . ( $p['rating'] ? esc_html( str_repeat( '★', (int) $p['rating'] ) ) . '<br>' : '' ) . esc_html( wp_trim_words( ( $p['title'] ? $p['title'] . ' – ' : '' ) . $p['text'], 30 ) ) . '</div>';
			}
			echo '<div class="c"><label><input type="checkbox" name="tf_feed[hidden][]" value="' . esc_attr( $p['uid'] ) . '" ' . checked( $p['hidden'], true, false ) . '> ' . esc_html__( 'Hide', 'terra-firma' ) . '</label>';
			if ( 'review' !== $p['type'] ) {
				echo '<input type="url" name="tf_feed[shop][' . esc_attr( $p['uid'] ) . ']" value="' . esc_attr( $f['shop'][ $p['uid'] ] ?? '' ) . '" placeholder="' . esc_attr__( 'Product link (optional)', 'terra-firma' ) . '">';
			}
			echo '</div></div>';
		}
		echo '</div>';
	}

	private static function posted() {
		// phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- checked by callers; cleaned in clean_feed().
		$in = isset( $_POST['tf_feed'] ) && is_array( $_POST['tf_feed'] ) ? wp_unslash( $_POST['tf_feed'] ) : array();
		$in['sources'] = array_filter( (array) ( $in['sources'] ?? array() ) );
		$in['hidden']  = array_filter( (array) ( $in['hidden'] ?? array() ) );
		return TF_Social::clean_feed( $in );
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['tf_feed_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['tf_feed_nonce'] ) ), 'tf_feed_save' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$f = self::posted();
		// Moderation only lists posts it can see; keep hidden/shop entries for posts that aren't loaded now.
		$old = TF_Social::feed( $post_id );
		$seen = array();
		foreach ( TF_Social_Render::merged( $old, 60, true ) as $p ) {
			$seen[ $p['uid'] ] = 1;
		}
		foreach ( $old['hidden'] as $uid ) {
			if ( ! isset( $seen[ $uid ] ) && ! in_array( $uid, $f['hidden'], true ) ) {
				$f['hidden'][] = $uid;
			}
		}
		foreach ( $old['shop'] as $uid => $url ) {
			if ( ! isset( $seen[ $uid ] ) && ! isset( $f['shop'][ $uid ] ) ) {
				$f['shop'][ $uid ] = $url;
			}
		}
		update_post_meta( $post_id, TF_Social::META, $f );
	}

	/** Fetches a new account from the Social Accounts page, for hosts where WordPress's scheduler doesn't run on its own. */
	public static function ajax_fetch() {
		check_ajax_referer( 'tf_social_fetch', 'nonce' );
		if ( ! current_user_can( TF_Social::cap() ) ) {
			wp_send_json_error( null, 403 );
		}
		$key = TF_Social::key( isset( $_POST['key'] ) ? wp_unslash( $_POST['key'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by key().
		$acc = TF_Social::account( $key );
		if ( $acc && ! empty( $acc['pending'] ) ) {
			TF_Social::refresh( $key );
		}
		wp_send_json_success();
	}

	public static function ajax_preview() {
		check_ajax_referer( 'tf_feed_preview', 'nonce' );
		if ( ! current_user_can( TF_Social::cap() ) ) {
			wp_die( '', '', 403 );
		}
		echo TF_Social_Render::render( self::posted(), 'tf-feed-preview' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in render().
		wp_die();
	}

	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'title' === $k ) {
				$out['tf_feed_sc']  = __( 'Shortcode', 'terra-firma' );
				$out['tf_feed_src'] = __( 'Accounts', 'terra-firma' );
			}
		}
		return $out;
	}

	public static function column( $col, $id ) {
		if ( 'tf_feed_sc' === $col ) {
			echo '<code>[tf_feed id="' . (int) $id . '"]</code>';
		} elseif ( 'tf_feed_src' === $col ) {
			$names = array();
			foreach ( TF_Social::feed( $id )['sources'] as $k ) {
				$names[] = TF_Social::label( TF_Social::account( $k ) );
			}
			echo esc_html( $names ? implode( ', ', $names ) : '—' );
		}
	}
}
