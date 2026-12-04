<?php
// Queue Dec 4 5 PM social posts for Mystery Movie Night event 45205. Run once.
$id=45205;$img=45204;$url=get_permalink($id);
global $wpdb;$t=$wpdb->prefix.'fsp_schedules';
if($wpdb->get_var("SELECT COUNT(*) FROM $t WHERE wp_post_id=$id"))WP_CLI::error('already scheduled');
$body="Mystery Movie Night at Ma's House\nWednesday, December 9, 6 PM\n\nThis month's pick is a critically acclaimed Korean decolonial horror film, shown in Korean with English subtitles. The title stays a mystery until the lights go down.\n\nPopcorn and refreshments provided. After the film, stay for a short discussion with our current resident artist, Jungwon Kim.\n\nMa's House, 159 Old Point Road, Southampton, NY";
$tags='#Shinnecock #Hamptons #Southamptonny #LongIsland #NewYork #Art #Mashouse #MovieNight #KoreanFilm #Horror';
$ig=$body."\n\nFree and open to the public · Limited to 15 · RSVP at mashouse.studio (link in bio).";
$fb=$body."\n\nFree and open to the public · Limited to 15 · RSVP: ".$url;
$th="Mystery Movie Night at Ma's House: Wednesday, December 9, 6 PM. A critically acclaimed Korean decolonial horror film with English subtitles, popcorn and refreshments, then a discussion with resident artist Jungwon Kim. Free, limited to 15. RSVP: ".$url;
$rows=[1=>['2026-12-04 17:00:00',$ig,$tags],2=>['2026-12-04 17:05:00',"Mystery Movie Night at Ma's House · Wed Dec 9, 6 PM",''],3=>['2026-12-04 17:10:00',$fb,''],4=>['2026-12-04 17:15:00',$th,'']];
$g='ma_movienight_20261209_'.wp_generate_password(8,false,false);$ids=[];
foreach($rows as $ch=>[$send,$cap,$fc]){
 $c=wp_json_encode(['attach_link'=>false,'custom_link'=>'','post_content'=>$cap,'upload_media'=>true,'upload_media_type'=>'custom','media_list_to_upload'=>[$img],'first_comment'=>$fc,'story_hashtag'=>'','pin_the_post'=>false],JSON_UNESCAPED_UNICODE);
 if($wpdb->insert($t,['wp_post_id'=>$id,'blog_id'=>get_current_blog_id(),'user_id'=>1,'channel_id'=>$ch,'status'=>'not_sent','error_msg'=>'','send_time'=>$send,'remote_post_id'=>'','visit_count'=>0,'customization_data'=>$c,'group_id'=>$g,'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')]))$ids[]=(int)$wpdb->insert_id;
}
if(count($ids)!==4){foreach($ids as $s)$wpdb->delete($t,['id'=>$s]);WP_CLI::error('insert failed; rolled back');}
echo wp_json_encode(['rows'=>$ids,'group'=>$g,'threads_len'=>mb_strlen($th)]),"\n";
foreach($wpdb->get_results("SELECT id,wp_post_id,channel_id,send_time,planner_id FROM $t WHERE status='not_sent' AND send_time LIKE '2026-12-04%' ORDER BY send_time") as $r)echo json_encode($r),"\n";
echo "now ".current_time('mysql')."\n";
