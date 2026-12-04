set +e
M=wp-content/plugins/ma-fsposter-instagram-media-safety/ma-fsposter-instagram-media-safety.php
echo "=== caption lines 178-186 (cat -A)"; sed -n '178,186p' $M | cat -A | cut -c1-200
wp eval '$b=json_decode(file_get_contents("/home/customer/backups/products-onview-before-20261204.json"),true); foreach($b as $id=>$c){ if(preg_match("#<h3[^>]*>\s*Currently on view\s*</h3>\s*<p[^>]*>(.*?)</p>#is",$c,$m)) echo get_post_meta($id,"_sku",true)," | ",html_entity_decode(wp_strip_all_tags($m[1])),"\n"; }'
echo "=== Villanova / partnership events end dates"; wp post list --post_type=tribe_events --s=Villanova --fields=ID,post_title --format=csv; for e in $(wp post list --post_type=tribe_events --s=Villanova --field=ID); do echo "$e end=$(wp post meta get $e _EventEndDate)"; done
