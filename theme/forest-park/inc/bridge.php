<?php
// Sermons, the live stream and the calendar come from Sunday Bridge.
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
	$r = rest_ensure_response(fp_messages());
	$r->header('Cache-Control', 'public, max-age=300');
	return $r;
}]));

function fp_play_button($m, $class = 'play') {
	return '<button type="button" class="' . $class . '" data-watch="' . esc_attr($m['id']) . '" aria-label="' . esc_attr('Watch ' . $m['title']) . '"><img src="' . esc_url($m['picture']) . '" alt="" loading="lazy">' . FP_PLAY . '</button>';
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
			foreach (array_slice(fp_messages(), 0, 12) as $m) $out .= '<li><button type="button" data-watch="' . esc_attr($m['id']) . '"><span class="play"><img src="' . esc_url($m['picture']) . '" alt="" loading="lazy">' . FP_PLAY . '</span><strong>' . esc_html($m['title']) . '</strong><small>' . esc_html(implode(' | ', array_filter([$m['date'], $m['by']]))) . '</small></button></li>';
			return '<div class="message-browser"><div class="tools"><input type="search" placeholder="Search by title, speaker or series" aria-label="Search messages"><select aria-label="Series"><option value="">All series</option></select></div><ul class="messages">' . $out . '</ul><div class="wp-block-buttons is-content-justification-center"><div class="wp-block-button"><button type="button" class="wp-block-button__link show-more">Show more</button></div></div></div>';
		}],
		'live' => [[], fn() => '<div class="live-frame"><iframe src="' . esc_url(fp_info('bridge') . '/embed/church-app/live') . '" title="Live stream" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>'],
		'calendar' => [['calendar' => ['type' => 'string', 'default' => '']], fn($a) => '<iframe class="cal" src="' . esc_url(add_query_arg(array_filter(['calendar' => $a['calendar']]), fp_info('bridge') . '/embed/church-app/calendar')) . '" title="Upcoming events"></iframe>'],
		'studies' => [['category' => ['type' => 'string', 'default' => 'basic-bible-study']], fn($a) => fp_studies_list(get_posts(['category_name' => $a['category'], 'numberposts' => 60]))],
		'form' => [['title' => ['type' => 'string', 'default' => ''], 'fields' => ['type' => 'string', 'default' => ''], 'button' => ['type' => 'string', 'default' => 'Send'], 'to' => ['type' => 'string', 'default' => ''], 'thanks' => ['type' => 'string', 'default' => '']], 'fp_form_html'],
	];
	foreach ($blocks as $name => [$attributes, $render]) register_block_type("forest-park/$name", ['api_version' => 3, 'attributes' => $attributes, 'render_callback' => $render, 'category' => 'widgets']);
});
