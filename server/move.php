<?php
// wp eval-file move.php <old address> <new address>: changes the website's address everywhere in it.
[$old, $new] = $args;
$sum = fn($p) => md5($p->post_content . $p->post_title);
$ours = []; // pages nobody has edited: they have to keep counting as ours, or the next update would skip them
foreach (get_posts(['post_type' => ['page', 'post'], 'post_status' => 'any', 'numberposts' => -1]) as $p) if (get_post_meta($p->ID, 'fp_import', true) === $sum($p)) $ours[] = $p->ID;
WP_CLI::runcommand('search-replace ' . escapeshellarg($old) . ' ' . escapeshellarg($new) . ' --skip-columns=guid --quiet');
wp_cache_flush();
foreach ($ours as $id) update_post_meta($id, 'fp_import', $sum(get_post($id)));
WP_CLI::success("$old is now $new, " . count($ours) . ' pages');
