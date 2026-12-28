<?php
/**
 * What the site's own articles and canons, and the calendar's Prolog, say on a verse, in the Bible pages: from the
 * Scripture Index plugin (scrx_chapter()), which finds the verses they cite and quote. A verse
 * they speak of has their number after it; it opens them under the verse. Never in the
 * services or the Scripture reading. Without that plugin nothing is shown.
 *
 * The index is numbered as the King James. data/verse-map.json (tools/build_verse_map.py)
 * says where each verse of the other Bibles is there.
 */

namespace PrayerRule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Articles {

	/** Post type => the heading its works stand under, in this order. */
	const GROUPS = array(
		'patristic-work'    => 'From the Fathers',
		'canon'             => 'From the Canons',
		'old-believer-work' => 'From Old Believer writers',
		'scrx_prolog'       => 'From the Prolog',       // the calendar's, each entry under its day (Scripture Index 0.4.0)
	);

	const LONG = 12;        // more verses than this at once, and it is the chapter that is spoken of
	const OPEN = 5;         // works of a kind shown before "Show all"

	private static $map = null;

	public static function available() {
		return function_exists( 'scrx_chapter' );
	}

	/** The address at which an editor removes a passage (Scripture Index 0.3.0), or '' for everyone else. */
	public static function remove_url() {
		return function_exists( 'scrx_may_remove' ) && scrx_may_remove() ? esc_url_raw( rest_url( 'scrx/v1/passage/' ) ) : '';
	}

	/** Where the verses of a chapter as shown are in the King James: label => list of array( code, chapter, verse ). */
	private static function where( $t, $code, $c, array $verses ) {
		$labels = array_map( 'strval', array_column( $verses, 0 ) );
		$out    = array();
		if ( 'PSA' === $code && BibleMap::greek_view( $t ) ) {
			$i = 0;
			foreach ( BibleMap::hebrew_parts( $c ) as $p ) {
				$h = Bible::chapter( $t, 'PSA', $p[0] );
				$n = $h ? count( $h['verses'] ) : 0;
				for ( $v = max( 1, $p[1] ); $v <= ( $p[1] ? min( $p[2], $n ) : $n ); $v++ ) {
					if ( isset( $labels[ $i ] ) ) {
						$out[ $labels[ $i++ ] ] = array( array( 'PSA', $p[0], $v ) );
					}
				}
			}
			return $out;
		}
		if ( null === self::$map ) {
			$file      = PRAYER_RULE_DIR . 'data/verse-map.json';
			self::$map = is_readable( $file ) ? (array) json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$row = self::$map[ $t ][ $code ][ $c ] ?? null;
		foreach ( $labels as $i => $l ) {
			if ( null === $row ) {
				if ( ctype_digit( $l ) ) {
					$out[ $l ] = array( array( $code, (int) $c, (int) $l ) );
				}
				continue;
			}
			foreach ( ! empty( $row[ $i ] ) ? explode( '+', $row[ $i ] ) : array() as $x ) {
				if ( preg_match( '/^(?:(\w+) )?(\d+):(\d+)/', $x, $m ) ) {
					$out[ $l ][] = array( '' !== $m[1] ? $m[1] : $code, (int) $m[2], (int) $m[3] );
				}
			}
		}
		return $out;
	}

	/**
	 * What is said on a chapter as shown: label => rows of scrx_chapter(), the works on the
	 * chapter as a whole under ''.
	 */
	public static function on( $t, $code, $c, array $verses ) {
		if ( ! self::available() ) {
			return array();
		}
		$where = self::where( $t, $code, $c, $verses );
		$rows  = array();
		foreach ( $where as $places ) {
			foreach ( $places as $p ) {
				$k = $p[0] . ' ' . $p[1];
				if ( ! isset( $rows[ $k ] ) ) {
					$rows[ $k ] = array();
					foreach ( scrx_chapter( $p[0], $p[1] ) as $r ) {
						if ( ! $r['from'] || $r['to'] - $r['from'] >= self::LONG ) {
							$rows[ $k ][0][] = $r;
							continue;
						}
						for ( $v = $r['from']; $v <= $r['to']; $v++ ) {
							$rows[ $k ][ $v ][] = $r;
						}
					}
				}
			}
		}
		$out   = array();
		$whole = array();
		foreach ( $where as $label => $places ) {
			foreach ( $places as $p ) {
				$k = $p[0] . ' ' . $p[1];
				if ( isset( $rows[ $k ][ $p[2] ] ) ) {
					$out[ $label ] = array_merge( $out[ $label ] ?? array(), $rows[ $k ][ $p[2] ] );
				}
				$whole[ $k ] = $rows[ $k ][0] ?? array();
			}
		}
		$whole = array_merge( ...array_values( $whole ) );
		if ( $whole ) {
			$out[''] = $whole;
		}
		return $out;
	}

	/**
	 * Each work once, a canon or a speech of a debate apart from the next, by its fullest passage: group => list of
	 * rows. Passages chosen by hand for the verse (how: topic) stand for their work, one for each speaker.
	 */
	private static function works( array $rows ) {
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['weight'] <=> $a['weight'];
			}
		);
		$out  = array_fill_keys( array_keys( self::GROUPS ), array() );
		$seen = array();
		$hand = array();
		foreach ( $rows as $r ) {
			if ( 'topic' === $r['how'] ) {
				$hand[ $r['post'] ] = true;
			}
		}
		foreach ( $rows as $r ) {
			if ( isset( $hand[ $r['post'] ] ) && 'topic' !== $r['how'] ) {
				continue;
			}
			$k = $r['post'] . '|' . $r['where'] . '|' . $r['author'];
			if ( isset( $out[ $r['type'] ] ) && ! isset( $seen[ $k ] ) ) {
				$seen[ $k ]          = true;
				$out[ $r['type'] ][] = $r;
			}
		}
		return array_filter( $out );
	}

	/** How many works speak of each verse: label => number. */
	public static function counts( array $on ) {
		unset( $on[''] );
		return array_map(
			function ( $rows ) {
				return count( self::works( $rows ), COUNT_RECURSIVE ) ? array_sum( array_map( 'count', self::works( $rows ) ) ) : 0;
			},
			$on
		);
	}

	/** The number after a verse that opens what is said on it. */
	public static function mark( $label, array $counts ) {
		$n = $counts[ $label ] ?? 0;
		if ( ! $n ) {
			return '';
		}
		/* translators: 1: how many, 2: verse number */
		$say = sprintf( _n( '%1$d work on verse %2$s', '%1$d works on verse %2$s', $n, 'prayer-rule' ), $n, $label );
		return ' <button type="button" class="prb-art" data-verse="' . esc_attr( $label ) . '" aria-expanded="false" title="' . esc_attr( $say ) . '" aria-label="' . esc_attr( $say ) . '">' . (int) $n . '</button>';
	}

	/** With curly quotation marks, as in the articles themselves: the site's font draws a plain one as a closing mark. */
	private static function t( $s ) {
		return function_exists( 'scrx_curly' ) ? scrx_curly( $s ) : html_entity_decode( wptexturize( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/** A link that opens the page at the passage, where the browser can (a text fragment). */
	private static function link( array $r ) {
		$words = preg_split( '/\s+/u', trim( (string) preg_replace( '/^…\s*/u', '', self::t( $r['words'] ) ) ), 7 );
		$start = count( $words ) > 6 && 'added' !== $r['how'] ? implode( ' ', array_slice( $words, 0, 6 ) ) : '';
		return esc_url( $r['url'] ) . ( '' !== $start ? '#:~:text=' . esc_attr( str_replace( '-', '%2D', rawurlencode( $start ) ) ) : '' );
	}

	/** The works, by kind. A passage that says little more than the verse is shown with what is about it (Scripture Index 0.5.0). */
	public static function html( array $rows ) {
		$html = '';
		foreach ( self::works( $rows ) as $type => $list ) {
			$html .= '<h3>' . esc_html( self::GROUPS[ $type ] ) . '</h3><ul>';
			foreach ( $list as $i => $r ) {
				$words = '' !== $r['words'] && function_exists( 'scrx_wider' ) && 'added' !== $r['how'] ? scrx_wider( $r['post'], $r['words'] ) : $r['words'];
				$html .= '<li data-scrx-passage data-passage="' . (int) $r['id'] . '"' . ( $i >= self::OPEN ? ' hidden' : '' ) . '><p class="prb-art-work">' . ( '' !== $r['author'] ? esc_html( $r['author'] ) . ', ' : '' )
					. '<a href="' . self::link( $r ) . '">' . esc_html( self::t( $r['title'] ) ) . '</a>' . ( '' !== $r['where'] ? ', ' . esc_html( $r['where'] ) : '' ) . '</p>'
					. ( '' !== $words ? '<div class="prb-art-words" data-scrx-text><p>' . implode( '</p><p>', array_map( 'nl2br', array_map( 'esc_html', preg_split( '/\n\s*\n/', self::t( $words ) ) ) ) ) . '</p></div>' : '' )
					. ( '' !== $words && 'added' !== $r['how'] && function_exists( 'scrx_context_button' ) ? scrx_context_button( $r['id'] < 0 ? 'passage:' . -$r['id'] : 'row:' . $r['id'] ) . ' ' : '' ) . '</li>';
			}
			$html .= '</ul>';
			if ( count( $list ) > self::OPEN ) {
				/* translators: %d: how many */
				$html .= '<button type="button" class="prb-art-all">' . esc_html( sprintf( __( 'Show all %d', 'prayer-rule' ), count( $list ) ) ) . '</button>';
			}
		}
		return $html;
	}

	/** REST bible/articles: what is said on one verse of a chapter as shown. */
	public static function rest( \WP_REST_Request $req ) {
		if ( ! Access::can_read() ) {
			return array( 'html' => '' );
		}
		BibleMap::$hebrew = 'hebrew' === (string) $req['numbering'];
		$t    = (string) $req['t'];
		$code = (string) $req['book'];
		$c    = (int) $req['c'];
		$text = BibleMap::has_chapter( $t, $code, $c ) ? BibleMap::text( $t, $code, $c ) : null;
		$on   = $text ? self::on( $t, $code, $c, $text['verses'] ) : array();
		$v    = (string) $req['v'];
		$out  = rest_ensure_response(
			array(
				'html' => '' !== $v && isset( $on[ $v ] ) ? self::html( $on[ $v ] ) : '',
				'n'    => self::counts( $on )[ $v ] ?? 0,
			)
		);
		if ( '' !== self::remove_url() ) {
			$out->header( 'Cache-Control', 'no-store' );
		}
		return $out;
	}
}
