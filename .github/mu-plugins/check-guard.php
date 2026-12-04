<?php
// Read-only verification for ma-social-sold-ended-guard.php (run with wp eval-file).
if (!function_exists('ma_ssg_block_reason')) { echo "GUARD NOT LOADED\n"; return; }
global $wpdb;
foreach ($wpdb->get_results("SELECT id,title,status,selected_posts FROM {$wpdb->prefix}fsp_planners WHERE title IN (\"Ma's House Artwork For Sale\",\"Ma's House Collection Highlights\")") as $p) {
  $n = count(array_filter(explode(',', (string)$p->selected_posts), fn($i) => (int)$i > 0));
  echo "PLANNER {$p->id} {$p->title} status={$p->status} pool=$n\n";
}
$coll = get_posts(['post_type'=>'product','post_status'=>'any','posts_per_page'=>-1,'fields'=>'ids','tax_query'=>[['taxonomy'=>'product_cat','field'=>'slug','terms'=>'mas-house-collection']]]);
echo "COLLECTION products: ".count($coll)."\n";
foreach ($coll as $id) { $r = ma_ssg_block_reason($id); echo '  ', get_post_meta($id,'_sku',true), ' | ', get_the_title($id), ' | avail=', get_post_meta($id,'ma_artwork_availability',true), ' | ', $r ?: 'OK', "\n"; }
$sale = get_posts(['post_type'=>'product','post_status'=>'publish','posts_per_page'=>-1,'fields'=>'ids','tax_query'=>[['taxonomy'=>'product_cat','field'=>'slug','terms'=>'artwork-for-sale']]]);
$blocked = 0; foreach ($sale as $id) { $r = ma_ssg_block_reason($id); if ($r) { $blocked++; if ($blocked <= 25) echo '  SALE-BLOCKED ', get_post_meta($id,'_sku',true), ' | ', get_the_title($id), ' | ', $r, "\n"; } }
echo "FOR-SALE published: ".count($sale)." blocked: $blocked\n";
echo "532 (44512): ", ma_ssg_block_reason(44512) ?: 'OK', "\n";
echo "hook present in FS Poster: ", (strpos(shell_exec("grep -rl \"fsp_schedule_posting_data\" " . escapeshellarg(WP_PLUGIN_DIR . '/fs-poster') . " 2>/dev/null | head -1") ?? '', 'fs-poster') !== false ? 'yes' : 'NO'), "\n";
echo "upcoming product schedules (7d): ";
foreach ($wpdb->get_results("SELECT s.id,s.wp_post_id,s.send_time FROM {$wpdb->prefix}fsp_schedules s JOIN {$wpdb->posts} p ON p.ID=s.wp_post_id WHERE p.post_type='product' AND s.status='not_sent' AND s.send_time < NOW() + INTERVAL 7 DAY") as $s) echo "\n  sched {$s->id} post {$s->wp_post_id} {$s->send_time} => ", ma_ssg_block_reason((int)$s->wp_post_id) ?: 'OK';
echo "\nnow ", current_time('mysql'), "\n";
