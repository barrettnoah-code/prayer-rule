<?php
/**
 * The members' reading page: put [prayer_rule] on any page.
 *
 * A member chooses the day and the service; the page shows the day (church
 * date, commemorations, fasting) and the service with the member's portion
 * in place. A member who sets up a private rule has it encrypted in the
 * browser (assets/reader.js, stored by the Vault class as ciphertext) and
 * can mark each service as kept. Without one, the settings
 * chosen on the page are kept with the account of a logged-in reader (Choices),
 * and only in the browser for a visitor.
 */

namespace PrayerRule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Reader {

	const OPT_EVENING = 'prayer_rule_evening';   // hour (0-23) when the next day begins, for the default day

	public static function register() {
		add_shortcode( 'prayer_rule', array( __CLASS__, 'shortcode' ) );
	}

	public static function evening_hour() {
		$hour = (int) get_option( self::OPT_EVENING, 18 );
		return min( 23, max( 0, $hour ) );
	}

	public static function shortcode() {
		$join = function_exists( 'pmpro_url' ) ? (string) pmpro_url( 'levels' ) : '';
		$only = '';
		if ( ! Access::can_read() ) {
			// Not for this visitor; but a child's device may hold a parent's link, which only the script can see.
			if ( ! is_user_logged_in() ) {
				$only = '<p>' . esc_html__( 'Please log in to use the prayer rule.', 'prayer-rule' ) . ' <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'prayer-rule' ) . '</a></p>';
			} else {
				$only = '<p>' . esc_html__( 'The prayer rule is for members.', 'prayer-rule' ) . ( $join ? ' <a href="' . esc_url( $join ) . '">' . esc_html__( 'Become a member', 'prayer-rule' ) . '</a>' : '' ) . '</p>';
			}
		}
		$private = Access::can_use();
		$services = array();
		foreach ( Services::all() as $key => $service ) {
			if ( ! $service['order'] ) {
				continue;
			}
			$portions = array();
			foreach ( $service['portions'] as $pkey => $p ) {
				$portions[] = array(
					'key'       => $pkey,
					'name'      => Render::plain( $p['name'] ),     // names are only shown; keys are what is saved
					'kathismas' => $p['kathismas'],
					'ladders'   => $p['ladders'],
					'forms'     => $p['forms'] ?? null,     // the Cell Rule: the book's forms of the Jesus Prayer
				);
			}
			$services[] = array(
				'key'      => $key,
				'name'     => Render::plain( $service['name'] ),
				'portions' => $portions,
			);
		}
		$config = array(
			'rest'         => esc_url_raw( rest_url( Rest::NS . '/services/' ) ),
			// A visitor sends no nonce: a page cached for visitors would carry a stale one, and they need none.
			'nonce'        => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'private'      => $private,
			'only'         => '' !== $only,
			'children'     => $private ? esc_url_raw( rest_url( Rest::NS . '/children' ) ) : '',
			'child'        => esc_url_raw( rest_url( Rest::NS . '/child' ) ),
			'page'         => self::page_url(),
			'login'        => is_user_logged_in() ? '' : wp_login_url( get_permalink() ),
			'register'     => is_user_logged_in() || ! get_option( 'users_can_register' ) ? '' : wp_registration_url(),
			'join'         => $join,
			'services'     => $services,
			'translations' => array_map( array( Render::class, 'plain' ), Psalter::translations() ),
			'translation'  => Psalter::default_translation(),
			'verses'       => Render::show_verse_numbers(),
			'evening'      => self::evening_hour(),
			'user'         => get_current_user_id(),
			// A logged-in reader without a private rule: their settings are kept with the account.
			'choices'      => is_user_logged_in() ? esc_url_raw( rest_url( Rest::NS . '/choices' ) ) : '',
			'saved'        => is_user_logged_in() ? Choices::current() : null,
			'vault'        => $private ? esc_url_raw( rest_url( Rest::NS . '/vault' ) ) : '',
			'sharing'      => $private ? esc_url_raw( rest_url( Rest::NS . '/sharing/' ) ) : '',
			'mykey'        => $private ? (string) get_user_meta( get_current_user_id(), Sharing::META_KEY, true ) : '',
			'scripture'    => esc_url_raw( rest_url( Rest::NS . '/scripture' ) ),
			'bibles'       => array_map(
				function ( $t ) {
					$t['name'] = Render::plain( $t['name'] );
					return $t;
				},
				Bible::for_reader()
			),
		);
		wp_enqueue_script( 'prayer-rule-reader', PRAYER_RULE_URL . 'assets/reader.js', array(), PRAYER_RULE_VERSION, true );
		wp_add_inline_script( 'prayer-rule-reader', 'window.prayerRuleReader = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		wp_register_style( 'prayer-rule-reader', false, array(), PRAYER_RULE_VERSION );
		wp_enqueue_style( 'prayer-rule-reader' );
		wp_add_inline_style( 'prayer-rule-reader', Render::css() . self::css() );
		Commentary::enqueue();
		// Today's commandment, in the Scripture reading only (the Commandments plugin, 0.2.1).
		if ( function_exists( 'cmdm_today_enqueue' ) ) {
			cmdm_today_enqueue();
		}
		return '<div class="prayer-rule-reader" id="prayer-rule-reader">' . $only . '<noscript>' . esc_html__( 'The prayer rule needs JavaScript.', 'prayer-rule' ) . '</noscript></div>';
	}

	/** The address of the published page with [prayer_rule] (not the homepage, which may show it in a bar). */
	private static function page_url() {
		$here = get_post();
		if ( $here && 'page' === $here->post_type && 'publish' === $here->post_status && has_shortcode( $here->post_content, 'prayer_rule' ) ) {
			return (string) get_permalink( $here );
		}
		$found = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				's'           => '[prayer_rule]',
				'numberposts' => 1,
			)
		);
		return $found ? (string) get_permalink( $found[0] ) : '';
	}

	/** The day above the service: dates, commemorations, fasting, the eve. */
	public static function day_html( $info, $service ) {
		$parts = array( wp_date( 'l, F j, Y', strtotime( $info['civil'] . ' 12:00' ) ) );
		/* translators: %s: Julian date, e.g. October 20 */
		$parts[] = sprintf( __( 'church calendar %s', 'prayer-rule' ), Calendar::julian_label( $info['julian'] ) );
		if ( '' !== $info['label'] ) {
			$parts[] = $info['label'];
		}
		// Curled before escaping: the calendar's names, the bows and fasting lines.
		$html = '<div class="pr-day"><p class="pr-day-date">' . Render::text( implode( ' · ', $parts ) ) . '</p>';
		if ( $info['lines'] ) {
			$html .= '<p class="pr-day-lines">' . Render::signs( Render::text( implode( ' · ', $info['lines'] ) ) ) . '</p>';
		}
		if ( in_array( $service, array( 'vespers', 'compline' ), true ) ) {
			/* translators: %s: the evening before, e.g. Saturday, October 31 */
			$html .= '<p class="pr-day-eve">' . Render::text( sprintf( __( 'Read on the evening before: %s.', 'prayer-rule' ), wp_date( 'l, F j', strtotime( Calendar::eve( $info['civil'] ) . ' 12:00' ) ) ) ) . '</p>';
		}
		$html .= Bows::html( $info );
		$html .= Fasting::html( Fasting::for_day( $info, Feasts::find( $info, 'matins' ) ) );
		return $html . '</div>';
	}

	private static function css() {
		return '
.prayer-rule-reader{--pr-red:#921a0a;--pr-line:rgba(127,127,127,.28);--pr-tint:rgba(146,26,10,.045)}
.prayer-rule-reader select,.prayer-rule-reader input,.prayer-rule-reader button{font:inherit}
.prayer-rule-reader button{cursor:pointer}
.prayer-rule-reader .pr-head{border:1px solid var(--pr-line);border-radius:8px;background:var(--pr-tint);padding:.9em 1em;margin:0 0 1.8em;display:flex;flex-direction:column;gap:.8em}
.prayer-rule-reader .pr-controls{display:flex;flex-wrap:wrap;gap:.5em;align-items:center;justify-content:center}
.prayer-rule-reader .pr-controls input[type=date]{max-width:11em;padding:.3em .5em;border:1px solid var(--pr-line);border-radius:4px;background:transparent;color:inherit}
.prayer-rule-reader .pr-nav{background:transparent;border:1px solid var(--pr-line);border-radius:4px;color:var(--pr-red);font-size:1.3em;line-height:1;padding:.15em .6em .3em}
.prayer-rule-reader .pr-nav:hover,.prayer-rule-reader .pr-nav:focus-visible,.prayer-rule-reader .pr-today:hover,.prayer-rule-reader .pr-tool:hover{background:rgba(146,26,10,.1)}
.prayer-rule-reader .pr-today{background:transparent;border:1px solid var(--pr-line);border-radius:4px;color:inherit;padding:.3em .8em;font-size:.9em}
.prayer-rule-reader .pr-tabs{display:flex;flex-wrap:wrap;gap:.4em;justify-content:center;margin:0}
.prayer-rule-reader .pr-tabs button{padding:.4em .9em;border:1px solid var(--pr-line);background:transparent;color:inherit;border-radius:999px;font:inherit}
.prayer-rule-reader .pr-tabs button:hover{border-color:#921a0a}
.prayer-rule-reader .pr-tabs button[aria-pressed=true]{background:#921a0a;border-color:#921a0a;color:#fff}
.prayer-rule-reader .pr-tabs button.is-kept:not([aria-pressed=true]){border-color:#921a0a;color:#921a0a}
.prayer-rule-reader .pr-tools{display:flex;flex-wrap:wrap;gap:.5em;justify-content:center;border-top:1px solid var(--pr-line);padding-top:.8em}
.prayer-rule-reader .pr-tool{background:transparent;border:1px solid #921a0a;color:#921a0a;border-radius:4px;padding:.35em 1em;font-size:.85em;letter-spacing:.05em;text-transform:uppercase}
.prayer-rule-reader .pr-badge{display:inline-block;margin-left:.5em;min-width:1.5em;padding:0 .35em;border-radius:999px;background:#921a0a;color:#fff;font-size:.85em;text-align:center;letter-spacing:0}
.prayer-rule-reader .pr-dialog{border:0;border-radius:8px;padding:2.4em 2em 1.8em;width:calc(100% - 2em);max-width:760px;max-height:88vh;overflow-y:auto;overflow-x:hidden;box-sizing:border-box;box-shadow:0 8px 40px rgba(0,0,0,.35);background:#fff;color:#222}
.prayer-rule-reader .pr-dialog::backdrop{background:rgba(0,0,0,.55)}
.prayer-rule-reader .pr-dialog-close{position:absolute;top:.4em;right:.6em;background:none;border:0;font-size:1.9em;line-height:1;color:#999;padding:.1em .3em}
.prayer-rule-reader .pr-dialog-close:hover{color:#921a0a}
.prayer-rule-reader .pr-dialog-close:focus{outline:none;box-shadow:none}
.prayer-rule-reader .pr-dialog-close:focus-visible{outline:2px solid #921a0a}
.prayer-rule-reader .pr-dialog-body .pr-grid,.prayer-rule-reader .pr-dialog-body .pr-settings-table{display:block;overflow-x:auto;max-width:100%}
.prayer-rule-reader .pr-dialog-title{color:#921a0a;font-size:1.35em;margin:0 0 .8em;padding-bottom:.4em;border-bottom:1px solid var(--pr-line)}
.prayer-rule-reader .pr-dialog h4{margin:1.4em 0 .5em}
html.pr-modal-open{overflow:hidden}
@media (max-width:600px){.prayer-rule-reader .pr-dialog{padding:2.2em .9em 1.2em;width:calc(100% - .8em);max-height:92vh}.prayer-rule-reader .pr-dialog input[type=number],.prayer-rule-reader .pr-words-edit{font-size:16px}.prayer-rule-reader .pr-controls{gap:.35em}.prayer-rule-reader .pr-head{padding:.8em .6em}}
/* On the members page the theme content column sets the width (the 42em limit is for the admin Preview). */
.prayer-rule-reader .prayer-rule-reading{max-width:none}
.prayer-rule-reader .pr-reading-section{text-align:center;color:#921a0a;font-weight:normal;font-size:1.1em;letter-spacing:.06em;text-transform:uppercase;margin:2em 0 .4em}
.prayer-rule-reader .pr-scripture .pr-chapter{margin:0 0 1.4em}
.prayer-rule-reader .pr-chapter-title{font-style:italic;opacity:.8}
.prayer-rule-reader .pr-tabs .pr-tab-reading{margin-left:.6em;border-style:dashed}
.prayer-rule-reader .pr-tabs .pr-tab-reading[aria-pressed=true]{border-style:solid}
.prayer-rule-reader .pr-source-note{font-size:.78em;opacity:.65;margin:1.6em 0 0;line-height:1.45}
.prayer-rule-reader .pr-reading-part{margin:0 0 2.6em}
.prayer-rule-reader .pr-reading-how{text-align:center;font-size:.9em;opacity:.7;margin:-.1em 0 1.4em}
.prayer-rule-reader .pr-reading-part .pr-done{margin-top:1.4em}
.prayer-rule-reader .pr-reading-none{text-align:center}
.prayer-rule-reader .pr-commandment{margin:0 0 2.2em;text-align:center}
.prayer-rule-reader .pr-commandment .pr-reading-section{margin-top:1em}
.prayer-rule-reader .pr-commandment-words{font-size:1.25em;line-height:1.4;max-width:32em;margin:.2em auto .4em;color:#921a0a}
.prayer-rule-reader .pr-reading-later{margin:2.4em 0 1em}
.prayer-rule-reader .pr-reading-later-head{text-align:center;font-size:.78em;letter-spacing:.12em;text-transform:uppercase;color:#921a0a;margin:0 0 .6em}
.prayer-rule-reader .pr-later-card{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6em 1em;border:1px dashed var(--pr-line);border-radius:8px;padding:.75em 1em;margin:.6em 0}
.prayer-rule-reader .pr-later-text{display:flex;flex-direction:column;gap:.15em}
.prayer-rule-reader .pr-later-text .pr-note{font-size:.85em}
.prayer-rule-reader .pr-panel-intro{margin:0 0 .4em}
.prayer-rule-reader .pr-set-head{font-size:.78em;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:#921a0a;margin:1.6em 0 .6em}
.prayer-rule-reader .pr-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(14.5em,100%),1fr));gap:.7em}
.prayer-rule-reader .pr-cards.is-list{grid-template-columns:minmax(0,1fr)}
.prayer-rule-reader .pr-card{border:1px solid var(--pr-line);border-radius:8px;padding:.75em 1em .8em;background:#fff;min-width:0;transition:background .15s,border-color .15s}
.prayer-rule-reader .pr-card:hover{border-color:rgba(146,26,10,.35)}
.prayer-rule-reader .pr-card.is-off{background:rgba(127,127,127,.06)}
.prayer-rule-reader .pr-card.is-off .pr-card-body,.prayer-rule-reader .pr-card.is-off .pr-card-name{opacity:.5}
.prayer-rule-reader .pr-reading-panel .pr-card.is-off .pr-card-name{opacity:1}
.prayer-rule-reader .pr-card-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.4em .8em;margin:0 0 .45em}
.prayer-rule-reader .pr-card-name{font-weight:600}
.prayer-rule-reader .pr-card-sub{font-size:.85em;color:#921a0a}
.prayer-rule-reader .pr-card.is-off .pr-card-sub{color:inherit;opacity:.6}
.prayer-rule-reader .pr-card-row{display:flex;flex-wrap:wrap;gap:.6em 1em;align-items:flex-end;margin:.45em 0 0}
.prayer-rule-reader .pr-card-row .pr-note{flex-basis:100%;margin:0;font-size:.85em}
.prayer-rule-reader .pr-row-label{flex-basis:100%;font-size:.85em;opacity:.75;margin-bottom:-.3em}
.prayer-rule-reader .pr-fld{display:flex;flex-direction:column;gap:.25em;min-width:0;max-width:100%}
.prayer-rule-reader .pr-fld-label{font-size:.72em;letter-spacing:.07em;text-transform:uppercase;opacity:.6}
.prayer-rule-reader .pr-dialog select{-webkit-appearance:none;appearance:none;border:1px solid var(--pr-line);border-radius:6px;background:#fff url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 10 6%27%3E%3Cpath d=%27M0 0l5 6 5-6z%27 fill=%27%23921a0a%27/%3E%3C/svg%3E") no-repeat right .6em center/.6em auto;padding:.38em 1.9em .38em .65em;color:inherit;min-width:4.6em;max-width:100%;line-height:1.3}
.prayer-rule-reader .pr-dialog select:hover{border-color:#921a0a}
.prayer-rule-reader .pr-dialog select:focus{outline:none}
.prayer-rule-reader .pr-dialog select:focus-visible{outline:2px solid rgba(146,26,10,.45);outline-offset:1px}
.prayer-rule-reader .pr-dialog input[type=number],.prayer-rule-reader .pr-words-edit{border:1px solid var(--pr-line);border-radius:6px;background:#fff;color:inherit;padding:.38em .65em;line-height:1.3;box-sizing:border-box}
.prayer-rule-reader .pr-dialog input.pr-number{width:7em}
.prayer-rule-reader .pr-own-amount{display:flex;flex-wrap:wrap;gap:.6em 1em}
.prayer-rule-reader .pr-card-prayers{display:flex;flex-wrap:wrap;gap:.2em .8em;margin:.8em 0 0;font-size:.92em}
.prayer-rule-reader .pr-all{margin:0 0 .4em;font-size:.92em}
.prayer-rule-reader .pr-prayer{border-bottom:1px solid var(--pr-line);padding:.35em 0}
.prayer-rule-reader .pr-prayer.is-rule{border:1px solid var(--pr-line);border-radius:8px;background:var(--pr-tint);padding:.75em 1em;margin:.6em 0}
.prayer-rule-reader .pr-prayer-head{display:flex;align-items:center;gap:.8em}
.prayer-rule-reader .pr-prayer-title{flex:1;min-width:0;display:flex;flex-direction:column}
.prayer-rule-reader .pr-suggest table{width:100%}
.prayer-rule-reader .pr-suggest th{text-align:left;padding:1.1em 0 .2em}
.prayer-rule-reader .pr-dialog .pr-prayer-name{background:none;border:0;box-shadow:none;padding:.3em 0 .3em 1em;text-indent:-1em;margin:0;color:inherit;text-align:left;font:inherit;line-height:1.35;text-transform:none;letter-spacing:0;white-space:normal;min-height:0}
.prayer-rule-reader .pr-dialog .pr-prayer-name.pr-red{color:#921a0a}
.prayer-rule-reader .pr-prayer-name::before{content:"›";display:inline-block;width:1em;text-indent:0;color:#921a0a;transition:transform .15s}
.prayer-rule-reader .pr-prayer-name[aria-expanded=true]::before{transform:rotate(90deg) translateX(.1em)}
.prayer-rule-reader .pr-prayer-title .pr-note{padding-left:1em;margin-top:-.2em}
.prayer-rule-reader .pr-prayer.is-off .pr-prayer-name{opacity:.5;text-decoration:line-through}
.prayer-rule-reader .pr-prayer-body{padding:.2em 0 .8em 1em}
.prayer-rule-reader .pr-dialog .pr-words-edit{font:inherit;width:100%;resize:vertical;line-height:1.5}
.prayer-rule-reader .pr-own-words p{margin:0 0 .6em}
.prayer-rule-reader .pr-whose{display:flex;flex-wrap:wrap;gap:.4em .7em;align-items:center;justify-content:center;margin:0}
.prayer-rule-reader .pr-whose select{padding:.3em .6em;border:1px solid var(--pr-line);border-radius:4px;background:#fff;color:inherit;max-width:100%}
.prayer-rule-reader .pr-whose-name{margin:0;text-align:center;color:#921a0a;font-size:1.25em}
.prayer-rule-reader .pr-kids .pr-card{margin:0 0 .7em}
.prayer-rule-reader .pr-kids .pr-card p{margin:.6em 0 0}
.prayer-rule-reader .pr-kids input[type=text]{width:100%;max-width:24em;padding:.4em .6em;border:1px solid var(--pr-line);border-radius:6px;background:#fff;color:inherit;box-sizing:border-box}
.prayer-rule-reader .pr-kids .pr-kid-link{max-width:none;font-size:.85em}
.prayer-rule-reader .pr-kids .pr-links{display:flex;flex-wrap:wrap;gap:.4em 1.2em}
.prayer-rule-reader .pr-switch{display:inline-flex;align-items:center;gap:.55em;cursor:pointer;user-select:none;position:relative;min-height:2.3em}
.prayer-rule-reader .pr-switch input{position:absolute;opacity:0;width:1px;height:1px;margin:0}
.prayer-rule-reader .pr-switch-track{flex:none;width:2.4em;height:1.35em;border-radius:999px;background:rgba(127,127,127,.4);position:relative;transition:background .15s}
.prayer-rule-reader .pr-switch-track::after{content:"";position:absolute;top:.175em;left:.175em;width:1em;height:1em;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.3);transition:transform .15s}
.prayer-rule-reader .pr-switch input:checked+.pr-switch-track{background:#921a0a}
.prayer-rule-reader .pr-switch input:checked+.pr-switch-track::after{transform:translateX(1.05em)}
.prayer-rule-reader .pr-switch input:focus-visible+.pr-switch-track{outline:2px solid #921a0a;outline-offset:2px}
.prayer-rule-reader .pr-service-title{text-align:center;color:#921a0a;font-weight:normal;letter-spacing:.04em;margin:1.4em 0 1em;display:flex;align-items:center;gap:.8em}
.prayer-rule-reader .pr-service-title::before,.prayer-rule-reader .pr-service-title::after{content:"";flex:1;border-top:1px solid var(--pr-line)}
.prayer-rule-reader .pr-settings table{border-collapse:collapse;margin:.6em 0}
.prayer-rule-reader .pr-settings td,.prayer-rule-reader .pr-settings th{padding:.25em .6em .25em 0;text-align:left;vertical-align:middle}
.prayer-rule-reader .pr-day{margin:0 0 1.2em;text-align:center}
.prayer-rule-reader .pr-day p{margin:.2em 0}
.prayer-rule-reader .pr-day-date{font-weight:600}
.prayer-rule-reader .pr-day-lines{font-size:.95em}
.prayer-rule-reader .pr-day-bows{font-size:.9em;opacity:.8}
.prayer-rule-reader .pr-day .pr-fasting{text-align:left}
.prayer-rule-reader .pr-day-eve,.prayer-rule-reader .pr-note{opacity:.75;font-size:.9em}
.prayer-rule-reader .pr-done{margin:2.4em 0 1em;padding:1em;border:1px solid var(--pr-line);border-radius:8px;background:var(--pr-tint);text-align:center}
.prayer-rule-reader .pr-done p{margin:.3em 0}
.prayer-rule-reader .pr-go-on{margin:1.6em 0;padding:.8em 1em;border:1px solid var(--pr-line);border-radius:8px;background:var(--pr-tint);text-align:center}
.prayer-rule-reader .pr-go-on p{margin:.3em 0}
.prayer-rule-reader .pr-go-on button{cursor:pointer;padding:.45em 1em;font:inherit}
.prayer-rule-reader .pr-skipped{font-style:italic;opacity:.85;margin:1em 0}
.prayer-rule-reader .pr-done button{cursor:pointer;padding:.45em 1em;font:inherit;margin:.25em 0}
.prayer-rule-reader .pr-tabs button.is-not-kept{opacity:.55}
.prayer-rule-reader .pr-box{border:1px solid currentColor;border-radius:4px;padding:.8em 1em;margin:0 0 1.2em}
.prayer-rule-reader .pr-box h3{margin-top:0}
.prayer-rule-reader .pr-field{display:block;margin:.4em 0}
.prayer-rule-reader .pr-field input{display:block;width:100%;max-width:24em;margin-top:.2em}
.prayer-rule-reader .pr-keys .pr-field{display:inline-block;margin-right:.6em}
.prayer-rule-reader .pr-keys .pr-field input{max-width:14em}
.prayer-rule-reader .pr-check{display:block;margin:.6em 0}
.prayer-rule-reader .pr-code{font-size:1.1em;letter-spacing:.06em;user-select:all}
.prayer-rule-reader .pr-primary{background:#921a0a;border:1px solid #921a0a;color:#fff;border-radius:3px;cursor:pointer;padding:.4em 1em}
.prayer-rule-reader .pr-link{background:none;border:0;padding:0;color:inherit;text-decoration:underline;cursor:pointer}
.prayer-rule-reader .pr-status.is-error{color:#b32d2e}
.prayer-rule-reader .pr-lockline{margin:0 0 1em;opacity:.85}
.prayer-rule-reader .pr-footer{margin:3em 0 1em;padding-top:1em;border-top:1px solid rgba(127,127,127,.3);font-size:.9em}
.prayer-rule-reader .pr-footer .pr-lockline{opacity:.7}
.prayer-rule-reader .pr-footer details summary{cursor:pointer}
.prayer-rule-reader .pr-notice{border-left:4px solid #921a0a;padding:.5em 1em;margin:0 0 1.2em;background:rgba(146,26,10,.06)}
.prayer-rule-reader .pr-notice p{margin:.3em 0}
.prayer-rule-reader details.pr-record{margin:0 0 1.2em}
.prayer-rule-reader details.pr-record summary{cursor:pointer}
.prayer-rule-reader .pr-grid{border-collapse:collapse;margin:.6em 0;font-size:.92em}
.prayer-rule-reader .pr-grid th,.prayer-rule-reader .pr-grid td{padding:.2em .5em;text-align:center;border-bottom:1px solid rgba(127,127,127,.25)}
.prayer-rule-reader .pr-grid tr th:first-child{text-align:left;white-space:nowrap}
.prayer-rule-reader .pr-kept{font-weight:600}
.prayer-rule-reader details.pr-sharing{margin:0 0 1.2em}
.prayer-rule-reader details.pr-sharing summary,.prayer-rule-reader details.pr-suggest summary{cursor:pointer}
.prayer-rule-reader .pr-thread{margin:.4em 0 1em}
.prayer-rule-reader .pr-msg{border-left:3px solid rgba(127,127,127,.4);padding:.1em 0 .1em .8em;margin:.6em 0}
.prayer-rule-reader .pr-msg.is-mine{border-left-color:#921a0a}
.prayer-rule-reader .pr-msg p{margin:.2em 0}
.prayer-rule-reader .pr-msg-head{font-size:.85em;opacity:.75}
.prayer-rule-reader details.pr-suggest{margin:1em 0}
.prayer-rule-reader .pr-report-bar{display:flex;flex-wrap:wrap;gap:.5em;align-items:center;margin:.6em 0}
.prayer-rule-reader .pr-report-bar .pr-tabs{margin:0}
.prayer-rule-reader .pr-report-bar > button{cursor:pointer;padding:.2em .7em}
.prayer-rule-reader .pr-summary td{text-align:left}
.prayer-rule-reader .pr-bar{display:inline-block;height:.7em;background:#921a0a;vertical-align:middle;max-width:8em;min-width:1px}
.prayer-rule-reader .pr-summary td:last-child{min-width:12em}
.prayer-rule-reader .pr-report-lines{margin:.6em 0 1em 1.2em}
.prayer-rule-reader .pr-grid tr.is-today th{text-decoration:underline}
.prayer-rule-reader .pr-month{border-collapse:collapse;margin:.6em 0;table-layout:fixed;width:100%;max-width:32em}
.prayer-rule-reader .pr-month th{font-size:.8em;font-weight:normal;opacity:.7}
.prayer-rule-reader .pr-month td{border:1px solid rgba(127,127,127,.3);height:3.2em;vertical-align:top;padding:.2em .3em;cursor:pointer;font-size:.85em}
.prayer-rule-reader .pr-month td.is-future{opacity:.4;cursor:default}
.prayer-rule-reader .pr-month td.is-today{outline:2px solid #921a0a}
.prayer-rule-reader .pr-month-day{display:block;font-weight:600}
.prayer-rule-reader .pr-month-n{display:block;font-size:.85em}
.prayer-rule-reader .pr-month-read{display:block;font-size:.8em;color:#921a0a}
.prayer-rule-reader .pr-grid .pr-grid-reading{border-left:2px solid var(--pr-line)}
.prayer-rule-reader .pr-reading-summary{margin-top:.8em}
@media print{.prayer-rule-reader .pr-dialog[open]{position:absolute;inset:0 auto auto 0;margin:0;padding:0;max-width:none;width:100%;max-height:none;overflow:visible;box-shadow:none}.prayer-rule-reader .pr-dialog::backdrop{background:none}body *{visibility:hidden}.prayer-rule-reader .pr-record,.prayer-rule-reader .pr-record *{visibility:visible}.prayer-rule-reader .pr-record{position:absolute;left:0;top:0;width:100%}.prayer-rule-reader .pr-record button{display:none}.prayer-rule-reader .pr-month td{-webkit-print-color-adjust:exact;print-color-adjust:exact}}';
	}
}
