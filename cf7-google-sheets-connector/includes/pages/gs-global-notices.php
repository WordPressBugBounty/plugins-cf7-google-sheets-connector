<?php

/**
 * Global admin notices (authentication and review) for the free CF7 Google Sheet Connector.
 *
 * Loaded only when Pro is not active: the main file returns early before this when it is,
 * so Pro's notices and these never show together.
 *
 * @since 5.6.3
 */

if (! defined('ABSPATH')) {
	exit;
}

add_action('admin_notices', 'gscf7_free_global_notices');
add_action('admin_enqueue_scripts', 'gscf7_free_global_enqueue_assets');
add_action('wp_ajax_gscf7_free_global_notice_action', 'gscf7_free_global_notice_ajax');

/**
 * Whether a Google account is connected (stored options only, no call to Google).
 *
 * @return bool
 */
function gscf7_free_global_is_authenticated()
{
	$method = get_option('gs_cf7_auth_method');

	if ('cf7_service' === $method) {
		return ! empty(get_option('gs_cf7_service_account_json'));
	}

	return 'cf7_existing' === $method
		&& 'valid' === get_option('gs_verify')
		&& Gs_Connector_Free_Utility::instance()->has_live_google_token();
}

/**
 * Whether the review notice is due: two days after install, not dismissed, not snoozed for 15 days.
 *
 * Uses the same options as the notices on the plugin's own page, so a choice made there applies here too.
 *
 * @return bool
 */
function gscf7_free_global_show_review()
{
	$raw          = get_option('gscf7_free_install_time');
	$install_time = is_numeric($raw) ? (int) $raw : (int) strtotime((string) $raw);

	if (! $install_time || time() - $install_time < 2 * DAY_IN_SECONDS) {
		return false;
	}

	if ('dismissed' === get_option('gscf7_free_notice_review')) {
		return false;
	}

	$snoozed = (int) get_option('gscf7_free_notice_review_time');

	return ! $snoozed || time() - $snoozed >= 15 * DAY_IN_SECONDS;
}

/**
 * Which notice to show on this screen: 'auth', 'review' or ''.
 *
 * @return string
 */
function gscf7_free_global_which()
{
	if (! current_user_can('manage_options')) {
		return '';
	}

	// The plugin's own page shows its own notices.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check
	$page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
	if ('wpcf7-google-sheet-config' === $page) {
		return '';
	}

	if (! gscf7_free_global_is_authenticated()) {
		$snoozed = (int) get_option('gscf7_free_notice_auth_time');

		return ($snoozed && time() - $snoozed < 3 * DAY_IN_SECONDS) ? '' : 'auth';
	}

	return gscf7_free_global_show_review() ? 'review' : '';
}

/**
 * Loads the notice CSS and JS only when a notice will show.
 */
function gscf7_free_global_enqueue_assets()
{
	if ('' === gscf7_free_global_which()) {
		return;
	}

	wp_enqueue_style('gscf7-free-global-notices', GS_CONNECTOR_URL . 'assets/css/gscf7-free-notices.css', array(), GS_CONNECTOR_VERSION);
	wp_enqueue_script('gscf7-free-global-notices', GS_CONNECTOR_URL . 'assets/js/gscf7-free-notices.js', array(), GS_CONNECTOR_VERSION, true);
	wp_localize_script(
		'gscf7-free-global-notices',
		'gscf7FreeGlobal',
		array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce'    => wp_create_nonce('gscf7_free_global_notice'),
		)
	);
}

/**
 * Prints the notice (authentication first, then review).
 */
function gscf7_free_global_notices()
{
	$which = gscf7_free_global_which();
	if ('' === $which) {
		return;
	}

	$logo  = GS_CONNECTOR_URL . 'assets/img/pro-cf7-gsc.webp';
	$guide = 'https://www.gsheetconnector.com/docs/cf7-gsheetconnector';

	if ('auth' === $which) { ?>
		<div class="gscf7-free">
			<div class="gscf7-free-gn-activate-banner">
				<div class="gscf7-free-gn-activate-logo">
					<img src="<?php echo esc_url($logo); ?>" alt="<?php esc_attr_e('GSheetConnector', 'cf7-google-sheets-connector'); ?>" />
				</div>
				<div class="gscf7-free-gn-activate-content">
					<div class="gscf7-free-gn-activate-content-header"><?php esc_html_e('Authenticate with Your Google Account', 'cf7-google-sheets-connector'); ?></div>
					<p><?php echo wp_kses_post(__('Your Google connection for <strong>CF7 GSheetConnector</strong> is missing or expired. Please authenticate to continue syncing data without interruptions.', 'cf7-google-sheets-connector')); ?></p>
					<div class="gscf7-free-gn-activate-actions">
						<a href="<?php echo esc_url(admin_url('admin.php?page=wpcf7-google-sheet-config&tab=integration')); ?>" class="gscf7-free-gn-btn-activate"><?php esc_html_e('Authenticate Now', 'cf7-google-sheets-connector'); ?></a>
						<a href="<?php echo esc_url($guide); ?>" target="_blank" rel="noopener noreferrer" class="gscf7-free-gn-btn-secondary"><?php esc_html_e('Learn How', 'cf7-google-sheets-connector'); ?></a>
					</div>
				</div>
				<button type="button" class="gscf7-free-gn-upgrade-close" data-do="snooze" data-notice="auth" aria-label="<?php esc_attr_e('Close', 'cf7-google-sheets-connector'); ?>">✕</button>
			</div>
		</div>
	<?php
		return;
	}
	?>
	<div class="gscf7-free">
		<div class="gscf7-free-gn-upgrade-banner">
			<div class="gscf7-free-gn-activate-logo">
				<img src="<?php echo esc_url($logo); ?>" alt="<?php esc_attr_e('GSheetConnector', 'cf7-google-sheets-connector'); ?>" />
			</div>
			<div class="gscf7-free-gn-upgrade-content">
				<div class="gscf7-free-gn-upgrade-heading"><?php esc_html_e('Enjoying the Plugin?', 'cf7-google-sheets-connector'); ?></div>
				<p><?php echo wp_kses_post(__('If you are enjoying <strong>CF7 GSheetConnector</strong>, please consider leaving a 5-star review. Your support helps us improve and grow.', 'cf7-google-sheets-connector')); ?></p>
				<div class="gscf7-free-gn-upgrade-actions">
					<a href="<?php echo esc_url('https://wordpress.org/support/plugin/cf7-google-sheets-connector/reviews/#new-post'); ?>" target="_blank" rel="noopener noreferrer" class="gscf7-free-gn-btn-upgrade"><?php esc_html_e('Ok, you deserve it!', 'cf7-google-sheets-connector'); ?></a>
					<button type="button" class="gscf7-free-gn-dismiss-btn" data-do="dismiss" data-notice="review"><?php esc_html_e('I already did', 'cf7-google-sheets-connector'); ?></button>
					<a href="<?php echo esc_url($guide); ?>" target="_blank" rel="noopener noreferrer" class="gscf7-free-gn-btn-secondary"><?php esc_html_e('I need help', 'cf7-google-sheets-connector'); ?></a>
					<button type="button" class="gscf7-free-gn-btn-later" data-do="snooze" data-notice="review"><?php esc_html_e('Maybe Later', 'cf7-google-sheets-connector'); ?></button>
				</div>
			</div>
			<button type="button" class="gscf7-free-gn-upgrade-close" data-do="snooze" data-notice="review" aria-label="<?php esc_attr_e('Close', 'cf7-google-sheets-connector'); ?>">✕</button>
		</div>
	</div>
<?php
}

/**
 * AJAX: dismiss (review only) or snooze a notice (auth, review).
 */
function gscf7_free_global_notice_ajax()
{
	check_ajax_referer('gscf7_free_global_notice', 'nonce');

	if (! current_user_can('manage_options')) {
		wp_send_json_error();
	}

	$do     = isset($_POST['do']) ? sanitize_text_field(wp_unslash($_POST['do'])) : '';
	$notice = isset($_POST['notice']) ? sanitize_key(wp_unslash($_POST['notice'])) : 'review';

	if (! in_array($notice, array('review', 'auth'), true)) {
		wp_send_json_error();
	}

	if ('dismiss' === $do && 'review' === $notice) {
		update_option('gscf7_free_notice_review', 'dismissed', false);
	} else {
		update_option('gscf7_free_notice_' . $notice . '_time', time(), false);
	}

	wp_send_json_success();
}
