<?php
// Mystery Movie Night Wed Dec 9 2026 6-9 PM, free RSVP cap 15. Run once. Image in /home/customer/gh-remote/.
defined('ABSPATH')||exit; wp_set_current_user(1);
$slug='mystery-movie-night-at-mas-house-december-9';
if(get_page_by_path($slug,OBJECT,'tribe_events'))WP_CLI::error('exists');
require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
$src='/home/customer/gh-remote/2026-12-09-Mystery-Movie-Night.jpg';$tmp=$src.'.tmp.jpg';copy($src,$tmp);
$img=media_handle_sideload(['name'=>'2026-12-09-Mystery-Movie-Night.jpg','tmp_name'=>$tmp],0,'Mystery Movie Night at Ma’s House – December 9');
if(is_wp_error($img))WP_CLI::error($img->get_error_message());
update_post_meta($img,'_wp_attachment_image_alt','Flyer for Mystery Movie Night at Ma’s House, Wednesday, December 9, 6 PM: a critically acclaimed Korean decolonial horror film with English subtitles, popcorn and refreshments, then a discussion with resident artist Jungwon Kim. Free, open to the public, limited to 15.');
$content="Join us for Mystery Movie Night at Ma's House on Wednesday, December 9, at 6 PM.\n\nThis month's pick is a critically acclaimed Korean decolonial horror film, shown in Korean with English subtitles. The title stays a mystery until the lights go down.\n\nWe'll have popcorn and refreshments, and after the film we'll gather for a short discussion with our current resident artist, Jungwon Kim.\n\nFree and open to the public. Space is limited to 15, so please RSVP below to reserve your seat.";
$id=tribe_create_event(wp_slash(['post_title'=>"Mystery Movie Night at Ma's House",'post_name'=>$slug,'post_status'=>'draft','post_content'=>$content,'EventStartDate'=>'2026-12-09 18:00:00','EventEndDate'=>'2026-12-09 21:00:00','EventTimezone'=>'America/New_York','EventAllDay'=>false,'EventVenueID'=>866,'EventOrganizerID'=>4252,'EventCost'=>'0','EventShowMap'=>true,'EventShowMapLink'=>true,'meta_input'=>['fsp_enable_auto_share'=>'0','_wpas_done_all'=>'1']]));
if(is_wp_error($id)||!$id)WP_CLI::error('create failed');
set_post_thumbnail($id,$img);wp_update_post(['ID'=>$img,'post_parent'=>$id]);wp_set_object_terms($id,[125],'tribe_events_cat');
update_post_meta($id,'_tribe_default_ticket_provider','Tribe__Tickets__RSVP');update_post_meta($id,'_tribe_hide_attendees_list',1);
$t=new Tribe__Tickets__Ticket_Object();$t->name='Free RSVP';$t->description='One seat at Mystery Movie Night, Wednesday, December 9, 2026, 6 PM at Ma’s House. Limited to 15.';$t->price=0;$t->show_description=true;
$tid=Tribe__Tickets__RSVP::get_instance()->save_ticket($id,$t,['tribe-ticket'=>['capacity'=>'15','stock'=>'15'],'ticket_start_date'=>current_time('Y-m-d'),'ticket_start_time'=>'00:00:00','ticket_end_date'=>'2026-12-09','ticket_end_time'=>'18:00:00']);
if(!$tid)WP_CLI::error('ticket failed; left draft '.$id);
wp_update_post(['ID'=>$id,'post_status'=>'publish']);
tribe_update_event($id,['EventStartDate'=>'2026-12-09','EventStartTime'=>'18:00:00','EventEndDate'=>'2026-12-09','EventEndTime'=>'21:00:00','EventAllDay'=>false,'EventTimezone'=>'America/New_York','EventVenueID'=>866,'EventOrganizerID'=>4252,'EventCost'=>'0','EventShowMap'=>true,'EventShowMapLink'=>true]);
update_post_meta($id,'fsp_enable_auto_share','0');clean_post_cache($id);
if(function_exists('ma_home_live_events_rebuild_all'))ma_home_live_events_rebuild_all();if(function_exists('ma_home_ui_clear_render_cache'))ma_home_ui_clear_render_cache();delete_post_meta(97,'_elementor_element_cache');
foreach([$id,97] as $p){if(function_exists('rocket_clean_post'))rocket_clean_post($p);}
global $wpdb;$other=$wpdb->get_col("SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_EventStartDate' WHERE p.post_type='tribe_events' AND p.post_status='publish' AND m.meta_value LIKE '2026-12-09%' AND p.ID<>$id");
echo wp_json_encode(['id'=>$id,'url'=>get_permalink($id),'img'=>$img,'img_url'=>wp_get_attachment_url($img),'ticket'=>$tid,'stock'=>get_post_meta($tid,'_stock',true),'start'=>get_post_meta($id,'_EventStartDate',true),'end'=>get_post_meta($id,'_EventEndDate',true),'fsp_rows'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM wpo5_fsp_schedules WHERE wp_post_id=$id"),'same_day_events'=>$other],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
