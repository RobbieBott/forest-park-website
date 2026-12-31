<?php
// Sermons, the live stream, the calendar and sign-ups come from Sunday Bridge.
defined('ABSPATH') || exit;

const FP_PLAY = '<svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="32" fill="#fff" fill-opacity=".92"/><path d="M25 20.500v23l20-11.500z" fill="#333" stroke="#333" stroke-width="3" stroke-linejoin="round"/></svg>';

/** Every published sermon, newest first. The last good copy is kept in case Sunday Bridge can't be reached. */
function fp_messages() {
	static $list;
	if (isset($list)) return $list;
	$list = get_transient('fp_messages');
	if (is_array($list)) return $list;
	$list = get_option('fp_messages_last', []);
	$r = wp_remote_get(fp_info('bridge') . '/api/public/church-app/tv-feed.json', ['timeout' => 12]);
	$feed = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true);
	if (!empty($feed['media'])) {
		$series = array_column($feed['series'] ?? [], 'name', 'id');
		$list = [];
		foreach ($feed['media'] as $m) {
			if (empty($m['id']) || empty($m['title'])) continue;
			$name = is_array($m['series'] ?? null) ? ($m['series']['name'] ?? '') : ($series[$m['series'] ?? ''] ?? (string) ($m['series'] ?? ''));
			$list[] = ['id' => (string) $m['id'], 'title' => (string) $m['title'], 'series' => $name, 'date' => (string) ($m['dateLabel'] ?? ''), 'at' => (string) ($m['date'] ?? ''), 'by' => implode(', ', (array) ($m['speakers'] ?? [])), 'length' => (string) ($m['durationLabel'] ?? ''), 'picture' => (string) ($m['picture'] ?? '')];
		}
		usort($list, fn($a, $b) => strcmp($b['at'], $a['at']));
		update_option('fp_messages_last', $list, false);
	}
	set_transient('fp_messages', $list, empty($feed['media']) ? MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
	return $list;
}
add_action('rest_api_init', fn() => register_rest_route('forest-park/v1', '/messages', ['methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function () {
	$r = rest_ensure_response(array_map(fn($m) => ['picture' => fp_picture($m)] + $m, fp_messages()));
	$r->header('Cache-Control', 'public, max-age=300');
	return $r;
}]));

/**
 * A small copy of a sermon's picture. The originals can be 4 MB; ours are about 50 KB.
 * The first visitor to need one gets it made (fp_make_picture), everyone after gets the file.
 */
function fp_picture($m) {
	if (!$m['picture']) return get_theme_file_uri('assets/plaster.jpg');
	$dir = wp_upload_dir(null, false);
	$file = '/sermons/' . md5($m['picture']) . '.webp';
	return is_file($dir['basedir'] . $file) ? $dir['baseurl'] . $file : rest_url('forest-park/v1/picture/' . rawurlencode($m['id']));
}
function fp_make_picture($request) {
	$m = current(array_filter(fp_messages(), fn($m) => $m['id'] === $request['id']));
	if (!$m || !$m['picture']) return new WP_Error('none', 'No picture', ['status' => 404]);
	$dir = wp_upload_dir(null, false)['basedir'] . '/sermons';
	$file = $dir . '/' . md5($m['picture']) . '.webp';
	$to = $m['picture'];
	if (!is_file($file) && wp_mkdir_p($dir)) {
		$r = wp_remote_get($m['picture'], ['timeout' => 20, 'limit_response_size' => 15 * MB_IN_BYTES]);
		$im = is_wp_error($r) ? false : @imagecreatefromstring(wp_remote_retrieve_body($r));
		if ($im) {
			imagepalettetotruecolor($im);
			if (imagesx($im) > 960) $im = imagescale($im, 960, -1, IMG_BICUBIC);
			$tmp = "$file." . wp_generate_password(6, false);
			if (imagewebp($im, $tmp, 80)) rename($tmp, $file);
		}
	}
	if (is_file($file)) $to = fp_picture($m);
	return new WP_REST_Response(null, 302, ['Location' => $to, 'Cache-Control' => 'public, max-age=300']);
}
add_action('rest_api_init', fn() => register_rest_route('forest-park/v1', '/picture/(?P<id>[\w-]+)', ['methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => 'fp_make_picture']));

/** The app's privacy policy or terms. Sunday Bridge has the words, because they have to match what the app does; the last good copy is kept. */
function fp_policy($which) {
	if (!in_array($which, ['privacy', 'terms'], true)) return '';
	$html = get_transient("fp_policy_$which");
	if (is_string($html)) return $html;
	$html = get_option("fp_policy_last_$which", '');
	$from = fp_info('bridge') . "/api/public/church-app/$which";
	$r = wp_remote_get($from, ['timeout' => 12]);
	$good = wp_remote_retrieve_response_code($r) === 200 && preg_match('~<p class="effective">.*(?=</body>)~s', wp_remote_retrieve_body($r), $m);
	if ($good) {
		$words = preg_replace('~<p>You can also reach us through our website:.*?</p>~s', '', $m[0]);
		$html = wp_kses_post(str_replace(['<h2>', '</h2>'], ['<h3>', '</h3>'], $words));
		update_option("fp_policy_last_$which", $html, false);
	}
	$html = $html ?: '<p><a href="' . esc_url($from) . '">Read it on Sunday Bridge</a></p>';
	set_transient("fp_policy_$which", $html, $good ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS);
	return $html;
}

/** Whether there's anything to sign up for right now. Asked at most every two minutes. */
function fp_anything_open() {
	$open = get_transient('fp_sign_ups');
	if ($open === false) {
		$r = wp_remote_get(fp_info('bridge') . '/api/public/church-app/registrations', ['timeout' => 8]);
		$list = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true);
		$open = empty($list['events']) ? 'no' : 'yes';
		set_transient('fp_sign_ups', $open, 2 * MINUTE_IN_SECONDS);
	}
	return $open === 'yes';
}

function fp_play_button($m, $class = 'play') {
	return '<button type="button" class="' . $class . '" data-watch="' . esc_attr($m['id']) . '" aria-label="' . esc_attr('Watch ' . $m['title']) . '"><img src="' . esc_url(fp_picture($m)) . '" alt="" loading="lazy">' . FP_PLAY . '</button>';
}
function fp_studies_list($posts) {
	$out = '';
	foreach ($posts as $p) $out .= '<li><a href="' . esc_url(get_permalink($p)) . '">' . get_the_post_thumbnail($p, 'large', ['alt' => '']) . '<span><strong>' . esc_html(get_the_title($p)) . '</strong>' . esc_html(get_the_excerpt($p)) . '</span></a></li>';
	return "<ul class='studies'>$out</ul>";
}

add_action('init', function () {
	$blocks = [
		'latest' => [[], function () {
			$m = fp_messages()[0] ?? null;
			if (!$m) return '<div class="alignfull latest"><div class="wrap"><div class="words"><h1>' . esc_html(get_bloginfo('name')) . '</h1></div></div></div>';
			return '<section class="alignfull latest"><div class="wrap">' . fp_play_button($m) . '<div class="words"><p class="kicker">Latest Message</p><h1>' . esc_html($m['title']) . '</h1><div><button type="button" class="wp-element-button" data-watch="' . esc_attr($m['id']) . '">Watch now</button><a class="more-link" href="' . esc_url(home_url('/watch/')) . '">Previous messages</a></div></div></div></section>';
		}],
		'messages' => [[], function () {
			$out = '';
			foreach (array_slice(fp_messages(), 0, 12) as $m) $out .= '<li><button type="button" data-watch="' . esc_attr($m['id']) . '"><span class="play"><img src="' . esc_url(fp_picture($m)) . '" alt="" loading="lazy">' . FP_PLAY . '</span><strong>' . esc_html($m['title']) . '</strong><small>' . esc_html(implode(' | ', array_filter([$m['date'], $m['by']]))) . '</small></button></li>';
			return '<div class="message-browser"><div class="tools"><input type="search" placeholder="Search by title, speaker or series" aria-label="Search messages"><select aria-label="Series"><option value="">All series</option></select></div><ul class="messages">' . $out . '</ul><div class="wp-block-buttons is-content-justification-center"><div class="wp-block-button"><button type="button" class="wp-block-button__link show-more">Show more</button></div></div></div>';
		}],
		'live' => [[], fn() => '<div class="live-frame"><iframe src="' . esc_url(fp_info('bridge') . '/embed/church-app/live') . '" title="Live stream" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>'],
		'calendar' => [['calendar' => ['type' => 'string', 'default' => '']], fn($a) => '<iframe class="cal" src="' . esc_url(add_query_arg(array_filter(['calendar' => $a['calendar']]), fp_info('bridge') . '/embed/church-app/calendar')) . '" title="Upcoming events"></iframe>'],
		// With "quiet" it brings its own headings, and shows nothing at all when nothing is open.
		'sign-ups' => [['quiet' => ['type' => 'boolean', 'default' => false]], function ($a) {
			if ($a['quiet'] && !fp_anything_open()) return '';
			$frame = '<iframe class="cal is-short" src="' . esc_url(fp_info('bridge') . '/embed/church-app/registrations') . '" title="Sign up"></iframe>';
			return $a['quiet'] ? '<section class="sign-ups"><h2 class="wp-block-heading">Sign Up</h2>' . $frame . '</section><h2 class="wp-block-heading">Coming Up</h2>' : $frame;
		}],
		'policy' => [['page' => ['type' => 'string', 'default' => 'privacy']], fn($a) => fp_policy($a['page'])],
		'studies' => [['category' => ['type' => 'string', 'default' => 'basic-bible-study']], fn($a) => fp_studies_list(get_posts(['category_name' => $a['category'], 'numberposts' => 60]))],
		'form' => [['title' => ['type' => 'string', 'default' => ''], 'fields' => ['type' => 'string', 'default' => ''], 'button' => ['type' => 'string', 'default' => 'Send'], 'to' => ['type' => 'string', 'default' => ''], 'thanks' => ['type' => 'string', 'default' => '']], 'fp_form_html'],
	];
	foreach ($blocks as $name => [$attributes, $render]) register_block_type("forest-park/$name", ['api_version' => 3, 'attributes' => $attributes, 'render_callback' => $render, 'category' => 'widgets']);
});
