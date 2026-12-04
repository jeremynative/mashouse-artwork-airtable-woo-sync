set +e
R=/home/customer/gh-remote
wp eval-file $R/patch-caption.php
wp eval-file $R/clean-onview.php
wp eval-file $R/preview.php
for u in product/the-golden-oyster-532 product/eye-of-the-storm-516 store; do :; done
wp eval 'foreach([44512] as $i){ if(function_exists("rocket_clean_post")) rocket_clean_post($i); if(function_exists("sg_cachepress_purge_cache")) sg_cachepress_purge_cache(get_permalink($i)); } echo "purged\n";'
