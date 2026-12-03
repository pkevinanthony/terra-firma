<?php
/**
 * Live SEO scoring: score a page with proposed values before anything is
 * saved, so an AI agent (or a person) sees the improvement immediately.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Live {

	/** Analyzer input for a post, with optional overrides. */
	private static function input( $post, $over = array() ) {
		$title = TF_SEO::title_for_post( $post );
		if ( isset( $over['title'] ) && '' !== (string) $over['title'] ) {
			$title = false !== strpos( (string) $over['title'], '%' ) ? TF_SEO::render( (string) $over['title'], $post ) : (string) $over['title'];
		}
		$desc = TF_SEO::description_for_post( $post, false );
		if ( isset( $over['description'] ) ) {
			$desc = (string) $over['description'];
		}
		return array(
			'title'       => $title,
			'description' => $desc,
			'keyword'     => isset( $over['focus_keyword'] ) ? (string) $over['focus_keyword'] : TF_SEO::get( $post->ID, 'focus_keyword' ),
			'slug'        => isset( $over['slug'] ) ? (string) $over['slug'] : $post->post_name,
			'content'     => isset( $over['content'] ) ? (string) $over['content'] : $post->post_content,
			'site_host'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		);
	}

	/**
	 * Current vs proposed score for a post.
	 *
	 * @return array|WP_Error before, after, change, fixed (checks now passing), broken, remaining.
	 */
	public static function preview( $post_id, $changes ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'tf_seo_no_post', __( 'That post does not exist.', 'terra-firma' ) );
		}
		$a = TF_SEO_Analyzer::analyze( self::input( $post ) );
		$b = TF_SEO_Analyzer::analyze( self::input( $post, (array) $changes ) );
		return self::compare( $a, $b );
	}

	/** Score any draft values (nothing is saved). */
	public static function check( $values ) {
		$values = (array) $values;
		if ( ! empty( $values['post_id'] ) && get_post( (int) $values['post_id'] ) ) {
			return self::preview( (int) $values['post_id'], $values );
		}
		$res = TF_SEO_Analyzer::analyze( array_merge( array( 'site_host' => (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), array_intersect_key( $values, array_flip( array( 'title', 'description', 'keyword', 'slug', 'content' ) ) ), isset( $values['focus_keyword'] ) ? array( 'keyword' => $values['focus_keyword'] ) : array() ) );
		return array(
			'score'  => $res['score'],
			'grade'  => TF_SEO_Analyzer::grade( $res['score'] ),
			'todo'   => array_values( array_map( array( __CLASS__, 'check_out' ), array_filter( $res['checks'], function ( $c ) { return 'pass' !== $c['status']; } ) ) ),
			'passed' => count( array_filter( $res['checks'], function ( $c ) { return 'pass' === $c['status']; } ) ),
			'stats'  => $res['stats'],
		);
	}

	private static function check_out( $c ) {
		return array( 'id' => $c['id'], 'status' => $c['status'], 'message' => $c['message'], 'weight' => $c['weight'] );
	}

	private static function compare( $a, $b ) {
		$by = function ( $res ) {
			$o = array();
			foreach ( $res['checks'] as $c ) {
				$o[ $c['id'] ] = $c;
			}
			return $o;
		};
		$ca     = $by( $a );
		$cb     = $by( $b );
		$fixed  = array();
		$broken = array();
		foreach ( $cb as $id => $c ) {
			$was = $ca[ $id ]['status'] ?? 'fail';
			if ( 'pass' === $c['status'] && 'pass' !== $was ) {
				$fixed[] = $c['message'];
			} elseif ( 'pass' !== $c['status'] && 'pass' === $was ) {
				$broken[] = $c['message'];
			}
		}
		return array(
			'before'    => $a['score'],
			'after'     => $b['score'],
			'change'    => $b['score'] - $a['score'],
			'grade'     => TF_SEO_Analyzer::grade( $b['score'] ),
			'fixed'     => $fixed,
			'broken'    => $broken,
			'remaining' => array_values( array_map( array( __CLASS__, 'check_out' ), array_filter( $cb, function ( $c ) { return 'pass' !== $c['status']; } ) ) ),
		);
	}
}
