<?php
// Patch ma_fims_build_artwork_caption: never say "Available"/"purchase" unless the work is purchasable now.
$f = WP_PLUGIN_DIR . '/ma-fsposter-instagram-media-safety/ma-fsposter-instagram-media-safety.php';
$src = file_get_contents($f);
if (strpos($src, 'ma_fims_for_sale_now') !== false) { echo "caption patch already applied
"; return; }
$rep = [];
$rep[] = [<<<'A0'
	$price = ma_fims_clean_text( get_post_meta( $post_id, '_price', true ) );
A0
, <<<'B0'
	$price = ma_fims_clean_text( get_post_meta( $post_id, '_price', true ) );
	// 2026-12-04 (Claude): only call a work available / for purchase when it really is (sold #532 was posted as "Available / inquire").
	$product_obj = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
	$ma_fims_for_sale_now = ! $collection_only && $product_obj && $product_obj->is_in_stock() && (float) preg_replace( '/[^0-9.]/', '', (string) $price ) > 0
		&& has_term( 'artwork-for-sale', 'product_cat', $post_id ) && in_array( $availability, array( 'available', 'yes', 'true', '1', 'for sale', 'in stock' ), true );
B0
];
$rep[] = [<<<'A1'
$collection_only ? "From Ma's House Permanent Collection" : "From Ma's House Artwork for Sale & Collection",
A1
, <<<'B1'
$collection_only ? "From Ma's House Permanent Collection" : ( $ma_fims_for_sale_now ? "From Ma's House Artwork for Sale" : '' ),
B1
];
$rep[] = [<<<'A2'
$collection_only ? '' : ( $price ? 'Available: $' . number_format( (float) preg_replace( '/[^0-9.]/', '', $price ), 0 ) : 'Available / inquire' ),
A2
, <<<'B2'
$ma_fims_for_sale_now ? 'Available: $' . number_format( (float) preg_replace( '/[^0-9.]/', '', $price ), 0 ) : '',
B2
];
$rep[] = [<<<'A3'
if ( ! $collection_only ) {
A3
, <<<'B3'
if ( $ma_fims_for_sale_now ) {
B3
];
$rep[] = [<<<'A4'
( $collection_only ? 'See more (link in bio):' : 'DM us or tap the link in our bio to purchase:' )
A4
, <<<'B4'
( $ma_fims_for_sale_now ? 'DM us or tap the link in our bio to purchase:' : 'See more (link in bio):' )
B4
];
$rep[] = [<<<'A5'
$caption .= "\n\nView / inquire:\n" . $link;
A5
, <<<'B5'
$caption .= "\n\n" . ( $ma_fims_for_sale_now ? 'View / inquire:' : 'See more:' ) . "\n" . $link;
B5
];
$rep[] = [<<<'A6'
( $collection_only ? 'See more:' : 'Message us or visit the link to purchase:' )
A6
, <<<'B6'
( $ma_fims_for_sale_now ? 'Message us or visit the link to purchase:' : 'See more:' )
B6
];
$rep[] = [<<<'A7'
$tags = ma_fims_artwork_hashtags( $collection_only, $bio . ' ' . $statement );
A7
, <<<'B7'
$tags = ma_fims_artwork_hashtags( ! $ma_fims_for_sale_now, $bio . ' ' . $statement );
B7
];
foreach ($rep as $i => [$a, $b]) { $c = substr_count($src, $a); if ($c !== 1) { echo "PATCH ABORTED: anchor $i found $c times
"; return; } $src = str_replace($a, $b, $src); }
copy($f, '/home/customer/backups/ma-fsposter-instagram-media-safety-before-20261204.php');
file_put_contents($f, $src);
exec('php -l ' . escapeshellarg($f) . ' 2>&1', $o, $rc);
if ($rc !== 0) { copy('/home/customer/backups/ma-fsposter-instagram-media-safety-before-20261204.php', $f); echo "LINT FAILED, restored: " . implode(' ', $o) . "
"; return; }
if (function_exists('opcache_invalidate')) opcache_invalidate($f, true);
echo "caption patch applied OK
";
