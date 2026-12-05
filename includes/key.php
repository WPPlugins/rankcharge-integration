<?php
/**
 * Integration Key storage, verification, and rotation.
 *
 * Stored as a SHA-256 fingerprint. The readable value exists only until the
 * first successful publish, or for seven days — whichever comes first — so a
 * stolen database copy does not hand anyone a working key.
 *
 * @package RankCharge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'RANKCHARGE_KEY_PICKUP_WINDOW' ) ) {
	define( 'RANKCHARGE_KEY_PICKUP_WINDOW', 7 * DAY_IN_SECONDS );
}

function rankcharge_generate_api_key() {
	return 'rc_' . wp_generate_password( 40, false, false );
}

function rankcharge_build_key_preview( $key ) {
	$underscore = strpos( $key, '_' );
	$prefix     = false === $underscore ? substr( $key, 0, 3 ) : substr( $key, 0, $underscore + 1 );

	return $prefix . str_repeat( '•', 6 ) . substr( $key, -4 );
}

function rankcharge_store_new_api_key( $key ) {
	update_option( 'rankcharge_key_hash', hash( 'sha256', $key ), false );
	update_option( 'rankcharge_key_preview', rankcharge_build_key_preview( $key ), false );
	update_option( 'rankcharge_key_plain', $key, false );
	update_option( 'rankcharge_key_issued', time(), false );
}

function rankcharge_maybe_expire_plain_key() {
	if ( get_option( 'rankcharge_key_plain', '' ) === '' ) {
		return;
	}

	$issued = (int) get_option( 'rankcharge_key_issued', 0 );
	if ( $issued && ( time() - $issued ) > RANKCHARGE_KEY_PICKUP_WINDOW ) {
		rankcharge_hide_plain_key();
	}
}

function rankcharge_hide_plain_key() {
	delete_option( 'rankcharge_key_plain' );
	delete_option( 'rankcharge_key_issued' );
}

function rankcharge_verify_api_key( $incoming ) {
	if ( ! is_string( $incoming ) || '' === $incoming ) {
		return false;
	}

	$hash = get_option( 'rankcharge_key_hash', '' );
	if ( $hash && hash_equals( $hash, hash( 'sha256', $incoming ) ) ) {
		return true;
	}

	return false;
}

function rankcharge_confirm_key_delivered() {
	if ( get_option( 'rankcharge_key_plain', '' ) !== '' ) {
		rankcharge_hide_plain_key();
	}
}

/**
 * @return array{0:string,1:string} [value, state] — pickup|hidden|missing
 */
function rankcharge_key_display() {
	rankcharge_maybe_expire_plain_key();

	$plain = get_option( 'rankcharge_key_plain', '' );
	if ( '' !== $plain ) {
		return array( $plain, 'pickup' );
	}

	$preview = get_option( 'rankcharge_key_preview', '' );
	if ( '' !== $preview ) {
		return array( $preview, 'hidden' );
	}

	return array( '', 'missing' );
}
