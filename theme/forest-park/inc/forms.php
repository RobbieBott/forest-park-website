<?php
// Forms: one field per line in the editor. Replies are kept in WordPress (Form Replies) and emailed.
defined('ABSPATH') || exit;

/** "Email* | email | half" becomes a field. A line starting with # is a heading, one starting with > is a note.
 * "if: Yes" shows a field only while the list above it says Yes. */
function fp_form_fields($text) {
	$fields = [];
	foreach (preg_split('/\r?\n/', trim((string) $text)) as $i => $line) {
		if (($line = trim($line)) === '') continue;
		if ($line[0] === '#') { $fields[] = ['type' => 'heading', 'label' => trim($line, '# ')]; continue; }
		if ($line[0] === '>') { $fields[] = ['type' => 'note', 'label' => trim($line, '> ')]; continue; }
		$parts = array_map('trim', explode('|', $line));
		$label = array_shift($parts);
		$half = in_array('half', $parts, true);
		$if = '';
		foreach ($parts as $n => $part) if (str_starts_with($part, 'if:')) { $if = trim(substr($part, 3)); unset($parts[$n]); }
		$parts = array_values(array_diff($parts, ['half']));
		$type = strtolower($parts[0] ?? 'text');
		$fields[] = ['type' => $type, 'label' => rtrim($label, '*'), 'required' => str_ends_with($label, '*'), 'half' => $half, 'if' => $if, 'name' => "f$i", 'choices' => array_values(array_filter(array_map('trim', explode(';', $parts[1] ?? ''))))];
	}
	return $fields;
}
function fp_form_key($a) { return substr(md5(($a['title'] ?? '') . ($a['fields'] ?? '')), 0, 12); }

function fp_form_html($a) {
	$key = fp_form_key($a);
	$out = '';
	if (($_GET['sent'] ?? '') === $key) return '<p class="form-msg" role="status">' . esc_html($a['thanks'] ?: 'Thank you. We got your message.') . '</p>';
	foreach (fp_form_fields($a['fields']) as $f) {
		$label = esc_html($f['label']);
		if ($f['type'] === 'heading') { $out .= "<h4>$label</h4>"; continue; }
		if ($f['type'] === 'note') { $out .= "<p class='note'>$label</p>"; continue; }
		$name = $f['name']; $req = $f['required'] ? ' required' : ''; $star = $f['required'] ? ' *' : '';
		$if = $f['if'] !== '' ? ' data-if="' . esc_attr($f['if']) . '"' : '';
		if (in_array($f['type'], ['pick one', 'pick any'], true)) {
			$many = $f['type'] === 'pick any';
			$out .= "<fieldset$if><legend>$label$star</legend>";
			foreach ($f['choices'] as $c) $out .= '<label><input type="' . ($many ? 'checkbox' : 'radio') . '" name="' . $name . ($many ? '[]' : '') . '" value="' . esc_attr($c) . '"' . ($many ? '' : $req) . '>' . esc_html($c) . '</label>';
			$out .= '</fieldset>';
			continue;
		}
		$auto = match (true) { $f['type'] === 'email' => 'email', $f['type'] === 'phone' => 'tel', stripos($f['label'], 'first name') === 0 => 'given-name', stripos($f['label'], 'last name') === 0 => 'family-name', stripos($f['label'], 'zip') === 0 => 'postal-code', default => '' };
		$auto = $auto ? " autocomplete='$auto'" : '';
		$out .= '<label class="' . ($f['half'] ? 'half' : 'full') . "\"$if><span>$label$star</span>";
		if ($f['type'] === 'long') $out .= "<textarea name='$name' maxlength='5000'$req></textarea>";
		elseif ($f['type'] === 'list') { $out .= "<select name='$name'$req><option value=''>Choose one</option>"; foreach ($f['choices'] as $c) $out .= '<option>' . esc_html($c) . '</option>'; $out .= '</select>'; }
		else $out .= "<input name='$name' type='" . (['email' => 'email', 'phone' => 'tel'][$f['type']] ?? 'text') . "' maxlength='300'$auto$req>";
		$out .= '</label>';
	}
	return '<form class="fp-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="fp_form"><input type="hidden" name="page" value="' . (int) get_the_ID() . '"><input type="hidden" name="form" value="' . $key . '"><label class="trap" aria-hidden="true">Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label>' . $out . '<div><button class="wp-element-button">' . esc_html($a['button']) . '</button></div></form>';
}

function fp_find_form($blocks, $key) {
	foreach ($blocks as $b) {
		if ($b['blockName'] === 'forest-park/form' && fp_form_key($b['attrs']) === $key) return $b['attrs'];
		if ($found = fp_find_form($b['innerBlocks'], $key)) return $found;
	}
	return null;
}

function fp_form_receive() {
	$page = get_post((int) ($_POST['page'] ?? 0));
	$key = preg_replace('/\W/', '', (string) ($_POST['form'] ?? ''));
	$form = $page && $page->post_status === 'publish' ? fp_find_form(parse_blocks($page->post_content), $key) : null;
	$json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
	$answer = function ($ok, $message) use ($json, $page, $key) {
		if ($json) wp_send_json(['ok' => $ok, 'message' => $message], $ok ? 200 : 400);
		if (!$ok) wp_die(esc_html($message), '', ['back_link' => true, 'response' => 400]);
		wp_safe_redirect(add_query_arg('sent', $key, get_permalink($page))); exit;
	};
	if (!$form) $answer(false, 'This form has changed. Please reload the page and try again.');
	$thanks = ($form['thanks'] ?? '') ?: 'Thank you. We got your message.';
	if (!empty($_POST['website'])) $answer(true, $thanks); // a robot filled in the hidden box

	$who = 'fp_form_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
	if (($count = (int) get_transient($who)) >= 10) $answer(false, 'That is a lot of messages at once. Please call the church office instead.');
	set_transient($who, $count + 1, HOUR_IN_SECONDS);

	$rows = []; $email = ''; $name = [];
	foreach (fp_form_fields($form['fields'] ?? '') as $f) {
		if (empty($f['name'])) continue;
		$v = wp_unslash($_POST[$f['name']] ?? '');
		$v = is_array($v) ? implode(', ', array_intersect($f['choices'], $v)) : ($f['type'] === 'long' ? sanitize_textarea_field($v) : sanitize_text_field($v));
		$v = mb_substr($v, 0, 5000);
		if ($f['type'] === 'email' && $v !== '' && !is_email($v)) $answer(false, 'Please check the email address.');
		if ($f['required'] && $v === '') $answer(false, "Please fill in {$f['label']}.");
		if ($f['type'] === 'email' && !$email) $email = $v;
		if (stripos($f['label'], 'first name') === 0 || stripos($f['label'], 'last name') === 0) $name[] = $v;
		if ($v !== '') $rows[] = [$f['label'], $v];
	}
	if (!$rows) $answer(false, 'Please fill in the form first.');
	$title = ($form['title'] ?? '') ?: $page->post_title;
	$id = wp_insert_post(['post_type' => 'fp_reply', 'post_status' => 'private', 'post_title' => wp_slash($title . ': ' . (trim(implode(' ', $name)) ?: $email ?: 'No name'))]);
	if (!$id) $answer(false, 'Your message could not be saved. Please call the church office.');
	update_post_meta($id, 'fp_rows', wp_slash($rows));
	update_post_meta($id, 'fp_form', wp_slash($title));
	update_post_meta($id, 'fp_email', $email);
	$text = implode("\n\n", array_map(fn($r) => "$r[0]\n$r[1]", $rows)) . "\n\nSent from " . get_permalink($page);
	$sent = wp_mail(($form['to'] ?? '') ?: fp_info('email'), "$title: " . (trim(implode(' ', $name)) ?: 'website'), $text, $email ? ["Reply-To: $email"] : []);
	update_post_meta($id, 'fp_mailed', $sent ? 'Yes' : 'No');
	$answer(true, $thanks);
}
add_action('admin_post_fp_form', 'fp_form_receive');
add_action('admin_post_nopriv_fp_form', 'fp_form_receive');

add_action('init', fn() => register_post_type('fp_reply', [
	'labels' => ['name' => 'Form Replies', 'singular_name' => 'Form Reply', 'edit_item' => 'Form Reply', 'not_found' => 'No replies yet.'],
	'public' => false, 'show_ui' => true, 'show_in_rest' => false, 'menu_icon' => 'dashicons-email-alt', 'menu_position' => 21, 'supports' => [''],
	'capability_type' => 'page', 'map_meta_cap' => true, 'capabilities' => ['create_posts' => 'do_not_allow'],
]));
add_action('add_meta_boxes_fp_reply', function () {
	remove_meta_box('submitdiv', 'fp_reply', 'side');
	remove_meta_box('slugdiv', 'fp_reply', 'normal');
	add_meta_box('fp-reply', 'What they sent', function ($post) {
		echo '<table class="widefat striped"><tbody>';
		foreach ((array) get_post_meta($post->ID, 'fp_rows', true) as [$k, $v]) echo '<tr><th style="width:32%"><strong>' . esc_html($k) . '</strong></th><td>' . (is_email($v) ? '<a href="mailto:' . esc_attr($v) . '">' . esc_html($v) . '</a>' : nl2br(esc_html($v))) . '</td></tr>';
		echo '</tbody></table><p>' . esc_html(get_the_date('F j, Y g:i A', $post)) . ' | Emailed: ' . esc_html(get_post_meta($post->ID, 'fp_mailed', true)) . '</p>';
	}, 'fp_reply', 'normal', 'high');
});
add_filter('manage_fp_reply_posts_columns', fn() => ['cb' => '<input type="checkbox">', 'title' => 'Reply', 'fp_form' => 'Form', 'fp_email' => 'Email', 'fp_mailed' => 'Emailed', 'date' => 'Date']);
add_action('manage_fp_reply_posts_custom_column', fn($c, $id) => print(esc_html((string) get_post_meta($id, $c, true))), 10, 2);
