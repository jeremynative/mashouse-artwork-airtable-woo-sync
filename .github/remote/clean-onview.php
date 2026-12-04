<?php
// One-time: strip a stale "Currently on view" block from product text when that show has ended.
require_once WP_CONTENT_DIR . '/mu-plugins/ma-social-sold-ended-guard.php';
$ids = get_posts(['post_type'=>'product','post_status'=>'any','posts_per_page'=>-1,'fields'=>'ids','s'=>'Currently on view']);
$backup = []; $n = 0;
foreach ($ids as $id) {
  $p = get_post($id); $new = ma_ssg_strip_ended_on_view($p->post_content);
  if ($new !== $p->post_content) { $backup[$id] = $p->post_content; wp_update_post(['ID'=>$id,'post_content'=>$new]); $n++; echo "  cleaned ", get_post_meta($id,'_sku',true), ' ', get_the_title($id), "\n"; }
}
if ($backup) file_put_contents('/home/customer/backups/products-onview-before-20261204.json', wp_json_encode($backup));
echo "products with on-view text: ".count($ids)." cleaned: $n\n";
if (function_exists('wc_delete_product_transients')) wc_delete_product_transients();
