<?php
/**
 * Plugin Name: Ma's House social guard — no sold, returned or past-show artwork
 * Description: Blocks FS Poster from posting artwork products that are sold (Airtable "In Collection"/Sold),
 *              no longer on loan / on view, hidden, or whose text still says "on view" for a show that has ended.
 *              Applies to every planner and manual schedule; also removes such works from the two artwork planner pools.
 * Version: 1.1.0
 * 2026-12-04 (Claude): Jeremy — The Golden Oyster (#532, sold) was posted by "Ma's House Collection Highlights"
 *              with "Available / inquire" and Green Hill "Currently on view" after the show closed. Never again.
 */
if (!defined('ABSPATH')) exit;

/** Airtable "Available" values that must never be posted. Ma's House's own collection uses "Ma's House Collection". */
function ma_ssg_blocked_statuses() {
    return array('in collection', 'sold', 'no longer on loan', 'no longer on view', 'returned', 'not yet produced');
}

function ma_ssg_today() {
    return new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
}

/** Returns the latest date (Y-m-d) found in a "Currently on view"/"On view" passage, or ''. */
function ma_ssg_on_view_end_from_text($text) {
    $text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
    if (!preg_match('/(currently on view|now on view|on view)(.{0,400})/isu', $text, $m)) return '';
    $chunk = $m[2];
    // Stop at the next section heading the sync writes.
    $chunk = preg_split('/Artwork Details|About |Exhibition history/i', $chunk)[0];
    if (!preg_match_all('/(January|February|March|April|May|June|July|August|September|October|November|December)\s+\d{1,2},\s*\d{4}/u', $chunk, $d)) return '';
    $last = '';
    foreach ($d[0] as $ds) {
        $t = strtotime($ds);
        if ($t && (!$last || $t > strtotime($last))) $last = gmdate('Y-m-d', $t);
    }
    return $last;
}

/** Exhibit end dates from the sync's exhibits JSON (any shape: list of arrays with end_date/end). */
function ma_ssg_exhibit_end_dates($post_id) {
    $out = array();
    foreach (array('_ma_artwork_airtable_exhibits_json', 'ma_artwork_airtable_exhibits_json', 'ma_artwork_exhibits_json') as $key) {
        $raw = get_post_meta($post_id, $key, true);
        if (!$raw) continue;
        $data = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($data)) continue;
        array_walk_recursive($data, function ($v, $k) use (&$out) {
            if (in_array((string) $k, array('end_date', 'end', 'endDate', 'end_date_ymd'), true) && $v && strtotime((string) $v)) {
                $out[] = gmdate('Y-m-d', strtotime((string) $v));
            }
        });
    }
    return $out;
}

/** '' = OK to post; otherwise the reason it is blocked. */
function ma_ssg_block_reason($post_id) {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'product') return '';
    if ($post->post_status !== 'publish') return 'artwork product is not published';

    $status = strtolower(trim(preg_replace('/\s+/u', ' ', (string) get_post_meta($post_id, 'ma_artwork_availability', true))));
    foreach (ma_ssg_blocked_statuses() as $bad) {
        if ($status !== '' && strpos($status, $bad) !== false) return 'artwork is "' . $status . '" (sold, returned or no longer on view)';
    }

    $product = function_exists('wc_get_product') ? wc_get_product($post_id) : null;
    if ($product && $product->get_catalog_visibility() === 'hidden') return 'artwork is hidden from the store';
    // Anything presented as for sale must actually be purchasable right now.
    if ($product && has_term('artwork-for-sale', 'product_cat', $post_id) && (!$product->is_in_stock() || (string) $product->get_price() === '')) {
        return 'artwork is listed for sale but is sold / out of stock';
    }

    $today = ma_ssg_today()->format('Y-m-d');
    $end = ma_ssg_on_view_end_from_text($post->post_content . "\n" . $post->post_excerpt);
    if ($end && $end < $today) return 'text says "on view" for a show that ended ' . $end;

    $ends = ma_ssg_exhibit_end_dates($post_id);
    if ($ends && max($ends) < $today && stripos(wp_strip_all_tags($post->post_content), 'on view') !== false) {
        return 'text says "on view" but its last show ended ' . max($ends);
    }
    return '';
}

/** Removes a "Currently on view" heading+paragraph whose last date has passed. */
function ma_ssg_strip_ended_on_view($html) {
    return preg_replace_callback('#<h3[^>]*>\s*Currently on view\s*</h3>\s*<p[^>]*>(.*?)</p>\s*#is', function ($m) {
        $end = ma_ssg_on_view_end_from_text('Currently on view ' . $m[1]);
        return ($end && $end < ma_ssg_today()->format('Y-m-d')) ? '' : $m[0];
    }, (string) $html);
}
// Product pages never show "Currently on view" for a show that has ended (the sync only rewrites text on the next sync).
add_filter('the_content', function ($c) { return get_post_type() === 'product' ? ma_ssg_strip_ended_on_view($c) : $c; }, 20);
add_filter('woocommerce_short_description', 'ma_ssg_strip_ended_on_view', 20);

/** Collection Highlights may only post works Ma's House owns (Airtable "Ma's House Collection"). */
function ma_ssg_is_owned_collection($post_id) {
    $a = strtolower(trim((string) get_post_meta($post_id, 'ma_artwork_availability', true)));
    return $a === "ma's house collection" || (string) get_post_meta($post_id, '_ma_collection_only', true) === '1';
}
function ma_ssg_planner_title($object) {
    $schedule = (is_object($object) && method_exists($object, 'getSchedule')) ? $object->getSchedule() : null;
    $pid = $schedule ? (int) $schedule->planner_id : 0;
    if (!$pid) return '';
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare("SELECT title FROM {$wpdb->prefix}fsp_planners WHERE id=%d", $pid));
}

// Last-mile: runs before the other safety filters (priority 1) for every FS Poster send.
add_filter('fsp_schedule_posting_data', 'ma_ssg_preflight', 1, 2);
function ma_ssg_preflight($data, $object) {
    $id = !empty($object->wpPost->ID) ? (int) $object->wpPost->ID : 0;
    if ($id && get_post_type($id) === 'product') {
        $reason = ma_ssg_block_reason($id);
        if ($reason) throw new RuntimeException('Ma social safety (sold/past show): ' . $reason . '. Not posted.');
        if (ma_ssg_planner_title($object) === "Ma's House Collection Highlights" && !ma_ssg_is_owned_collection($id)) {
            throw new RuntimeException("Ma social safety: Collection Highlights only posts works Ma's House owns. Not posted.");
        }
    }
    return $data;
}

// Pool cleanup: runs right after ma_sas_refresh_artwork_pools (priority 120) so blocked works are never picked.
add_action('init', 'ma_ssg_clean_planner_pools', 121);
function ma_ssg_clean_planner_pools() {
    if (!wp_doing_cron() && !is_admin() && !(defined('WP_CLI') && WP_CLI)) return;
    global $wpdb;
    $table = $wpdb->prefix . 'fsp_planners';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT id,title,selected_posts FROM $table WHERE title IN (%s,%s)", "Ma's House Artwork For Sale", "Ma's House Collection Highlights"));
    foreach ($rows as $row) {
        $ids = array_filter(array_map('intval', explode(',', (string) $row->selected_posts)), function ($i) { return $i > 0; });
        if (!$ids) continue;
        $keep = array();
        foreach ($ids as $i) {
            if (ma_ssg_block_reason($i)) continue;
            if ($row->title === "Ma's House Collection Highlights" && !ma_ssg_is_owned_collection($i)) continue;
            $keep[] = $i;
        }
        $selection = $keep ? implode(',', $keep) : '-1';
        if ($selection !== (string) $row->selected_posts) $wpdb->update($table, array('selected_posts' => $selection), array('id' => (int) $row->id));
    }
}
