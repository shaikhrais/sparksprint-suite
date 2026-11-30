<?php
/** Included by actual disposable WordPress smoke; inert standalone. */
if(!defined('ABSPATH'))return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true||wp_get_environment_type()!=='local'||!current_user_can('manage_options'))throw new RuntimeException('Disposable owner fixture required.');
(static function(){
    $c='SparkSprint_Screenshot_PDF';$owner=get_current_user_id();$ids=array();
    $assert=static function($ok,$label){if(!$ok)throw new RuntimeException('Screenshot module: '.$label);};
    $link=static function($url,$id)use(&$ids){$index=array_search((int)$id,$ids,true);return $index===false?$url:home_url('/ss-shot-fixture-'.$index.'/');};
    add_filter('page_link',$link,PHP_INT_MAX,2);
    try{
        $public=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Synthetic screenshot inventory public'),true);
        $protected=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Synthetic screenshot inventory protected','post_password'=>'disposable-fixture'),true);
        if(is_wp_error($public)||is_wp_error($protected))throw new RuntimeException('Could not create synthetic screenshot pages');
        $ids=array((int)$public,(int)$protected);
        $inv=$c::inventory();
        $publicIds=array_column(array_filter($inv['rows'],static function($r){return $r['kind']==='public';}),'id');
        $assert(in_array('page-'.$public,$publicIds,true)&&!in_array('page-'.$protected,$publicIds,true),'Actual published inventory excludes password protection');
        ob_start();$c::screen();$html=ob_get_clean();
        foreach(array('id="ss-shot-workspace"','id="ss-shot-ack"','Capture selected tab','Import local image','Download captured PDF','Synthetic screenshot inventory public','not independently verified') as $label)
            $assert(strpos($html,$label)!==false,'actual owner screen label '.$label);
        $assert(strpos($html,'Synthetic screenshot inventory protected')===false&&strpos($html,'<form')===false,'No protected page or server capture form exposed');
        $assert(strpos($html,'post-new.php')===false&&strpos($html,'user-edit.php')===false&&strpos($html,'wp-login.php')===false,'No administrative mutation or credential links');
        wp_set_current_user(0);
        $assert($c::inventory()===array('rows'=>array(),'capped'=>false),'Unauthenticated inventory denied');
        $die=static function(){return static function(){throw new RuntimeException('SS_SHOT_DENIED');};};
        add_filter('wp_die_handler',$die,PHP_INT_MAX);
        try{$c::screen();throw new RuntimeException('Unauthorized screen rendered');}
        catch(RuntimeException $e){$assert($e->getMessage()==='SS_SHOT_DENIED','Unauthorized screenshot UI denied');}
        finally{remove_filter('wp_die_handler',$die,PHP_INT_MAX);}
    }finally{
        wp_set_current_user($owner);remove_filter('page_link',$link,PHP_INT_MAX);
        foreach($ids as $id)wp_delete_post($id,true);
    }
    echo "Screenshot inventory real owner UI, protected-page exclusions and permission checks passed.\n";
})();
