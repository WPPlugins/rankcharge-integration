<?php
/**
 * REST routes under rankcharge/v1 — ping (public) and publish (keyed).
 *
 * @package RankCharge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'rankcharge/v1',
			'/ping',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'rankcharge/v1',
			'/verify',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
				'permission_callback' => 'rankcharge_verify_api_key_permission',
			)
		);

		register_rest_route(
			'rankcharge/v1',
			'/publish',
			array(
				'methods'             => 'POST',
				'callback'            => 'rankcharge_handle_publish',
				'permission_callback' => 'rankcharge_verify_api_key_permission',
			)
		);
	}
);

function rankcharge_verify_api_key_permission( WP_REST_Request $request ) {
	$incoming = rankcharge_get_api_key( $request );

	if ( '' !== $incoming && rankcharge_verify_api_key( $incoming ) ) {
		rankcharge_clear_auth_failures();
		return true;
	}

	if ( rankcharge_auth_is_throttled() ) {
		return new WP_Error(
			'rest_forbidden',
			__( 'Too many failed attempts. Try again later.', 'rankcharge-integration' ),
			array( 'status' => 429 )
		);
	}

	$missing = ( '' === $incoming );
	rankcharge_log_event( $missing ? 'missing_key' : 'invalid_key' );
	rankcharge_record_auth_failure();

	return new WP_Error(
		'rest_forbidden',
		$missing
			? __( 'Missing API key.', 'rankcharge-integration' )
			: __( 'Invalid API key.', 'rankcharge-integration' ),
		array( 'status' => $missing ? 401 : 403 )
	);
}

function rankcharge_get_api_key( WP_REST_Request $request ) {
	$api_key = $request->get_header( 'X-API-Key' );
	if ( ! empty( $api_key ) ) {
		return sanitize_text_field( $api_key );
	}

	$auth = $request->get_header( 'authorization' ) ?: '';
	if ( ! empty( $auth ) && preg_match( '/Bearer\s+(.+)/i', $auth, $m ) ) {
		return trim( $m[1] );
	}

	return '';
}

function rankcharge_handle_publish( WP_REST_Request $request ) {
	ignore_user_abort( true );
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- image imports can outlast the default 30s.
	}

	$body         = (array) $request->get_json_params();
	$title        = sanitize_text_field( $body['title'] ?? '' );
	$slug         = sanitize_title( $body['slug'] ?? '' );
	$meta         = sanitize_text_field( $body['metaDescription'] ?? '' );
	$keywords     = sanitize_text_field( $body['keywords'] ?? '' );
	$content_html = $body['content_html'] ?? '';
	$content_md   = $body['content_markdown'] ?? '';
	$hero         = esc_url_raw( $body['heroImageUrl'] ?? '' );
	$hero_alt     = sanitize_text_field( $body['heroImageAlt'] ?? '' );
	$lang         = sanitize_text_field( $body['lang'] ?? '' );

	$default_status = get_option( 'rankcharge_post_status', 'publish' );
	$default_status = in_array( $default_status, array( 'publish', 'draft' ), true ) ? $default_status : 'publish';
	$status         = sanitize_key( $body['status'] ?? $default_status );

	if ( ! $title || ! $slug || ( ! $content_html && ! $content_md ) ) {
		rankcharge_log_event( 'invalid_payload', array( 'slug' => $slug ) );
		return new WP_REST_Response( array( 'success' => false, 'error' => 'invalid_payload' ), 400 );
	}

	$content        = $content_html ? $content_html : $content_md;
	$jsonld_scripts = rankcharge_extract_jsonld_scripts( $content );

	if ( get_option( 'rankcharge_feature_image_enabled', true ) && $hero ) {
		$content = rankcharge_remove_first_h1( $content );
		$content = rankcharge_remove_first_image( $content );
	}

	$post_id   = rankcharge_find_post_id_by_slug( $slug );
	$author_id = (int) get_option( 'rankcharge_author', 0 );
	if ( ! $author_id || ! get_userdata( $author_id ) ) {
		$author_id = get_current_user_id() ?: 1;
	}

	$full_html = rankcharge_full_html_status( $author_id );
	if ( 'on' === $full_html ) {
		wp_set_current_user( $author_id );
	}

	$post_data = array(
		'post_title'   => $title,
		'post_name'    => $slug,
		'post_status'  => in_array( $status, array( 'publish', 'draft', 'pending' ), true ) ? $status : $default_status,
		'post_type'    => 'post',
		'post_content' => $content,
		'post_excerpt' => $meta,
		'post_author'  => $author_id,
	);

	$allow_html = static function ( $tags, $context ) {
		if ( 'post' === $context ) {
			if ( ! isset( $tags['div'] ) ) {
				$tags['div'] = array();
			}
			$tags['div']['style'] = true;
			$tags['iframe']       = array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'frameborder'     => true,
				'allow'           => true,
				'allowfullscreen' => true,
				'style'           => true,
				'title'           => true,
			);
		}
		return $tags;
	};
	add_filter( 'wp_kses_allowed_html', $allow_html, 10, 2 );

	$was_existing = (bool) $post_id;

	if ( $post_id ) {
		$post_data['ID'] = $post_id;
		$result          = wp_update_post( $post_data, true );
	} else {
		$result = wp_insert_post( $post_data, true );
	}

	remove_filter( 'wp_kses_allowed_html', $allow_html, 10 );

	if ( is_wp_error( $result ) ) {
		rankcharge_log_event( 'error', array( 'post_id' => $post_id, 'slug' => $slug ) );
		return new WP_REST_Response( array( 'success' => false, 'error' => $result->get_error_message() ), 500 );
	}

	$post_id = (int) $result;

	if ( $hero ) {
		wp_schedule_single_event( time() + 120, 'rankcharge_retry_featured_image', array( $post_id, $hero, $hero_alt ) );
		rankcharge_set_featured_image( $post_id, $hero, $hero_alt );
	}

	$content_with_local_images = rankcharge_sideload_content_images( $content, $post_id );
	if ( $content_with_local_images !== $content ) {
		$content = $content_with_local_images;
		wp_update_post( array( 'ID' => $post_id, 'post_content' => $content ) );
	}

	if ( $lang ) {
		rankcharge_set_post_language( $post_id, $lang );
		$saved = get_post( $post_id );
		if ( $saved && '' === trim( (string) $saved->post_content ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- wp_update_post() re-runs the language plugin's filter that emptied the content; the post cache is cleared below.
			$wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $content ),
				array( 'ID' => $post_id ),
				array( '%s' ),
				array( '%d' )
			);
			clean_post_cache( $post_id );
		}
		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => $slug,
			)
		);
	}

	$category_id = (int) get_option( 'rankcharge_category', 0 );
	if ( $category_id > 0 && term_exists( $category_id, 'category' ) ) {
		wp_delete_object_term_relationships( $post_id, 'category' );
		wp_set_post_categories( $post_id, array( $category_id ) );
	}

	$tag_ids = get_option( 'rankcharge_tags', array() );
	if ( ! empty( $tag_ids ) && is_array( $tag_ids ) ) {
		$valid = array();
		foreach ( $tag_ids as $tag_id ) {
			$tag_id = (int) $tag_id;
			if ( $tag_id > 0 && term_exists( $tag_id, 'post_tag' ) ) {
				$valid[] = $tag_id;
			}
		}
		if ( $valid ) {
			wp_delete_object_term_relationships( $post_id, 'post_tag' );
			wp_set_post_tags( $post_id, $valid );
		}
	}

	if ( ! empty( $jsonld_scripts ) ) {
		update_post_meta( $post_id, '_rankcharge_jsonld', wp_slash( $jsonld_scripts ) );
	} else {
		delete_post_meta( $post_id, '_rankcharge_jsonld' );
	}

	rankcharge_update_seo_meta( $post_id, $title, $meta, $keywords );
	rankcharge_confirm_key_delivered();
	rankcharge_log_event(
		$was_existing ? 'updated' : 'published',
		array(
			'post_id' => $post_id,
			'slug'    => $slug,
		)
	);

	return new WP_REST_Response(
		array(
			'success'   => true,
			'post_id'   => $post_id,
			'link'      => get_permalink( $post_id ) ?: null,
			'full_html' => $full_html,
		),
		200
	);
}

function rankcharge_find_post_id_by_slug( $slug ) {
	$post = get_page_by_path( $slug, OBJECT, 'post' );
	return $post ? (int) $post->ID : 0;
}

function rankcharge_full_html_status( $author_id ) {
	if ( ! get_option( 'rankcharge_allow_full_html', false ) ) {
		return 'off';
	}
	return user_can( (int) $author_id, 'unfiltered_html' ) ? 'on' : 'unavailable';
}

function rankcharge_update_seo_meta( $post_id, $title, $description, $keywords = '' ) {
	if ( empty( $post_id ) ) {
		return;
	}

	$map = array(
		'_yoast_wpseo_title'           => $title,
		'_yoast_wpseo_metadesc'        => $description,
		'_yoast_wpseo_focuskw'         => $keywords,
		'_seopress_titles_title'       => $title,
		'_seopress_titles_desc'        => $description,
		'_seopress_analysis_target_kw' => $keywords,
		'rank_math_title'              => $title,
		'rank_math_description'        => $description,
		'rank_math_focus_keyword'      => $keywords,
		'_aioseop_title'               => $title,
		'_aioseop_description'         => $description,
		'_aioseop_keywords'            => $keywords,
		'_aioseo_title'                => $title,
		'_aioseo_description'          => $description,
	);

	foreach ( $map as $key => $value ) {
		if ( '' !== $value ) {
			update_post_meta( $post_id, $key, $value );
		}
	}
}

function rankcharge_set_post_language( $post_id, $lang ) {
	if ( ! $post_id || ! $lang ) {
		return false;
	}

	$post_type = get_post_type( $post_id );
	if ( ! $post_type ) {
		return false;
	}

	if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
		// WPML has no public API to set a post's language, so its translations table is written directly and its cache cleared below.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		global $wpdb;
		$element_type   = 'post_' . $post_type;
		$existing_entry = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT trid, language_code FROM {$wpdb->prefix}icl_translations WHERE element_id = %d AND element_type = %s",
				$post_id,
				$element_type
			)
		);

		if ( $existing_entry ) {
			$wpdb->update(
				$wpdb->prefix . 'icl_translations',
				array(
					'language_code'        => $lang,
					'source_language_code' => null,
				),
				array(
					'element_id'   => $post_id,
					'element_type' => $element_type,
				),
				array( '%s', '%s' ),
				array( '%d', '%s' )
			);
		} else {
			$trid = $wpdb->get_var( "SELECT MAX(trid) FROM {$wpdb->prefix}icl_translations" ) + 1;
			$wpdb->insert(
				$wpdb->prefix . 'icl_translations',
				array(
					'element_type'         => $element_type,
					'element_id'           => $post_id,
					'trid'                 => $trid,
					'language_code'        => $lang,
					'source_language_code' => null,
				),
				array( '%s', '%d', '%d', '%s', '%s' )
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( function_exists( 'wpml_clear_cache' ) ) {
			wpml_clear_cache();
		}
		return true;
	}

	if ( function_exists( 'pll_set_post_language' ) ) {
		pll_set_post_language( $post_id, $lang );
		return true;
	}

	return false;
}

function rankcharge_extract_jsonld_scripts( &$content ) {
	$blocks = array();
	if ( preg_match_all( '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $content, $matches ) ) {
		foreach ( $matches[1] as $json ) {
			$json = trim( $json );
			if ( '' !== $json ) {
				$blocks[] = $json;
			}
		}
		$content = preg_replace( '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>.*?<\/script>/is', '', $content );
	}
	return $blocks;
}

function rankcharge_render_jsonld( $block ) {
	if ( ! is_string( $block ) ) {
		return '';
	}
	if ( preg_match( '/^\s*<script[^>]*>(.*)<\/script>\s*$/is', $block, $m ) ) {
		$block = $m[1];
	}
	$data = json_decode( trim( $block ), true );
	if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
		return '';
	}
	$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
	if ( false === $json ) {
		return '';
	}
	return '<script type="application/ld+json">' . $json . '</script>';
}

function rankcharge_remove_first_h1( $content ) {
	return preg_replace( '/<h1[^>]*>.*?<\/h1>/i', '', $content, 1 );
}

function rankcharge_remove_first_image( $content ) {
	return preg_replace( '/<img[^>]*>/', '', $content, 1 );
}

function rankcharge_set_featured_image( $post_id, $url, $alt = '' ) {
	if ( ! $post_id || empty( $url ) ) {
		return false;
	}
	$attachment_id = rankcharge_import_remote_image( $url, $post_id );
	if ( ! $attachment_id ) {
		return false;
	}
	set_post_thumbnail( $post_id, $attachment_id );
	if ( '' !== $alt ) {
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
	}
	return true;
}

add_action( 'rankcharge_retry_featured_image', 'rankcharge_ensure_featured_image', 10, 3 );

function rankcharge_ensure_featured_image( $post_id, $url, $alt = '' ) {
	if ( ! get_post( $post_id ) || has_post_thumbnail( $post_id ) ) {
		return;
	}
	rankcharge_set_featured_image( $post_id, $url, $alt );
}

function rankcharge_import_remote_image( $url, $post_id = 0 ) {
	if ( empty( $url ) ) {
		return 0;
	}

	$existing = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'numberposts' => 1,
			'fields'      => 'ids',
			// Runs once per image import, only over attachments, to avoid importing the same image twice.
			// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_key'    => '_rankcharge_source_url',
			'meta_value'  => $url,
			// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	if ( ! empty( $existing ) ) {
		return (int) $existing[0];
	}

	if ( ! function_exists( 'media_sideload_image' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$att_id = media_sideload_image( $url, $post_id, null, 'id' );
	if ( is_wp_error( $att_id ) || ! $att_id ) {
		return 0;
	}

	update_post_meta( $att_id, '_rankcharge_source_url', $url );
	return (int) $att_id;
}

function rankcharge_sideload_content_images( $content, $post_id = 0 ) {
	if ( empty( $content ) || false === strpos( $content, '<img' ) ) {
		return $content;
	}

	preg_match_all( '/<img[^>]+src=(["\'])(.*?)\1/i', $content, $matches );

	$site_host    = wp_parse_url( home_url(), PHP_URL_HOST );
	$replacements = array();
	$max_imports  = (int) apply_filters( 'rankcharge_max_content_images', 12 );
	$imported     = 0;

	foreach ( $matches[2] as $raw_src ) {
		$raw_src = trim( $raw_src );
		if ( '' === $raw_src || isset( $replacements[ $raw_src ] ) ) {
			continue;
		}
		$url = html_entity_decode( $raw_src, ENT_QUOTES );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			continue;
		}
		$src_host = wp_parse_url( $url, PHP_URL_HOST );
		if ( $src_host && $site_host && 0 === strcasecmp( $src_host, $site_host ) ) {
			continue;
		}
		if ( $imported >= $max_imports ) {
			break;
		}
		++$imported;

		$att_id = rankcharge_import_remote_image( $url, $post_id );
		if ( $att_id ) {
			$local_url = wp_get_attachment_url( $att_id );
			if ( $local_url ) {
				$replacements[ $raw_src ] = $local_url;
			}
		}
	}

	uksort(
		$replacements,
		static function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	foreach ( $replacements as $old => $new ) {
		$content = str_replace( $old, $new, $content );
	}

	return $content;
}

add_action(
	'wp_head',
	static function () {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		$jsonld_scripts = get_post_meta( get_the_ID(), '_rankcharge_jsonld', true );
		if ( empty( $jsonld_scripts ) || ! is_array( $jsonld_scripts ) ) {
			return;
		}
		$markup = '';
		foreach ( $jsonld_scripts as $script ) {
			$rendered = rankcharge_render_jsonld( $script );
			if ( '' !== $rendered ) {
				$markup .= $rendered . "\n";
			}
		}
		if ( '' === $markup ) {
			return;
		}
		echo "\n<!-- RankCharge JSON-LD -->\n" . $markup . "<!-- /RankCharge JSON-LD -->\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
);

add_filter(
	'wp_kses_allowed_html',
	static function ( $tags, $context ) {
		if ( 'post' === $context ) {
			if ( ! isset( $tags['div'] ) ) {
				$tags['div'] = array();
			}
			$tags['div']['style'] = true;
			$tags['iframe']       = array_merge(
				$tags['iframe'] ?? array(),
				array(
					'src'             => true,
					'width'           => true,
					'height'          => true,
					'frameborder'     => true,
					'allow'           => true,
					'allowfullscreen' => true,
					'style'           => true,
					'title'           => true,
					'loading'         => true,
					'referrerpolicy'  => true,
					'sandbox'         => true,
				)
			);
		}
		return $tags;
	},
	10,
	2
);

add_action( 'transition_post_status', 'rankcharge_invalidate_seo_sitemap_cache', 20, 3 );

function rankcharge_invalidate_seo_sitemap_cache( $new_status, $old_status, $post ) {
	if ( 'publish' !== $new_status || ! ( $post instanceof WP_Post ) || 'post' !== $post->post_type ) {
		return;
	}
	if ( class_exists( '\RankMath\Sitemap\Cache' ) && method_exists( '\RankMath\Sitemap\Cache', 'invalidate_storage' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
	if ( class_exists( 'WPSEO_Sitemaps_Cache' ) && method_exists( 'WPSEO_Sitemaps_Cache', 'clear' ) ) {
		WPSEO_Sitemaps_Cache::clear();
	}
}
