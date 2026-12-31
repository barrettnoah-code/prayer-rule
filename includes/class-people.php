<?php
/**
 * Whose profile is shown: the member's own, or a child's (class-children.php). The choice is made in the
 * browser (assets/people.js) and is the same for the Daily Rule, the Bible reader and the Commandments
 * plugin, which show the same strip of names. Another plugin calls prayer_rule_people_enqueue() and lets
 * its script depend on the handle it returns.
 */

namespace PrayerRule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class People {

	const HANDLE = 'prayer-rule-people';

	public static function enqueue() {
		if ( ! wp_script_is( self::HANDLE, 'enqueued' ) ) {
			$user   = get_current_user_id();
			$config = array(
				'user'     => $user,
				'children' => $user && Access::can_use( $user ) ? Children::count( $user ) : 0,
				'page'     => Reader::page_url(),
			);
			wp_enqueue_script( self::HANDLE, PRAYER_RULE_URL . 'assets/people.js', array(), PRAYER_RULE_VERSION, true );
			wp_add_inline_script( self::HANDLE, 'window.prayerRuleWho = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
			wp_register_style( self::HANDLE, false, array(), PRAYER_RULE_VERSION );
			wp_enqueue_style( self::HANDLE );
			wp_add_inline_style( self::HANDLE, self::css() );
		}
		return self::HANDLE;
	}

	private static function css() {
		return '
.pr-people{margin:0 0 1.2em;text-align:center;line-height:1.3}
.pr-people:empty{display:none}
.pr-people .pr-people-row{display:flex;flex-wrap:wrap;justify-content:center;gap:.5em .9em;margin:0;padding:0}
.pr-people .pr-person{display:flex;flex-direction:column;align-items:center;gap:.3em;width:5.2em;min-width:0;min-height:0;margin:0;padding:.2em 0;border:0;border-radius:6px;background:none;box-shadow:none;color:inherit;font:inherit;font-size:.92em;letter-spacing:normal;text-transform:none;cursor:pointer}
.pr-people .pr-person:hover,.pr-people .pr-person:focus{background:none;color:#921a0a}
.pr-people .pr-person:focus-visible{outline:2px solid #921a0a;outline-offset:2px}
.pr-people .pr-person-face{display:flex;align-items:center;justify-content:center;box-sizing:border-box;width:2.5em;height:2.5em;border:1px solid currentColor;border-radius:50%;font-size:1.15em;opacity:.65}
.pr-people .pr-person-name{max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pr-people .pr-person:hover .pr-person-face{opacity:1}
.pr-people .pr-person[aria-pressed=true]{cursor:default;color:#921a0a;font-weight:700}
.pr-people .pr-person[aria-pressed=true] .pr-person-face{background:#921a0a;border-color:#921a0a;color:#fff;opacity:1;box-shadow:0 0 0 3px #fff,0 0 0 5px #921a0a}
.pr-people .pr-people-title{margin:.55em 0 0;color:#921a0a;font-size:1.3em}
.pr-people .pr-people-said{margin:.4em 0 0;font-size:.92em}
';
	}
}
