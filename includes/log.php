<?php
/**
 * Activity log and auth-failure throttle for the publish endpoint.
 *
 * @package RankCharge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'RANKCHARGE_LOG_OPTION' ) ) {
	define( 'RANKCHARGE_LOG_OPTION', 'rankcharge_activity_log' );
}
if ( ! defined( 'RANKCHARGE_LOG_MAX' ) ) {
	define( 'RANKCHARGE_LOG_MAX', 200 );
}
if ( ! defined( 'RANKCHARGE_AUTH_FAILURE_LIMIT' ) ) {
	define( 'RANKCHARGE_AUTH_FAILURE_LIMIT', 20 );
}

function rankcharge_log_event( $result, $context = array() ) {
	$log = rankcharge_get_log();

	if (
		rankcharge_log_result_is_rejection( $result )
		&& isset( $log[0]['result'] )
		&& $log[0]['result'] === $result
	) {
		$log[0]['count'] = ( isset( $log[0]['count'] ) ? (int) $log[0]['count'] : 1 ) + 1;
		$log[0]['time']  = gmdate( 'Y-m-d H:i:s' );
		update_option( RANKCHARGE_LOG_OPTION, $log, false );
		return;
	}

	array_unshift(
		$log,
		array(
			'time'    => gmdate( 'Y-m-d H:i:s' ),
			'result'  => (string) $result,
			'post_id' => isset( $context['post_id'] ) ? (int) $context['post_id'] : 0,
			'slug'    => isset( $context['slug'] ) ? (string) $context['slug'] : '',
		)
	);

	if ( count( $log ) > RANKCHARGE_LOG_MAX ) {
		$log = array_slice( $log, 0, RANKCHARGE_LOG_MAX );
	}

	update_option( RANKCHARGE_LOG_OPTION, $log, false );
}

function rankcharge_get_log() {
	$log = get_option( RANKCHARGE_LOG_OPTION, array() );
	return is_array( $log ) ? $log : array();
}

function rankcharge_log_result_label( $result ) {
	$labels = array(
		'published'       => __( 'Published', 'rankcharge-integration' ),
		'updated'         => __( 'Updated existing post', 'rankcharge-integration' ),
		'missing_key'     => __( 'Rejected — no key supplied', 'rankcharge-integration' ),
		'invalid_key'     => __( 'Rejected — wrong key', 'rankcharge-integration' ),
		'throttled'       => __( 'Rejected — too many failed attempts', 'rankcharge-integration' ),
		'invalid_payload' => __( 'Rejected — incomplete article', 'rankcharge-integration' ),
		'error'           => __( 'Failed — WordPress error', 'rankcharge-integration' ),
		'key_rotated'     => __( 'Integration Key regenerated', 'rankcharge-integration' ),
	);

	return $labels[ $result ] ?? $result;
}

function rankcharge_log_result_is_rejection( $result ) {
	return in_array( $result, array( 'missing_key', 'invalid_key', 'throttled' ), true );
}

function rankcharge_log_result_hint( $result ) {
	$hints = array(
		'missing_key'     => __( 'The request arrived without a key.', 'rankcharge-integration' ),
		'invalid_key'     => __( 'Your dashboard is using an old key.', 'rankcharge-integration' ),
		'throttled'       => __( 'Paused after repeated failed attempts.', 'rankcharge-integration' ),
		'invalid_payload' => __( 'The article arrived incomplete.', 'rankcharge-integration' ),
	);

	return $hints[ $result ] ?? '';
}

function rankcharge_log_entry_timestamp( $entry ) {
	if ( empty( $entry['time'] ) ) {
		return 0;
	}
	$ts = strtotime( $entry['time'] . ' UTC' );
	return $ts ? $ts : 0;
}

function rankcharge_relative_time( $ts ) {
	if ( ! $ts ) {
		return '';
	}
	$now = time();
	if ( $ts > $now ) {
		$ts = $now;
	}
	/* translators: %s: human-readable time span, e.g. "5 mins". */
	return sprintf( __( '%s ago', 'rankcharge-integration' ), human_time_diff( $ts, $now ) );
}

/**
 * @return array{state:string,title:string,detail:string}
 */
function rankcharge_connection_status() {
	$last_ok       = 0;
	$last_rejected = 0;

	foreach ( rankcharge_get_log() as $entry ) {
		$ts = rankcharge_log_entry_timestamp( $entry );
		if ( ! $ts ) {
			continue;
		}
		if ( in_array( $entry['result'], array( 'published', 'updated' ), true ) ) {
			$last_ok = max( $last_ok, $ts );
		} elseif ( 'invalid_key' === $entry['result'] ) {
			$last_rejected = max( $last_rejected, $ts );
		}
	}

	if ( $last_rejected > $last_ok ) {
		return array(
			'state'  => 'bad',
			'title'  => __( 'Requests are being rejected.', 'rankcharge-integration' ),
			'detail' => __( 'The key in your RankCharge dashboard does not match this site. Generate a new key below and paste it into RankCharge.', 'rankcharge-integration' ),
		);
	}

	if ( $last_ok ) {
		return array(
			'state'  => 'ok',
			'title'  => __( 'Connected.', 'rankcharge-integration' ),
			/* translators: %s: how long ago, e.g. "5 mins ago". */
			'detail' => sprintf( __( 'Last article received %s.', 'rankcharge-integration' ), rankcharge_relative_time( $last_ok ) ),
		);
	}

	return array(
		'state'  => 'wait',
		'title'  => __( 'Waiting for your first article.', 'rankcharge-integration' ),
		'detail' => __( 'Add the Integration Key below to your RankCharge dashboard to connect this site.', 'rankcharge-integration' ),
	);
}

function rankcharge_auth_failure_transient() {
	$addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	return 'rc_authfail_' . md5( $addr );
}

function rankcharge_auth_is_throttled() {
	return (int) get_transient( rankcharge_auth_failure_transient() ) >= RANKCHARGE_AUTH_FAILURE_LIMIT;
}

function rankcharge_record_auth_failure() {
	$transient = rankcharge_auth_failure_transient();
	$count     = (int) get_transient( $transient ) + 1;
	set_transient( $transient, $count, 15 * MINUTE_IN_SECONDS );
	if ( $count === RANKCHARGE_AUTH_FAILURE_LIMIT ) {
		rankcharge_log_event( 'throttled' );
	}
}

function rankcharge_clear_auth_failures() {
	delete_transient( rankcharge_auth_failure_transient() );
}
