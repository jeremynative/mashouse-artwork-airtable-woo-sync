<?php
// Dec 9 11 AM "Tonight" IG story for Mystery Movie Night event 45205. Run once.
$id=45205; global $wpdb; $t=$wpdb->prefix.'fsp_schedules';
if($wpdb->get_var("SELECT COUNT(*) FROM $t WHERE wp_post_id=$id AND group_id LIKE 'ma_movienight_tonight_%'"))WP_CLI::error('already scheduled');
require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
$src='/home/customer/gh-remote/2026-12-09-Tonight-Story.jpg';$tmp=$src.'.tmp.jpg';copy($src,$tmp);
$img=media_handle_sideload(['name'=>'2026-12-09-Tonight-Story.jpg','tmp_name'=>$tmp],$id,'Mystery Movie Night – Tonight story');
if(is_wp_error($img))WP_CLI::error($img->get_error_message());
update_post_meta($img,'_wp_attachment_image_alt','Tonight, 6 PM: Mystery Movie Night at Ma’s House. Critically acclaimed Korean decolonial horror with English subtitles, popcorn and refreshments, discussion with resident artist Jungwon Kim. Free, limited to 15, RSVP at mashouse.studio.');
$c=wp_json_encode(['attach_link'=>false,'custom_link'=>'','post_content'=>"Tonight 6 PM · Mystery Movie Night at Ma's House",'upload_media'=>true,'upload_media_type'=>'custom','media_list_to_upload'=>[$img],'first_comment'=>'','story_hashtag'=>'','pin_the_post'=>false],JSON_UNESCAPED_UNICODE);
$g='ma_movienight_tonight_'.wp_generate_password(8,false,false);
$ok=$wpdb->insert($t,['wp_post_id'=>$id,'blog_id'=>get_current_blog_id(),'user_id'=>1,'channel_id'=>2,'status'=>'not_sent','error_msg'=>'','send_time'=>'2026-12-09 11:00:00','remote_post_id'=>'','visit_count'=>0,'customization_data'=>$c,'group_id'=>$g,'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')]);
if(!$ok)WP_CLI::error('insert failed');
echo wp_json_encode(['row'=>$wpdb->insert_id,'img'=>$img,'group'=>$g]),"\n";
foreach($wpdb->get_results("SELECT id,channel_id,wp_post_id,send_time,status FROM $t WHERE wp_post_id=$id ORDER BY send_time") as $r)echo json_encode($r),"\n";
