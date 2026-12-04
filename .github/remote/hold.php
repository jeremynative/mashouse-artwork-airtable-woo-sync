<?php
global $wpdb;
$pool = explode(',', (string)$wpdb->get_var("SELECT selected_posts FROM {$wpdb->prefix}fsp_planners WHERE id=2"));
foreach (['500','501','502','503','505','506','507','508'] as $sku) {
  $id = wc_get_product_id_by_sku($sku); if (!$id) { echo "$sku missing\n"; continue; }
  $p = wc_get_product($id);
  $posted = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}fsp_schedules WHERE wp_post_id=%d AND status='success' AND planner_id=2", $id));
  $c = ma_fims_build_artwork_caption($id, 'instagram');
  preg_match('/Available[^\n]*/', $c, $m);
  $content = get_post_field('post_content', $id);
  preg_match('#<h3[^>]*>\s*Currently on view\s*</h3>\s*<p[^>]*>(.*?)</p>#is', $content, $ov);
  $cats = wp_get_post_terms($id, 'product_cat', ['fields'=>'slugs']);
  echo "$sku ", get_the_title($id), " | status=", $p->get_status(), " vis=", $p->get_catalog_visibility(), " stock=", $p->get_stock_status(), " price=", $p->get_price(),
    " | avail=", get_post_meta($id,'ma_artwork_availability',true), " | cats=", implode(',', $cats),
    " | guard=", (ma_ssg_block_reason($id) ?: 'OK'), " | inPool=", (in_array((string)$id, $pool, true) ? 'yes' : 'no'), " postedBefore=$posted",
    " | caption=", ($m[0] ?? 'NO AVAILABLE LINE'), " | onViewText=", ($ov ? html_entity_decode(wp_strip_all_tags($ov[1])) : 'none'), "\n";
}
