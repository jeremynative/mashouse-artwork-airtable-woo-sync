set +e
R=/home/customer/gh-remote
echo "=== planner columns"; wp db query "SHOW COLUMNS FROM wpo5_fsp_planners" --skip-column-names | cut -f1 | tr '\n' ' '; echo
wp eval-file $R/diag.php
P=wp-content/plugins/ma-artwork-airtable-woo-sync
echo "=== grep Currently on view"; grep -rn "Currently on view" $P wp-content/mu-plugins --include=*.php | cut -c1-200
echo "=== grep inquire"; grep -rln "inquire" wp-content/plugins/ma-* wp-content/mu-plugins --include=*.php
grep -rn "Available / inquire\|Available \/ inquire\|for Sale & Collection" wp-content/plugins/ma-* wp-content/mu-plugins --include=*.php | cut -c1-220
