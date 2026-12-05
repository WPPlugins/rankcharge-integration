<?php
/**
 * Removes plugin options. Posts RankCharge created stay — they are the
 * customer's content.
 *
 * @package RankCharge
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$rankcharge_options = array(
	'rankcharge_key_hash',
	'rankcharge_key_preview',
	'rankcharge_key_plain',
	'rankcharge_key_issued',
	'rankcharge_activity_log',
	'rankcharge_category',
	'rankcharge_author',
	'rankcharge_tags',
	'rankcharge_feature_image_enabled',
	'rankcharge_allow_full_html',
	'rankcharge_post_status',
);

foreach ( $rankcharge_options as $rankcharge_option ) {
	delete_option( $rankcharge_option );
}

wp_unschedule_hook( 'rankcharge_retry_featured_image' );

delete_post_meta_by_key( '_rankcharge_jsonld' );
