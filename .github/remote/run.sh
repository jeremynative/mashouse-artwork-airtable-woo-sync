set +e
R=/home/customer/gh-remote
M=wp-content/plugins/ma-fsposter-instagram-media-safety/ma-fsposter-instagram-media-safety.php
grep -n "inquire" $M | cat -A | cut -c1-220
wp eval-file $R/patch-caption.php
wp eval-file $R/preview2.php
