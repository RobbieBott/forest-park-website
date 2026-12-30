<?php
// Settings › Church Info: the times, address and links used on every page.
defined('ABSPATH') || exit;

function fp_info_fields() {
	return [
		'times' => ['Times at the Top of Every Page', 'text', 'Sundays: 9 AM | 11 AM   Wednesdays: 7 PM'],
		'services' => ['Service Times in the Footer', 'textarea', "Sundays 9 AM | 11 AM\nWednesdays 7 PM"],
		'address' => ['Address', 'textarea', "19326 Crowley Eunice Hwy.\nCrowley, LA 70526"],
		'phone' => ['Phone', 'text', '(337) 783-0506'],
		'email' => ['Church Email', 'email', 'info@forestparkchurch.org', 'Forms go here unless a form says otherwise.'],
		'facebook' => ['Facebook Page', 'url', 'https://www.facebook.com/forestparkchurch'],
		'youtube' => ['YouTube Channel', 'url', ''],
		'bridge' => ['Sunday Bridge Address', 'url', 'https://sundaybridge.app'],
		'mail_from' => ['Send Email From', 'email', '', 'An address your Brevo account is allowed to send from.'],
		'mail_key' => ['Brevo API Key', 'password', '', 'Without a key, form replies are kept under Form Replies and nobody is emailed.'],
	];
}
function fp_info($key) {
	$saved = get_option('fp_info', []);
	$value = $saved[$key] ?? '';
	return $value !== '' ? $value : (fp_info_fields()[$key][2] ?? '');
}

add_action('admin_menu', fn() => add_options_page('Church Info', 'Church Info', 'manage_options', 'church-info', 'fp_info_page'));
add_action('admin_init', fn() => register_setting('fp_info', 'fp_info', ['type' => 'array', 'sanitize_callback' => function ($in) {
	$old = get_option('fp_info', []);
	$out = [];
	foreach (fp_info_fields() as $key => [$label, $type]) {
		$v = trim((string) ($in[$key] ?? ''));
		$out[$key] = match ($type) {
			'textarea' => sanitize_textarea_field($v), 'email' => sanitize_email($v), 'url' => untrailingslashit(esc_url_raw($v)),
			'password' => $v === '' ? ($old[$key] ?? '') : sanitize_text_field($v),
			default => trim(wp_strip_all_tags($v)),
		};
	}
	return $out;
}]));

function fp_info_page() {
	echo '<div class="wrap"><h1>Church Info</h1><form method="post" action="options.php">';
	settings_fields('fp_info');
	echo '<table class="form-table">';
	foreach (fp_info_fields() as $key => $f) {
		[$label, $type, $default] = $f;
		$id = "fp-$key"; $name = "fp_info[$key]"; $value = $type === 'password' ? '' : fp_info($key);
		echo '<tr><th><label for="' . $id . '">' . esc_html($label) . '</label></th><td>';
		if ($type === 'textarea') echo "<textarea id='$id' name='$name' rows='3' class='regular-text'>" . esc_textarea($value) . '</textarea>';
		else echo "<input id='$id' name='$name' type='$type' class='regular-text' autocomplete='off' value='" . esc_attr($value) . "'" . ($type === 'password' && fp_info($key) ? ' placeholder="Saved. Type a new key to replace it."' : '') . '>';
		if (!empty($f[3])) echo '<p class="description">' . esc_html($f[3]) . '</p>';
		echo '</td></tr>';
	}
	echo '</table>';
	submit_button();
	echo '</form></div>';
}

// The server can't send email itself, so everything WordPress sends goes through Brevo.
add_filter('pre_wp_mail', function ($done, $mail) {
	$key = fp_info('mail_key'); $from = fp_info('mail_from');
	if (!$key || !$from) return false;
	$body = ['sender' => ['email' => $from, 'name' => get_bloginfo('name')], 'subject' => $mail['subject'], 'textContent' => $mail['message']];
	foreach ((array) $mail['to'] as $list) foreach (explode(',', $list) as $to) $body['to'][] = ['email' => trim($to)];
	foreach ((array) $mail['headers'] as $h) if (preg_match('/^reply-to:\s*(?:.*<)?([^<>\s]+@[^<>\s]+)/i', $h, $m)) $body['replyTo'] = ['email' => $m[1]];
	$r = wp_remote_post('https://api.brevo.com/v3/smtp/email', ['headers' => ['api-key' => $key, 'content-type' => 'application/json'], 'body' => wp_json_encode($body), 'timeout' => 10]);
	return !is_wp_error($r) && wp_remote_retrieve_response_code($r) < 300;
}, 10, 2);
