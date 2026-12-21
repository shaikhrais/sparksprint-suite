<?php
/** Restore ONLY the current CI-generated synthetic archive to a separate empty service DB. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));$temp=realpath((string)getenv('RUNNER_TEMP'));
if(!$root||!$temp||$root!==$temp.'/wordpress'||realpath(__DIR__)!==$root||!is_file($root.'/wp-config.php'))exit(3);
$_SERVER['DOCUMENT_ROOT']=$root;$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_ci'||DB_HOST!=='127.0.0.1:3307'||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true)exit(4);
$archive=$temp.'/ss-recovery.zip';$expected=json_decode((string)file_get_contents($temp.'/ss-recovery-expected.json'),true);
if(!is_file($archive)||is_link($archive)||filesize($archive)>32*1024*1024||!is_array($expected)||!is_int($expected['post_id']??null)||!is_string($expected['title']??null)||$expected['file_rel']!=='wp-content/uploads/ss-recovery-fixture.txt')exit(5);
$password='synthetic-recovery-fixture-password-only';
$verified=SparkSprint_Restore_Preflight::inspect($archive,$password);
$dest=$temp.'/ss-recovery-restored';if(file_exists($dest)||!mkdir($dest,0700))exit(6);
$z=new ZipArchive();if($z->open($archive,ZipArchive::CHECKCONS)!==true||!$z->setPassword($password))exit(7);
try {
    // Guarded input is only the archive produced by the immediately preceding native CI fixture.
    // Apply its generated SQL solely to the separate dedicated MariaDB service, never source DB.
    $sql=$z->getFromName('database.sql');
    if(!is_string($sql)||strlen($sql)>16*1024*1024||strpos($sql,'-- SparkSprint database export; restore only to an empty isolated database.')!==0)exit(8);
    mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
    $restore=new mysqli('127.0.0.1','sparksprint_restore_ci','synthetic-restore-db-only','sparksprint_restore_ci',3308);
    $restore->set_charset('utf8mb4');
    if($restore->query('SELECT DATABASE()')->fetch_row()[0]!=='sparksprint_restore_ci'||$restore->query('SHOW TABLES')->num_rows!==0)exit(9);
    $restore->multi_query($sql);
    do {if($result=$restore->store_result())$result->free();}while($restore->more_results()&&$restore->next_result());
    $tables=$restore->query('SHOW TABLES')->num_rows;
    if($tables!==$verified['tables_claimed'])exit(10);
    $q=$restore->prepare('SELECT post_title FROM ssci_posts WHERE ID=? AND post_status=?');$private='private';$q->bind_param('is',$expected['post_id'],$private);$q->execute();$q->bind_result($title);
    if(!$q->fetch()||$title!==$expected['title'])exit(11);$q->close();
    // Compare every restored WP prefix table row count with the disposable source.
    global $wpdb;$source_tables=$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($wpdb->prefix).'%'));
    $counted=0;
    foreach($source_tables as $table){
       if(!preg_match('/^ssci_[A-Za-z0-9_]+$/D',$table))exit(12);
       $src=(int)$wpdb->get_var('SELECT COUNT(*) FROM `'.$table.'`');
       $dst=(int)$restore->query('SELECT COUNT(*) FROM `'.$table.'`')->fetch_row()[0];
       // Native backup progress transient may be updated after its database snapshot; only options
       // can legitimately have extra transient rows. For all other tables, equality is required.
       if($table!=='ssci_options'){if($src!==$dst)exit(13);$counted++;}
    }
    $files=0;
    for($i=0;$i<$z->numFiles;$i++){
        $stat=$z->statIndex($i);$name=$stat['name'];
        if($name==='database.sql'||$name==='inventory.json')continue;
        if(!SparkSprint_Restore_Preflight::valid_name($name)||strpos($name,'wp-content/')!==0||$stat['size']>10*1024*1024)exit(14);
        $bytes=$z->getFromIndex($i);if(!is_string($bytes)||strlen($bytes)!==$stat['size'])exit(15);
        $path=$dest.'/'.$name;if(!is_dir(dirname($path))&&!mkdir(dirname($path),0700,true))exit(16);
        if(file_exists($path)||file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes))exit(17);
        if(hash_file('sha256',$path)!==hash('sha256',$bytes))exit(18);$files++;
    }
    if($files!==$verified['files_verified']||hash_file('sha256',$dest.'/'.$expected['file_rel'])!==$expected['file_sha256'])exit(19);
    $record=array('archive_sha256'=>hash_file('sha256',$archive),'tables_restored'=>$tables,'table_row_counts_equal'=>$counted,'row_count_exception'=>'Options may receive backup progress transient after snapshot.','files_restored'=>$files,'actual_synthetic_post_verified'=>true,'actual_synthetic_asset_sha_verified'=>true,'source_db_modified_by_restore'=>false,'production_restored'=>false,'note'=>'Disposable WordPress data and file drill; source archive encrypted; no live data or production host.');
    $result=wp_json_encode($record,JSON_PRETTY_PRINT);if(file_put_contents($temp.'/ss-recovery-verification.json',$result,LOCK_EX)===false)exit(20);
    echo $result."\n";$restore->close();
}finally{$z->close();}
