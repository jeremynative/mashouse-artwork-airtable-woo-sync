set +e
M=wp-content/plugins/ma-fsposter-instagram-media-safety/ma-fsposter-instagram-media-safety.php
S=wp-content/plugins/ma-artwork-airtable-woo-sync/ma-artwork-airtable-woo-sync.php
echo "=== MEDIA-SAFETY 100-200"; sed -n '100,200p' $M
echo "=== collection_only refs"; grep -n "collection_only" $M | head
echo "=== SYNC 4195-4230"; sed -n '4195,4230p' $S
echo "=== SYNC 4405-4425"; sed -n '4405,4425p' $S
echo "=== is_current_exhibit / current_exhibit_label"; grep -n "function is_current_exhibit\|function current_exhibit_label\|function compact_exhibi" $S
n=$(grep -n "function is_current_exhibit" $S | cut -d: -f1); sed -n "${n},$((n+30))p" $S
echo "=== media-safety version / last modified"; ls -la --time-style=+%F $M $S
