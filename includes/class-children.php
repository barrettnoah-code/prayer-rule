<?php
/**
 * Profiles a parent keeps for children, under the parent's own login: a child has no account,
 * email address or password.
 *
 * Each profile is a rule and a record, encrypted in the browser with a key of its own. That key,
 * the child's name and the token of the child's link are kept inside the parent's private rule
 * (rule.children), so only the parent can open the list. The site has ciphertext, and a hash of
 * the token.
 *
 * On the child's own device the parent opens a link once: <page>#child=<id>.<token>.<key>. What
 * stands after # is never sent to the site by the browser; the page then sends id and token (header
 * X-Prayer-Child) with its requests. With them the site gives out the rule and takes back the record
 * alone: a child cannot change the rule. A new token ends the old link.
 *
 * The chapters of the Bible a child has read and the commandments studied are kept beside them (columns
 * bible and commandments), as a member's own are in user meta: not encrypted, and with no name.
 */

namespace PrayerRule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Children {

	const MAX       = 30;            // profiles for one parent
	const MAX_RULE  = 1048576;
	const MAX_LOG   = 4194304;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'prayer_rule_children';
	}

	/** Created with the vault table (Vault::install). */
	public static function schema( $charset ) {
		$table = self::table();
		return "CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				token char(64) NOT NULL,
				rule longtext NOT NULL,
				log longtext NOT NULL,
				bible longtext NULL,
				commandments longtext NULL,
				rule_v int(10) unsigned NOT NULL DEFAULT 1,
				log_v int(10) unsigned NOT NULL DEFAULT 1,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY user_id (user_id)
			) {$charset};";
	}

	public static function register_rest() {
		$parent = array( 'PrayerRule\\Access', 'rest_permission' );
		$child  = array( __CLASS__, 'device' );
		$one    = '/children/(?P<id>\d+)';
		foreach ( array(
			array( '/children', 'POST', 'create', $parent ),
			array( $one, 'GET', 'get', $parent ),
			array( $one, 'PUT', 'update', $parent ),
			array( $one, 'DELETE', 'remove', $parent ),
			array( $one . '/progress', 'GET', 'progress', $parent ),
			array( '/child/progress', 'GET', 'progress', $child ),
			array( '/child', 'GET', 'child_get', $child ),
			array( '/child', 'PUT', 'child_update', $child ),
		) as $r ) {
			register_rest_route(
				Rest::NS,
				$r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( __CLASS__, $r[2] ),
					'permission_callback' => $r[3],
				)
			);
		}
	}

	/** One of the current parent's profiles, or null. */
	private static function own( $id ) {
		global $wpdb;
		Vault::maybe_install();
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND user_id = %d", (int) $id, get_current_user_id() ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/** The profile whose link this request carries, while its parent may still keep a rule; or null. */
	private static function by_link() {
		static $row = false;
		if ( false !== $row ) {
			return $row;
		}
		$row  = null;
		$sent = isset( $_SERVER['HTTP_X_PRAYER_CHILD'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_PRAYER_CHILD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( preg_match( '/^(\d{1,18})\.([A-Za-z0-9_-]{43})$/', $sent, $m ) ) {
			global $wpdb;
			Vault::maybe_install();
			$table = self::table();
			$found = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $m[1] ), ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( $found && hash_equals( $found['token'], hash( 'sha256', $m[2] ) ) && Access::can_use( (int) $found['user_id'] ) ) {
				$row = $found;
			}
		}
		return $row;
	}

	/** Permission: does the request carry a child's link that works? */
	public static function device() {
		return null !== self::by_link();
	}

	/**
	 * Whose progress a request is about (the Bible reader; the Commandments plugin calls it too): null for the
	 * member's own, or the child's row, or an error. A request that names a child never falls back on the member.
	 */
	public static function target( \WP_REST_Request $request ) {
		if ( isset( $_SERVER['HTTP_X_PRAYER_CHILD'] ) ) {
			return self::by_link() ?? new \WP_Error( 'prayer_rule_no_link', 'This link no longer opens the profile.', array( 'status' => 401 ) );
		}
		if ( null === $request->get_param( 'child' ) ) {
			return null;
		}
		$row = Access::rest_permission() ? self::own( $request->get_param( 'child' ) ) : null;
		return $row ? $row : self::none();
	}

	/** What a child has read or studied: $what is bible or commandments. */
	public static function marks( $row, $what ) {
		$got = json_decode( (string) ( $row[ 'bible' === $what ? 'bible' : 'commandments' ] ?? '' ), true );
		return is_array( $got ) ? $got : array();
	}

	/** Change it: $change gets what is kept and returns the new. One request at a time for each child. */
	public static function change_marks( $row, $what, callable $change ) {
		global $wpdb;
		$what  = 'bible' === $what ? 'bible' : 'commandments';
		$table = self::table();
		$id    = (int) $row['id'];
		$lock  = substr( 'prc_' . md5( $table . $id ), 0, 40 );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ); // phpcs:ignore WordPress.DB
		$row[ $what ] = $wpdb->get_var( $wpdb->prepare( "SELECT {$what} FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$new          = call_user_func( $change, self::marks( $row, $what ) );
		$wpdb->update( $table, array( $what => wp_json_encode( $new ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB
		return $new;
	}

	/** For the child's record: the Bible, and what other plugins add (Commandments), each { done, n, ... }. */
	public static function progress( \WP_REST_Request $request ) {
		$row = $request['id'] ? self::own( $request['id'] ) : self::by_link();
		if ( ! $row ) {
			return self::none();
		}
		$out      = array( 'bible' => BibleProgress::summary( self::marks( $row, 'bible' )['ids'] ?? array() ) );
		$response = rest_ensure_response( apply_filters( 'prayer_rule_child_progress', $out, $row ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** How many profiles a member keeps. */
	public static function count( $user_id ) {
		global $wpdb;
		if ( ! $user_id || get_option( Vault::OPT_DB ) !== Vault::DB_VERSION ) {
			return 0;
		}
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", (int) $user_id ) ); // phpcs:ignore WordPress.DB
	}

	private static function out( $row ) {
		$response = rest_ensure_response(
			array(
				'id'     => (int) $row['id'],
				'rule'   => $row['rule'],
				'log'    => $row['log'],
				'rule_v' => (int) $row['rule_v'],
				'log_v'  => (int) $row['log_v'],
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	private static function sealed( $value, $max ) {
		$value = is_string( $value ) ? $value : '';
		return '' !== $value && strlen( $value ) <= $max && preg_match( '#^[A-Za-z0-9+/]+={0,2}$#', $value ) ? $value : null;
	}

	private static function token( $value ) {
		return is_string( $value ) && preg_match( '/^[A-Za-z0-9_-]{43}$/', $value ) ? hash( 'sha256', $value ) : null;
	}

	private static function bad() {
		return new \WP_Error( 'prayer_rule_bad_child', 'Bad or too large.', array( 'status' => 400 ) );
	}

	private static function none() {
		return new \WP_Error( 'prayer_rule_no_child', 'No such profile.', array( 'status' => 404 ) );
	}

	public static function create( \WP_REST_Request $request ) {
		global $wpdb;
		if ( ! Vault::has() ) {
			return new \WP_Error( 'prayer_rule_no_vault', 'Set up a private rule first.', array( 'status' => 400 ) );
		}
		$table = self::table();
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", get_current_user_id() ) ) >= self::MAX ) { // phpcs:ignore WordPress.DB
			return new \WP_Error( 'prayer_rule_children_full', 'No more profiles can be added.', array( 'status' => 400 ) );
		}
		$rule  = self::sealed( $request->get_param( 'rule' ), self::MAX_RULE );
		$log   = self::sealed( $request->get_param( 'log' ), self::MAX_LOG );
		$token = self::token( $request->get_param( 'token' ) );
		if ( ! $rule || ! $log || ! $token ) {
			return self::bad();
		}
		$done = $wpdb->insert( // phpcs:ignore WordPress.DB
			$table,
			array(
				'user_id'    => get_current_user_id(),
				'token'      => $token,
				'rule'       => $rule,
				'log'        => $log,
				'updated_at' => current_time( 'mysql', true ),
			)
		);
		return $done ? array( 'id' => (int) $wpdb->insert_id ) : new \WP_Error( 'prayer_rule_not_saved', 'Not saved.', array( 'status' => 500 ) );
	}

	public static function get( \WP_REST_Request $request ) {
		$row = self::own( $request['id'] );
		return $row ? self::out( $row ) : self::none();
	}

	/** The parent: a new rule, a new record, or a new token (a new link), each on its own. */
	public static function update( \WP_REST_Request $request ) {
		$row = self::own( $request['id'] );
		if ( ! $row ) {
			return self::none();
		}
		if ( null !== $request->get_param( 'token' ) ) {
			global $wpdb;
			$token = self::token( $request->get_param( 'token' ) );
			if ( ! $token ) {
				return self::bad();
			}
			$wpdb->update( self::table(), array( 'token' => $token ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB
			return array( 'ok' => true );
		}
		$what = null !== $request->get_param( 'rule' ) ? 'rule' : 'log';
		return self::save( $row, $what, $request );
	}

	/** Save a rule or record, only if nobody saved it in between: else 409 with the newer profile. */
	private static function save( $row, $what, $request ) {
		global $wpdb;
		$data = self::sealed( $request->get_param( $what ), 'rule' === $what ? self::MAX_RULE : self::MAX_LOG );
		if ( ! $data ) {
			return self::bad();
		}
		$table = self::table();
		$v     = (int) $request->get_param( 'v' );
		$done  = $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"UPDATE {$table} SET {$what} = %s, {$what}_v = {$what}_v + 1, updated_at = %s WHERE id = %d AND {$what}_v = %d", // phpcs:ignore WordPress.DB
				$data,
				current_time( 'mysql', true ),
				(int) $row['id'],
				$v
			)
		);
		if ( 1 !== (int) $done ) {
			$now = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $row['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( ! $now ) {
				return self::none();
			}
			$response = self::out( $now );
			$response->set_status( 409 );
			return $response;
		}
		return array( 'v' => $v + 1 );
	}

	public static function remove( \WP_REST_Request $request ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $request['id'], 'user_id' => get_current_user_id() ) ); // phpcs:ignore WordPress.DB
		return array( 'removed' => true );
	}

	public static function child_get() {
		return self::out( self::by_link() );
	}

	/** From the child's device: the record only. */
	public static function child_update( \WP_REST_Request $request ) {
		return self::save( self::by_link(), 'log', $request );
	}

	/** The parent erases the private rule, or the account is deleted. */
	public static function forget_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}
}
