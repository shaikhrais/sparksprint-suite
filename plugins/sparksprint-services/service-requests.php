<?php
defined('ABSPATH') || exit;
/** Private, non-binding service interest with a server-side immutable offer snapshot. */
final class SparkSprint_Service_Requests {
 const TYPE='ss_service_interest';
 const META='_ss_interest_record_v1';
 const SUBMIT='ss_service_interest_submit';
 const REVIEW='ss_service_interest_review';
 const PAGE='ss-service-interest';
 static function boot(){
  add_action('init',[__CLASS__,'register']);add_action('admin_menu',[__CLASS__,'menu']);
  add_action('admin_post_'.self::SUBMIT,[__CLASS__,'submit_action']);add_action('admin_post_'.self::REVIEW,[__CLASS__,'review_action']);
  add_action('sparksprint_portal_dashboard',[__CLASS__,'portal']);
 }
 static function register(){
  register_post_type(self::TYPE,['label'=>'Private service requests','public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'rewrite'=>false,'query_var'=>false,'has_archive'=>false,'exclude_from_search'=>true,'can_export'=>false,'map_meta_cap'=>false,'supports'=>['title'],
    'capabilities'=>array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts'],'manage_options')]);
 }
 static function statuses(){return ['submitted'=>'Submitted','review'=>'In agency review','quote_ready'=>'Quote preparation recorded','withdrawn'=>'Withdrawn / closed','declined'=>'Declined'];}
 static function owner($bid){
  if(!is_int($bid)||$bid<1||!class_exists('SparkSprint_Customers')||!class_exists('SparkSprint_Portal'))return 0;
  $p=get_post($bid);if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,['private','publish'],true)||$p->post_password!=='')return 0;
  $uid=SparkSprint_Customers::exact_assigned_user($bid);if(!$uid||!SparkSprint_Customers::eligible_user($uid)||!SparkSprint_Customers::valid_status(get_post_meta($bid,SparkSprint_Customers::STATUS_META,true)))return 0;
  $u=get_user_by('id',$uid);
  if(!$u||(array)$u->roles!==['sparksprint_customer']||!user_can($u,'read')||SparkSprint_Portal::role($u)!=='customer'||array_map('intval',SparkSprint_Customers::assigned_ids($uid,['private','publish'],2))!==[$bid])return 0;
  return (int)$uid;
 }
 static function own(){
  if(!is_user_logged_in()||!class_exists('SparkSprint_Customers'))return 0;
  $bid=SparkSprint_Customers::current_business_id();return $bid&&self::owner($bid)===(int)get_current_user_id()?$bid:0;
 }
 static function offer($id){
  if(!is_int($id)||$id<1)return null;
  $p=get_post($id);if(!$p||$p->post_type!==SparkSprint_Services::POST_TYPE||$p->post_status!=='publish'||$p->post_password!=='')return null;
  $prices=get_post_meta($id,SparkSprint_Services::PRICE_META,false);$cadences=get_post_meta($id,SparkSprint_Services::CADENCE_META,false);
  if(count($prices)!==1||count($cadences)!==1)return null;
  $cents=SparkSprint_Services::valid_stored_cents($prices[0]);$cadence=$cadences[0];
  $title=trim(sanitize_text_field($p->post_title));$summary=trim(sanitize_textarea_field(wp_strip_all_tags($p->post_content)));
  if(!$cents||!SparkSprint_Services::valid_cadence($cadence)||$title===''||strlen($title)>160||strlen($summary)>4000)return null;
  $snapshot=['package'=>$id,'title'=>$title,'scope'=>$summary,'price_cents'=>$cents,'cadence'=>$cadence];
  return ['snapshot'=>$snapshot,'fingerprint'=>self::fingerprint($snapshot)];
 }
 static function fingerprint($snapshot){return hash('sha256',serialize($snapshot));}
 static function read($id){
  if(!is_int($id)||$id<1)return null;
  $p=get_post($id);$rows=get_post_meta($id,self::META,false);
  if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='private'||$p->post_password!==''||count($rows)!==1||!is_array($rows[0]))return null;
  $d=$rows[0];if(!is_int($d['business']??null)||!is_int($d['owner']??null)||!is_array($d['snapshot']??null)
  ||(int)$p->post_parent!==$d['business']||!is_string($d['fingerprint']??null)||!hash_equals(self::fingerprint($d['snapshot']),$d['fingerprint'])
  ||!is_string($d['status']??null)||!isset(self::statuses()[$d['status']])||!is_int($d['version']??null)||$d['version']<1||$d['version']>20
  ||!is_string($d['note']??null)||strlen($d['note'])>1000||!is_array($d['history']??null)||count($d['history'])!==$d['version']-1)return null;
  $o=$d['snapshot'];
  if(!is_int($o['package']??null)||$o['package']<1||!is_string($o['title']??null)||$o['title']===''||strlen($o['title'])>160
  ||!is_string($o['scope']??null)||strlen($o['scope'])>4000||!SparkSprint_Services::valid_stored_cents($o['price_cents']??null)||!SparkSprint_Services::valid_cadence($o['cadence']??null))return null;
  foreach($d['history'] as $row)if(!is_array($row)||!is_string($row['status']??null)||!isset(self::statuses()[$row['status']])
   ||!is_string($row['note']??null)||strlen($row['note'])>1000||!is_string($row['at']??null)||!is_int($row['by']??null))return null;
  if(current_user_can('manage_options'))return $d;
  return self::own()===$d['business']&&self::owner($d['business'])===$d['owner']?$d:null;
 }
 static function submit($package,$digest,$note){
  $bid=self::own();if(!$bid||!is_string($digest)||!is_string($note))return 0;
  $offer=self::offer($package);if(!$offer||!hash_equals($offer['fingerprint'],$digest))return 0;
  $note=trim(sanitize_textarea_field($note));if(strlen($note)>1000)return 0;
  $lock='_ss_service_interest_'.$bid.'_'.$package;
  if(!add_option($lock,'1','',false))return 0;
  try{
   $owner=(int)get_current_user_id();if(self::owner($bid)!==$owner)return 0;
   $offer=self::offer($package);if(!$offer||!hash_equals($offer['fingerprint'],$digest))return 0;
   $existing=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$bid,'fields'=>'ids','numberposts'=>101,'orderby'=>'ID','order'=>'DESC']);
   if(count($existing)>100)return 0; // require retention review instead of silently skipping older deduplication records.
   foreach($existing as $id){$d=self::read((int)$id);if($d&&$d['owner']===$owner&&$d['snapshot']['package']===$package&&in_array($d['status'],['submitted','review','quote_ready'],true))return 0;}
   $record=['business'=>$bid,'owner'=>$owner,'snapshot'=>$offer['snapshot'],'fingerprint'=>$digest,'note'=>$note,'status'=>'submitted','version'=>1,'created_at'=>current_time('mysql',true),'history'=>[]];
   $id=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$bid,'post_title'=>'Private service request','post_author'=>$owner],true);
   if(!$id||is_wp_error($id))return 0;
   if(!add_post_meta($id,self::META,wp_slash($record),true)||self::read((int)$id)!==$record){wp_delete_post($id,true);return 0;}
   return (int)$id;
  }finally{delete_option($lock);}
 }
 static function review($id,$version,$state,$note){
  if(!current_user_can('manage_options')||!is_int($version)||!is_string($state)||!isset(self::statuses()[$state])||$state==='submitted'||!is_string($note))return false;
  $old=self::read($id);if(!$old||$old['version']!==$version||$version>=20||self::owner($old['business'])!==$old['owner']||in_array($old['status'],['withdrawn','declined'],true))return false;
  $note=trim(sanitize_textarea_field($note));if(strlen($note)>1000||$note==='')return false;
  $new=$old;$new['version']++;$new['status']=$state;$new['history'][]=['status'=>$state,'note'=>$note,'by'=>(int)get_current_user_id(),'at'=>current_time('mysql',true)];
  return (bool)update_post_meta($id,self::META,wp_slash($new),$old);
 }
 static function field($k){return isset($_POST[$k])&&is_string($_POST[$k])?wp_unslash($_POST[$k]):'';}
 static function number($k){return preg_match('/^[1-9][0-9]{0,9}$/D',self::field($k))?(int)self::field($k):0;}
 static function fail(){wp_die('Service request unavailable. Reload the current offer or contact support.','',['response'=>400]);}
 static function submit_action(){
  $bid=self::own();$offer=self::number('package');
  if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!$bid||!$offer||!wp_verify_nonce(self::field('nonce'),self::SUBMIT.'_'.$bid)||self::field('confirm')!=='1'||!self::submit($offer,self::field('fingerprint'),self::field('note')))self::fail();
  wp_safe_redirect(home_url('/?ss_portal=1#ss-service-requests'),303);exit;
 }
 static function review_action(){
  $id=self::number('request');$version=self::number('version');
  if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options')||!$id||!wp_verify_nonce(self::field('nonce'),self::REVIEW.'_'.$id)||!self::review($id,$version,self::field('status'),self::field('note')))self::fail();
  wp_safe_redirect(admin_url('edit.php?post_type='.SparkSprint_Services::POST_TYPE.'&page='.self::PAGE),303);exit;
 }
 static function menu(){add_submenu_page('edit.php?post_type='.SparkSprint_Services::POST_TYPE,'Service interest requests','Service requests','manage_options',self::PAGE,[__CLASS__,'screen']);}
 static function show($d){
  $o=$d['snapshot'];echo '<h3>'.esc_html($o['title']).'</h3><p>'.esc_html(SparkSprint_Services::price_text($o['price_cents'],$o['cadence'])).' · Captured offer · '.esc_html(self::statuses()[$d['status']]).'</p><p style="white-space:pre-wrap">'.esc_html($o['scope']).'</p><p>Your request: '.esc_html($d['note']).'</p>';
  foreach($d['history'] as $row)echo '<p>'.esc_html(self::statuses()[$row['status']].' · '.$row['at'].' UTC · '.$row['note']).'</p>';
 }
 static function screen(){
  if(!current_user_can('manage_options'))wp_die('Access denied.','',['response'=>403]);
  echo '<div class="wrap"><h1>Private service requests</h1><p>Captured offers do not create invoices, subscriptions, contracts, or payments. Record a separate quotation review.</p>';
  $records=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>100,'orderby'=>'ID','order'=>'DESC']);
  foreach($records as $p){$id=(int)$p->ID;$d=self::read($id);if(!$d)continue;echo '<article><p>Business #'.esc_html((string)$d['business']).'</p>';self::show($d);
   if(self::owner($d['business'])===$d['owner']&&!in_array($d['status'],['withdrawn','declined'],true)){
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::REVIEW).'"><input type="hidden" name="request" value="'.$id.'"><input type="hidden" name="version" value="'.$d['version'].'">';
    wp_nonce_field(self::REVIEW.'_'.$id,'nonce');
    echo '<label>Review status <select name="status">';foreach(self::statuses() as $k=>$label)if($k!=='submitted')echo '<option value="'.esc_attr($k).'">'.esc_html($label).'</option>';
    echo '</select></label><p><label>Customer-safe review note <textarea name="note" maxlength="1000" required></textarea></label></p><button class="button button-primary">Record review</button></form>';
   }echo '<hr></article>';
  }echo '</div>';
 }
 static function portal($role){
  if($role!=='customer'||!($bid=self::own()))return;
  echo '<section id="ss-service-requests" class="ss-portal__card"><h2>Request a service</h2><p>Review the displayed offer and submit interest. This is not an order, agreement or payment authorization. Tax and final terms are confirmed in a separate quotation.</p>';
  $list=get_posts(['post_type'=>SparkSprint_Services::POST_TYPE,'post_status'=>'publish','numberposts'=>50,'fields'=>'ids','orderby'=>'menu_order title','order'=>'ASC']);
  foreach($list as $id){$offer=self::offer((int)$id);if(!$offer)continue;$o=$offer['snapshot'];
   echo '<article><h3>'.esc_html($o['title']).'</h3><p>'.esc_html(SparkSprint_Services::price_text($o['price_cents'],$o['cadence'])).'</p><p style="white-space:pre-wrap">'.esc_html($o['scope']).'</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
   echo '<input type="hidden" name="action" value="'.esc_attr(self::SUBMIT).'"><input type="hidden" name="package" value="'.esc_attr((string)$id).'"><input type="hidden" name="fingerprint" value="'.esc_attr($offer['fingerprint']).'">';
   wp_nonce_field(self::SUBMIT.'_'.$bid,'nonce');echo '<p><label>Scope notes <textarea name="note" maxlength="1000"></textarea></label></p><p><label><input type="checkbox" name="confirm" value="1" required> Request a quotation for this displayed offer.</label></p><button type="submit">Request service review</button></form></article>';
  }
  echo '<h3>My submitted requests</h3>';
  $records=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$bid,'numberposts'=>100,'orderby'=>'ID','order'=>'DESC']);
  foreach($records as $p){$d=self::read((int)$p->ID);if($d){echo '<article>';self::show($d);echo '</article>';}}
  echo '</section>';
 }
}
