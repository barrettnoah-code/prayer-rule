<?php
/**
 * The settings of a logged-in reader who has no private rule: the portions, the translation,
 * the Scripture bookmarks, which prayers are left out and one's own words for them. They are
 * kept with the account (user meta "prayer_rule_choices"), so that they are the same on every
 * device and in every browser.
 *
 * They are not encrypted, and no screen in WordPress shows them. When the reader sets up a
 * private rule they move into it, encrypted, and are deleted here (Vault::create); from then on
 * nothing is accepted here. A visitor's settings stay in the browser.
 */

namespace PrayerRule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Choices {

	const META      = 'prayer_rule_choices';     // array( 'v' => number of saves, 'rule' => JSON )
	const MAX_BYTES = 1048576;

	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	public static function register_rest() {
		$may = array( __CLASS__, 'may' );
		register_rest_route(
			Rest::NS,
			'/choices',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get' ),
					'permission_callback' => $may,
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( __CLASS__, 'put' ),
					'permission_callback' => $may,
				),
			)
		);
	}

	public static function may() {
		return is_user_logged_in() && Access::can_read();
	}

	/** array( 'v' => 0 when nothing is kept, 'rule' => the settings as JSON, or '' ): never decoded here, as {} would come back as [] */
	public static function current( $user_id = null ) {
		$saved = get_user_meta( null === $user_id ? get_current_user_id() : (int) $user_id, self::META, true );
		$rule  = is_array( $saved ) ? (string) ( $saved['rule'] ?? '' ) : '';
		return array(
			'v'    => '' !== $rule ? (int) $saved['v'] : 0,
			'rule' => $rule,
		);
	}

	public static function get() {
		$response = rest_ensure_response( self::current() );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** Save, only if nobody saved in between (two devices): else 409 with the newer settings. */
	public static function put( \WP_REST_Request $request ) {
		$json = (string) $request->get_param( 'rule' );
		$rule = json_decode( $json, true );
		if ( ! is_array( $rule ) || ! is_array( $rule['services'] ?? null ) ) {
			return new \WP_Error( 'prayer_rule_bad_choices', 'Bad settings.', array( 'status' => 400 ) );
		}
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return new \WP_Error( 'prayer_rule_choices_full', 'The settings are too large.', array( 'status' => 413 ) );
		}
		if ( Access::can_use() && Vault::has() ) {
			return new \WP_Error( 'prayer_rule_private', 'Your settings are in your private rule.', array( 'status' => 403 ) );
		}
		$now = self::current();
		if ( (int) $request->get_param( 'v' ) !== $now['v'] ) {
			return new \WP_REST_Response( array( 'code' => 'prayer_rule_choices_changed' ) + $now, 409 );
		}
		update_user_meta(
			get_current_user_id(),
			self::META,
			array(
				'v'    => $now['v'] + 1,
				'rule' => wp_slash( $json ),
			)
		);
		return array( 'v' => $now['v'] + 1 );
	}

	public static function exporters( $list ) {
		$list['prayer-rule-choices'] = array( 'exporter_friendly_name' => __( 'Prayer rule settings', 'prayer-rule' ), 'callback' => array( __CLASS__, 'export' ) );
		return $list;
	}

	public static function erasers( $list ) {
		$list['prayer-rule-choices'] = array( 'eraser_friendly_name' => __( 'Prayer rule settings', 'prayer-rule' ), 'callback' => array( __CLASS__, 'erase' ) );
		return $list;
	}

	public static function export( $email ) {
		$user = get_user_by( 'email', $email );
		$rule = $user ? json_decode( self::current( $user->ID )['rule'], true ) : null;
		$data = array();
		if ( $rule ) {
			$data[] = array(
				'group_id'    => 'prayer-rule-choices',
				'group_label' => __( 'Prayer rule settings', 'prayer-rule' ),
				'item_id'     => 'prayer-rule-choices',
				'data'        => array(
					array(
						'name'  => __( 'Settings', 'prayer-rule' ),
						'value' => esc_html( wp_json_encode( $rule, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ),
					),
				),
			);
		}
		return array( 'data' => $data, 'done' => true );
	}

	public static function erase( $email ) {
		$user = get_user_by( 'email', $email );
		$had  = $user && delete_user_meta( $user->ID, self::META );
		return array( 'items_removed' => $had, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
