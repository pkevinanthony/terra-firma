<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Code extends TF_El_Widget {

	const ID = 'code';

	protected $scripts = array( 'tf-el-code' );

	public function get_icon() {
		return 'eicon-code';
	}

	public function get_keywords() {
		return array( 'code', 'snippet', 'syntax', 'highlight', 'copy', 'developer' );
	}

	protected function register_controls() {
		$this->section( 'c_code', __( 'Code', 'terra-firma' ) );
		$this->textarea( 'code', __( 'Code', 'terra-firma' ), "function greet(name) {\n  // Say hello\n  return `Hello, \${name}!`;\n}\n\nconsole.log(greet('world'));", array( 'rows' => 12 ) );
		$this->select(
			'lang',
			__( 'Language', 'terra-firma' ),
			array(
				'js'    => 'JavaScript',
				'ts'    => 'TypeScript',
				'php'   => 'PHP',
				'html'  => 'HTML',
				'css'   => 'CSS',
				'py'    => 'Python',
				'sh'    => 'Shell',
				'json'  => 'JSON',
				'sql'   => 'SQL',
				'plain' => __( 'Plain text', 'terra-firma' ),
			),
			'js'
		);
		$this->text( 'label', __( 'Label (file name or title)', 'terra-firma' ), '' );
		$this->toggle( 'numbers', __( 'Line numbers', 'terra-firma' ) );
		$this->toggle( 'copy', __( 'Copy button', 'terra-firma' ) );
		$this->toggle( 'highlight', __( 'Color the code', 'terra-firma' ) );
		$this->text( 'lines', __( 'Highlight lines', 'terra-firma' ), '', array( 'placeholder' => '2, 5-7' ) );
		$this->toggle( 'wrap', __( 'Wrap long lines', 'terra-firma' ), '' );
		$this->select( 'theme', __( 'Theme', 'terra-firma' ), array( 'dark' => __( 'Dark', 'terra-firma' ), 'light' => __( 'Light', 'terra-firma' ) ), 'dark' );
		$this->end();
		$this->section( 's_code', __( 'Box', 'terra-firma' ), 'style' );
		$this->slider( 'size', __( 'Text size', 'terra-firma' ), '{{WRAPPER}} .tf-code pre', 'font-size', array( 'size' => 14, 'unit' => 'px' ), array( 'px' => array( 'min' => 10, 'max' => 24 ) ) );
		$this->slider( 'max_h', __( 'Maximum height (0 = none)', 'terra-firma' ), '{{WRAPPER}} .tf-code pre', 'max-height', array( 'size' => 0, 'unit' => 'px' ), array( 'px' => array( 'min' => 0, 'max' => 1200 ) ) );
		$this->box( 'box', '{{WRAPPER}} .tf-code', false );
		$this->end();
	}

	private static function lines( $spec ) {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', (string) $spec ) as $p ) {
			if ( preg_match( '/^(\d+)(?:-(\d+))?$/', $p, $m ) ) {
				$a = (int) $m[1];
				$b = isset( $m[2] ) ? min( (int) $m[2], $a + 500 ) : $a;
				for ( $i = $a; $i <= $b; $i++ ) {
					$out[] = $i;
				}
			}
		}
		return $out;
	}

	protected function render() {
		$s     = $this->s();
		$code  = rtrim( str_replace( "\r\n", "\n", (string) $s['code'] ) );
		$names = array( 'js' => 'JavaScript', 'ts' => 'TypeScript', 'php' => 'PHP', 'html' => 'HTML', 'css' => 'CSS', 'py' => 'Python', 'sh' => 'Shell', 'json' => 'JSON', 'sql' => 'SQL', 'plain' => '' );
		$lang  = isset( $names[ $s['lang'] ] ) ? $s['lang'] : 'plain';
		$label = '' !== (string) $s['label'] ? $s['label'] : $names[ $lang ];
		$hl    = array_flip( self::lines( $s['lines'] ) );
		$cls   = 'tf-code tf-code-' . ( 'light' === $s['theme'] ? 'light' : 'dark' ) . ( self::on( $s, 'numbers' ) ? ' tf-code-num' : '' ) . ( self::on( $s, 'wrap' ) ? ' tf-code-wrap' : '' );
		echo '<figure class="' . esc_attr( $cls ) . '" data-tf-code="' . esc_attr( wp_json_encode( array( 'lang' => $lang, 'hl' => self::on( $s, 'highlight' ), 'copied' => __( 'Copied', 'terra-firma' ), 'failed' => __( 'Copy failed', 'terra-firma' ) ) ) ) . '">';
		if ( '' !== $label || self::on( $s, 'copy' ) ) {
			echo '<figcaption class="tf-code-bar"><span class="tf-code-label">' . esc_html( $label ) . '</span>';
			if ( self::on( $s, 'copy' ) ) {
				echo '<button type="button" class="tf-code-copy" hidden><svg viewBox="0 0 20 20" aria-hidden="true"><rect x="6.5" y="6.5" width="10" height="11" rx="2" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M13.5 6.5V4.5a2 2 0 0 0-2-2h-6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h1" fill="none" stroke="currentColor" stroke-width="1.6"/></svg><span>' . esc_html__( 'Copy', 'terra-firma' ) . '</span></button><span class="tf-code-said screen-reader-text" aria-live="polite"></span>';
			}
			echo '</figcaption>';
		}
		echo '<pre tabindex="0"><code class="language-' . esc_attr( $lang ) . '">';
		foreach ( explode( "\n", $code ) as $i => $line ) {
			echo '<span class="tf-code-line' . ( isset( $hl[ $i + 1 ] ) ? ' is-hl' : '' ) . '">' . esc_html( $line ) . '</span>';
		}
		echo '</code></pre></figure>';
	}
}
