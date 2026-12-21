<?php
defined('ABSPATH') || exit;
/** Customer-owned handover inventory; never stores passwords, tokens or raw backups. */
final class SparkSprint_Customer_Handover {
 const META='_ss_handover_inventory_v1'; const ACTION='ss_handover_review'; const DOWNLOAD='ss_handover_download'; const PAGE='ss-customer-handover';
 static function boot(){
  add_action('admin_menu',[__CLASS__,'menu']);add_action('admin_post_'.self::ACTION,[__CLASS__,'submit_action']);
  add_action('admin_post_'.self::DOWNLOAD,[__CLASS__,'download']);add_action('sparksprint_portal_dashboard',[__CLASS__,'portal']);
 }
 static function sections(){return ['website'=>'Website and domain', 'hosting'=>'Hosting and backup ownership','creative'=>'Brand and creative materials','platforms'=>'Social and analytics ownership','documents'=>'Reports and service documentation','open'=>'Open actions and transfer dependencies'];}
 static function states(){return ['unknown'=>'Not documented','pending'=>'Transfer pending','ready'=>'Inventory documented','transferred'=>'Transfer recorded'];}
 static function clean($input){
  if(!is_array($input))return null;$r=[];
  foreach(self::sections() as $key=>$label){$v=$input[$key]??null;
   if(!is_array($v)||!is_string($v['state']??null)||!isset(self::states()[$v['state']])||!is_string($v['note']??null))return null;
   $note=trim(sanitize_textarea_field($v['note']));if(strlen($note)>1200||($v['state']!=='unknown'&&$note===''))return null;
   $r[$key]=['state'=>$v['state'],'note'=>$note];
  }return $r;
 }
 static function owner($id){return class_exists('SparkSprint_Customer_Onboarding')?SparkSprint_Customer_Onboarding::owner($id):0;}
 static function fingerprint($bid,$owner,$version,$items){return hash('sha256',serialize([$bid,$owner,$version,$items]));}
 private static function history($bid){
  if(!current_user_can('manage_options')&&self::owner($bid)!==(int)get_current_user_id())return null;
  $owner=self::owner($bid);if(!$owner)return null;
  $rows=get_post_meta($bid,self::META,false);if(!$rows)return [];
  if(count($rows)!==1||!is_array($rows[0])||count($rows[0])>12)return null;
  $ledger=$rows[0];$n=0;foreach($ledger as $row){$n++;
   if(!is_array($row)||($row['version']??null)!==$n||($row['owner']??null)!==$owner||self::clean($row['items']??null)!==($row['items']??null)
    ||!is_string($row['fingerprint']??null)||!hash_equals(self::fingerprint($bid,$owner,$n,$row['items']),$row['fingerprint'])||
    !is_string($row['recorded_at']??null)||!is_int($row['recorded_by']??null)||!is_bool($row['shared']??null))return null;
  }return $ledger;
 }
 static function save($bid,$expected,$items,$share){
  if(!current_user_can('manage_options')||!is_int($expected)||$expected<0||$expected>=12||!is_bool($share))return false;
  $owner=self::owner($bid);$old=self::history($bid);$clean=self::clean($items);
  if(!$owner||$old===null||count($old)!==$expected||$clean===null)return false;
  $new=$old;$new[]=['version'=>$expected+1,'owner'=>$owner,'items'=>$clean,'fingerprint'=>self::fingerprint($bid,$owner,$expected+1,$clean),
    'recorded_at'=>current_time('mysql',true),'recorded_by'=>(int)get_current_user_id(),'shared'=>$share];
  if(self::owner($bid)!==$owner)return false;
  return $old? (bool)update_post_meta($bid,self::META,wp_slash($new),$old):(bool)add_post_meta($bid,self::META,wp_slash($new),true);
 }
 static function mapped(){if(!is_user_logged_in()||current_user_can('manage_options'))return 0;$id=SparkSprint_Customers::current_business_id();return $id&&self::owner($id)===(int)get_current_user_id()?$id:0;}
 static function current($bid){$history=self::history($bid);if(!$history)return null;$row=end($history);return current_user_can('manage_options')||($bid===self::mapped()&&$row['shared'])?$row:null;}
 static function post($k){return isset($_POST[$k])&&is_string($_POST[$k])?wp_unslash($_POST[$k]):'';}
 static function fail(){wp_die('Handover inventory unavailable. Reload the current version.','',['response'=>400]);}
 static function submit_action(){
  $id=filter_var(self::post('business'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$version=filter_var(self::post('version'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!$id||$version===false||!current_user_can('manage_options')||!wp_verify_nonce(self::post('nonce'),self::ACTION.'_'.$id)
   ||!in_array(self::post('decision'),['draft','share'],true)||self::post('confirm')!=='1'||!self::save($id,$version,isset($_POST['items'])&&is_array($_POST['items'])?wp_unslash($_POST['items']):null,self::post('decision')==='share'))self::fail();
  wp_safe_redirect(admin_url('edit.php?post_type='.SparkSprint_Customers::POST_TYPE.'&page='.self::PAGE.'&business='.$id),303);exit;
 }
 static function menu(){add_submenu_page('edit.php?post_type='.SparkSprint_Customers::POST_TYPE,'Handover inventory','Handover inventory','manage_options',self::PAGE,[__CLASS__,'screen']);}
 static function display($row){
  echo '<p>Version '.esc_html((string)$row['version']).' · Recorded '.esc_html($row['recorded_at']).' UTC</p><dl>';
  foreach(self::sections() as $key=>$label){$v=$row['items'][$key];echo '<dt>'.esc_html($label).'</dt><dd>'.esc_html(self::states()[$v['state']]).'<br>'.esc_html($v['note']).'</dd>';}
  echo '</dl><p>Inventory only; recorded status does not transfer ownership or prove provider completion.</p>';
 }
 static function screen(){
  if(!current_user_can('manage_options'))self::fail();
  $id=isset($_GET['business'])&&is_string($_GET['business'])?(int)$_GET['business']:0;
  echo '<div class="wrap"><h1>Private customer handover inventory</h1><p>Record customer-safe transfer evidence only. Do not enter passwords, secrets, backup contents or personal records.</p><ul>';
  foreach(get_posts(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>['private','publish'],'numberposts'=>100]) as $p)
   if(self::owner((int)$p->ID))echo '<li><a href="'.esc_url(admin_url('edit.php?post_type='.SparkSprint_Customers::POST_TYPE.'&page='.self::PAGE.'&business='.$p->ID)).'">'.esc_html($p->post_title).'</a></li>';
  echo '</ul>';if(!$id||!self::owner($id)){echo '</div>';return;}
  $history=self::history($id);if($history===null){echo '<p>Inventory unavailable pending review.</p></div>';return;}
  $row=$history?end($history):null;if($row)self::display($row);
  if(count($history)>=12){echo '<p>Version limit reached; preserve and review the existing record.</p></div>';return;}
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::ACTION).'"><input type="hidden" name="business" value="'.$id.'"><input type="hidden" name="version" value="'.count($history).'">';wp_nonce_field(self::ACTION.'_'.$id,'nonce');
  foreach(self::sections() as $key=>$label){$v=$row['items'][$key]??['state'=>'unknown','note'=>''];echo '<fieldset><legend>'.esc_html($label).'</legend><label>Status <select name="items['.esc_attr($key).'][state]">';
   foreach(self::states() as $k=>$text)echo '<option value="'.esc_attr($k).'" '.selected($v['state'],$k,false).'>'.esc_html($text).'</option>';
   echo '</select></label><p><label>Customer-safe evidence / open action <textarea name="items['.esc_attr($key).'][note]" maxlength="1200">'.esc_textarea($v['note']).'</textarea></label></p></fieldset>';
  }
  echo '<p><label><input type="checkbox" name="confirm" value="1" required> I reviewed these entries and excluded secrets and private third-party data.</label></p><button name="decision" value="draft" class="button">Save private draft</button> <button name="decision" value="share" class="button button-primary">Record and share this version</button></form></div>';
 }
 static function portal($role){
  if($role!=='customer'||!($id=self::mapped()))return;$row=self::current($id);
  echo '<section id="ss-client-handover" class="ss-portal__card"><h2>Handover inventory</h2>';
  if(!$row){echo '<p>No reviewed inventory is currently shared.</p></section>';return;}self::display($row);
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::DOWNLOAD).'"><input type="hidden" name="fingerprint" value="'.esc_attr($row['fingerprint']).'">';wp_nonce_field(self::DOWNLOAD.'_'.$id,'nonce');
  echo '<button>Download exact inventory CSV</button></form></section>';
 }
 static function literal($v){return preg_match('/^[\s]*[=+@-]/u',$v)?"'".$v:$v;}
 static function csv($stream,$row){
  if(!is_resource($stream)||!is_array($row))return false;fputcsv($stream,['Section','Recorded status','Evidence / open action','Version','Recorded UTC','Fingerprint']);
  foreach(self::sections() as $key=>$label){$v=$row['items'][$key];fputcsv($stream,[$label,self::states()[$v['state']],self::literal($v['note']),$row['version'],$row['recorded_at'],$row['fingerprint']]);}
  return true;
 }
 static function download(){
  $id=self::mapped();$row=$id?self::current($id):null;
  if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!$row||!wp_verify_nonce(self::post('nonce'),self::DOWNLOAD.'_'.$id)||!hash_equals($row['fingerprint'],self::post('fingerprint')))self::fail();
  nocache_headers();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="customer-handover-inventory.csv"');header('X-Content-Type-Options: nosniff');
  $stream=fopen('php://output','w');self::csv($stream,$row);fclose($stream);exit;
 }
}
