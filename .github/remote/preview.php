<?php
global $wpdb;
$row = $wpdb->get_row("SELECT selected_posts,status FROM {$wpdb->prefix}fsp_planners WHERE id=8");
echo "COLLECTION pool: {$row->selected_posts} status={$row->status}\n";
$ids = array_filter(array_map('intval', explode(',', $row->selected_posts)));
$sale = $wpdb->get_var("SELECT selected_posts FROM {$wpdb->prefix}fsp_planners WHERE id=2");
$sale1 = (int) explode(',', $sale)[0];
foreach (array_merge($ids, [44512, $sale1]) as $id) {
  if ($id <= 0) continue;
  echo "\n----- ", get_post_meta($id,'_sku',true), ' ', get_the_title($id), " (avail=", get_post_meta($id,'ma_artwork_availability',true), ") guard=", ma_ssg_block_reason($id) ?: 'OK', "\n";
  echo function_exists('ma_fims_build_artwork_caption') ? ma_fims_build_artwork_caption($id, 'instagram') : 'no caption fn', "\n";
}
foreach ([44512] as $id) { $c = get_post_field('post_content', $id); echo "\n532 content has 'Currently on view': ", (stripos($c,'Currently on view')!==false?'YES':'no'), "\n"; }
