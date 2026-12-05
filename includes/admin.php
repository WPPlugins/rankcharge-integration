<?php
/**
 * RankCharge settings screen — two-step setup plus activity log.
 *
 * @package RankCharge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	static function () {
		add_menu_page(
			__( 'RankCharge Integration', 'rankcharge-integration' ),
			__( 'RankCharge', 'rankcharge-integration' ),
			'manage_options',
			'rankcharge-integration',
			'rankcharge_integration_settings_page',
			'dashicons-chart-line',
			56
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'toplevel_page_rankcharge-integration' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'rankcharge-admin', plugins_url( 'assets/admin.css', RANKCHARGE_PLUGIN_FILE ), array(), RANKCHARGE_VERSION );
		wp_enqueue_script( 'rankcharge-admin', plugins_url( 'assets/admin.js', RANKCHARGE_PLUGIN_FILE ), array(), RANKCHARGE_VERSION, true );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( RANKCHARGE_PLUGIN_FILE ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=rankcharge-integration' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'rankcharge-integration' ) . '</a>' );
		return $links;
	}
);

add_action(
	'admin_init',
	static function () {
		register_setting(
			'rankcharge_integration',
			'rankcharge_category',
			array(
				'sanitize_callback' => 'absint',
			)
		);
		register_setting(
			'rankcharge_integration',
			'rankcharge_author',
			array(
				'sanitize_callback' => 'absint',
			)
		);
		register_setting(
			'rankcharge_integration',
			'rankcharge_tags',
			array(
				'sanitize_callback' => static function ( $val ) {
					if ( ! is_array( $val ) ) {
						return array();
					}
					return array_map( 'absint', $val );
				},
			)
		);
		register_setting(
			'rankcharge_integration',
			'rankcharge_feature_image_enabled',
			array(
				'type'              => 'boolean',
				'default'           => true,
				'sanitize_callback' => static function ( $val ) {
					return (bool) $val;
				},
			)
		);
		register_setting(
			'rankcharge_integration',
			'rankcharge_allow_full_html',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => static function ( $val ) {
					return $val && current_user_can( 'unfiltered_html' );
				},
			)
		);
		register_setting(
			'rankcharge_integration',
			'rankcharge_post_status',
			array(
				'type'              => 'string',
				'default'           => 'publish',
				'sanitize_callback' => static function ( $val ) {
					$val = sanitize_key( $val );
					return in_array( $val, array( 'publish', 'draft' ), true ) ? $val : 'publish';
				},
			)
		);
	}
);

add_action(
	'admin_post_rankcharge_rotate_key',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change the Integration Key.', 'rankcharge-integration' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rankcharge_rotate_key' );
		rankcharge_store_new_api_key( rankcharge_generate_api_key() );
		rankcharge_log_event( 'key_rotated' );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => 'rankcharge-integration',
					'rc_key_rotated'  => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
);

add_action(
	'admin_post_rankcharge_hide_key',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change the Integration Key.', 'rankcharge-integration' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rankcharge_hide_key' );
		rankcharge_hide_plain_key();
		wp_safe_redirect( add_query_arg( array( 'page' => 'rankcharge-integration' ), admin_url( 'admin.php' ) ) );
		exit;
	}
);

function rankcharge_integration_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$just_rotated = isset( $_GET['rc_key_rotated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	list( $key, $key_state ) = rankcharge_key_display();
	$selected_category       = get_option( 'rankcharge_category', '' );
	$selected_author         = get_option( 'rankcharge_author', '' );
	$selected_tags           = get_option( 'rankcharge_tags', array() );
	$feature_image_enabled   = get_option( 'rankcharge_feature_image_enabled', true );
	$allow_full_html         = get_option( 'rankcharge_allow_full_html', false );
	$can_allow_full_html     = current_user_can( 'unfiltered_html' );
	$full_html_author_ok     = $selected_author
		? user_can( (int) $selected_author, 'unfiltered_html' )
		: $can_allow_full_html;
	$post_status = get_option( 'rankcharge_post_status', 'publish' );
	$categories  = get_categories( array( 'hide_empty' => false ) );
	$authors     = get_users(
		array(
			'role__in' => array( 'administrator', 'editor', 'author' ),
			'orderby'  => 'display_name',
			'order'    => 'ASC',
		)
	);
	$tags   = get_tags( array( 'hide_empty' => false ) );
	$status = rankcharge_connection_status();
	?>
	<div class="wrap rc-wrap">

		<div class="rc-hero">
			<h1><?php esc_html_e( 'RankCharge Integration', 'rankcharge-integration' ); ?></h1>
			<p><?php esc_html_e( 'Publish articles from RankCharge to your website', 'rankcharge-integration' ); ?></p>
		</div>

		<div class="rc-status rc-status-<?php echo esc_attr( $status['state'] ); ?>">
			<span class="rc-status-dot"></span>
			<span><strong><?php echo esc_html( $status['title'] ); ?></strong> <?php echo esc_html( $status['detail'] ); ?></span>
		</div>

		<?php if ( $just_rotated ) : ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'A new Integration Key has been generated. The previous key stopped working immediately — copy the new key below into RankCharge to resume publishing.', 'rankcharge-integration' ); ?></p></div>
		<?php endif; ?>

		<div class="rc-cols">
		<div class="rc-col-main">

		<div class="rc-card-readonly">
			<h2 class="rc-section-header"><?php esc_html_e( 'Step 1: Copy This to Your RankCharge Dashboard', 'rankcharge-integration' ); ?></h2>
			<p class="rc-section-note">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: link reading "RankCharge dashboard". */
						__( 'Copy the key below and paste it into your %s integration settings.', 'rankcharge-integration' ),
						'<a href="' . esc_url( 'https://rankcharge.co/dashboard/integrations' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'RankCharge dashboard', 'rankcharge-integration' ) . '</a>'
					),
					array(
						'a' => array(
							'href'   => array(),
							'target' => array(),
							'rel'    => array(),
						),
					)
				);
				?>
			</p>
			<div class="rc-field">
				<label for="rankcharge_api_key" class="rc-label"><?php esc_html_e( 'Integration Key', 'rankcharge-integration' ); ?></label>
				<div class="rc-input-group">
					<input type="text" id="rankcharge_api_key" value="<?php echo esc_attr( $key ); ?>" class="rc-input" readonly />
					<?php if ( 'hidden' !== $key_state && 'missing' !== $key_state ) : ?>
						<button type="button" class="button rc-copy" data-copy-target="#rankcharge_api_key" data-copied-label="<?php esc_attr_e( 'Copied!', 'rankcharge-integration' ); ?>"><?php esc_html_e( 'Copy', 'rankcharge-integration' ); ?></button>
					<?php endif; ?>
				</div>
				<?php if ( 'pickup' === $key_state ) : ?>
					<p class="rc-warn"><strong><?php esc_html_e( 'Copy this key now.', 'rankcharge-integration' ); ?></strong> <?php esc_html_e( 'For your security it is hidden once your first article arrives, and it cannot be shown again. If you lose it, generate a new one.', 'rankcharge-integration' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rc-hide-form">
						<input type="hidden" name="action" value="rankcharge_hide_key" />
						<?php wp_nonce_field( 'rankcharge_hide_key' ); ?>
						<button type="submit" class="button button-small"><?php esc_html_e( 'I have saved it — hide it now', 'rankcharge-integration' ); ?></button>
					</form>
				<?php elseif ( 'hidden' === $key_state ) : ?>
					<p class="rc-desc"><?php esc_html_e( 'Your key is stored securely and cannot be displayed again. If you no longer have it, generate a new one below.', 'rankcharge-integration' ); ?></p>
				<?php else : ?>
					<p class="rc-desc"><?php esc_html_e( 'No key yet. Generate one below to connect this site.', 'rankcharge-integration' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="rc-field">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Generate a new Integration Key? The current key stops working right away, and publishing stays paused until you paste the new key into RankCharge.', 'rankcharge-integration' ); ?>">
					<input type="hidden" name="action" value="rankcharge_rotate_key" />
					<?php wp_nonce_field( 'rankcharge_rotate_key' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Generate New Key', 'rankcharge-integration' ); ?></button>
					<p class="rc-desc"><?php esc_html_e( 'Use this if your key may have been exposed. The old key is revoked instantly.', 'rankcharge-integration' ); ?></p>
				</form>
			</div>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'rankcharge_integration' ); ?>
			<div class="rc-card">
				<h2 class="rc-section-header"><?php esc_html_e( 'Step 2: Configure Your WordPress Settings', 'rankcharge-integration' ); ?></h2>
				<p class="rc-section-note"><?php esc_html_e( 'These settings control how articles are published on your WordPress site.', 'rankcharge-integration' ); ?></p>

				<div class="rc-field">
					<label for="rankcharge_post_status" class="rc-label"><?php esc_html_e( 'How should articles be published?', 'rankcharge-integration' ); ?></label>
					<select id="rankcharge_post_status" name="rankcharge_post_status" class="rc-input">
						<option value="publish" <?php selected( $post_status, 'publish' ); ?>><?php esc_html_e( 'Publish immediately', 'rankcharge-integration' ); ?></option>
						<option value="draft" <?php selected( $post_status, 'draft' ); ?>><?php esc_html_e( 'Save as draft (review before publishing)', 'rankcharge-integration' ); ?></option>
					</select>
				</div>

				<div class="rc-field">
					<label for="rankcharge_category" class="rc-label"><?php esc_html_e( 'Default Category', 'rankcharge-integration' ); ?></label>
					<select id="rankcharge_category" name="rankcharge_category" class="rc-input rc-input-narrow">
						<option value=""><?php esc_html_e( '— Select Category —', 'rankcharge-integration' ); ?></option>
						<?php foreach ( $categories as $category ) : ?>
							<option value="<?php echo esc_attr( $category->term_id ); ?>" <?php selected( $selected_category, $category->term_id ); ?>><?php echo esc_html( $category->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="rc-field">
					<label for="rankcharge_author" class="rc-label"><?php esc_html_e( 'Default Author', 'rankcharge-integration' ); ?></label>
					<select id="rankcharge_author" name="rankcharge_author" class="rc-input rc-input-narrow">
						<option value=""><?php esc_html_e( '— Select Author —', 'rankcharge-integration' ); ?></option>
						<?php foreach ( $authors as $author ) : ?>
							<option value="<?php echo esc_attr( $author->ID ); ?>" <?php selected( $selected_author, $author->ID ); ?>><?php echo esc_html( $author->display_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="rc-desc"><?php esc_html_e( 'If you do not choose one, articles are assigned to your site\'s first administrator.', 'rankcharge-integration' ); ?></p>
				</div>

				<div class="rc-field">
					<span class="rc-label"><?php esc_html_e( 'Default Tags', 'rankcharge-integration' ); ?></span>
					<?php if ( empty( $tags ) ) : ?>
						<p class="rc-desc"><?php esc_html_e( 'No tags on this site yet.', 'rankcharge-integration' ); ?></p>
					<?php else : ?>
						<div class="rc-checks">
							<?php foreach ( $tags as $tag ) : ?>
								<label>
									<input type="checkbox" name="rankcharge_tags[]" value="<?php echo esc_attr( $tag->term_id ); ?>" <?php checked( in_array( $tag->term_id, (array) $selected_tags, true ) ); ?> />
									<?php echo esc_html( $tag->name ); ?>
								</label>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<div class="rc-field">
					<label>
						<input type="checkbox" name="rankcharge_feature_image_enabled" value="1" <?php checked( $feature_image_enabled, true ); ?> />
						<?php esc_html_e( 'Do not repeat the title and image inside the article', 'rankcharge-integration' ); ?>
					</label>
					<p class="rc-desc"><?php esc_html_e( 'Your article already shows its title and featured image at the top, so we remove the duplicate pair from the text.', 'rankcharge-integration' ); ?></p>
				</div>

				<div class="rc-field">
					<label>
						<input type="checkbox" name="rankcharge_allow_full_html" value="1" <?php checked( $allow_full_html, true ); ?> <?php disabled( ! $can_allow_full_html ); ?> />
						<?php esc_html_e( 'Allow forms, quizzes and custom styling', 'rankcharge-integration' ); ?>
					</label>
					<p class="rc-desc"><?php esc_html_e( 'Without this, WordPress strips forms, quizzes and booking widgets out of your articles.', 'rankcharge-integration' ); ?></p>
					<?php if ( ! $can_allow_full_html ) : ?>
						<p class="rc-warn"><?php esc_html_e( 'Your site does not allow custom code, so this cannot be turned on.', 'rankcharge-integration' ); ?></p>
					<?php elseif ( $allow_full_html && ! $full_html_author_ok ) : ?>
						<p class="rc-warn"><?php esc_html_e( 'The author chosen above is not allowed to publish custom code. Pick an administrator or editor instead.', 'rankcharge-integration' ); ?></p>
					<?php elseif ( $allow_full_html ) : ?>
						<p class="rc-warn"><?php esc_html_e( 'While this is on, anyone with your Integration Key can run code on your site. If it ever leaks, generate a new key straight away.', 'rankcharge-integration' ); ?></p>
					<?php endif; ?>
				</div>

				<?php submit_button( __( 'Save WordPress Settings', 'rankcharge-integration' ) ); ?>
			</div>
		</form>
		</div>

		<div class="rc-col-side">
		<div class="rc-card">
			<h2 class="rc-section-header"><?php esc_html_e( 'Recent Activity', 'rankcharge-integration' ); ?></h2>
			<p class="rc-section-note"><?php esc_html_e( 'Every request this plugin receives is listed here, accepted or rejected.', 'rankcharge-integration' ); ?></p>
			<?php $log_entries = rankcharge_get_log(); ?>
			<?php if ( empty( $log_entries ) ) : ?>
				<p class="rc-log-empty"><?php esc_html_e( 'Nothing recorded yet.', 'rankcharge-integration' ); ?></p>
			<?php else : ?>
				<div class="rc-log">
					<?php foreach ( $log_entries as $entry ) : ?>
						<?php
						$is_bad    = rankcharge_log_result_is_rejection( $entry['result'] );
						$hint      = rankcharge_log_result_hint( $entry['result'] );
						$ts        = rankcharge_log_entry_timestamp( $entry );
						$edit_link = ! empty( $entry['post_id'] ) ? get_edit_post_link( $entry['post_id'] ) : '';
						$label     = $entry['slug'] ?: ( $entry['post_id'] ? '#' . $entry['post_id'] : '' );
						$result_label = rankcharge_log_result_label( $entry['result'] );
						if ( ! empty( $entry['count'] ) && (int) $entry['count'] > 1 ) {
							$result_label = sprintf( '%s × %s', $result_label, number_format_i18n( (int) $entry['count'] ) );
						}
						?>
						<div class="rc-log-item <?php echo $is_bad ? 'rc-log-bad' : ''; ?>">
							<div class="rc-log-top">
								<span class="rc-log-what"><?php echo esc_html( $result_label ); ?></span>
								<span class="rc-log-when"><?php echo esc_html( $ts ? rankcharge_relative_time( $ts ) : $entry['time'] ); ?></span>
							</div>
							<?php if ( $label ) : ?>
								<div class="rc-log-sub">
									<?php if ( $edit_link ) : ?>
										<a href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( $label ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $label ); ?>
									<?php endif; ?>
								</div>
							<?php elseif ( $hint ) : ?>
								<div class="rc-log-sub"><?php echo esc_html( $hint ); ?></div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		</div>
		</div>

	</div>
	<?php
}
