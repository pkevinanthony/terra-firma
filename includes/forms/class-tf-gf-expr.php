<?php
/**
 * A small, safe expression language for Gravity Forms modules (no eval).
 *
 * Used by conditional logic, conditional pricing and calculations, with the
 * same grammar in PHP (server-side truth) and JavaScript (live in the form):
 *
 *   {3} = "Student" AND ({5} > 10 OR NOT {7} contains "VIP")
 *   if({quantity} >= 10, 18, 25)      round({4} * 1.2, 2)     days({6}, {5})
 *
 * Values: numbers, "strings", {field id} or {field id.input}, true/false.
 * Operators: + - * / %  = != <> > >= < <=  contains, starts, ends  AND OR NOT (&& || !).
 * Functions: if, min, max, round, ceil, floor, abs, sum, avg, count, words, len, days, today, number.
 */

defined( 'ABSPATH' ) || exit;

class TF_GF_Expr {

	private $tokens = array();
	private $pos    = 0;
	private $get;

	/**
	 * Evaluate an expression.
	 *
	 * @param string   $src     The expression.
	 * @param callable $resolve Function( string $field_id ) returning a string, number or array of strings.
	 * @return mixed|null The value, or null when the expression is invalid.
	 */
	public static function evaluate( $src, $resolve ) {
		$src = trim( (string) $src );
		if ( '' === $src ) {
			return null;
		}
		$e      = new self();
		$e->get = $resolve;
		try {
			$e->tokens = self::tokenize( $src );
			$v         = $e->parse_or();
			if ( $e->pos < count( $e->tokens ) ) {
				return null;
			}
			return $v;
		} catch ( Exception $ex ) {
			return null;
		}
	}

	public static function truthy( $v ) {
		if ( is_bool( $v ) ) {
			return $v;
		}
		if ( is_int( $v ) || is_float( $v ) ) {
			return 0.0 !== (float) $v;
		}
		$v = trim( (string) $v );
		return '' !== $v && '0' !== $v && 'false' !== strtolower( $v );
	}

	/** Field ids used in an expression, e.g. array( '3', '4.1' ). */
	public static function fields( $src ) {
		preg_match_all( '/\{(\d+(?:\.\d+)?)\}/', (string) $src, $m );
		return array_values( array_unique( $m[1] ) );
	}

	/** Resolver for the values posted in the current request. */
	public static function post_resolver( $form, $extra = array() ) {
		return function ( $id ) use ( $form, $extra ) {
			if ( isset( $extra[ $id ] ) ) {
				return $extra[ $id ];
			}
			if ( false !== strpos( $id, '.' ) ) {
				return self::clean( rgpost( 'input_' . str_replace( '.', '_', $id ) ) );
			}
			$field = GFAPI::get_field( $form, (int) $id );
			if ( ! $field ) {
				return '';
			}
			if ( is_array( $field->inputs ) && $field->inputs ) {
				$vals = array();
				foreach ( $field->inputs as $in ) {
					$v = self::clean( rgpost( 'input_' . str_replace( '.', '_', $in['id'] ) ) );
					if ( '' !== $v ) {
						$vals[] = $v;
					}
				}
				return 'checkbox' === $field->type || 'option' === $field->type ? $vals : implode( ' ', $vals );
			}
			$v = rgpost( 'input_' . (int) $id );
			if ( is_array( $v ) ) {
				return array_values( array_filter( array_map( array( __CLASS__, 'clean' ), $v ), 'strlen' ) );
			}
			return self::clean( $v );
		};
	}

	/** Resolver for a saved entry. */
	public static function entry_resolver( $form, $entry ) {
		return function ( $id ) use ( $form, $entry ) {
			if ( false !== strpos( $id, '.' ) ) {
				return self::clean( rgar( $entry, $id ) );
			}
			$field = GFAPI::get_field( $form, (int) $id );
			if ( ! $field ) {
				return '';
			}
			if ( is_array( $field->inputs ) && $field->inputs ) {
				$vals = array();
				foreach ( $field->inputs as $in ) {
					$v = self::clean( rgar( $entry, (string) $in['id'] ) );
					if ( '' !== $v ) {
						$vals[] = $v;
					}
				}
				return 'checkbox' === $field->type ? $vals : implode( ' ', $vals );
			}
			return self::clean( rgar( $entry, (string) $id ) );
		};
	}

	/** Strip Gravity Forms' "value|price" suffix and unslash. */
	public static function clean( $v ) {
		if ( is_array( $v ) ) {
			return implode( ', ', array_map( array( __CLASS__, 'clean' ), $v ) );
		}
		$v = wp_unslash( (string) $v );
		if ( preg_match( '/^(.*)\|-?[0-9.,]+$/s', $v, $m ) ) {
			$v = $m[1];
		}
		return trim( $v );
	}

	/* ---------------- Tokenizer ---------------- */

	private static function tokenize( $s ) {
		$out = array();
		$i   = 0;
		$n   = strlen( $s );
		while ( $i < $n ) {
			$c = $s[ $i ];
			if ( ctype_space( $c ) ) {
				$i++;
				continue;
			}
			if ( '{' === $c ) {
				$j = strpos( $s, '}', $i );
				if ( false === $j ) {
					throw new Exception( 'brace' );
				}
				$out[] = array( 'f', trim( substr( $s, $i + 1, $j - $i - 1 ) ) );
				$i     = $j + 1;
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$j   = $i + 1;
				$str = '';
				while ( $j < $n && $s[ $j ] !== $c ) {
					if ( '\\' === $s[ $j ] && $j + 1 < $n ) {
						$j++;
					}
					$str .= $s[ $j ];
					$j++;
				}
				if ( $j >= $n ) {
					throw new Exception( 'quote' );
				}
				$out[] = array( 's', $str );
				$i     = $j + 1;
				continue;
			}
			if ( preg_match( '/\G\d+(?:\.\d+)?/', $s, $m, 0, $i ) ) {
				$out[] = array( 'n', (float) $m[0] );
				$i    += strlen( $m[0] );
				continue;
			}
			if ( preg_match( '/\G(>=|<=|!=|<>|==|&&|\|\||[-+*\/%=<>!(),])/', $s, $m, 0, $i ) ) {
				$map   = array( '==' => '=', '<>' => '!=', '&&' => 'and', '||' => 'or', '!' => 'not' );
				$out[] = array( 'o', isset( $map[ $m[0] ] ) ? $map[ $m[0] ] : $m[0] );
				$i    += strlen( $m[0] );
				continue;
			}
			if ( preg_match( '/\G[A-Za-z_][A-Za-z0-9_]*/', $s, $m, 0, $i ) ) {
				$w = strtolower( $m[0] );
				if ( in_array( $w, array( 'and', 'or', 'not', 'contains', 'starts', 'ends' ), true ) ) {
					$out[] = array( 'o', $w );
				} elseif ( 'true' === $w || 'false' === $w ) {
					$out[] = array( 'b', 'true' === $w );
				} else {
					$out[] = array( 'w', $w );
				}
				$i += strlen( $m[0] );
				continue;
			}
			throw new Exception( 'char' );
		}
		return $out;
	}

	/* ---------------- Parser / evaluator ---------------- */

	private function peek( $v = null ) {
		if ( ! isset( $this->tokens[ $this->pos ] ) ) {
			return false;
		}
		$t = $this->tokens[ $this->pos ];
		return null === $v ? $t : ( 'o' === $t[0] && $t[1] === $v );
	}

	private function eat( $v ) {
		if ( ! $this->peek( $v ) ) {
			throw new Exception( 'expected ' . $v );
		}
		$this->pos++;
	}

	private function parse_or() {
		$l = $this->parse_and();
		while ( $this->peek( 'or' ) ) {
			$this->pos++;
			$r = $this->parse_and();
			$l = self::truthy( $l ) || self::truthy( $r );
		}
		return $l;
	}

	private function parse_and() {
		$l = $this->parse_not();
		while ( $this->peek( 'and' ) ) {
			$this->pos++;
			$r = $this->parse_not();
			$l = self::truthy( $l ) && self::truthy( $r );
		}
		return $l;
	}

	private function parse_not() {
		if ( $this->peek( 'not' ) ) {
			$this->pos++;
			return ! self::truthy( $this->parse_not() );
		}
		return $this->parse_cmp();
	}

	private function parse_cmp() {
		$l = $this->parse_add();
		foreach ( array( '>=', '<=', '!=', '=', '>', '<', 'contains', 'starts', 'ends' ) as $op ) {
			if ( $this->peek( $op ) ) {
				$this->pos++;
				return self::compare( $l, $op, $this->parse_add() );
			}
		}
		return $l;
	}

	public static function compare( $l, $op, $r ) {
		if ( in_array( $op, array( 'contains', 'starts', 'ends' ), true ) ) {
			$r = strtolower( self::str( $r ) );
			if ( is_array( $l ) ) {
				if ( 'contains' === $op ) {
					foreach ( $l as $x ) {
						if ( strtolower( (string) $x ) === $r ) {
							return true;
						}
					}
				}
				$l = implode( ', ', $l );
			}
			$l = strtolower( self::str( $l ) );
			if ( 'contains' === $op ) {
				return '' === $r || false !== strpos( $l, $r );
			}
			if ( 'starts' === $op ) {
				return 0 === strpos( $l, $r );
			}
			return '' === $r || substr( $l, -strlen( $r ) ) === $r;
		}
		if ( is_array( $l ) ) {
			$l = implode( ', ', $l );
		}
		if ( is_array( $r ) ) {
			$r = implode( ', ', $r );
		}
		$ln = self::num_or_null( $l );
		$rn = self::num_or_null( $r );
		if ( null !== $ln && null !== $rn ) {
			$l = $ln;
			$r = $rn;
		} else {
			$l = strtolower( self::str( $l ) );
			$r = strtolower( self::str( $r ) );
		}
		switch ( $op ) {
			case '=':
				return $l == $r; // phpcs:ignore Universal.Operators.StrictComparisons -- numbers or lowercased strings.
			case '!=':
				return $l != $r; // phpcs:ignore Universal.Operators.StrictComparisons
			case '>':
				return $l > $r;
			case '>=':
				return $l >= $r;
			case '<':
				return $l < $r;
			default:
				return $l <= $r;
		}
	}

	private function parse_add() {
		$l = $this->parse_mul();
		while ( $this->peek( '+' ) || $this->peek( '-' ) ) {
			$op = $this->tokens[ $this->pos ][1];
			$this->pos++;
			$r = $this->parse_mul();
			$l = '+' === $op ? self::num( $l ) + self::num( $r ) : self::num( $l ) - self::num( $r );
		}
		return $l;
	}

	private function parse_mul() {
		$l = $this->parse_unary();
		while ( $this->peek( '*' ) || $this->peek( '/' ) || $this->peek( '%' ) ) {
			$op = $this->tokens[ $this->pos ][1];
			$this->pos++;
			$r = self::num( $this->parse_unary() );
			$a = self::num( $l );
			if ( '*' === $op ) {
				$l = $a * $r;
			} elseif ( 0.0 === (float) $r ) {
				$l = 0;
			} else {
				$l = '/' === $op ? $a / $r : fmod( $a, $r );
			}
		}
		return $l;
	}

	private function parse_unary() {
		if ( $this->peek( '-' ) ) {
			$this->pos++;
			return -self::num( $this->parse_unary() );
		}
		if ( $this->peek( '+' ) ) {
			$this->pos++;
			return self::num( $this->parse_unary() );
		}
		return $this->parse_primary();
	}

	private function parse_primary() {
		$t = $this->peek();
		if ( ! $t ) {
			throw new Exception( 'end' );
		}
		$this->pos++;
		switch ( $t[0] ) {
			case 'n':
			case 's':
			case 'b':
				return $t[1];
			case 'f':
				$v = call_user_func( $this->get, $t[1] );
				return null === $v ? '' : $v;
			case 'w':
				$args = array();
				$this->eat( '(' );
				if ( ! $this->peek( ')' ) ) {
					$args[] = $this->parse_or();
					while ( $this->peek( ',' ) ) {
						$this->pos++;
						$args[] = $this->parse_or();
					}
				}
				$this->eat( ')' );
				return self::call( $t[1], $args );
			case 'o':
				if ( '(' === $t[1] ) {
					$v = $this->parse_or();
					$this->eat( ')' );
					return $v;
				}
		}
		throw new Exception( 'unexpected' );
	}

	private static function call( $fn, $a ) {
		$flat = array();
		foreach ( $a as $x ) {
			foreach ( (array) $x as $y ) {
				$flat[] = $y;
			}
		}
		$nums = array_map( array( __CLASS__, 'num' ), $flat );
		switch ( $fn ) {
			case 'if':
				return self::truthy( isset( $a[0] ) ? $a[0] : false ) ? ( isset( $a[1] ) ? $a[1] : '' ) : ( isset( $a[2] ) ? $a[2] : '' );
			case 'min':
				return $nums ? min( $nums ) : 0;
			case 'max':
				return $nums ? max( $nums ) : 0;
			case 'sum':
				return array_sum( $nums );
			case 'avg':
				return $nums ? array_sum( $nums ) / count( $nums ) : 0;
			case 'count':
				return count( array_filter( array_map( array( __CLASS__, 'str' ), $flat ), 'strlen' ) );
			case 'round':
				return round( self::num( isset( $a[0] ) ? $a[0] : 0 ), (int) self::num( isset( $a[1] ) ? $a[1] : 0 ) );
			case 'ceil':
				return ceil( self::num( isset( $a[0] ) ? $a[0] : 0 ) );
			case 'floor':
				return floor( self::num( isset( $a[0] ) ? $a[0] : 0 ) );
			case 'abs':
				return abs( self::num( isset( $a[0] ) ? $a[0] : 0 ) );
			case 'number':
				return self::num( isset( $a[0] ) ? $a[0] : 0 );
			case 'len':
				return function_exists( 'mb_strlen' ) ? mb_strlen( self::str( isset( $a[0] ) ? $a[0] : '' ) ) : strlen( self::str( isset( $a[0] ) ? $a[0] : '' ) );
			case 'words':
				$s = trim( self::str( isset( $a[0] ) ? $a[0] : '' ) );
				return '' === $s ? 0 : count( preg_split( '/\s+/u', $s ) );
			case 'today':
				return wp_date( 'Y-m-d' );
			case 'days':
				$x = self::date_ts( isset( $a[0] ) ? $a[0] : '' );
				$y = self::date_ts( isset( $a[1] ) ? $a[1] : '' );
				return ( $x && $y ) ? (int) round( ( $x - $y ) / DAY_IN_SECONDS ) : 0;
		}
		throw new Exception( 'function' );
	}

	private static function date_ts( $v ) {
		$v = trim( self::str( $v ) );
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m ) ) {
			return gmmktime( 12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] );
		}
		if ( preg_match( '/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $v, $m ) ) {
			return gmmktime( 12, 0, 0, (int) $m[1], (int) $m[2], (int) $m[3] ); // m/d/Y (Gravity Forms' default).
		}
		return 0;
	}

	public static function str( $v ) {
		if ( is_array( $v ) ) {
			return implode( ', ', $v );
		}
		if ( is_bool( $v ) ) {
			return $v ? '1' : '';
		}
		return (string) $v;
	}

	private static function num_or_null( $v ) {
		if ( is_bool( $v ) ) {
			return $v ? 1.0 : 0.0;
		}
		if ( is_int( $v ) || is_float( $v ) ) {
			return (float) $v;
		}
		$s = trim( (string) $v );
		if ( '' === $s ) {
			return null;
		}
		$c = preg_replace( '/[^0-9.\-]/', '', str_replace( ',', '', $s ) );
		if ( '' === $c || ! is_numeric( $c ) ) {
			return null;
		}
		// Only treat it as a number when it looks like one ("$1,200.50", "12", "-3").
		return preg_match( '/^[^0-9A-Za-z]{0,3}-?[0-9][0-9,]*(\.[0-9]+)?\s*[^0-9A-Za-z]{0,3}$/u', $s ) ? (float) $c : null;
	}

	public static function num( $v ) {
		if ( is_array( $v ) ) {
			$t = 0;
			foreach ( $v as $x ) {
				$t += self::num( $x );
			}
			return $t;
		}
		$n = self::num_or_null( $v );
		return null === $n ? 0.0 : $n;
	}

	/* ---------------- The same language in JavaScript ---------------- */

	/** Defines window.tfExpr.evaluate(src, resolve) and tfExpr.formResolver(formId). */
	public static function js() {
		return <<<'JS'
(function(){if(window.tfExpr){return;}
function truthy(v){if(typeof v==='boolean'){return v;}if(typeof v==='number'){return v!==0;}if(Array.isArray(v)){return v.length>0;}v=String(v==null?'':v).trim();return v!==''&&v!=='0'&&v.toLowerCase()!=='false';}
function str(v){if(Array.isArray(v)){return v.join(', ');}if(typeof v==='boolean'){return v?'1':'';}return v==null?'':String(v);}
function numOrNull(v){if(typeof v==='boolean'){return v?1:0;}if(typeof v==='number'){return v;}var s=String(v==null?'':v).trim();if(s===''){return null;}
if(!/^[^0-9A-Za-z]{0,3}-?[0-9][0-9,]*(\.[0-9]+)?\s*[^0-9A-Za-z]{0,3}$/.test(s)){return null;}var c=s.replace(/,/g,'').replace(/[^0-9.\-]/g,'');var n=parseFloat(c);return isNaN(n)?null:n;}
function num(v){if(Array.isArray(v)){return v.reduce(function(a,x){return a+num(x);},0);}var n=numOrNull(v);return n===null?0:n;}
function tokenize(s){var out=[],i=0,n=s.length,m;while(i<n){var c=s[i];if(/\s/.test(c)){i++;continue;}
if(c==='{'){var j=s.indexOf('}',i);if(j<0){throw 'brace';}out.push(['f',s.slice(i+1,j).trim()]);i=j+1;continue;}
if(c==='"'||c==="'"){var k=i+1,st='';while(k<n&&s[k]!==c){if(s[k]==='\\'&&k+1<n){k++;}st+=s[k];k++;}if(k>=n){throw 'quote';}out.push(['s',st]);i=k+1;continue;}
var r=s.slice(i);if((m=/^\d+(?:\.\d+)?/.exec(r))){out.push(['n',parseFloat(m[0])]);i+=m[0].length;continue;}
if((m=/^(>=|<=|!=|<>|==|&&|\|\||[-+*\/%=<>!(),])/.exec(r))){var map={'==':'=','<>':'!=','&&':'and','||':'or','!':'not'};out.push(['o',map[m[0]]||m[0]]);i+=m[0].length;continue;}
if((m=/^[A-Za-z_][A-Za-z0-9_]*/.exec(r))){var w=m[0].toLowerCase();if(['and','or','not','contains','starts','ends'].indexOf(w)>-1){out.push(['o',w]);}else if(w==='true'||w==='false'){out.push(['b',w==='true']);}else{out.push(['w',w]);}i+=m[0].length;continue;}
throw 'char';}return out;}
function compare(l,op,r){if(op==='contains'||op==='starts'||op==='ends'){r=str(r).toLowerCase();if(Array.isArray(l)){if(op==='contains'&&l.some(function(x){return String(x).toLowerCase()===r;})){return true;}l=l.join(', ');}l=str(l).toLowerCase();
if(op==='contains'){return r===''||l.indexOf(r)>-1;}if(op==='starts'){return l.indexOf(r)===0;}return r===''||l.slice(-r.length)===r;}
if(Array.isArray(l)){l=l.join(', ');}if(Array.isArray(r)){r=r.join(', ');}var ln=numOrNull(l),rn=numOrNull(r);if(ln!==null&&rn!==null){l=ln;r=rn;}else{l=str(l).toLowerCase();r=str(r).toLowerCase();}
switch(op){case '=':return l==r;case '!=':return l!=r;case '>':return l>r;case '>=':return l>=r;case '<':return l<r;default:return l<=r;}}
function dateTs(v){v=str(v).trim();var m;if((m=/^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(v))){return Date.UTC(+m[1],m[2]-1,+m[3]);}if((m=/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/.exec(v))){return Date.UTC(+m[3],m[1]-1,+m[2]);}return 0;}
function call(fn,a){var flat=[];a.forEach(function(x){(Array.isArray(x)?x:[x]).forEach(function(y){flat.push(y);});});var nums=flat.map(num);
switch(fn){case 'if':return truthy(a[0])?(a.length>1?a[1]:''):(a.length>2?a[2]:'');case 'min':return nums.length?Math.min.apply(null,nums):0;case 'max':return nums.length?Math.max.apply(null,nums):0;
case 'sum':return nums.reduce(function(x,y){return x+y;},0);case 'avg':return nums.length?nums.reduce(function(x,y){return x+y;},0)/nums.length:0;case 'count':return flat.filter(function(x){return str(x)!=='';}).length;
case 'round':var p=Math.pow(10,num(a[1]||0));return Math.round(num(a[0])*p)/p;case 'ceil':return Math.ceil(num(a[0]));case 'floor':return Math.floor(num(a[0]));case 'abs':return Math.abs(num(a[0]));case 'number':return num(a[0]);
case 'len':return str(a[0]).length;case 'words':var s=str(a[0]).trim();return s?s.split(/\s+/).length:0;
case 'today':var d=new Date();return d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2);
case 'days':var x=dateTs(a[0]),y=dateTs(a[1]);return x&&y?Math.round((x-y)/86400000):0;}throw 'function';}
function evaluate(src,get){src=String(src||'').trim();if(!src){return null;}var t,p=0;try{t=tokenize(src);}catch(e){return null;}
function peek(v){var k=t[p];if(!k){return false;}return v===undefined?k:(k[0]==='o'&&k[1]===v);}function eat(v){if(!peek(v)){throw 'expected';}p++;}
function pOr(){var l=pAnd();while(peek('or')){p++;var r=pAnd();l=truthy(l)||truthy(r);}return l;}
function pAnd(){var l=pNot();while(peek('and')){p++;var r=pNot();l=truthy(l)&&truthy(r);}return l;}
function pNot(){if(peek('not')){p++;return !truthy(pNot());}return pCmp();}
function pCmp(){var l=pAdd(),ops=['>=','<=','!=','=','>','<','contains','starts','ends'];for(var i=0;i<ops.length;i++){if(peek(ops[i])){p++;return compare(l,ops[i],pAdd());}}return l;}
function pAdd(){var l=pMul();while(peek('+')||peek('-')){var op=t[p][1];p++;var r=pMul();l=op==='+'?num(l)+num(r):num(l)-num(r);}return l;}
function pMul(){var l=pUn();while(peek('*')||peek('/')||peek('%')){var op=t[p][1];p++;var r=num(pUn()),a=num(l);l=op==='*'?a*r:(r===0?0:(op==='/'?a/r:a%r));}return l;}
function pUn(){if(peek('-')){p++;return -num(pUn());}if(peek('+')){p++;return num(pUn());}return pPrim();}
function pPrim(){var k=peek();if(!k){throw 'end';}p++;if(k[0]==='n'||k[0]==='s'||k[0]==='b'){return k[1];}if(k[0]==='f'){var v=get(k[1]);return v==null?'':v;}
if(k[0]==='w'){var args=[];eat('(');if(!peek(')')){args.push(pOr());while(peek(',')){p++;args.push(pOr());}}eat(')');return call(k[1],args);}
if(k[0]==='o'&&k[1]==='('){var v2=pOr();eat(')');return v2;}throw 'unexpected';}
try{var v=pOr();return p<t.length?null:v;}catch(e){return null;}}
function clean(v){v=String(v==null?'':v);var m=/^([\s\S]*)\|-?[0-9.,]+$/.exec(v);return (m?m[1]:v).trim();}
function formResolver(formId){var form=document.getElementById('gform_'+formId);return function(id){if(!form){return '';}
var hidden=function(el){var li=el.closest('.gfield');return li&&li.style.display==='none';};
if(id.indexOf('.')>-1){var el=form.querySelector('[name="input_'+id+'"]');if(!el||hidden(el)){return '';}if((el.type==='checkbox'||el.type==='radio')&&!el.checked){return '';}return clean(el.value);}
var els=form.querySelectorAll('[name="input_'+id+'"],[name="input_'+id+'[]"],[name^="input_'+id+'."]'),vals=[],multi=false;
els.forEach(function(el){if(hidden(el)){return;}if(el.type==='checkbox'){multi=true;if(el.checked){vals.push(clean(el.value));}return;}if(el.type==='radio'){if(el.checked){vals.push(clean(el.value));}return;}
if(el.tagName==='SELECT'&&el.multiple){multi=true;Array.prototype.forEach.call(el.selectedOptions,function(o){vals.push(clean(o.value));});return;}if(String(el.value).trim()!==''){vals.push(clean(el.value));}});
return multi?vals:vals.join(' ');};}
window.tfExpr={evaluate:evaluate,truthy:truthy,num:num,str:str,formResolver:formResolver};})();
JS;
	}
}
