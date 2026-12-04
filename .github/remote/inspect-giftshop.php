<?php
// Read-only: info needed to re-feature Green Hill gift-shop holdovers.
global $wpdb;
$f = WP_PLUGIN_DIR.'/ma-social-artwork-schedule-safety/ma-social-artwork-schedule-safety.php';
if (!file_exists($f)) { foreach (glob(WP_CONTENT_DIR.'/{plugins/*,mu-plugins}/*schedule-safety*.php', GLOB_BRACE) as $g) $f=$g; }
echo "SAS file: ".basename($f)."\n";
$L = file($f); foreach ($L as $i=>$l) if (preg_match('/function ma_sas_artwork_block_reason|already|repeat|planner_id|posted/i',$l)) echo ($i+1).": ".rtrim($l)."\n";
$c = WP_PLUGIN_DIR.'/ma-fsposter-instagram-media-safety/ma-fsposter-instagram-media-safety.php';
$C = file($c); foreach ($C as $i=>$l) if (strpos($l,'array_unique($details)')!==false) { for($k=max(0,$i-3);$k<=$i+3;$k++) echo "CAP ".($k+1).": ".rtrim($C[$k])."\n"; }
$ids = [];
foreach (['500','501','502','503','505','506','507','508'] as $s) { $ids[$s] = wc_get_product_id_by_sku($s); }
echo "IDS ".wp_json_encode($ids)."\n";
$rows = $wpdb->get_results("SELECT id,wp_post_id,channel_id,planner_id,send_time,status FROM wpo5_fsp_schedules WHERE status='not_sent' AND send_time BETWEEN '2026-12-04' AND '2026-12-31' ORDER BY send_time");
foreach ($rows as $r) echo "Q {$r->send_time} ch{$r->channel_id} post{$r->wp_post_id} pl".($r->planner_id?:'-')."\n";
foreach ($wpdb->get_results("SELECT id,next_execute_at,status FROM wpo5_fsp_planners WHERE id IN (2,8)") as $p) echo "PL {$p->id} {$p->next_execute_at} {$p->status}\n";
echo "TZ ".wp_timezone_string()." now ".current_time('mysql')."\n";
