<?php
/**
 * Settings > Webhooks: list and editor (free version).
 *
 * @since 5.6.3
 */

if (! defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables.

Gs_Connector_Free_Webhook::maybe_create_table();

$gscf7_forms = array();
foreach (WPCF7_ContactForm::find(array('posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC')) as $gscf7_form) {
	$gscf7_forms[$gscf7_form->id()] = $gscf7_form->title();
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only ID used to display a webhook.
$gscf7_webhook_id = isset($_GET['webhook_id']) ? absint($_GET['webhook_id']) : 0;

$gscf7_warning_icon = '<svg width="30px" height="30px" viewBox="-0.5 0 25 25" fill="none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">'
	. '<path d="M18.2202 21.25H5.78015C5.14217 21.2775 4.50834 21.1347 3.94373 20.8364C3.37911 20.5381 2.90402 20.095 2.56714 19.5526C2.23026 19.0101 2.04372 18.3877 2.02667 17.7494C2.00963 17.111 2.1627 16.4797 2.47015 15.92L8.69013 5.10999C9.03495 4.54078 9.52077 4.07013 10.1006 3.74347C10.6804 3.41681 11.3346 3.24518 12.0001 3.24518C12.6656 3.24518 13.3199 3.41681 13.8997 3.74347C14.4795 4.07013 14.9654 4.54078 15.3102 5.10999L21.5302 15.92C21.8376 16.4797 21.9907 17.111 21.9736 17.7494C21.9566 18.3877 21.7701 19.0101 21.4332 19.5526C21.0963 20.095 20.6211 20.5381 20.0565 20.8364C19.4919 21.1347 18.8581 21.2775 18.2202 21.25V21.25Z" stroke="#d97706" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>'
	. '<path d="M10.8809 17.15C10.8809 17.0021 10.9102 16.8556 10.9671 16.7191C11.024 16.5825 11.1074 16.4586 11.2125 16.3545C11.3175 16.2504 11.4422 16.1681 11.5792 16.1124C11.7163 16.0567 11.8629 16.0287 12.0109 16.03C12.2291 16.034 12.4413 16.1021 12.621 16.226C12.8006 16.3499 12.9398 16.5241 13.0211 16.7266C13.1023 16.9292 13.122 17.1512 13.0778 17.3649C13.0335 17.5786 12.9272 17.7745 12.7722 17.9282C12.6172 18.0818 12.4203 18.1863 12.2062 18.2287C11.9921 18.2711 11.7703 18.2494 11.5685 18.1663C11.3666 18.0833 11.1938 17.9426 11.0715 17.7618C10.9492 17.5811 10.8829 17.3683 10.8809 17.15ZM11.2409 14.42L11.1009 9.20001C11.0876 9.07453 11.1008 8.94766 11.1398 8.82764C11.1787 8.70761 11.2424 8.5971 11.3268 8.5033C11.4112 8.40949 11.5144 8.33449 11.6296 8.28314C11.7449 8.2318 11.8697 8.20526 11.9959 8.20526C12.1221 8.20526 12.2469 8.2318 12.3621 8.28314C12.4774 8.33449 12.5805 8.40949 12.6649 8.5033C12.7493 8.5971 12.8131 8.70761 12.852 8.82764C12.8909 8.94766 12.9042 9.07453 12.8909 9.20001L12.7609 14.42C12.7609 14.6215 12.6808 14.8149 12.5383 14.9574C12.3957 15.0999 12.2024 15.18 12.0009 15.18C11.7993 15.18 11.606 15.0999 11.4635 14.9574C11.321 14.8149 11.2409 14.6215 11.2409 14.42Z" fill="#d97706"></path>'
	. '</svg>';

/* ============================== LIST ============================== */
if (! $gscf7_webhook_id) :
	$gscf7_webhooks = Gs_Connector_Free_Webhook::get_webhooks();

	// Webhook URLs contain secret tokens: show the host and plain path words, hide the rest.
	$gscf7_mask_url = static function ($url) {
		$parts = wp_parse_url($url);
		if (empty($parts['scheme']) || empty($parts['host'])) {
			return '••••••';
		}

		$segments = array_values(array_filter(explode('/', $parts['path'] ?? ''), 'strlen'));
		$visible  = $parts['scheme'] . '://' . $parts['host'] . '/';

		for ($i = 0; $i < count($segments) - 1; $i++) {
			if (! preg_match('/^[a-z\-]{1,12}$/', $segments[$i])) {
				break;
			}
			$visible .= $segments[$i] . '/';
		}

		return $visible . '••••••';
	};
	?>
	<div class="gscf7-wh gscf7-wh--list">
		<div class="gscf7-wh-header">
			<div>
				<div class="heading mt-0"><?php esc_html_e('Webhooks Integrations', 'cf7-google-sheets-connector'); ?></div>
				<p><?php esc_html_e('Configure webhooks to send your Contact Form 7 submissions to Slack, Zapier, Make, a CRM or any https endpoint.', 'cf7-google-sheets-connector'); ?></p>
			</div>
			<button type="button" class="btn btn-primary gscf7-wh-show-add" aria-expanded="false"
				data-limit-reached="<?php echo Gs_Connector_Free_Webhook::limit_reached() ? '1' : '0'; ?>"
				data-open-label="<?php esc_attr_e('+ Add Webhook', 'cf7-google-sheets-connector'); ?>"
				data-close-label="<?php esc_attr_e('- Close', 'cf7-google-sheets-connector'); ?>"><?php esc_html_e('+ Add Webhook', 'cf7-google-sheets-connector'); ?></button>
		</div>

		<div class="gscf7-wh-add shadow-box mb-30 p-30" hidden>
			<p><?php esc_html_e('Create a webhook by entering a webhook name and selecting the contact form you want to connect.', 'cf7-google-sheets-connector'); ?></p>
			<div class="gscf7-wh-add-fields">
				<div>
					<label for="gscf7-wh-new-name"><?php esc_html_e('Webhook Name', 'cf7-google-sheets-connector'); ?></label>
					<input type="text" id="gscf7-wh-new-name" class="gscf7-wh-new-name" placeholder="<?php esc_attr_e('Enter webhook name', 'cf7-google-sheets-connector'); ?>">
					<div class="gscf7-wh-required" hidden><?php esc_html_e('Please fill out this field', 'cf7-google-sheets-connector'); ?></div>
				</div>
				<div>
					<label for="gscf7-wh-new-form"><?php esc_html_e('Select Form', 'cf7-google-sheets-connector'); ?></label>
					<select id="gscf7-wh-new-form" class="gscf7-wh-new-form">
						<option value=""><?php esc_html_e('Select a contact form', 'cf7-google-sheets-connector'); ?></option>
						<?php foreach ($gscf7_forms as $gscf7_id => $gscf7_title) : ?>
							<option value="<?php echo esc_attr($gscf7_id); ?>"><?php echo esc_html($gscf7_title); ?></option>
						<?php endforeach; ?>
					</select>
					<div class="gscf7-wh-required" hidden><?php esc_html_e('Please select this field', 'cf7-google-sheets-connector'); ?></div>
				</div>
				<button type="button" class="btn btn-primary gscf7-wh-create"><?php esc_html_e('Submit', 'cf7-google-sheets-connector'); ?></button>
			</div>
		</div>

		<div class="gscf7-wh-message" role="status" aria-live="polite"></div>

		<div class="gscf7-wh-list-wrap">
			<table class="gscf7-wh-list-table">
				<thead>
					<tr>
						<th class="gscf7-wh-col-name"><?php esc_html_e('Webhook Name', 'cf7-google-sheets-connector'); ?></th>
						<th class="gscf7-wh-col-url"><?php esc_html_e('Webhook URL', 'cf7-google-sheets-connector'); ?></th>
						<th class="gscf7-wh-col-form"><?php esc_html_e('Contact Form', 'cf7-google-sheets-connector'); ?></th>
						<th class="gscf7-wh-col-format"><?php esc_html_e('Format', 'cf7-google-sheets-connector'); ?></th>
						<th class="gscf7-wh-col-status"><?php esc_html_e('Status', 'cf7-google-sheets-connector'); ?></th>
						<th><?php esc_html_e('Actions', 'cf7-google-sheets-connector'); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if (empty($gscf7_webhooks)) : ?>
						<tr><td colspan="6" class="gscf7-wh-empty"><?php esc_html_e('No webhooks found.', 'cf7-google-sheets-connector'); ?></td></tr>
					<?php endif; ?>
					<?php
					foreach ($gscf7_webhooks as $gscf7_hook) :
						$gscf7_url     = (string) $gscf7_hook['webhook_url'];
						$gscf7_has_url = '' !== $gscf7_url;
						?>
						<tr data-webhook-id="<?php echo esc_attr($gscf7_hook['id']); ?>">
							<td class="gscf7-wh-list-name"><?php echo esc_html($gscf7_hook['webhook_name']); ?></td>
							<td class="gscf7-wh-list-url" <?php if ($gscf7_has_url) : ?>data-full-url="<?php echo esc_attr($gscf7_url); ?>"<?php endif; ?>>
								<?php if ($gscf7_has_url) : ?>
									<?php echo esc_html($gscf7_mask_url($gscf7_url)); ?>
								<?php else : ?>
									<span class="gscf7-wh-muted"><?php esc_html_e('URL not set', 'cf7-google-sheets-connector'); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html($gscf7_forms[$gscf7_hook['form_id']] ?? ''); ?></td>
							<td><span class="gscf7-wh-badge"><?php echo 'wordwrap' === $gscf7_hook['payload_format'] ? 'WordWrap' : 'JSON'; ?></span></td>
							<td>
								<label class="gscf7-wh-switch<?php echo $gscf7_has_url ? '' : ' is-locked'; ?>"
									<?php if (! $gscf7_has_url) : ?>title="<?php esc_attr_e('Set the webhook URL to enable this webhook.', 'cf7-google-sheets-connector'); ?>"<?php endif; ?>>
									<input type="checkbox" class="gscf7-wh-toggle"
										aria-label="<?php esc_attr_e('Enable or disable this webhook', 'cf7-google-sheets-connector'); ?>"
										<?php checked($gscf7_has_url && $gscf7_hook['is_enabled']); ?>
										<?php disabled(! $gscf7_has_url); ?>>
									<span class="gscf7-wh-slider" aria-hidden="true"></span>
								</label>
							</td>
							<td>
								<div class="gscf7-wh-row-actions">
									<a class="gscf7-wh-icon gscf7-wh-icon--edit" href="<?php echo esc_url(Gs_Connector_Free_Webhook::page_url(array('webhook_id' => $gscf7_hook['id']))); ?>"
										title="<?php esc_attr_e('Edit', 'cf7-google-sheets-connector'); ?>" aria-label="<?php esc_attr_e('Edit', 'cf7-google-sheets-connector'); ?>">
										<i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
									</a>
									<button type="button" class="gscf7-wh-icon gscf7-wh-delete"
										title="<?php esc_attr_e('Delete', 'cf7-google-sheets-connector'); ?>" aria-label="<?php esc_attr_e('Delete', 'cf7-google-sheets-connector'); ?>">
										<i class="fa-regular fa-trash-can" aria-hidden="true"></i>
									</button>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div class="gscf7-wh-count">
			<?php
			/* translators: %d: number of webhooks. */
			echo esc_html(sprintf(_n('%d webhook', '%d webhooks', count($gscf7_webhooks), 'cf7-google-sheets-connector'), count($gscf7_webhooks)));
			?>
		</div>

		<!-- Free version limit popup: shown when "Add Webhook" is clicked and a webhook already exists. -->
		<div class="gs-popup-overlay gscf7-wh-popup gscf7-wh-limit-popup" hidden>
			<div class="gs-popup text-center" role="dialog" aria-modal="true" aria-labelledby="gscf7-wh-limit-title">
				<div class="gsc-modal-icon">
					<svg width="30px" height="30px" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<rect x="5" y="11" width="14" height="9" rx="2"></rect>
						<path d="M8 11V8a4 4 0 0 1 8 0v3"></path>
					</svg>
				</div>
				<div class="gsc-modal-title" id="gscf7-wh-limit-title"><?php esc_html_e('Unlock multiple webhooks', 'cf7-google-sheets-connector'); ?></div>
				<p class="gsc-modal-text"><?php esc_html_e('The free version includes one webhook. Upgrade to Pro to connect more forms, choose which fields are sent and send submissions to multiple services.', 'cf7-google-sheets-connector'); ?></p>
				<div class="popup-actions d-flex justify-center gap-10">
					<button type="button" class="btn deactivate-btn gscf7-wh-popup-cancel"><?php esc_html_e('Cancel', 'cf7-google-sheets-connector'); ?></button>
					<a href="<?php echo esc_url(Gs_Connector_Free_Webhook::UPGRADE_URL); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary text-decoration-none link-hover-white"><?php esc_html_e('Upgrade to Pro', 'cf7-google-sheets-connector'); ?></a>
				</div>
			</div>
		</div>

		<!-- Delete confirmation popup -->
		<div class="gs-popup-overlay gscf7-wh-popup gscf7-wh-delete-popup" hidden>
			<div class="gs-popup text-center" role="dialog" aria-modal="true" aria-labelledby="gscf7-wh-popup-title">
				<div class="gsc-modal-icon"><?php echo $gscf7_warning_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></div>
				<div class="gsc-modal-title" id="gscf7-wh-popup-title"><?php esc_html_e('Delete Webhook', 'cf7-google-sheets-connector'); ?></div>
				<p class="gsc-modal-text"><?php esc_html_e('Are you sure you want to delete this webhook?', 'cf7-google-sheets-connector'); ?></p>
				<div class="popup-actions d-flex justify-center gap-10">
					<button type="button" class="btn deactivate-btn gscf7-wh-popup-cancel"><?php esc_html_e('Cancel', 'cf7-google-sheets-connector'); ?></button>
					<button type="button" class="btn btn-primary gscf7-wh-popup-confirm"><?php esc_html_e('Delete', 'cf7-google-sheets-connector'); ?></button>
				</div>
			</div>
		</div>
	</div>
	<?php
	return;
endif;

/* ============================== EDITOR ============================== */
$gscf7_hook = Gs_Connector_Free_Webhook::get_webhook($gscf7_webhook_id);
$gscf7_form = $gscf7_hook ? WPCF7_ContactForm::get_instance((int) $gscf7_hook['form_id']) : null;

if (! $gscf7_hook || ! $gscf7_form) {
	?>
	<div class="gscf7-wh">
		<a class="gscf7-wh-back" href="<?php echo esc_url(Gs_Connector_Free_Webhook::page_url()); ?>">
			<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M8 1.5 3.5 6 8 10.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
			<?php esc_html_e('Back to List', 'cf7-google-sheets-connector'); ?>
		</a>
		<div class="notice notice-error inline"><p><?php esc_html_e('The requested webhook or its form could not be found.', 'cf7-google-sheets-connector'); ?></p></div>
	</div>
	<?php
	return;
}

$gscf7_mapping = Gs_Connector_Free_Webhook::get_default_mapping($gscf7_form);
$gscf7_has_url = '' !== trim((string) $gscf7_hook['webhook_url']);

// Read only: choosing which fields are sent is a Pro feature.
$gscf7_render_row = static function ($row) {
	?>
	<tr class="gscf7-wh-row">
		<td><input type="text" value="<?php echo esc_attr($row['label'] ?? ''); ?>" aria-label="<?php esc_attr_e('Form Field', 'cf7-google-sheets-connector'); ?>" disabled></td>
		<td aria-hidden="true">→</td>
		<td><input type="text" value="<?php echo esc_attr($row['key'] ?? ''); ?>" aria-label="<?php esc_attr_e('Webhook Key', 'cf7-google-sheets-connector'); ?>" disabled></td>
	</tr>
	<?php
};
?>
<div class="gscf7-wh">
	<a class="gscf7-wh-back" href="<?php echo esc_url(Gs_Connector_Free_Webhook::page_url()); ?>">
		<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false">
			<path d="M8 1.5 3.5 6 8 10.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
		</svg>
		<?php esc_html_e('Back to List', 'cf7-google-sheets-connector'); ?>
	</a>
	<div class="gscf7-wh-header">
		<div>
			<div class="heading"><?php esc_html_e('Edit Webhook', 'cf7-google-sheets-connector'); ?></div>
			<p><?php esc_html_e('Choose a form and set where its submissions are sent.', 'cf7-google-sheets-connector'); ?></p>
		</div>
		<a class="btn btn-primary gscf7-wh-docs link-hover-white" href="https://www.gsheetconnector.com/docs/general/gsheetconnector-webhooks" target="_blank" rel="noopener noreferrer">
			<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
			<?php esc_html_e('Documentation', 'cf7-google-sheets-connector'); ?>
		</a>
	</div>

	<div class="gscf7-wh-columns">
		<form class="gscf7-wh-editor" data-webhook-id="<?php echo esc_attr($gscf7_webhook_id); ?>" novalidate>
			<label class="gscf7-wh-enable<?php echo $gscf7_has_url ? '' : ' is-locked'; ?>" data-locked-title="<?php esc_attr_e('Enter the webhook name and URL to enable this webhook.', 'cf7-google-sheets-connector'); ?>">
				<input type="checkbox" class="gscf7-wh-enabled" <?php checked((int) $gscf7_hook['is_enabled'], 1); ?> <?php disabled(! $gscf7_has_url); ?>>
				<strong><?php esc_html_e('Enable Webhook', 'cf7-google-sheets-connector'); ?></strong>
			</label>

			<div class="gscf7-wh-control">
				<label for="gscf7-wh-name"><?php esc_html_e('Webhook Name', 'cf7-google-sheets-connector'); ?></label>
				<input type="text" id="gscf7-wh-name" class="gscf7-wh-name" placeholder="<?php esc_attr_e('Enter webhook name', 'cf7-google-sheets-connector'); ?>" value="<?php echo esc_attr($gscf7_hook['webhook_name']); ?>">
				<div class="gscf7-wh-required" hidden><?php esc_html_e('Please fill out this field', 'cf7-google-sheets-connector'); ?></div>
			</div>

			<div class="gscf7-wh-control">
				<label for="gscf7-wh-url"><?php esc_html_e('Webhook URL (POST)', 'cf7-google-sheets-connector'); ?></label>
				<input type="url" id="gscf7-wh-url" class="gscf7-wh-url" placeholder="https://example.com/webhook" value="<?php echo esc_attr($gscf7_hook['webhook_url']); ?>">
				<div class="gscf7-wh-required" hidden><?php esc_html_e('Please fill out this field', 'cf7-google-sheets-connector'); ?></div>
			</div>

			<div class="gscf7-wh-control">
				<label for="gscf7-wh-form"><?php esc_html_e('Contact Form', 'cf7-google-sheets-connector'); ?></label>
				<select id="gscf7-wh-form" class="gscf7-wh-form">
					<?php foreach ($gscf7_forms as $gscf7_id => $gscf7_title) : ?>
						<option value="<?php echo esc_attr($gscf7_id); ?>" <?php selected((int) $gscf7_id, (int) $gscf7_hook['form_id']); ?>><?php echo esc_html($gscf7_title); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<h3><?php esc_html_e('Field Mapping', 'cf7-google-sheets-connector'); ?> <span class="pro-ver"><?php esc_html_e('Pro', 'cf7-google-sheets-connector'); ?></span></h3>
			<p class="gscf7-wh-hint"><?php esc_html_e('Every field of the selected form is sent, using its name as the webhook key. Upgrade to Pro to choose the fields and keys.', 'cf7-google-sheets-connector'); ?></p>
			<table class="gscf7-wh-table">
				<thead>
					<tr>
						<th><?php esc_html_e('Form Field', 'cf7-google-sheets-connector'); ?></th>
						<th></th>
						<th><?php esc_html_e('Webhook Key', 'cf7-google-sheets-connector'); ?></th>
					</tr>
				</thead>
				<tbody class="gscf7-wh-rows">
					<?php
					foreach ($gscf7_mapping as $gscf7_row) {
						$gscf7_render_row($gscf7_row);
					}
					?>
				</tbody>
			</table>
			<template class="gscf7-wh-row-template"><?php $gscf7_render_row(array()); ?></template>
			<button type="button" class="button gscf7-wh-add-row">+ <?php esc_html_e('Add Field', 'cf7-google-sheets-connector'); ?></button>
			<span class="pro-ver"><?php esc_html_e('Pro', 'cf7-google-sheets-connector'); ?></span>

			<fieldset class="gscf7-wh-format">
				<legend><strong><?php esc_html_e('Format', 'cf7-google-sheets-connector'); ?></strong></legend>
				<label><input type="radio" name="payload_format" value="json" <?php checked($gscf7_hook['payload_format'], 'json'); ?>> JSON</label>
				<label><input type="radio" name="payload_format" value="wordwrap" <?php checked($gscf7_hook['payload_format'], 'wordwrap'); ?>> WordWrap</label>
			</fieldset>

			<div class="gscf7-wh-message" role="status" aria-live="polite"></div>

			<div class="gscf7-wh-actions">
				<button type="button" class="button gscf7-wh-test"><?php esc_html_e('Send Test Data', 'cf7-google-sheets-connector'); ?></button>
				<button type="submit" class="btn btn-primary"><?php esc_html_e('Save Settings', 'cf7-google-sheets-connector'); ?></button>
			</div>
		</form>

		<aside class="gscf7-wh-notes">
			<h3><?php esc_html_e('Webhook Notes', 'cf7-google-sheets-connector'); ?></h3>
			<ul>
				<li><?php esc_html_e('The URL must start with https://. Keep it private.', 'cf7-google-sheets-connector'); ?></li>
				<li><?php esc_html_e('Data is sent when Contact Form 7 reports the message as sent.', 'cf7-google-sheets-connector'); ?></li>
				<li><?php esc_html_e('JSON: structured data, for automation tools and CRMs.', 'cf7-google-sheets-connector'); ?></li>
				<li><?php esc_html_e('WordWrap: one "key: value" line per field, as plain text.', 'cf7-google-sheets-connector'); ?></li>
				<li><?php esc_html_e('Slack incoming webhook URLs always receive a readable message, whichever format is selected.', 'cf7-google-sheets-connector'); ?></li>
				<li><?php esc_html_e('Enter a name and URL before turning on Enable Webhook. Submissions are only sent while it is on.', 'cf7-google-sheets-connector'); ?></li>
				<li><?php esc_html_e('Send Test Data sends sample values, so the form does not need any entries.', 'cf7-google-sheets-connector'); ?></li>
				<li>
					<?php
					printf(
						/* translators: %s: link to webhook.site */
						esc_html__('To test without an account, paste a URL from %s.', 'cf7-google-sheets-connector'),
						'<a href="https://webhook.site/" target="_blank" rel="noopener noreferrer">webhook.site</a>'
					);
					?>
				</li>
			</ul>
		</aside>
	</div>

	<!-- Pro feature popup: shown by "Add Field". -->
	<div class="gs-popup-overlay gscf7-wh-popup gscf7-wh-limit-popup" hidden>
		<div class="gs-popup text-center" role="dialog" aria-modal="true" aria-labelledby="gscf7-wh-pro-title">
			<div class="gsc-modal-icon">
				<svg width="30px" height="30px" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<rect x="5" y="11" width="14" height="9" rx="2"></rect>
					<path d="M8 11V8a4 4 0 0 1 8 0v3"></path>
				</svg>
			</div>
			<div class="gsc-modal-title" id="gscf7-wh-pro-title"><?php esc_html_e('Unlock custom field mapping', 'cf7-google-sheets-connector'); ?></div>
			<p class="gsc-modal-text"><?php esc_html_e('Upgrade to Pro to choose which fields are sent, rename the webhook keys and add custom values.', 'cf7-google-sheets-connector'); ?></p>
			<div class="popup-actions d-flex justify-center gap-10">
				<button type="button" class="btn deactivate-btn gscf7-wh-popup-cancel"><?php esc_html_e('Cancel', 'cf7-google-sheets-connector'); ?></button>
				<a href="<?php echo esc_url(Gs_Connector_Free_Webhook::UPGRADE_URL); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary text-decoration-none link-hover-white"><?php esc_html_e('Upgrade to Pro', 'cf7-google-sheets-connector'); ?></a>
			</div>
		</div>
	</div>
</div>
