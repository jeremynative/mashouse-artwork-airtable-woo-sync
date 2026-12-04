<?php
global $wpdb;
$f = current(glob(WP_CONTENT_DIR.'/{plugins/*,mu-plugins}/ma-social-artwork-schedule-safety.php', GLOB_BRACE)); echo "SASF $f
";
$L = file($f); for ($i=44;$i<=135 && $i<count($L);$i++) echo "S".($i+1).": ".rtrim($L[$i])."\n";
$c = current(glob(WP_CONTENT_DIR.'/{plugins/*,mu-plugins}/ma-fsposter-instagram-media-safety.php', GLOB_BRACE)); echo "CAPF $c
";
$C = file($c); foreach ($C as $i=>$l) if (preg_match('/details|function ma_fims_build_artwork_caption|ma_fims_build_artwork_caption\(|\$caption \.=|\$caption =/',$l)) echo "C".($i+1).": ".rtrim($l)."\n";
$ids=[44193,44232,44237,44241,44264,44272,44269,44275];
foreach ($ids as $id) { $r=$wpdb->get_results($wpdb->prepare("SELECT channel_id,planner_id,group_id,send_time,status FROM wpo5_fsp_schedules WHERE wp_post_id=%d ORDER BY send_time",$id)); echo "H $id ".get_post_meta($id,'_sku',true).": "; foreach($r as $x) echo "[{$x->send_time} ch{$x->channel_id} pl{$x->planner_id} {$x->status} {$x->group_id}] "; echo "\n"; }
$row=$wpdb->get_row("SELECT * FROM wpo5_fsp_schedules WHERE planner_id=2 AND status='success' AND channel_id=1 ORDER BY id DESC LIMIT 1", ARRAY_A);
foreach($row as $k=>$v) echo "ROW $k = ".substr((string)$v,0,300)."\n";
