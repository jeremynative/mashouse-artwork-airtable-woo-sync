<?php
// Patch ma_fims_build_artwork_caption: never say "Available"/"purchase" unless the work is actually purchasable now.
$f = WP_PLUGIN_DIR . '/ma-fsposter-instagram-media-safety/ma-fsposter-instagram-media-safety.php';
$src = file_get_contents($f);
if (strpos($src, 'ma_fims_for_sale_now') !== false) { echo "caption patch already applied\n"; return; }
@mkdir('/home/customer/backups', 0755, true);
copy($f, '/home/customer/backups/ma-fsposter-instagram-media-safety-before-20261204.php');
$rep = [
 [ "\t\$price = ma_fims_clean_text( get_post_meta( \$post_id, '_price', true ) );\n",
   "\t\$price = ma_fims_clean_text( get_post_meta( \$post_id, '_price', true ) );\n"
 . "\t// 2026-12-04 (Claude): only call a work available / for purchase when it really is (sold #532 was posted as \"Available / inquire\").\n"
 . "\t\$product_obj = function_exists( 'wc_get_product' ) ? wc_get_product( \$post_id ) : null;\n"
 . "\t\$ma_fims_for_sale_now = ! \$collection_only && \$product_obj && \$product_obj->is_in_stock() && (float) preg_replace( '/[^0-9.]/', '', (string) \$price ) > 0\n"
 . "\t\t&& has_term( 'artwork-for-sale', 'product_cat', \$post_id ) && in_array( \$availability, array( 'available', 'yes', 'true', '1', 'for sale', 'in stock' ), true );\n" ],
 [ "\t\t\$collection_only ? \"From Ma's House Permanent Collection\" : \"From Ma's House Artwork for Sale & Collection\",\n",
   "\t\t\$collection_only ? \"From Ma's House Permanent Collection\" : ( \$ma_fims_for_sale_now ? \"From Ma's House Artwork for Sale\" : '' ),\n" ],
 [ "\t\t\$collection_only ? '' : ( \$price ? 'Available: \$' . number_format( (float) preg_replace( '/[^0-9.]/', '', \$price ), 0 ) : 'Available / inquire' ),\n",
   "\t\t\$ma_fims_for_sale_now ? 'Available: \$' . number_format( (float) preg_replace( '/[^0-9.]/', '', \$price ), 0 ) : '',\n" ],
 [ "\tif ( ! \$collection_only ) {\n\t\t\$caption .= \"\n\nEvery artwork purchase",
   "\tif ( \$ma_fims_for_sale_now ) {\n\t\t\$caption .= \"\n\nEvery artwork purchase" ],
 [ "( \$collection_only ? 'See more (link in bio):' : 'DM us or tap the link in our bio to purchase:' )",
   "( \$ma_fims_for_sale_now ? 'DM us or tap the link in our bio to purchase:' : 'See more (link in bio):' )" ],
 [ "\$caption .= \"\n\nView / inquire:\n\" . \$link;",
   "\$caption .= \"\n\n\" . ( \$ma_fims_for_sale_now ? 'View / inquire:' : 'See more:' ) . \"\n\" . \$link;" ],
 [ "( \$collection_only ? 'See more:' : 'Message us or visit the link to purchase:' )",
   "( \$ma_fims_for_sale_now ? 'Message us or visit the link to purchase:' : 'See more:' )" ],
 [ "\$tags = ma_fims_artwork_hashtags( \$collection_only, \$bio . ' ' . \$statement );",
   "\$tags = ma_fims_artwork_hashtags( ! \$ma_fims_for_sale_now, \$bio . ' ' . \$statement );" ],
];
foreach ($rep as $i => [$a, $b]) {
  if (substr_count($src, $a) !== 1) { echo "PATCH ABORTED: anchor $i found ".substr_count($src,$a)." times\n"; return; }
  $src = str_replace($a, $b, $src);
}
file_put_contents($f, $src);
exec('php -l ' . escapeshellarg($f), $o, $rc);
if ($rc !== 0) { copy('/home/customer/backups/ma-fsposter-instagram-media-safety-before-20261204.php', $f); echo "LINT FAILED, restored\n"; return; }
if (function_exists('opcache_invalidate')) opcache_invalidate($f, true);
echo "caption patch applied OK\n";
