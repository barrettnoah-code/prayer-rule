<?php
/**
 * Which chapters of the Bible a reader has marked as read. A member's are kept with the account
 * (user meta "prayer_rule_bible_read"), so that they are the same on every device; a visitor's
 * are kept in the browser only (assets/bible-progress.js) and added to the account at the first
 * visit after logging in.
 *
 * What is kept is not "chapter 3 of the Douay-Rheims" but the text itself, named by its place in
 * the King James ("MAT 5"; the Psalms as in the Greek, "PSA 50"). So a chapter read in one Bible
 * is read in the others, wherever they number it. A chapter that holds two of these places
 * counts as read when both are.
 *
 * It is not encrypted, unlike a member's prayer rule, and no screen in WordPress shows it.
 */

namespace PrayerRule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BibleProgress {

	const META = 'prayer_rule_bible_read';

	/** Brenton's Jeremiah and Proverbs from here on are in the order of the Greek: chapter => places. */
	const BRENTON = array(
		'JER' => array(
			25 => array( 'JER 25a' ), 26 => array( 'JER 46' ), 27 => array( 'JER 50' ), 28 => array( 'JER 51' ), 29 => array( 'JER 47' ),
			30 => array( 'JER 49' ), 31 => array( 'JER 48' ), 32 => array( 'JER 25b' ), 33 => array( 'JER 26' ), 34 => array( 'JER 27' ),
			35 => array( 'JER 28' ), 36 => array( 'JER 29' ), 37 => array( 'JER 30' ), 38 => array( 'JER 31' ), 39 => array( 'JER 32' ),
			40 => array( 'JER 33' ), 41 => array( 'JER 34' ), 42 => array( 'JER 35' ), 43 => array( 'JER 36' ), 44 => array( 'JER 37' ),
			45 => array( 'JER 38' ), 46 => array( 'JER 39' ), 47 => array( 'JER 40' ), 48 => array( 'JER 41' ), 49 => array( 'JER 42' ),
			50 => array( 'JER 43' ), 51 => array( 'JER 44', 'JER 45' ),
		),
		'PRO' => array( 24 => array( 'PRO 24', 'PRO 30', 'PRO 31a' ), 31 => array( 'PRO 31b' ) ),
		'JOL' => array( 2 => array( 'JOL 2a' ), 3 => array( 'JOL 2b' ), 4 => array( 'JOL 3' ) ),
		'MAL' => array( 3 => array( 'MAL 3', 'MAL 4' ) ),
		'DAG' => array( 3 => array( 'DAN 3', 'S3Y 1' ) ),
	);

	/** The Douay-Rheims has the additions to Esther and Daniel inside those books. */
	const DOUAY = array(
		'EST' => array( 10 => array( 'EST 10', 'ESG 10' ), 11 => array( 'ESG 11' ), 12 => array( 'ESG 12' ), 13 => array( 'ESG 13' ), 14 => array( 'ESG 14' ), 15 => array( 'ESG 15' ), 16 => array( 'ESG 16' ) ),
		'DAN' => array( 3 => array( 'DAN 3', 'S3Y 1' ), 13 => array( 'SUS 1' ), 14 => array( 'BEL 1' ) ),
	);

	/** Chapters that another Bible divides. */
	const DIVIDED = array(
		'JER 25'  => array( 'JER 25a', 'JER 25b' ),
		'PRO 31'  => array( 'PRO 31a', 'PRO 31b' ),
		'JOL 2'   => array( 'JOL 2a', 'JOL 2b' ),
		'PSA 9'   => array( 'PSA 9a', 'PSA 9b' ),
		'PSA 113' => array( 'PSA 113a', 'PSA 113b' ),
	);

	/** The places a chapter as shown holds (BibleMap::$hebrew decides how the KJV's and Wycliffe's Psalms are numbered). */
	public static function places( $t, $code, $c ) {
		$c = (int) $c;
		if ( 'PSA' === $code && BibleMap::hebrew_psalter( $t ) && BibleMap::$hebrew ) {
			$half = array( 9 => 'PSA 9a', 10 => 'PSA 9b', 114 => 'PSA 113a', 115 => 'PSA 113b' );
			if ( isset( $half[ $c ] ) ) {
				return array( $half[ $c ] );
			}
			return array_map(
				function ( $n ) {
					return 'PSA ' . $n;
				},
				Commentary::greek_psalms( $c )
			);
		}
		if ( 'brenton' === $t ) {
			if ( isset( self::BRENTON[ $code ][ $c ] ) ) {
				return self::BRENTON[ $code ][ $c ];
			}
			if ( 'EZR' === $code && $c > 10 ) {
				return array( 'NEH ' . ( $c - 10 ) );
			}
			$code = array( 'ESG' => 'EST', 'DAG' => 'DAN' )[ $code ] ?? $code;
		} elseif ( 'dra' === $t && isset( self::DOUAY[ $code ][ $c ] ) ) {
			return self::DOUAY[ $code ][ $c ];
		}
		if ( 'LJE' === $code ) {
			return array( 'BAR 6' );
		}
		$one = $code . ' ' . $c;
		return self::DIVIDED[ $one ] ?? array( $one );
	}

	/** The name of a translation's numbering, for the script. */
	public static function key( $t ) {
		return $t . ( BibleMap::$hebrew && BibleMap::hebrew_psalter( $t ) ? '-hebrew' : '' );
	}

	/** Every chapter of every loaded Bible, in both numberings: key => "CODE c" => places. */
	private static function all() {
		static $all = null;
		if ( null === $all ) {
			$all = array();
			$was = BibleMap::$hebrew;
			foreach ( array( false, true ) as $hebrew ) {
				BibleMap::$hebrew = $hebrew;
				foreach ( BibleMap::translations() as $tr ) {
					$key = self::key( $tr['id'] );
					if ( isset( $all[ $key ] ) ) {
						continue;
					}
					foreach ( $tr['books'] as $b ) {
						foreach ( BibleMap::chapters( $tr['id'], $b ) as $c ) {
							$all[ $key ][ $b['code'] . ' ' . $c ] = self::places( $tr['id'], $b['code'], $c );
						}
					}
				}
			}
			BibleMap::$hebrew = $was;
		}
		return $all;
	}

	/** For the script: key => the chapters whose place is not simply their own name. */
	public static function map() {
		$out = array();
		foreach ( self::all() as $key => $chapters ) {
			$out[ $key ] = (object) array_filter(
				$chapters,
				function ( $places, $name ) {
					return array( $name ) !== $places;
				},
				ARRAY_FILTER_USE_BOTH
			);
		}
		return $out;
	}

	// ---------------------------------------------------------------- a member's

	/** array( round => how many times it was begun again, ids => the places read ). */
	public static function get( $user_id ) {
		return self::clean( get_user_meta( $user_id, self::META, true ) );
	}

	/** How much of the first Bible (the King James) is read: chapters, and the books begun. Its Apocrypha is counted apart, as in the reader. */
	public static function summary( array $ids ) {
		$out = array( 'done' => 0, 'n' => 0, 'books' => array(), 'url' => BiblePages::url() );
		$has = array_flip( array_filter( $ids, 'is_string' ) );
		$t   = BibleMap::translations()[0]['id'] ?? '';
		foreach ( $t ? BibleRender::sections( $t ) : array() as $part => $s ) {
			foreach ( $s[1] as $b ) {
				$chapters = BibleMap::chapters( $t, $b );
				$done     = 0;
				foreach ( $chapters as $c ) {
					$done += array_diff_key( array_flip( self::places( $t, $b['code'], $c ) ), $has ) ? 0 : 1;
				}
				if ( 'deutero' !== $part ) {
					$out['n']    += count( $chapters );
					$out['done'] += $done;
				}
				if ( $done ) {
					$out['books'][] = array( 'name' => $b['name'], 'done' => $done, 'n' => count( $chapters ) );
				}
			}
		}
		return $out;
	}

	/** The real places among what a browser sent. */
	private static function valid( $list ) {
		static $known = null;
		if ( null === $known ) {
			$known = array();
			foreach ( self::all() as $chapters ) {
				foreach ( $chapters as $places ) {
					$known += array_flip( $places );
				}
			}
		}
		return array_filter(
			(array) $list,
			function ( $id ) use ( $known ) {
				return is_string( $id ) && isset( $known[ $id ] );
			}
		);
	}

	/**
	 * Changes from one device: add and remove are lists of places; restart is the number of the
	 * round that is finished, so that a device that is behind cannot clear a later one.
	 */
	public static function change( $user_id, $add, $remove, $restart = null ) {
		global $wpdb;
		$user_id = (int) $user_id;
		$lock    = substr( 'prb_' . md5( $wpdb->prefix . $user_id ), 0, 40 );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );       // two tabs or devices at once
		wp_cache_delete( $user_id, 'user_meta' );
		$p = self::get( $user_id );
		$p = self::apply( $p, $add, $remove, $restart );
		update_user_meta( $user_id, self::META, $p );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		return $p;
	}

	private static function apply( array $p, $add, $remove, $restart ) {
		if ( null !== $restart && (int) $restart === $p['round'] ) {
			$p = array( 'round' => $p['round'] + 1, 'ids' => array() );
		}
		$p['ids'] = array_values( array_diff( array_unique( array_merge( $p['ids'], self::valid( $add ) ) ), self::valid( $remove ) ) );
		return $p;
	}

	private static function clean( $p ) {
		return array(
			'round' => (int) ( $p['round'] ?? 0 ),
			'ids'   => array_values( array_filter( (array) ( $p['ids'] ?? array() ), 'is_string' ) ),
		);
	}

	/** Read or change the member's own, or a child's (Children::target). */
	public static function rest( \WP_REST_Request $req ) {
		$child = Children::target( $req );
		if ( is_wp_error( $child ) ) {
			return $child;
		}
		$user = get_current_user_id();
		$read = 'GET' === $req->get_method();
		if ( ! $child ) {
			$p = $read ? self::get( $user ) : self::change( $user, $req['add'], $req['remove'], $req['restart'] );
		} elseif ( $read ) {
			$p = self::clean( Children::marks( $child, 'bible' ) );
		} else {
			$p = Children::change_marks(
				$child,
				'bible',
				function ( $was ) use ( $req ) {
					return self::apply( self::clean( $was ), $req['add'], $req['remove'], $req['restart'] );
				}
			);
		}
		$out = rest_ensure_response( $p );
		$out->header( 'Cache-Control', 'no-store' );
		return $out;
	}

	public static function rest_routes() {
		register_rest_route(
			'prayer-rule/v1',
			'/bible/read',
			array(
				'methods'             => 'GET, POST',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => function () {
					return ( is_user_logged_in() && Access::can_read() ) || Children::device();
				},
			)
		);
	}

	// ---------------------------------------------------------------- Tools → Export / Erase Personal Data

	public static function exporters( $list ) {
		$list['prayer-rule-bible'] = array( 'exporter_friendly_name' => __( 'Bible chapters read', 'prayer-rule' ), 'callback' => array( __CLASS__, 'export' ) );
		return $list;
	}

	public static function erasers( $list ) {
		$list['prayer-rule-bible'] = array( 'eraser_friendly_name' => __( 'Bible chapters read', 'prayer-rule' ), 'callback' => array( __CLASS__, 'erase' ) );
		return $list;
	}

	public static function export( $email ) {
		$user = get_user_by( 'email', $email );
		$ids  = $user ? self::get( $user->ID )['ids'] : array();
		$data = array();
		if ( $ids ) {
			$names = array_map(
				function ( $id ) {
					list( $code, $c ) = explode( ' ', $id );
					return ( Commentary::BOOKS[ $code ] ?? $code ) . ' ' . $c;
				},
				$ids
			);
			$data[] = array(
				'group_id'    => 'prayer-rule-bible',
				'group_label' => __( 'Bible chapters read', 'prayer-rule' ),
				'item_id'     => 'prayer-rule-bible',
				'data'        => array( array( 'name' => __( 'Read', 'prayer-rule' ), 'value' => implode( '; ', $names ) ) ),
			);
		}
		return array( 'data' => $data, 'done' => true );
	}

	public static function erase( $email ) {
		$user = get_user_by( 'email', $email );
		$gone = $user && delete_user_meta( $user->ID, self::META );
		return array( 'items_removed' => $gone, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
