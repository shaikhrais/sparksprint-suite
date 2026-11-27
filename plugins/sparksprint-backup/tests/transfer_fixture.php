<?php
// Synthetic-only local fixture, no WordPress network or customer records.
if (!class_exists('ZipArchive') || !defined('ZipArchive::EM_AES_256') || PHP_INT_SIZE < 8) { fwrite(STDERR,"SKIP: PHP ZIP/AES 64-bit required\n"); exit(77); }
$base=sys_get_temp_dir().'/ss-transfer-test-'.bin2hex(random_bytes(10));
mkdir($base,0700); mkdir($base.'/web',0700); mkdir($base.'/web/wp-content',0700); mkdir($base.'/private',0700);
define('ABSPATH',$base.'/web/'); define('WP_CONTENT_DIR',$base.'/web/wp-content'); define('SPARKSPRINT_TRANSFER_DIR',$base.'/private');
$_SERVER['DOCUMENT_ROOT']=$base.'/web';
function home_url($path) { return 'https://synthetic.invalid'.$path; }
function apply_filters($name,$value){return null;}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function esc_attr($v){return esc_html($v);} function esc_url($v){return esc_html($v);}
function admin_url($p){return 'https://synthetic.invalid/wp-admin/'.$p;} function wp_nonce_field($action){echo '<input type="hidden" value="synthetic-nonce">';}
function get_current_user_id(){return 1;} function get_transient($key){return false;} function delete_transient($key){}
function size_format($n){return (string)$n.' B';} function number_format_i18n($n){return (string)$n;}
require dirname(__DIR__).'/restore-preflight.php';
require dirname(__DIR__).'/transfer-manager.php';
function assert_true($condition,$msg) { if (!$condition) throw new RuntimeException($msg); }
function remove_fixture($dir) { foreach (scandir($dir) as $name) { if ($name==='.'||$name==='..')continue; $p=$dir.'/'.$name; if (is_dir($p)&&!is_link($p))remove_fixture($p);else unlink($p); } rmdir($dir); }
class Synthetic_Provider implements SparkSprint_Transfer_Provider {
    public $bytes=''; public $fail_once=true; public $bad=false; public $calls=0; public $verifications=0;
    public function provider_id(){return 'synthetic-local';}
    public function destination_label(){return 'Synthetic memory-only destination';}
    public function upload_chunk($job_id,$offset,$chunk,$total_bytes,$archive_sha256){
        ++$this->calls;
        assert_true($offset<=strlen($this->bytes),'Unexpected gap');
        $prefix=substr($this->bytes,$offset,strlen($chunk));
        assert_true(substr($chunk,0,strlen($prefix))===$prefix,'Retry chunk differs');
        $this->bytes.=substr($chunk,strlen($prefix));
        if ($this->fail_once) { $this->fail_once=false; throw new RuntimeException('Simulated disconnect after acknowledging provider-side bytes'); }
        $end=$offset+strlen($chunk); $complete=$end===$total_bytes;
        return array('offset'=>$end,'complete'=>$complete,'remote_id'=>$complete?'synthetic-object-1':'');
    }
    public function verify_object($remote_id){++$this->verifications;return array('id'=>$remote_id,'bytes'=>strlen($this->bytes),'sha256'=>$this->bad?str_repeat('0',64):hash('sha256',$this->bytes));}
}
try {
    $zip=new ZipArchive(); $source=$base.'/source.zip';
    assert_true($zip->open($source,ZipArchive::CREATE|ZipArchive::EXCL)===true,'Create fixture ZIP');
    $zip->setPassword('synthetic-password-only-123');
    foreach (array('database.sql'=>'synthetic only','inventory.json'=>'{}','wp-content/uploads/random.bin'=>random_bytes(5*1024*1024)) as $name=>$data) { assert_true($zip->addFromString($name,$data),'Add synthetic entry'); assert_true($zip->setEncryptionName($name,ZipArchive::EM_AES_256),'Encrypt synthetic entry'); }
    assert_true($zip->close(),'Finalize fixture ZIP');
    $id=bin2hex(random_bytes(16)); $local=SPARKSPRINT_TRANSFER_DIR.'/'.$id.'/archive.zip';
    assert_true(SparkSprint_Transfer_Manager::stage($source,$id)===$id,'Stage encrypted fixture');
    assert_true(is_file($local)&&hash_file('sha256',$local)===hash_file('sha256',$source),'Local copy hash');
    ob_start(); SparkSprint_Transfer_Manager::screen(); $html=ob_get_clean();
    assert_true(strpos($html,'No remote provider connected.')!==false&&strpos($html,'Download retained encrypted ZIP')!==false&&strpos($html,'Start / continue transfer or verification')===false,'No provider means no remote action control; retained download remains');
    $plain=$base.'/plain.zip'; $plain_zip=new ZipArchive(); assert_true($plain_zip->open($plain,ZipArchive::CREATE|ZipArchive::EXCL)===true,'Create plaintext synthetic fixture');
    $plain_zip->addFromString('database.sql','synthetic');$plain_zip->addFromString('inventory.json','{}');$plain_zip->close();
    $plain_id=bin2hex(random_bytes(16));$denied=false;try{SparkSprint_Transfer_Manager::stage($plain,$plain_id);}catch(RuntimeException $e){$denied=true;}
    assert_true($denied&&!is_dir(SPARKSPRINT_TRANSFER_DIR.'/'.$plain_id),'Plaintext archive denied before retention');
    $p=new Synthetic_Provider(); $now=time();
    $m=SparkSprint_Transfer_Manager::advance($id,$p,$now);
    assert_true($m['state']==='retry_wait'&&$m['offset']===0&&$m['retry_at']>$now&&is_file($local),'Interrupted transfer keeps acknowledged offset and local ZIP');
    $wrong_provider=new class extends Synthetic_Provider { public function provider_id(){return 'other-destination';} };
    $denied=false;try{SparkSprint_Transfer_Manager::advance($id,$wrong_provider,$now+60);}catch(RuntimeException $e){$denied=true;}
    assert_true($denied&&$wrong_provider->calls===0&&is_file($local),'Bound destination cannot be silently switched');
    $calls=$p->calls; $m=SparkSprint_Transfer_Manager::advance($id,$p,$now+1);
    assert_true($p->calls===$calls&&$m['state']==='retry_wait','Backoff prevents premature provider request');
    $m=SparkSprint_Transfer_Manager::advance($id,$p,$m['retry_at']);
    assert_true($m['state']==='uploading'&&$m['offset']===SparkSprint_Transfer_Manager::CHUNK,'Resumable reconciliation');
    $m=SparkSprint_Transfer_Manager::advance($id,$p,$now+60);
    assert_true($m['state']==='uploaded_unverified'&&$m['offset']===$m['bytes']&&is_file($local),'Acknowledged upload is not verified');
    assert_true(hash('sha256',$p->bytes)===$m['sha256'],'Provider copy matches staged SHA');
    $p->bad=true; $m=SparkSprint_Transfer_Manager::advance($id,$p,$now+61);
    assert_true($m['state']==='stalled'&&is_file($local),'Mismatched remote checksum stalls with local retention');
    $p->bad=false; SparkSprint_Transfer_Manager::resume($id); $m=SparkSprint_Transfer_Manager::advance($id,$p,$now+62);
    assert_true($m['state']==='verified'&&is_file($local),'Exact remote object verified');
    $denied=false;try {SparkSprint_Transfer_Manager::cleanup($id,$p,false);}catch(RuntimeException $e){$denied=true;}
    assert_true($denied&&is_file($local),'Cleanup requires explicit confirmation');
    $p->bad=true;$m=SparkSprint_Transfer_Manager::cleanup($id,$p,true);assert_true($m['state']==='uploaded_unverified'&&is_file($local),'Failed cleanup re-verification keeps local copy');
    $p->bad=false;$m=SparkSprint_Transfer_Manager::advance($id,$p,$now+63);assert_true($m['state']==='verified','Reverification restored state');
    $m=SparkSprint_Transfer_Manager::cleanup($id,$p,true);assert_true($m['state']==='cleaned'&&!is_file($local)&&is_file($source)&&hash('sha256',$p->bytes)===$m['sha256'],'Verified remote remains and local copy removed only after confirmation');
    echo "PASS: encrypted-only staging, disconnected provider UI, destination binding, interrupted resumable transfer, backoff, verify mismatch, manual resume, confirmation, exact remote recheck, confirmed cleanup.\n";
} finally { remove_fixture($base); }
