<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Maintenance_Mode extends TF_Module {

	public $id       = 'maintenance_mode';
	public $category = 'utilities';

	public function title() {
		return __( 'Maintenance Mode', 'terra-firma' );
	}

	public function description() {
		return __( 'Visitors see a maintenance page (HTTP 503, so search engines come back later) in one of several modern, mobile-friendly designs, with an optional countdown. Logged-in users with the roles below see the normal site.', 'terra-firma' );
	}

	/** id => array( name, short description ). */
	public static function templates() {
		return array(
			'minimal'   => array( __( 'Minimal', 'terra-firma' ), __( 'Clean and light, centred.', 'terra-firma' ) ),
			'split'     => array( __( 'Split screen', 'terra-firma' ), __( 'Photo or colour on one side.', 'terra-firma' ) ),
			'aurora'    => array( __( 'Aurora', 'terra-firma' ), __( 'Dark, soft moving glow.', 'terra-firma' ) ),
			'countdown' => array( __( 'Countdown', 'terra-firma' ), __( 'Big timer to your return.', 'terra-firma' ) ),
			'bold'      => array( __( 'Bold', 'terra-firma' ), __( 'Large type on your colour.', 'terra-firma' ) ),
			'classic'   => array( __( 'Classic', 'terra-firma' ), __( 'One solid colour.', 'terra-firma' ) ),
		);
	}

	public function fields() {
		return array(
			array( 'key' => 'template', 'type' => 'custom', 'label' => __( 'Design', 'terra-firma' ), 'default' => 'minimal' ),
			array( 'key' => 'heading', 'type' => 'text', 'label' => __( 'Heading', 'terra-firma' ), 'default' => __( 'We’ll be right back', 'terra-firma' ) ),
			array( 'key' => 'message', 'type' => 'html', 'rows' => 3, 'label' => __( 'Message', 'terra-firma' ), 'default' => __( 'The site is undergoing scheduled maintenance. Please check back soon.', 'terra-firma' ) ),
			array( 'key' => 'logo', 'type' => 'image', 'label' => __( 'Logo (optional)', 'terra-firma' ), 'default' => '', 'description' => __( 'Shown above the heading. Leave empty to show the site name.', 'terra-firma' ) ),
			array( 'key' => 'accent', 'type' => 'color', 'label' => __( 'Accent colour', 'terra-firma' ), 'default' => '#4f46e5' ),
			array( 'key' => 'image', 'type' => 'image', 'label' => __( 'Background photo (Split screen)', 'terra-firma' ), 'default' => '', 'description' => __( 'Without a photo, the accent colour is used as a gradient.', 'terra-firma' ) ),
			array( 'key' => 'back_at', 'type' => 'datetime', 'label' => __( 'Back online at (optional)', 'terra-firma' ), 'default' => '', 'description' => __( 'Shows a countdown and tells search engines when to return. Site time zone.', 'terra-firma' ) ),
			array( 'key' => 'email', 'type' => 'email', 'label' => __( 'Contact email (optional)', 'terra-firma' ), 'default' => '', 'placeholder' => 'hello@example.com' ),
			array( 'key' => 'bg', 'type' => 'color', 'label' => __( 'Classic: background colour', 'terra-firma' ), 'default' => '#1d2327' ),
			array( 'key' => 'fg', 'type' => 'color', 'label' => __( 'Classic: text colour', 'terra-firma' ), 'default' => '#ffffff' ),
			array(
				'key'     => 'bypass_roles',
				'type'    => 'multicheck',
				'label'   => __( 'Roles that see the live site', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array( 'administrator', 'editor' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Template picker                                                     */
	/* ------------------------------------------------------------------ */

	public function render_custom( $field, $name, $value ) {
		if ( 'template' !== $field['key'] ) {
			return;
		}
		$value = isset( self::templates()[ $value ] ) ? $value : 'minimal';
		echo '<div class="tf-mm-grid" role="radiogroup">';
		foreach ( self::templates() as $id => $t ) {
			$preview = wp_nonce_url( admin_url( 'admin-post.php?action=tf_maintenance_preview&template=' . $id ), 'tf_maintenance_preview' );
			printf(
				'<label class="tf-mm-tile"><input type="radio" name="%1$s" value="%2$s" %3$s /><span class="tf-mm-thumb tf-mm-%2$s" aria-hidden="true"><i></i><b></b><b></b><em></em></span><span class="tf-mm-meta"><strong>%4$s</strong><span>%5$s</span></span><a class="tf-mm-preview" href="%6$s" target="_blank" rel="noopener">%7$s ↗</a></label>',
				esc_attr( $name ),
				esc_attr( $id ),
				checked( $value, $id, false ),
				esc_html( $t[0] ),
				esc_html( $t[1] ),
				esc_url( $preview ),
				esc_html__( 'Preview', 'terra-firma' )
			);
		}
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'Preview shows the design with your saved text, even while maintenance mode is off. Save to update it.', 'terra-firma' ) . '</p>';
	}

	public function sanitize_custom( $field, $value, $old_value ) {
		$v = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
		return isset( self::templates()[ $v ] ) ? $v : 'minimal';
	}

	/* ------------------------------------------------------------------ */
	/* Front end                                                           */
	/* ------------------------------------------------------------------ */

	public function init() {
		add_action( 'template_redirect', array( $this, 'gate' ), 1 );
		add_action( 'admin_bar_menu', array( $this, 'flag' ), 100 );
	}

	public function gate() {
		if ( is_user_logged_in() && ( current_user_can( 'manage_options' ) || $this->user_has_role( $this->get( 'bypass_roles', array( 'administrator' ) ) ) ) ) {
			return;
		}
		if ( is_robots() ) {
			return;
		}
		$this->output( (string) $this->get( 'template', 'minimal' ), true );
	}

	/** Admins can preview any design, even with the module switched off. */
	public static function preview() {
		check_admin_referer( 'tf_maintenance_preview' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$me = TF_Plugin::instance()->module( 'maintenance_mode' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above.
		$me->output( isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : 'minimal', false );
	}

	/** Unix time of "back online at", or 0. */
	private function back_at() {
		$v = (string) $this->get( 'back_at', '' );
		if ( '' === $v ) {
			return 0;
		}
		try {
			$d = new DateTime( $v, wp_timezone() );
			return $d->getTimestamp();
		} catch ( Exception $e ) {
			return 0;
		}
	}

	/** Black or white, whichever reads better on a colour. */
	private static function ink( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$c = array();
		foreach ( str_split( $hex, 2 ) as $i => $h ) {
			$x     = hexdec( $h ) / 255;
			$c[ $i ] = $x <= 0.03928 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 );
		}
		$l = 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		return $l > 0.36 ? '#111111' : '#ffffff';
	}

	public function output( $template, $live ) {
		$template = isset( self::templates()[ $template ] ) ? $template : 'minimal';
		$heading  = (string) $this->get( 'heading', __( 'We’ll be right back', 'terra-firma' ) );
		$message  = (string) $this->get( 'message', '' );
		$logo     = (string) $this->get( 'logo', '' );
		$image    = (string) $this->get( 'image', '' );
		$email    = (string) $this->get( 'email', '' );
		$accent   = sanitize_hex_color( (string) $this->get( 'accent', '#4f46e5' ) );
		$accent   = $accent ? $accent : '#4f46e5';
		$bg       = sanitize_hex_color( (string) $this->get( 'bg', '#1d2327' ) );
		$fg       = sanitize_hex_color( (string) $this->get( 'fg', '#ffffff' ) );
		$back     = $this->back_at();
		$site     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		if ( $live ) {
			status_header( 503 );
			header( 'Retry-After: ' . ( $back > time() ? min( 7 * DAY_IN_SECONDS, $back - time() ) : 3600 ) );
		} else {
			status_header( 200 );
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		$brand = $logo
			? '<img class="logo" src="' . esc_url( $logo ) . '" alt="' . esc_attr( $site ) . '" />'
			: '<span class="site">' . esc_html( $site ) . '</span>';
		$body  = '<h1>' . esc_html( $heading ) . '</h1><div class="msg">' . wp_kses_post( wpautop( $message ) ) . '</div>';
		$timer = $back > time()
			? '<div class="timer" data-until="' . (int) $back . '" aria-live="polite"><span><b data-u="d">0</b><small>' . esc_html__( 'days', 'terra-firma' ) . '</small></span><span><b data-u="h">00</b><small>' . esc_html__( 'hours', 'terra-firma' ) . '</small></span><span><b data-u="m">00</b><small>' . esc_html__( 'minutes', 'terra-firma' ) . '</small></span><span><b data-u="s">00</b><small>' . esc_html__( 'seconds', 'terra-firma' ) . '</small></span></div>'
			: '';
		$contact = $email ? '<p class="contact">' . esc_html__( 'Need us?', 'terra-firma' ) . ' <a href="mailto:' . esc_attr( antispambot( $email ) ) . '">' . esc_html( antispambot( $email ) ) . '</a></p>' : '';
		$status  = '<p class="status"><i></i>' . esc_html__( 'Scheduled maintenance', 'terra-firma' ) . '</p>';
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex" />
<meta name="color-scheme" content="light dark" />
<title><?php echo esc_html( $heading . ' — ' . $site ); ?></title>
<style>
:root{--a:<?php echo esc_html( $accent ); ?>;--on-a:<?php echo esc_html( self::ink( $accent ) ); ?>;--bg:<?php echo esc_html( (string) $bg ); ?>;--fg:<?php echo esc_html( (string) $fg ); ?>}
*,*::before,*::after{box-sizing:border-box}
html,body{margin:0;min-height:100%}
body{min-height:100vh;min-height:100dvh;font:400 clamp(16px,1.1vw + 12px,19px)/1.6 ui-sans-serif,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}
h1{font-size:clamp(2rem,4.5vw + 1rem,3.6rem);line-height:1.08;letter-spacing:-.025em;margin:.35em 0 .3em;font-weight:750;text-wrap:balance}
.msg{opacity:.78;max-width:34rem;text-wrap:pretty}.msg p{margin:0 0 .8em}
a{color:inherit;text-underline-offset:3px}
.logo{max-height:56px;max-width:220px;width:auto;display:block}
.site{font-weight:700;letter-spacing:-.01em;font-size:1.05rem}
.status{display:inline-flex;align-items:center;gap:.55em;font-size:.8rem;font-weight:600;letter-spacing:.04em;text-transform:uppercase;margin:0}
.status i{width:.6em;height:.6em;border-radius:50%;background:var(--a);box-shadow:0 0 0 0 var(--a);animation:pulse 2s infinite}
@keyframes pulse{70%{box-shadow:0 0 0 .55em transparent}100%{box-shadow:0 0 0 0 transparent}}
.timer{display:flex;gap:clamp(.5rem,2vw,1rem);margin:1.6rem 0 .4rem;flex-wrap:wrap}
.timer span{display:flex;flex-direction:column;align-items:center;min-width:4.2rem;padding:.7rem .6rem;border-radius:14px;background:color-mix(in srgb,currentColor 7%,transparent)}
.timer b{font-size:clamp(1.4rem,3vw,2rem);font-variant-numeric:tabular-nums;line-height:1.1;font-weight:700}
.timer small{font-size:.7rem;opacity:.6;text-transform:uppercase;letter-spacing:.06em}
.contact{font-size:.92rem;opacity:.75;margin:1.6rem 0 0}
@media (max-width:480px){.timer{flex-wrap:nowrap;gap:.4rem;width:100%}.timer span{flex:1 1 0;min-width:0;padding:.6rem .2rem}}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}

<?php if ( 'minimal' === $template ) : ?>
body{display:grid;place-items:center;padding:clamp(24px,6vw,64px);background:#fafaf9;color:#18181b}
main{width:100%;max-width:40rem;text-align:center;display:flex;flex-direction:column;align-items:center}
.brand{margin-bottom:2.2rem}
.status{color:var(--a);background:color-mix(in srgb,var(--a) 10%,transparent);padding:.45em .9em;border-radius:99px}
.msg{margin:0 auto}
.timer{justify-content:center}
.timer span{background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.06),0 0 0 1px rgba(0,0,0,.06)}
@media (prefers-color-scheme:dark){body{background:#0c0c0e;color:#f4f4f5}.timer span{background:#18181b;box-shadow:0 0 0 1px rgba(255,255,255,.08)}}
<?php elseif ( 'split' === $template ) : ?>
body{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,1fr);background:#fff;color:#111827}
.side{position:relative;min-height:100vh;min-height:100dvh;background:<?php echo $image ? 'url(' . esc_url( $image ) . ') center/cover no-repeat' : 'linear-gradient(135deg,var(--a),color-mix(in srgb,var(--a) 45%,#000))'; ?>}
.side::after{content:"";position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.45),transparent 55%)}
.side .brand{position:absolute;left:clamp(24px,4vw,48px);bottom:clamp(24px,4vw,48px);z-index:1;color:#fff}
.side .logo{filter:drop-shadow(0 2px 10px rgba(0,0,0,.3))}
main{display:flex;flex-direction:column;justify-content:center;padding:clamp(32px,7vw,96px)}
.status{color:var(--a)}
@media (max-width:820px){body{grid-template-columns:1fr}.side{min-height:38vh}main{padding:32px 24px 48px}}
@media (prefers-color-scheme:dark){body{background:#0b0f19;color:#e5e7eb}}
<?php elseif ( 'aurora' === $template ) : ?>
body{display:grid;place-items:center;padding:24px;background:#070b18;color:#eef2ff;overflow:hidden;position:relative}
.glow{position:fixed;inset:-20vmax;z-index:0;filter:blur(70px);opacity:.75}
.glow i{position:absolute;width:55vmax;height:55vmax;border-radius:50%;mix-blend-mode:screen;animation:drift 22s ease-in-out infinite alternate}
.glow i:nth-child(1){background:var(--a);left:5%;top:0}
.glow i:nth-child(2){background:color-mix(in srgb,var(--a) 30%,#06b6d4);right:0;top:20%;animation-duration:28s;animation-delay:-6s}
.glow i:nth-child(3){background:color-mix(in srgb,var(--a) 40%,#ec4899);left:25%;bottom:-10%;animation-duration:32s;animation-delay:-12s}
@keyframes drift{50%{transform:translate(8vmax,-6vmax) scale(1.15)}100%{transform:translate(-6vmax,5vmax) scale(.9)}}
main{position:relative;z-index:1;width:100%;max-width:38rem;padding:clamp(28px,5vw,52px);border-radius:28px;background:rgba(15,23,42,.45);border:1px solid rgba(255,255,255,.12);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);box-shadow:0 30px 80px rgba(0,0,0,.35)}
.brand{margin-bottom:1.6rem}
.status{color:#c7d2fe}
.timer span{background:rgba(255,255,255,.08)}
<?php elseif ( 'countdown' === $template ) : ?>
body{display:grid;place-items:center;padding:clamp(24px,5vw,56px);background:radial-gradient(1200px 600px at 50% -10%,color-mix(in srgb,var(--a) 35%,transparent),transparent 60%),#0a0a0a;color:#fafafa;text-align:center}
main{width:100%;max-width:52rem;display:flex;flex-direction:column;align-items:center}
.brand{margin-bottom:2rem}
.status{color:color-mix(in srgb,var(--a) 60%,#fff)}
.timer{justify-content:center;gap:clamp(.5rem,2.5vw,1.25rem);margin:2.2rem 0 1.2rem}
.timer span{flex:0 1 auto;min-width:clamp(4.4rem,16vw,8.5rem);padding:clamp(.8rem,2.5vw,1.4rem) .5rem;border-radius:20px;background:linear-gradient(180deg,rgba(255,255,255,.09),rgba(255,255,255,.03));border:1px solid rgba(255,255,255,.1)}
.timer b{font-size:clamp(2rem,7vw,4.4rem);font-weight:800;letter-spacing:-.03em}
.msg{margin:0 auto}
.bar{width:min(26rem,80%);height:6px;border-radius:9px;background:rgba(255,255,255,.1);overflow:hidden;margin:2rem auto .5rem}
.bar i{display:block;height:100%;width:40%;border-radius:9px;background:var(--a);animation:slide 1.6s ease-in-out infinite}
@keyframes slide{0%{transform:translateX(-110%)}100%{transform:translateX(260%)}}
<?php elseif ( 'bold' === $template ) : ?>
body{display:flex;flex-direction:column;background:var(--a);color:var(--on-a);padding:clamp(24px,5vw,64px)}
header,footer{display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap}
main{flex:1;display:flex;flex-direction:column;justify-content:center;padding:2rem 0}
h1{font-size:clamp(3rem,10vw,8.5rem);line-height:.92;letter-spacing:-.05em;font-weight:850;max-width:12ch;margin:.2em 0 .35em}
.msg{opacity:.85;font-size:clamp(1.05rem,1.4vw,1.3rem);max-width:36rem}
.status i{background:var(--on-a);box-shadow:none;animation:blink 1.4s steps(2) infinite}
@keyframes blink{50%{opacity:.2}}
.timer span{background:color-mix(in srgb,var(--on-a) 12%,transparent)}
.contact{margin:0;opacity:.9}
<?php else : ?>
body{display:grid;place-items:center;background:var(--bg);color:var(--fg);text-align:center;padding:24px}
main{max-width:40rem;display:flex;flex-direction:column;align-items:center}
.brand{margin-bottom:1.5rem}
.timer{justify-content:center}
.msg{margin:0 auto}
<?php endif; ?>
</style>
</head>
<body>
<?php if ( 'split' === $template ) : ?>
<div class="side" role="img" aria-label=""><div class="brand"><?php echo $brand; // phpcs:ignore WordPress.Security.EscapeOutput -- built above. ?></div></div>
<main><?php echo $status . $body . $timer . $contact; // phpcs:ignore WordPress.Security.EscapeOutput -- built above. ?></main>
<?php elseif ( 'bold' === $template ) : ?>
<header><div class="brand"><?php echo $brand; // phpcs:ignore WordPress.Security.EscapeOutput ?></div><?php echo $status; // phpcs:ignore WordPress.Security.EscapeOutput ?></header>
<main><?php echo $body . $timer; // phpcs:ignore WordPress.Security.EscapeOutput ?></main>
<footer><?php echo $contact; // phpcs:ignore WordPress.Security.EscapeOutput ?><span style="opacity:.7;font-size:.85rem">&copy; <?php echo esc_html( gmdate( 'Y' ) . ' ' . $site ); ?></span></footer>
<?php else : ?>
<?php if ( 'aurora' === $template ) : ?><div class="glow" aria-hidden="true"><i></i><i></i><i></i></div><?php endif; ?>
<main>
<div class="brand"><?php echo $brand; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
<?php echo $status . $body; // phpcs:ignore WordPress.Security.EscapeOutput ?>
<?php echo $timer; // phpcs:ignore WordPress.Security.EscapeOutput ?>
<?php if ( 'countdown' === $template && ! $timer ) : ?><div class="bar" aria-hidden="true"><i></i></div><?php endif; ?>
<?php echo $contact; // phpcs:ignore WordPress.Security.EscapeOutput ?>
</main>
<?php endif; ?>
<?php if ( $timer ) : ?>
<script>
(function(){var t=document.querySelector('.timer');if(!t)return;var end=+t.getAttribute('data-until')*1000,p=function(n){return(n<10?'0':'')+n};
function tick(){var s=Math.max(0,Math.floor((end-Date.now())/1000));var v={d:Math.floor(s/86400),h:p(Math.floor(s%86400/3600)),m:p(Math.floor(s%3600/60)),s:p(s%60)};
for(var k in v){var e=t.querySelector('[data-u="'+k+'"]');if(e)e.textContent=v[k];}
if(!s){clearInterval(i);setTimeout(function(){location.reload()},30000);}}
var i=setInterval(tick,1000);tick();})();
</script>
<?php endif; ?>
</body>
</html>
		<?php
		exit;
	}

	public function flag( $bar ) {
		if ( current_user_can( 'manage_options' ) ) {
			$bar->add_node(
				array(
					'id'     => 'tf-maintenance',
					'parent' => 'top-secondary',
					'title'  => '<span style="background:#d63638;color:#fff;padding:2px 8px;border-radius:3px">' . esc_html__( 'Maintenance ON', 'terra-firma' ) . '</span>',
					'href'   => admin_url( 'admin.php?page=terra-firma-modules#module-maintenance_mode' ),
				)
			);
		}
	}
}

add_action( 'admin_post_tf_maintenance_preview', array( 'TF_Mod_Maintenance_Mode', 'preview' ) );

return new TF_Mod_Maintenance_Mode();
