<?php
// Build captions in a fresh process (patched file) for: owned collection, sold, OSH loan, for-sale.
foreach ([44512, 0] as $x) {}
$skus = ['476','532','492','541','127'];
foreach ($skus as $sku) {
  $id = wc_get_product_id_by_sku($sku); if (!$id) continue;
  $c = ma_fims_build_artwork_caption($id, 'instagram');
  $lines = array_slice(array_filter(explode("\n", $c)), 0, 4);
  echo "--- $sku: ", implode(' / ', $lines), "\n    purchase-words: ", (preg_match('/Available|purchase|For Sale/i', $c) ? 'YES' : 'no'), " | tail: ", str_replace("\n", ' / ', substr($c, -140)), "\n";
}
