<?php
// 2026-12-04: Green Hill holdovers now in the Ma's House gift shop. Flag 8 products, add caption line, queue 6 re-features.
global $wpdb;
$c = WP_PLUGIN_DIR.'/ma-fsposter-instagram-media-safety/ma-fsposter-instagram-media-safety.php';
$src = file_get_contents($c);
if (strpos($src, '_ma_giftshop_line') === false) {
  $anchor = <<<'A'
	$caption .= "\n\n" . implode( "\n", array_unique( $details ) );
A;
  $add = <<<'A'

	if ( get_post_meta( $post_id, '_ma_giftshop_line', true ) ) {
		$caption .= "\n\nNow in the Ma's House gift shop. Visit Thursdays and Sundays, 10 AM–5 PM, or by appointment.";
	}
A;
  if (substr_count($src, $anchor) !== 1) WP_CLI::error('anchor count '.substr_count($src,$anchor));
  copy($c, '/home/customer/backups/ma-fsposter-instagram-media-safety-before-giftshop-20261204.php');
  $new = str_replace($anchor, $anchor.$add, $src);
  $tmp = '/home/customer/gh-remote/patched.php'; file_put_contents($tmp, $new);
  exec('php -l '.escapeshellarg($tmp).' 2>&1', $o, $rc);
  if ($rc !== 0) WP_CLI::error('lint failed');
  file_put_contents($c, $new); if (function_exists('opcache_invalidate')) opcache_invalidate($c, true);
  echo "caption patched\n";
} else echo "caption already patched\n";
$ids = [500=>44193,501=>44232,502=>44237,503=>44241,505=>44264,506=>44272,507=>44269,508=>44275];
foreach ($ids as $id) update_post_meta($id, '_ma_giftshop_line', '1');
$plan = [['2026-12-11',44237],['2026-12-13',44269],['2026-12-15',44193],['2026-12-17',44275],['2026-12-19',44241],['2026-12-21',44232]];
$tpl = [];
foreach ([1,2,3] as $ch) $tpl[$ch] = $wpdb->get_var($wpdb->prepare("SELECT customization_data FROM wpo5_fsp_schedules WHERE planner_id=2 AND status='success' AND channel_id=%d ORDER BY id DESC LIMIT 1", $ch));
$now = current_time('mysql');
foreach ($plan as [$day, $id]) {
  if ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wpo5_fsp_schedules WHERE wp_post_id=%d AND group_id LIKE 'ma_giftshop_feature_%%'", $id))) { echo "skip $id exists\n"; continue; }
  $g = 'ma_giftshop_feature_'.$id;
  foreach ([1=>'12:00:00',2=>'12:05:00',3=>'12:10:00'] as $ch=>$t) {
    $ok = $wpdb->insert('wpo5_fsp_schedules', ['wp_post_id'=>$id,'blog_id'=>1,'user_id'=>1,'channel_id'=>$ch,'status'=>'not_sent','send_time'=>"$day $t",'customization_data'=>$tpl[$ch],'group_id'=>$g,'created_at'=>$now,'updated_at'=>$now]);
    if (!$ok) WP_CLI::error('insert failed: '.$wpdb->last_error);
  }
  $when = new DateTimeImmutable("$day 12:00:00", wp_timezone());
  $r = function_exists('ma_sas_artwork_block_reason') ? ma_sas_artwork_block_reason($id, $when, $g, 0) : 'n/a';
  $gr = function_exists('ma_ssg_block_reason') ? ma_ssg_block_reason($id) : 'n/a';
  echo "queued $day ".get_post_meta($id,'_sku',true)." ".get_the_title($id)." | sas=".($r?:'OK')." | guard=".($gr?:'OK')."\n";
}
echo "---- sample IG caption (502)\n".ma_fims_build_artwork_caption(44237, 'instagram')."\n";
foreach ($wpdb->get_results("SELECT send_time,channel_id,wp_post_id,group_id FROM wpo5_fsp_schedules WHERE status='not_sent' AND send_time BETWEEN '2026-12-10' AND '2026-12-22' ORDER BY send_time") as $r) echo "Q {$r->send_time} ch{$r->channel_id} {$r->wp_post_id} {$r->group_id}\n";
