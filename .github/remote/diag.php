<?php
global $wpdb;
foreach ($wpdb->get_results("SELECT * FROM {$wpdb->prefix}fsp_planners WHERE id IN (2,8)", ARRAY_A) as $r) {
  echo "=== PLANNER {$r['id']} {$r['title']}\n";
  foreach ($r as $k => $v) { if (in_array($k, ['selected_posts'], true)) continue; $v = (string)$v; if (strlen($v) > 1500) $v = substr($v,0,1500).'…'; echo "  [$k] $v\n"; }
}
foreach ([44512] as $id) { echo "=== product $id meta keys: "; echo implode(', ', array_keys(get_post_meta($id))), "\n"; }
