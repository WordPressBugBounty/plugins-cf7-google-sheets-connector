<?php

/**
 * Webhooks: send Contact Form 7 submissions to any https endpoint (Slack, Zapier, Make, a CRM ...).
 *
 * Managed under Google Sheet > Settings > Webhooks. The free version allows one webhook that sends
 * every field of its form; the Pro version adds more webhooks and a custom field mapping.
 *
 * Webhooks are stored in the same table, with the same columns, as in the Pro plugin, so they carry
 * over when the site upgrades. The mapping is left empty: Pro then sends the same data as this plugin
 * (form ID, entry ID and every field) until the mapping is changed there.
 *
 * @since 5.6.3
 */

if (! defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; its name is built from $wpdb->prefix.

class Gs_Connector_Free_Webhook
{
	/** Same value as in the Pro plugin: the table is shared. */
	const SCHEMA_VERSION = '1';
	const NONCE          = 'gscf7_free_webhook';

	/** The free version allows this many webhooks in total; more need the Pro version. */
	const FREE_LIMIT = 1;

	const UPGRADE_URL = 'https://www.gsheetconnector.com/cf7-google-sheet-connector-pro';

	/** @var array Webhooks waiting to be sent at the end of this request. */
	private static $queue = array();

	public static function init()
	{
		add_action('admin_init', array(__CLASS__, 'maybe_create_table'), 4);
		add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));

		// Fired by Gs_Connector_Service once a submission is accepted and its entry saved.
		add_action('gscf7_submission_received', array(__CLASS__, 'handle_submission'), 10, 3);
		add_action('before_delete_post', array(__CLASS__, 'delete_form_webhooks'));

		foreach (array('create', 'save', 'test', 'toggle', 'delete', 'form_fields') as $action) {
			add_action('wp_ajax_gscf7_free_webhook_' . $action, array(__CLASS__, 'ajax_' . $action));
		}
	}

	/* ------------------------------------------------------------------ Storage */

	public static function table_name()
	{
		global $wpdb;

		return $wpdb->prefix . 'cf7gs_webhooks';
	}

	private static function table_ready()
	{
		return self::SCHEMA_VERSION === get_option('gscf7_webhook_schema');
	}

	/**
	 * Creates the webhooks table once per site.
	 */
	public static function maybe_create_table()
	{
		global $wpdb;

		if (self::table_ready()) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT UNSIGNED NOT NULL,
            webhook_name VARCHAR(191) NOT NULL DEFAULT '',
            webhook_url TEXT DEFAULT NULL,
            payload_format VARCHAR(10) NOT NULL DEFAULT 'json',
            is_enabled TINYINT(1) NOT NULL DEFAULT 0,
            field_map LONGTEXT DEFAULT NULL,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY form_id (form_id)
        ) {$charset};");

		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
			update_option('gscf7_webhook_schema', self::SCHEMA_VERSION, false);
		}
	}

	public static function get_webhook($webhook_id)
	{
		global $wpdb;

		if (! self::table_ready()) {
			return null;
		}

		$table = self::table_name();

		return $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d", $webhook_id), ARRAY_A);
	}

	public static function get_webhooks($form_id = 0, $enabled_only = false)
	{
		global $wpdb;

		if (! self::table_ready()) {
			return array();
		}

		$table = self::table_name();
		$sql   = "SELECT * FROM `{$table}` WHERE 1 = 1";

		if ($form_id) {
			$sql .= $wpdb->prepare(' AND form_id = %d', $form_id);
		}
		if ($enabled_only) {
			$sql .= " AND is_enabled = 1 AND webhook_url <> ''";
		}

		return (array) $wpdb->get_results($sql . ' ORDER BY id DESC', ARRAY_A);
	}

	public static function count_webhooks()
	{
		global $wpdb;

		if (! self::table_ready()) {
			return 0;
		}

		$table = self::table_name();

		return (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
	}

	public static function limit_reached()
	{
		return self::count_webhooks() >= self::FREE_LIMIT;
	}

	public static function delete_form_webhooks($post_id)
	{
		global $wpdb;

		if (self::table_ready() && 'wpcf7_contact_form' === get_post_type($post_id)) {
			$wpdb->delete(self::table_name(), array('form_id' => (int) $post_id));
		}
	}

	/* ------------------------------------------------------------------ Fields */

	/**
	 * Mappable form fields of a contact form: tag name => tag name.
	 *
	 * @param WPCF7_ContactForm $contact_form Form.
	 * @return array
	 */
	public static function get_form_fields($contact_form)
	{
		$fields   = array();
		$excluded = array('submit', 'captchac', 'captchar', 'quiz', 'response', 'count');

		foreach ((array) $contact_form->scan_form_tags() as $tag) {
			if ('' !== (string) $tag->name && ! in_array($tag->basetype, $excluded, true)) {
				$fields[$tag->name] = $tag->name;
			}
		}

		return $fields;
	}

	/**
	 * The fixed mapping: form ID, entry ID and every field, keyed by its name (dashes become underscores).
	 *
	 * @param WPCF7_ContactForm $contact_form Form.
	 * @return array Rows of "label" (what is sent) and "key" (the webhook key).
	 */
	public static function get_default_mapping($contact_form)
	{
		$rows = array(
			array('label' => __('Form ID', 'cf7-google-sheets-connector'), 'key' => 'form_id'),
			array('label' => __('Entry ID', 'cf7-google-sheets-connector'), 'key' => 'entry_id'),
		);

		foreach (self::get_form_fields($contact_form) as $name) {
			$rows[] = array('label' => $name, 'key' => str_replace('-', '_', $name));
		}

		return $rows;
	}

	/**
	 * The data sent for one webhook.
	 *
	 * @param WPCF7_ContactForm $contact_form Form.
	 * @param array             $values       Field name => value.
	 * @param string            $entry_id     Saved entry ID, or an empty string.
	 * @return array Webhook key => value.
	 */
	public static function build_payload($contact_form, $values, $entry_id)
	{
		$payload = array(
			'form_id'  => (string) $contact_form->id(),
			'entry_id' => (string) $entry_id,
		);

		foreach (self::get_form_fields($contact_form) as $name) {
			$key = str_replace('-', '_', $name);

			for ($i = 2; array_key_exists($key, $payload); $i++) {
				$key = str_replace('-', '_', $name) . '_' . $i;
			}

			$payload[$key] = (string) ($values[$name] ?? '');
		}

		return $payload;
	}

	private static function submission_values($contact_form, $uploads)
	{
		$submission = WPCF7_Submission::get_instance();
		if (! $submission) {
			return array();
		}

		$values = array();
		$files  = (array) $submission->uploaded_files();

		foreach (self::get_form_fields($contact_form) as $name) {
			if (! empty($uploads[$name])) {
				// Saved copies of uploaded files (kept when a Google account is connected).
				$value = (array) $uploads[$name];
			} elseif (! empty($files[$name])) {
				$value = array_map('wp_basename', (array) $files[$name]);
			} else {
				$value = $submission->get_posted_data($name);
			}

			$values[$name] = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
		}

		return $values;
	}

	/* ------------------------------------------------------------------ Sending */

	/**
	 * @param WPCF7_ContactForm $contact_form Submitted form.
	 * @param int               $entry_id     Saved entry ID, 0 when the entry was not saved.
	 * @param array             $uploads      Field name => URLs of saved uploads.
	 */
	public static function handle_submission($contact_form, $entry_id, $uploads)
	{
		$webhooks = self::get_webhooks($contact_form->id(), true);
		if (empty($webhooks)) {
			return;
		}

		$values = self::submission_values($contact_form, (array) $uploads);
		if (empty($values)) {
			return;
		}

		$payload = self::build_payload($contact_form, $values, $entry_id ? $entry_id : '');

		foreach ($webhooks as $webhook) {
			// Sending waits for the end of the request, so a slow or failing endpoint never holds up the Google Sheets sync.
			if (empty(self::$queue)) {
				add_action('shutdown', array(__CLASS__, 'send_queued'));
			}

			self::$queue[] = array($webhook, $payload, $contact_form->title());
		}
	}

	public static function send_queued()
	{
		$queue       = self::$queue;
		self::$queue = array();

		foreach ($queue as list($webhook, $payload, $title)) {
			try {
				$result = self::send($webhook['webhook_url'], $webhook['payload_format'], $payload, $title);
			} catch (\Throwable $e) {
				$result = new WP_Error('gscf7_webhook_exception', $e->getMessage());
			}

			if (is_wp_error($result)) {
				// The URL is left out on purpose: it usually contains a secret token.
				Gs_Connector_Free_Utility::gs_debug_log('Webhook "' . $webhook['webhook_name'] . '" (ID ' . $webhook['id'] . ') failed: ' . $result->get_error_message());
			}
		}
	}

	/**
	 * Posts the data. Used for submissions and for "Send Test Data".
	 *
	 * @return true|WP_Error
	 */
	public static function send($url, $format, $payload, $form_title)
	{
		$is_text = 'wordwrap' === $format;

		if (0 === strpos($url, 'https://hooks.slack.com/services/')) {
			// Slack incoming webhooks only accept a "text" message. Escaped so visitors cannot add mentions.
			$text    = 'New submission: ' . $form_title . "\n" . self::to_lines($payload);
			$payload = array('text' => str_replace(array('&', '<', '>'), array('&amp;', '&lt;', '&gt;'), $text));
			$is_text = false;
		}

		$response = wp_safe_remote_post(
			$url,
			array(
				'headers' => array('Content-Type' => $is_text ? 'text/plain; charset=utf-8' : 'application/json; charset=utf-8'),
				'body'    => $is_text ? self::to_lines($payload) : wp_json_encode($payload),
				'timeout' => 15,
			)
		);

		if (is_wp_error($response)) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code($response);
		if ($code < 200 || $code >= 300) {
			/* translators: %d: HTTP status code. */
			$message = sprintf(__('The webhook URL returned HTTP status %d.', 'cf7-google-sheets-connector'), $code);
			// The service's own reason, e.g. Slack's "no_service" for a removed webhook.
			$reason = trim(wp_strip_all_tags((string) wp_remote_retrieve_body($response)));
			if ('' !== $reason) {
				$message .= ' ' . mb_substr($reason, 0, 150);
			}

			return new WP_Error('gscf7_webhook_http', $message);
		}

		return true;
	}

	private static function to_lines($payload)
	{
		$lines = array();

		foreach ($payload as $key => $value) {
			$lines[] = $key . ': ' . $value;
		}

		return implode("\n", $lines);
	}

	/* ------------------------------------------------------------------ Admin */

	public static function enqueue_assets()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen check
		$page    = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
		$sub_tab = isset($_GET['sub_tab']) ? sanitize_key(wp_unslash($_GET['sub_tab'])) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ('wpcf7-google-sheet-config' !== $page || 'webhooks' !== $sub_tab) {
			return;
		}

		$css = 'assets/css/gscf7-free-webhook.css';
		$js  = 'assets/js/gscf7-free-webhook.js';

		wp_enqueue_style('gscf7-free-webhook', GS_CONNECTOR_URL . $css, array(), filemtime(GS_CONNECTOR_PATH . $css));
		wp_enqueue_script('gscf7-free-webhook', GS_CONNECTOR_URL . $js, array('jquery'), filemtime(GS_CONNECTOR_PATH . $js), true);
		wp_localize_script(
			'gscf7-free-webhook',
			'gscf7FreeWebhook',
			array(
				'ajaxUrl'      => admin_url('admin-ajax.php'),
				'nonce'        => wp_create_nonce(self::NONCE),
				'genericError' => __('Something went wrong. Please try again.', 'cf7-google-sheets-connector'),
				'expired'      => __('Your session has expired. Reload the page and try again.', 'cf7-google-sheets-connector'),
				'deleted'      => __('Webhook deleted successfully.', 'cf7-google-sheets-connector'),
				'noFields'     => __('This form has no fields to send.', 'cf7-google-sheets-connector'),
			)
		);
	}

	public static function page_url($args = array())
	{
		return add_query_arg(
			array_merge(array('page' => 'wpcf7-google-sheet-config', 'tab' => 'settings', 'sub_tab' => 'webhooks'), $args),
			admin_url('admin.php')
		);
	}

	/**
	 * Nonce and permission. Stops the request when either fails.
	 */
	private static function guard()
	{
		check_ajax_referer(self::NONCE, 'security');

		if (! current_user_can('manage_options') || ! current_user_can('wpcf7_edit_contact_forms')) {
			wp_send_json_error(array('message' => __('You do not have permission to manage webhooks.', 'cf7-google-sheets-connector')), 403);
		}

		self::maybe_create_table();
	}

	private static function fail($message)
	{
		wp_send_json_error(array('message' => $message));
	}

	private static function post_text($name)
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		return isset($_POST[$name]) && is_scalar($_POST[$name]) ? sanitize_text_field(wp_unslash($_POST[$name])) : '';
	}

	private static function posted_webhook()
	{
		$webhook = self::get_webhook(absint(self::post_text('webhook_id')));

		if (! $webhook) {
			self::fail(__('Webhook not found.', 'cf7-google-sheets-connector'));
		}

		return $webhook;
	}

	private static function posted_form($form_id)
	{
		$contact_form = $form_id ? WPCF7_ContactForm::get_instance($form_id) : null;

		if (! $contact_form) {
			self::fail(__('The selected form could not be loaded.', 'cf7-google-sheets-connector'));
		}

		return $contact_form;
	}

	public static function ajax_create()
	{
		global $wpdb;

		self::guard();

		$name    = self::post_text('webhook_name');
		$form_id = absint(self::post_text('form_id'));

		if ('' === $name || ! $form_id) {
			self::fail(__('Please enter a webhook name and select a contact form.', 'cf7-google-sheets-connector'));
		}

		// Checked here too, so the limit cannot be bypassed by calling the AJAX action directly.
		if (self::limit_reached()) {
			self::fail(__('The free version supports only one webhook. Upgrade to the Pro version to create multiple webhooks.', 'cf7-google-sheets-connector'));
		}

		self::posted_form($form_id);

		$saved = $wpdb->insert(self::table_name(), array(
			'form_id'      => $form_id,
			'webhook_name' => $name,
			'webhook_url'  => '',
			'created_at'   => current_time('mysql'),
			'updated_at'   => current_time('mysql'),
		));

		if (! $saved) {
			self::fail(__('Could not save the webhook. Please try again.', 'cf7-google-sheets-connector'));
		}

		wp_send_json_success(array(
			'message'  => __('Webhook added. Now set its URL.', 'cf7-google-sheets-connector'),
			'edit_url' => self::page_url(array('webhook_id' => $wpdb->insert_id)),
		));
	}

	/**
	 * Validates the editor's settings (used by Save and Send Test Data).
	 *
	 * @return array webhook, form and data (columns to store).
	 */
	private static function posted_settings()
	{
		$webhook      = self::posted_webhook();
		$form_id      = absint(self::post_text('form_id'));
		$contact_form = self::posted_form($form_id);
		$name         = self::post_text('webhook_name');
		$format       = self::post_text('payload_format');
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$url = isset($_POST['webhook_url']) && is_scalar($_POST['webhook_url']) ? trim(esc_url_raw(wp_unslash($_POST['webhook_url']))) : '';

		if ('' === $name || '' === $url) {
			self::fail(__('Webhook name and URL are required.', 'cf7-google-sheets-connector'));
		}
		if ('https' !== wp_parse_url($url, PHP_URL_SCHEME) || ! wp_http_validate_url($url)) {
			self::fail(__('Enter a valid public https:// URL.', 'cf7-google-sheets-connector'));
		}
		if (! in_array($format, array('json', 'wordwrap'), true)) {
			self::fail(__('Choose a supported format.', 'cf7-google-sheets-connector'));
		}
		if (empty(self::get_form_fields($contact_form))) {
			self::fail(__('The selected form has no fields to send.', 'cf7-google-sheets-connector'));
		}

		return array(
			'webhook' => $webhook,
			'form'    => $contact_form,
			'data'    => array(
				'form_id'        => $form_id,
				'webhook_name'   => $name,
				'webhook_url'    => $url,
				'payload_format' => $format,
				'is_enabled'     => '1' === self::post_text('is_enabled') ? 1 : 0,
				// The mapping is fixed here: empty means "every field", which the Pro plugin also understands.
				'field_map'      => null,
			),
		);
	}

	public static function ajax_save()
	{
		global $wpdb;

		self::guard();
		$settings = self::posted_settings();

		$saved = $wpdb->update(
			self::table_name(),
			$settings['data'] + array('updated_at' => current_time('mysql')),
			array('id' => $settings['webhook']['id'])
		);

		if (false === $saved) {
			self::fail(__('Could not save the webhook. Please try again.', 'cf7-google-sheets-connector'));
		}

		wp_send_json_success(array('message' => __('Webhook settings saved.', 'cf7-google-sheets-connector')));
	}

	public static function ajax_test()
	{
		self::guard();
		$settings = self::posted_settings();
		$data     = $settings['data'];

		if (! $data['is_enabled']) {
			self::fail(__('Turn on Enable Webhook to send test data.', 'cf7-google-sheets-connector'));
		}

		// Sample values, so a test works before the form has any submissions.
		$values = array();
		foreach (self::get_form_fields($settings['form']) as $name) {
			/* translators: %s: field name. */
			$values[$name] = sprintf(__('Sample value for %s', 'cf7-google-sheets-connector'), $name);
		}

		$result = self::send(
			$data['webhook_url'],
			$data['payload_format'],
			self::build_payload($settings['form'], $values, 'test'),
			$settings['form']->title()
		);

		if (is_wp_error($result)) {
			self::fail($result->get_error_message());
		}

		wp_send_json_success(array('message' => __('Test data sent successfully.', 'cf7-google-sheets-connector')));
	}

	public static function ajax_toggle()
	{
		global $wpdb;

		self::guard();
		$webhook = self::posted_webhook();
		$enabled = '1' === self::post_text('is_enabled') ? 1 : 0;

		if ($enabled && '' === trim((string) $webhook['webhook_url'])) {
			self::fail(__('Set the webhook URL before enabling this webhook.', 'cf7-google-sheets-connector'));
		}

		if (false === $wpdb->update(self::table_name(), array('is_enabled' => $enabled), array('id' => $webhook['id']))) {
			self::fail(__('Could not update the webhook status. Please try again.', 'cf7-google-sheets-connector'));
		}

		wp_send_json_success();
	}

	public static function ajax_delete()
	{
		global $wpdb;

		self::guard();
		$webhook = self::posted_webhook();

		if (! $wpdb->delete(self::table_name(), array('id' => $webhook['id']))) {
			self::fail(__('Could not delete the webhook. Please try again.', 'cf7-google-sheets-connector'));
		}

		wp_send_json_success();
	}

	/**
	 * The fixed mapping of a form, for when the editor's form is changed.
	 */
	public static function ajax_form_fields()
	{
		self::guard();
		$contact_form = self::posted_form(absint(self::post_text('form_id')));

		wp_send_json_success(array('rows' => self::get_default_mapping($contact_form)));
	}
}

Gs_Connector_Free_Webhook::init();
