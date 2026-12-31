<?php
defined('ABSPATH') || exit;

foreach (['info', 'bridge', 'forms'] as $part) require_once __DIR__ . "/inc/$part.php";

const FP_SECTIONS = ['white' => 'White', 'light' => 'Stone', 'soft' => 'Soft White', 'lift' => 'White, Rounded', 'stone' => 'Gray Plaster', 'fade' => 'Soft Fade'];

add_action('after_setup_theme', function () {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('responsive-embeds');
	add_theme_support('html5', ['style', 'script', 'gallery', 'caption', 'search-form']);
	add_theme_support('editor-styles');
	add_editor_style(['assets/site.css', 'assets/editor.css']);
	remove_theme_support('core-block-patterns');
	register_nav_menus(['main' => 'Top Menu', 'all' => 'All Pages (menu button)', 'foot1' => 'Footer: Quick Links', 'foot2' => 'Footer: Ministries', 'foot3' => 'Footer: Next Steps']);
});

function fp_asset($file) {
	return [get_theme_file_uri("assets/$file"), filemtime(get_theme_file_path("assets/$file"))];
}

add_action('wp_enqueue_scripts', function () {
	wp_dequeue_style('wp-block-library-theme');
	[$css, $v] = fp_asset('site.css');
	wp_enqueue_style('forest-park', $css, ['wp-block-library'], $v);
	[$js, $v] = fp_asset('site.js');
	wp_enqueue_script('forest-park', $js, [], $v, ['strategy' => 'defer']);
	wp_localize_script('forest-park', 'FP', ['bridge' => fp_info('bridge'), 'messages' => rest_url('forest-park/v1/messages'), 'pass' => rest_url('forest-park/v1/form-pass')]);
});

add_action('init', function () {
	foreach (FP_SECTIONS as $name => $label) register_block_style('core/group', ['name' => $name, 'label' => $label]);
	register_block_style('core/button', ['name' => 'text', 'label' => 'Text Link']);
	register_block_style('core/image', ['name' => 'art', 'label' => 'Artwork (wide)']);
	register_block_pattern_category('forest-park', ['label' => 'Forest Park']);
	add_post_type_support('page', 'excerpt');
});

add_action('enqueue_block_editor_assets', function () {
	[$js, $v] = fp_asset('editor.js');
	wp_enqueue_script('forest-park-editor', $js, ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render'], $v);
});

// An app shows its own title bar, so our header and footer stay out: ?app=1 from the church app, ?embed=1
// from Subsplash's (what the old website used). It lasts for the whole visit; ?app=0 brings them back.
add_filter('query_vars', fn($vars) => array_diff($vars, ['embed'])); // WordPress would show its own little preview card for ?embed=1
add_filter('body_class', function ($classes) {
	if (($_GET['app'] ?? $_GET['embed'] ?? '0') !== '0') $classes[] = 'in-app';
	if (!is_page() || str_contains((string) get_post_field('post_content', get_queried_object_id()), 'fp-hero')) $classes[] = 'dark-top';
	return $classes;
});
// What a phone or Facebook shows when someone sends a link: the page's Featured Image, or our logo card
add_action('wp_head', function () {
	$id = is_singular() ? get_queried_object_id() : 0;
	$photo = $id ? wp_get_attachment_image_src(get_post_thumbnail_id($id), 'full') : false;
	[$url, $w, $h] = $photo ?: [implode('?v=', fp_asset('share.jpg')), 1200, 630];
	if ($photo) $url = wp_get_original_image_url(get_post_thumbnail_id($id)) ?: $url; // the JPEG: not every app reads WebP
	$words = $id && has_excerpt($id) ? get_the_excerpt($id) : get_bloginfo('description');
	$name = get_bloginfo('name');
	$tags = [
		'og:site_name' => $name, 'og:type' => is_single() ? 'article' : 'website',
		'og:title' => !$id || is_front_page() ? $name : get_the_title($id),
		'og:description' => $words, 'og:url' => $id ? get_permalink($id) : home_url('/'),
		'og:image' => $url, 'og:image:width' => $w, 'og:image:height' => $h, 'og:image:alt' => $photo ? '' : $name,
	];
	foreach (array_filter($tags) as $k => $v) echo '<meta property="' . $k . '" content="' . esc_attr(wp_strip_all_tags($v)) . "\">\n";
	if ($words) echo '<meta name="description" content="' . esc_attr(wp_strip_all_tags($words)) . "\">\n";
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
}, 2);

add_action('wp_head', fn() => print("<script>(c=>{c.add('js');try{const q=new URLSearchParams(location.search),v=q.get('app')??q.get('embed');if(v!==null)sessionStorage.inApp=v==='0'?'':1;if(sessionStorage.inApp)c.add('in-app')}catch(e){}})(document.documentElement.classList)</script>\n"), 1);

// The leaf in the browser tab, WordPress's own pages included. A Site Icon chosen in Settings › General takes over.
$fp_icons = function () {
	if (has_site_icon()) return;
	[$ico, $svg, $touch] = array_map(fn($f) => esc_url(implode('?v=', fp_asset($f))), ['favicon.ico', 'icon.svg', 'touch.png']);
	echo "<link rel=\"icon\" href=\"$ico\" sizes=\"32x32\">\n<link rel=\"icon\" href=\"$svg\" type=\"image/svg+xml\">\n<link rel=\"apple-touch-icon\" href=\"$touch\">\n";
};
foreach (['wp_head', 'admin_head', 'login_head'] as $where) add_action($where, $fp_icons, 1);
add_action('do_faviconico', function () { // for browsers that just ask for /favicon.ico
	if (has_site_icon()) return;
	wp_redirect(implode('?v=', fp_asset('favicon.ico')));
	exit;
});

// Smaller sizes of uploaded photos are made as WebP, about half the weight.
add_filter('image_editor_output_format', fn($f) => ['image/jpeg' => 'image/webp', 'image/png' => 'image/webp'] + (array) $f);

add_filter('get_the_archive_title_prefix', '__return_empty_string');
add_filter('excerpt_length', fn() => 26);
add_filter('excerpt_more', fn() => '…');

// Old addresses keep working, in links people saved and in the church app.
add_action('template_redirect', function () {
	if (!is_404()) return;
	$moved = [
		'i-m-new' => 'visit', 'media' => 'watch', 'youth-programs' => 'ministries', 'group-finder' => 'small-groups',
		'small-groups-less-than-20-groups' => 'small-groups', 'small-groups-20-groups' => 'small-groups',
		'bible-reading-group-signup' => 'small-groups', 'blog' => 'basic-bible-study', 'event-signup' => 'events',
		'privacy-policy' => 'privacy', 'terms-of-use' => 'terms',
		'missions' => 'ministries', 'firstwatch' => 'basic-bible-study', 'the-first-watch-week-two' => 'basic-bible-study', 'the-first-watch-week-three' => 'basic-bible-study',
	];
	$path = trim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
	if (preg_match('~^blog/\d{4}/\d\d/\d\d/([\w-]+)$~', $path, $m)) $to = $m[1];
	elseif (str_starts_with($path, 'media/')) $to = 'watch';
	else $to = $moved[$path] ?? null;
	$more = (string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY); // ?embed=1 has to survive
	if ($to) { wp_safe_redirect(home_url("/$to/") . ($more ? "?$more" : ''), 301); exit; }
});

// Quieter and safer WordPress.
add_filter('xmlrpc_enabled', '__return_false');
add_filter('comments_open', '__return_false');
add_filter('pings_open', '__return_false');
// The test address stays out of Google whatever Settings › Reading says; the real one follows that setting
add_filter('option_blog_public', fn($v) => str_ends_with((string) wp_parse_url(get_option('home'), PHP_URL_HOST), '.sslip.io') ? '0' : $v);
remove_action('wp_head', 'wp_generator');
remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
add_filter('rest_endpoints', function ($routes) {
	if (!is_user_logged_in()) unset($routes['/wp/v2/users'], $routes['/wp/v2/users/(?P<id>[\d]+)']);
	return $routes;
});
add_action('admin_menu', fn() => remove_menu_page('edit-comments.php'));
// Ten wrong passwords from one place in 15 minutes is enough.
function fp_login_tries() { return 'fp_login_' . md5($_SERVER['REMOTE_ADDR'] ?? ''); }
add_action('wp_login_failed', fn() => set_transient(fp_login_tries(), 1 + (int) get_transient(fp_login_tries()), 15 * MINUTE_IN_SECONDS));
add_filter('authenticate', fn($user) => (int) get_transient(fp_login_tries()) >= 10 ? new WP_Error('fp_wait', 'Too many tries. Please wait 15 minutes.') : $user, 99);
add_filter('login_errors', fn($e) => str_contains($e, 'Too many tries') ? $e : 'That user name or password is not right.');

function fp_leaf($color = 'currentColor') {
	static $path;
	$path ??= preg_match('~ d="([^"]+)"~', (string) file_get_contents(get_theme_file_path('assets/leaf.svg')), $m) ? $m[1] : '';
	return '<svg viewBox="0 0 936 668" aria-hidden="true"><path fill="' . $color . '" fill-rule="evenodd" d="' . $path . '"/></svg>';
}
function fp_logo() {
	return '<a class="logo" href="' . esc_url(home_url('/')) . '" aria-label="Forest Park Church of Christ, home">' . fp_leaf() . '<span><b>Forest Park</b><small>Church of Christ</small></span></a>';
}
function fp_menu($location, $depth = 1) {
	return wp_nav_menu(['theme_location' => $location, 'container' => false, 'depth' => $depth, 'fallback_cb' => '__return_empty_string', 'echo' => false]);
}
