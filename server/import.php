<?php
// wp eval-file import.php: puts the photos, pages, studies and menus in WordPress.
// Safe to run again: a page that someone has edited in WordPress is left alone.
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
$dir = dirname(__DIR__) . '/content';
$read = fn($f) => json_decode(file_get_contents("$dir/$f"), true, 64, JSON_THROW_ON_ERROR);
$media = $read('media.json'); $site = $read('site.json'); $menus = $read('menus.json');
$local = getenv('FP_LOCAL_PHOTOS') ?: '';

$kept = fn($key) => get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => 'fp_key', 'meta_value' => $key, 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0;
$add = function ($key, $tmp, $name, $alt) {
	$id = media_handle_sideload(['name' => $name, 'tmp_name' => $tmp], 0, $alt);
	if (is_wp_error($id)) { WP_CLI::warning("$key: " . $id->get_error_message()); return 0; }
	wp_update_post(['ID' => $id, 'post_name' => "photo-$key"]); // so a photo named Kids can't take the address of the Kids page
	update_post_meta($id, 'fp_key', $key);
	update_post_meta($id, '_wp_attachment_image_alt', $alt);
	return $id;
};
// Photos from the old website: at most 2000 wide, saved as JPEG (some were 3 MB PNGs).
$light = function ($file) {
	$im = imagecreatefromstring(file_get_contents($file));
	$w = imagesx($im); $h = imagesy($im); $to = min(2000, $w);
	$out = imagecreatetruecolor($to, (int) round($h * $to / $w));
	imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
	imagecopyresampled($out, $im, 0, 0, 0, 0, $to, imagesy($out), $w, $h);
	imageinterlace($out, true);
	imagejpeg($out, $file, 82);
};
// Song words on a screen in the picture are blurred: the picture is softened, then put back inside the marked area.
$blur = function ($file, $areas) {
	$im = imagecreatefromstring(file_get_contents($file)); $w = imagesx($im); $h = imagesy($im);
	foreach ($areas as $area) {
		$xs = array_column($area, 0); $ys = array_column($area, 1);
		$x = (int) (min($xs) * $w); $y = (int) (min($ys) * $h); $cw = (int) (max($xs) * $w) - $x; $ch = (int) (max($ys) * $h) - $y;
		$tiny = imagecreatetruecolor(7, 4); imagecopyresampled($tiny, $im, 0, 0, $x, $y, 7, 4, $cw, $ch);
		imagesetinterpolation($tiny, IMG_BICUBIC);
		$soft = imagescale($tiny, $cw, $ch, IMG_BICUBIC);
		for ($r = 0; $r < $ch; $r++) {
			$cut = []; $py = ($y + $r + .5) / $h;
			foreach ($area as $i => $a) { $b = $area[($i + 1) % count($area)]; if (($a[1] <= $py) !== ($b[1] <= $py)) $cut[] = $a[0] + ($py - $a[1]) / ($b[1] - $a[1]) * ($b[0] - $a[0]); }
			if (count($cut) < 2) continue;
			$from = max(0, (int) (min($cut) * $w) - $x); $to = min($cw, (int) (max($cut) * $w) - $x);
			if ($to > $from) imagecopy($im, $soft, $x + $from, $y + $r, $from, $r, $to - $from, 1);
		}
	}
	imagejpeg($im, $file, 88);
};
$get = function ($pattern) use ($local) {
	if ($local) { $f = "$local/" . strtok(basename($pattern), '_') . '.jpg'; $t = wp_tempnam($f); return copy($f, $t) ? [$t, basename($f)] : null; }
	foreach (str_contains($pattern, '*') ? ['2500', '1000', '500'] : [''] as $size) {
		$url = str_replace('*', $size, $pattern);
		$t = download_url($url, 60);
		if (!is_wp_error($t)) return [$t, str_replace("_$size.", '.', basename($url))];
	}
	return null;
};

// The first import kept the originals. Make room for lighter ones, once.
$heavy = [];
foreach (get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => 'fp_key', 'numberposts' => -1]) as $a) {
	$key = get_post_meta($a->ID, 'fp_key', true);
	if (isset($media['photos'][$key]['from']) && !get_post_meta($a->ID, 'fp_light', true)) { delete_post_meta($a->ID, 'fp_key'); $heavy[] = $a->ID; }
}
$ids = [];
foreach ($media['photos'] as $key => $m) {
	if (isset($m['same'])) { $ids[$key] = $ids[$m['same']] ?? 0; continue; }
	if ($ids[$key] = $kept($key)) continue;
	if (isset($m['art'])) { $t = wp_tempnam($m['art']); copy("$dir/art/$m[art]", $t); $ids[$key] = $add($key, $t, $m['art'], $m['alt']); continue; }
	if (!($got = $get($m['from']))) { WP_CLI::warning("$key: could not be downloaded"); continue; }
	[$t, $name] = $got;
	$light($t);
	if (!empty($m['blur'])) $blur($t, $m['blur']);
	if ($ids[$key] = $add($key, $t, pathinfo($name, PATHINFO_FILENAME) . '.jpg', $m['alt'])) update_post_meta($ids[$key], 'fp_light', 1);
	WP_CLI::log("photo $key");
}
$files = [];
foreach ($media['files'] as $key => $url) {
	if (!($id = $kept("file-$key")) && !$local && ($got = $get($url))) $id = $add("file-$key", $got[0], $got[1], '');
	$files[$key] = $id ? wp_get_attachment_url($id) : $url;
}
$fill = function ($html) use ($ids, $media, $files) {
	return preg_replace_callback('/@@(url|id|alt|file):([\w]+)@@/', function ($m) use ($ids, $media, $files) {
		[, $what, $key] = $m;
		if ($what === 'file') return esc_url($files[$key]);
		$id = $ids[$key] ?? 0;
		if ($what === 'id') return (string) (int) $id;
		if ($what === 'alt') { $p = $media['photos'][$key]; return esc_attr(isset($p['same']) ? $media['photos'][$p['same']]['alt'] : $p['alt']); }
		return esc_url(wp_get_attachment_image_url($id, 'full') ?: '');
	}, $html);
};

$author = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID'])[0] ?? 0;
$save = function ($type, $p, $extra = []) use ($fill, $author) {
	$content = $fill($p['content']); $hash = md5($content . $p['title']);
	$old = get_posts(['name' => $p['slug'], 'post_type' => $type, 'post_status' => 'any', 'numberposts' => 1])[0] ?? null;
	if ($old) {
		$ours = get_post_meta($old->ID, 'fp_import', true); $now = md5($old->post_content . $old->post_title);
		if ($ours === $hash) return $old->ID;
		if ($ours !== $now && !getenv('FP_FORCE')) { WP_CLI::log("left alone, edited in WordPress: $p[slug]"); return $old->ID; }
	}
	$id = wp_insert_post(wp_slash(['ID' => $old->ID ?? 0, 'post_type' => $type, 'post_status' => 'publish', 'post_author' => $old->post_author ?? $author, 'post_name' => $p['slug'], 'post_title' => $p['title'], 'post_content' => $content, 'post_excerpt' => $p['excerpt'] ?? ''] + $extra), true);
	if (is_wp_error($id)) WP_CLI::error($id->get_error_message());
	$saved = get_post($id);
	update_post_meta($id, 'fp_import', md5($saved->post_content . $saved->post_title));
	WP_CLI::log("saved $p[slug]");
	return $id;
};
kses_remove_filters();
$page = [];
foreach ($site['pages'] as $p) $page[$p['slug']] = $save('page', $p);
$cat = get_term_by('slug', 'basic-bible-study', 'category') ?: (object) wp_insert_term('Basic Bible Study', 'category', ['slug' => 'basic-bible-study']);
foreach ($site['posts'] as $p) {
	$id = $save('post', $p, ['post_date' => $p['date'], 'post_category' => [$cat->term_id]]);
	update_post_meta($id, 'fp_author', $p['author']);
	if (!empty($ids[$p['photo']])) set_post_thumbnail($id, $ids[$p['photo']]);
}
update_option('show_on_front', 'page');
update_option('page_on_front', $page['home']);

foreach ($heavy as $id) { // nothing may still show it
	global $wpdb;
	$base = pathinfo(get_attached_file($id), PATHINFO_FILENAME);
	if (!$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type IN ('page','post') AND post_content LIKE %s", '%' . $wpdb->esc_like("/$base.") . '%'))
		&& !$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key = '_thumbnail_id' AND meta_value = %d", $id))) wp_delete_attachment($id, true);
}

// Menus are only made once, so changes in Appearance › Menus stay.
$names = ['main' => 'Top Menu', 'all' => 'All Pages', 'foot1' => 'Footer: Quick Links', 'foot2' => 'Footer: Ministries', 'foot3' => 'Footer: Next Steps'];
$places = get_theme_mod('nav_menu_locations', []);
foreach ($menus as $place => $items) {
	if (wp_get_nav_menu_object($names[$place]) && !getenv('FP_FORCE')) continue;
	if ($m = wp_get_nav_menu_object($names[$place])) wp_delete_nav_menu($m);
	$menu = wp_create_nav_menu($names[$place]);
	$put = fn($label, $slug, $parent = 0) => wp_update_nav_menu_item($menu, 0, ['menu-item-title' => $label, 'menu-item-object' => 'page', 'menu-item-object-id' => $page[$slug], 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-parent-id' => $parent]);
	foreach ($items as $item) { $top = $put($item[0], $item[1]); foreach (array_slice($item, 2) as [$l, $s]) $put($l, $s, $top); }
	$places[$place] = $menu;
}
set_theme_mod('nav_menu_locations', $places);
foreach (['sample-page', 'hello-world', 'privacy-policy'] as $junk) if ($x = get_page_by_path($junk, OBJECT, ['page', 'post'])) wp_delete_post($x->ID, true);
WP_CLI::success(count($page) . ' pages, ' . count($site['posts']) . ' studies, ' . count(array_filter($ids)) . ' photos');
