<?php
/** Explicitly managed encrypted backup retention/transport; no provider is bundled or enabled by default. */
defined('ABSPATH') || exit;

interface SparkSprint_Transfer_Provider {
    // Stable, opaque identifier for the exact authorized service/account/destination, not merely a brand name.
    public function provider_id();
    // Non-secret human-readable service/account/folder label for the administrator.
    public function destination_label();
    // Idempotent by job ID. Before sending/retrying, reconcile the provider's acknowledged offset.
    // Return array('offset' => int, 'complete' => bool, 'remote_id' => string on completion).
    public function upload_chunk($job_id, $offset, $chunk, $total_bytes, $archive_sha256);
    // Return actual remote object metadata or authenticated readback: id, bytes, sha256. Do not echo expected values.
    public function verify_object($remote_id);
}

final class SparkSprint_Transfer_Manager {
    const ACTION = 'sparksprint_transfer_job';
    const CHUNK = 4194304;
    const MAX_ARCHIVE_BYTES = 2256535552;
    const MAX_TOTAL_BYTES = 4294967296;
    const MAX_JOB_DIRS = 200;
    const MAX_RETRIES = 8;
    const STATES = array('staged','uploading','retry_wait','uploaded_unverified','verified','stalled','cleanup_pending','cleaned');

    public static function boot() {
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle'));
    }
    private static function within($path, $root) { return $path === $root || strpos($path, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0; }
    private static function job_id($id) { return is_string($id) && (bool) preg_match('/^[a-f0-9]{32}$/D', $id); }
    private static function sha($value) { return is_string($value) && (bool) preg_match('/^[a-f0-9]{64}$/D', $value); }
    private static function provider_id($id) { return is_string($id) && (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $id); }
    private static function remote_id($id) { return is_string($id) && (bool) preg_match('/^[A-Za-z0-9_.:-]{1,256}$/D', $id); }
    private static function fail() { throw new RuntimeException('Transfer action unavailable; retained copies were not deliberately removed.'); }
    private static function site() { return hash('sha256', home_url('/')); }

    // Configuration is deliberately server-side, site-specific, and outside all public roots.
    private static function root() {
        if (PHP_INT_SIZE < 8 || !defined('SPARKSPRINT_TRANSFER_DIR') || !is_string(SPARKSPRINT_TRANSFER_DIR)) self::fail();
        $configured = rtrim(SPARKSPRINT_TRANSFER_DIR, DIRECTORY_SEPARATOR);
        $root = realpath($configured); $wp = realpath(ABSPATH); $web = realpath($_SERVER['DOCUMENT_ROOT'] ?? ''); $content = realpath(WP_CONTENT_DIR);
        if (!$root || !$wp || !$web || !$content || $root !== $configured || is_link($configured) || !is_dir($root) || !is_readable($root) || !is_writable($root) || self::within($root, $wp) || self::within($root, $web) || self::within($root, $content) || self::within($wp, $root) || self::within($web, $root) || self::within($content, $root)) self::fail();
        $permissions = fileperms($root);
        if ($permissions === false || ($permissions & 0077) !== 0) self::fail();
        return $root;
    }
    public static function available() { try { self::root(); return true; } catch (Throwable $e) { return false; } }
    private static function provider() {
        try {
            $p = apply_filters('sparksprint_transfer_provider', null);
            return $p instanceof SparkSprint_Transfer_Provider && self::provider_id($p->provider_id()) && is_string($p->destination_label()) && strlen($p->destination_label()) > 0 && strlen($p->destination_label()) <= 160 ? $p : null;
        } catch (Throwable $e) { return null; }
    }
    private static function regular($file) {
        clearstatcache(true, $file); $s = @lstat($file);
        return $s && !is_link($file) && ($s['mode'] & 0170000) === 0100000 && ($s['mode'] & 0077) === 0 && $s['nlink'] === 1;
    }
    private static function lock($file) {
        if (is_link($file) || (file_exists($file) && !self::regular($file))) self::fail();
        $h = @fopen($file, 'c');
        if (!$h) self::fail();
        if (!@chmod($file, 0600) || !self::regular($file) || !flock($h, LOCK_EX | LOCK_NB)) { fclose($h); self::fail(); }
        return $h;
    }
    private static function unlock($h) { flock($h, LOCK_UN); fclose($h); }
    private static function dir($id) {
        if (!self::job_id($id)) self::fail();
        $path = self::root() . DIRECTORY_SEPARATOR . $id;
        $permissions = @fileperms($path);
        if (is_link($path) || !is_dir($path) || realpath($path) !== $path || $permissions === false || ($permissions & 0077) !== 0) self::fail();
        return $path;
    }
    private static function validate($m, $id) {
        if (!is_array($m) || ($m['version'] ?? null) !== 1 || ($m['id'] ?? null) !== $id || ($m['site'] ?? null) !== self::site() || ($m['mode'] ?? null) !== 'full_encrypted' || !in_array($m['state'] ?? null, self::STATES, true) || !self::sha($m['sha256'] ?? null)) self::fail();
        foreach (array('bytes','offset','attempts','retry_at','created_at','updated_at') as $k) if (!isset($m[$k]) || !is_int($m[$k]) || $m[$k] < 0) self::fail();
        if ($m['bytes'] < 1 || $m['bytes'] > self::MAX_ARCHIVE_BYTES || $m['offset'] > $m['bytes'] || $m['attempts'] > self::MAX_RETRIES) self::fail();
        if (!isset($m['provider'], $m['remote_id']) || ($m['provider'] !== '' && !self::provider_id($m['provider'])) || ($m['remote_id'] !== '' && !self::remote_id($m['remote_id']))) self::fail();
        if ($m['remote_id'] !== '' && ($m['offset'] !== $m['bytes'] || $m['provider'] === '')) self::fail();
        if (in_array($m['state'], array('uploaded_unverified','verified','cleanup_pending','cleaned'), true) && $m['remote_id'] === '') self::fail();
        if (!isset($m['note']) || !is_string($m['note']) || strlen($m['note']) > 200) self::fail();
        return $m;
    }
    private static function load($dir, $id) {
        $file = $dir . '/manifest.json';
        if (!self::regular($file) || filesize($file) > 16384) self::fail();
        return self::validate(json_decode((string) file_get_contents($file), true, 16), $id);
    }
    private static function save($dir, $m, $now) {
        $m['updated_at'] = $now; self::validate($m, $m['id']);
        $file = $dir . '/manifest.json';
        if (is_link($file) || (file_exists($file) && !self::regular($file))) self::fail();
        $tmp = $dir . '/manifest-' . bin2hex(random_bytes(8)) . '.tmp';
        $h = @fopen($tmp, 'xb');
        if (!$h) self::fail();
        $written=false;
        try {
            $data = json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (!is_string($data) || !@chmod($tmp, 0600) || fwrite($h, $data) !== strlen($data) || !fflush($h) || (function_exists('fsync') && !fsync($h))) self::fail();
            $written=true;
        } finally { fclose($h); if (!$written) @unlink($tmp); }
        if (!@rename($tmp, $file)) { @unlink($tmp); self::fail(); }
        return $m;
    }
    private static function encrypted_archive($path) {
        if (!class_exists('ZipArchive') || !defined('ZipArchive::EM_AES_256') || is_link($path) || !is_file($path)) self::fail();
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) self::fail();
        try {
            if ($zip->numFiles < 2 || $zip->numFiles > 100002) self::fail();
            $db = false; $inventory = false;
            for ($i=0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i);
                if (!$stat || ($stat['encryption_method'] ?? null) !== ZipArchive::EM_AES_256) self::fail();
                if ($stat['name'] === 'database.sql') $db = true;
                elseif ($stat['name'] === 'inventory.json') $inventory = true;
                elseif (!SparkSprint_Restore_Preflight::valid_name($stat['name']) || strpos($stat['name'], 'wp-content/') !== 0) self::fail();
            }
            if (!$db || !$inventory) self::fail();
        } finally { $zip->close(); }
    }
    private static function check_quota($root, $bytes) {
        $used = 0; $count = 0;
        foreach (new DirectoryIterator($root) as $entry) {
            if ($entry->isDot() || !self::job_id($entry->getFilename())) continue;
            if (++$count >= self::MAX_JOB_DIRS || $entry->isLink() || !$entry->isDir()) self::fail();
            foreach (array('archive.zip','archive.part') as $name) {
                $p = $entry->getPathname() . '/' . $name;
                if (is_link($p)) self::fail();
                if (file_exists($p)) { if (!self::regular($p)) self::fail(); $used += filesize($p); }
            }
        }
        $free = disk_free_space($root);
        if ($used > self::MAX_TOTAL_BYTES - $bytes || $free === false || $free < $bytes + 134217728) self::fail();
    }
    // Called only after a full encrypted backup closes. Original temporary ZIP remains available for direct download.
    public static function stage($source, $id) {
        if (!self::job_id($id)) self::fail();
        $root = self::root(); $bytes = @filesize($source);
        if (!$bytes || $bytes > self::MAX_ARCHIVE_BYTES) self::fail();
        self::encrypted_archive($source);
        $hash = hash_file('sha256', $source); if (!self::sha($hash)) self::fail();
        $guard = self::lock($root . '/.registry.lock'); $dir = $root . '/' . $id; $created = false; $committed = false;
        try {
            self::check_quota($root, $bytes);
            if (!@mkdir($dir, 0700, false)) self::fail(); $created = true;
            $part = $dir . '/archive.part';
            $in = @fopen($source, 'rb'); $out = @fopen($part, 'xb');
            if (!$in || !$out) { if ($in) fclose($in); if ($out) fclose($out); self::fail(); }
            try { if (!@chmod($part, 0600) || stream_copy_to_stream($in, $out, $bytes + 1) !== $bytes || !fflush($out)) self::fail(); }
            finally { fclose($in); fclose($out); }
            if (!self::regular($part) || filesize($part) !== $bytes || !hash_equals($hash, hash_file('sha256', $part))) self::fail();
            if (!@rename($part, $dir . '/archive.zip')) self::fail();
            $now = time();
            $m = array('version'=>1,'id'=>$id,'site'=>self::site(),'mode'=>'full_encrypted','state'=>'staged','sha256'=>$hash,'bytes'=>$bytes,'offset'=>0,'attempts'=>0,'retry_at'=>0,'created_at'=>$now,'updated_at'=>$now,'provider'=>'','remote_id'=>'','note'=>'Encrypted archive retained locally. No remote transfer yet.');
            self::save($dir, $m, $now); $committed = true;
            return $id;
        } finally {
            // Only this invocation's duplicate may be discarded if staging failed; original source still exists.
            if ($created && !$committed) {
                if (is_file($source) && !is_link($source) && @filesize($source) === $bytes && hash_equals($hash, (string) @hash_file('sha256', $source))) {
                    foreach (array('archive.part','archive.zip') as $name) { $f=$dir.'/'.$name; if (self::regular($f)) @unlink($f); }
                    @rmdir($dir);
                }
            }
            self::unlock($guard);
        }
    }
    private static function local_archive($dir,$m) {
        $p = $dir . '/archive.zip';
        if (!self::regular($p) || filesize($p) !== $m['bytes']) self::fail();
        return $p;
    }
    private static function retry($m, $now) {
        $m['attempts'] = min(self::MAX_RETRIES, $m['attempts']+1);
        $m['state'] = $m['attempts'] >= self::MAX_RETRIES ? 'stalled' : 'retry_wait';
        $m['retry_at'] = $m['state'] === 'stalled' ? 0 : $now + min(3600, 30 * (2 ** ($m['attempts']-1)));
        $m['note'] = $m['state'] === 'stalled' ? 'Retry limit reached. Local encrypted archive retained; resume explicitly after fixing provider.' : 'Transfer or verification not acknowledged. Local archive retained; retry after backoff.';
        return $m;
    }
    private static function remote_matches($provider,$m) {
        if (!$provider || $provider->provider_id() !== $m['provider'] || !self::remote_id($m['remote_id'])) return false;
        $remote = $provider->verify_object($m['remote_id']);
        return is_array($remote) && ($remote['id'] ?? null) === $m['remote_id'] && ($remote['bytes'] ?? null) === $m['bytes'] && self::sha($remote['sha256'] ?? null) && hash_equals($m['sha256'], $remote['sha256']);
    }

    // A single bounded, explicit admin step; adapter must reconcile provider offset on retries.
    public static function advance($id, $provider, $now = null) {
        $now = $now ?? time(); $dir = self::dir($id); $guard=self::lock($dir.'/job.lock');
        try {
            $m=self::load($dir,$id);
            if (!$provider instanceof SparkSprint_Transfer_Provider || !self::provider_id($provider->provider_id())) self::fail();
            if ($m['provider'] !== '' && $m['provider'] !== $provider->provider_id()) self::fail();
            if (in_array($m['state'], array('verified','cleanup_pending','cleaned','stalled'), true) || ($m['state']==='retry_wait' && $now<$m['retry_at'])) return $m;
            $local=self::local_archive($dir,$m);
            if ($m['provider'] === '') { $m['provider']=$provider->provider_id(); $m['state']='uploading'; $m=self::save($dir,$m,$now); }
            try {
                if ($m['remote_id'] !== '') {
                    if (!self::remote_matches($provider,$m)) { $m['state']='stalled'; $m['note']='Remote object checksum or size did not match. Local archive retained.'; $m['retry_at']=0; return self::save($dir,$m,$now); }
                    $m['state']='verified'; $m['attempts']=0; $m['retry_at']=0; $m['note']='Exact remote object ID, byte count and SHA-256 verified. Local archive retained until confirmed cleanup.';
                    return self::save($dir,$m,$now);
                }
                if ($m['offset'] >= $m['bytes']) self::fail();
                $h=@fopen($local,'rb'); if (!$h) self::fail();
                try { if (fseek($h,$m['offset']) !== 0) self::fail(); $expected=min(self::CHUNK,$m['bytes']-$m['offset']); $chunk=stream_get_contents($h,$expected); if (!is_string($chunk) || strlen($chunk)!==$expected) self::fail(); }
                finally { fclose($h); }
                $reply=$provider->upload_chunk($id,$m['offset'],$chunk,$m['bytes'],$m['sha256']); unset($chunk);
                if (!is_array($reply) || !isset($reply['offset'],$reply['complete']) || !is_int($reply['offset']) || !is_bool($reply['complete']) || $reply['offset'] <= $m['offset'] || $reply['offset'] > $m['offset']+$expected || $reply['offset'] > $m['bytes'] || ($reply['complete'] && ($reply['offset']!==$m['bytes'] || !self::remote_id($reply['remote_id']??null))) || (!$reply['complete'] && $reply['offset']===$m['bytes'])) self::fail();
                $m['offset']=$reply['offset']; $m['attempts']=0; $m['retry_at']=0;
                if ($reply['complete']) { $m['remote_id']=$reply['remote_id']; $m['state']='uploaded_unverified'; $m['note']='Provider acknowledged all bytes. Remote integrity has not yet been verified.'; }
                else { $m['state']='uploading'; $m['note']='Provider acknowledged partial transfer. Continue to resume.'; }
                return self::save($dir,$m,$now);
            } catch (Throwable $e) { return self::save($dir,self::retry($m,$now),$now); }
        } finally { self::unlock($guard); }
    }
    public static function resume($id) {
        $dir=self::dir($id); $guard=self::lock($dir.'/job.lock');
        try { $m=self::load($dir,$id); if ($m['state']!=='stalled') self::fail(); self::local_archive($dir,$m); $m['state']=$m['remote_id']!==''?'uploaded_unverified':'uploading'; $m['attempts']=0; $m['retry_at']=0; $m['note']='Resume requested. Provider must reconcile acknowledged bytes.'; return self::save($dir,$m,time()); }
        finally { self::unlock($guard); }
    }
    // The ONLY retained-final-archive deletion action. Reverify exact remote bytes immediately; require explicit confirmation.
    public static function cleanup($id,$provider,$confirmed) {
        if ($confirmed !== true) self::fail();
        $dir=self::dir($id); $guard=self::lock($dir.'/job.lock');
        try {
            $m=self::load($dir,$id);
            if (!in_array($m['state'],array('verified','cleanup_pending'),true)) self::fail();
            $p=$dir.'/archive.zip'; $present=file_exists($p) || is_link($p);
            if ($present) {
                $p=self::local_archive($dir,$m);
                if (!hash_equals($m['sha256'],(string)hash_file('sha256',$p))) self::fail();
            } elseif ($m['state']!=='cleanup_pending') self::fail();
            // Reverify the exact remote object after hashing the retained copy, immediately before deletion.
            $verified=false;
            try { $verified=self::remote_matches($provider,$m); } catch (Throwable $e) {}
            if (!$verified) {
                $m['state']=$present?'uploaded_unverified':'cleanup_pending';
                $m['note']=$present?'Remote re-verification failed. Local ZIP kept. Verify again before cleanup.':'Remote re-verification failed during interrupted cleanup. Do not infer a restorable copy.';
                return self::save($dir,$m,time());
            }
            if ($present) {
                $m['state']='cleanup_pending'; $m['note']='Remote object reverified; confirmed local cleanup pending.'; $m=self::save($dir,$m,time());
                if (!@unlink($p)) self::fail();
            }
            $m['state']='cleaned'; $m['note']='Remote object reverified, then local retained ZIP removed after confirmation. Manifest kept.';
            return self::save($dir,$m,time());
        } finally { self::unlock($guard); }
    }
    private static function jobs() {
        $jobs=array(); $root=self::root();
        foreach (new DirectoryIterator($root) as $entry) {
            $id=$entry->getFilename(); if (!self::job_id($id)) continue;
            if (count($jobs)>=self::MAX_JOB_DIRS) break;
            try { $jobs[]=self::load(self::dir($id),$id); }
            catch (Throwable $e) { $jobs[]=array('id'=>$id,'state'=>'interrupted','note'=>'Interrupted local staging; archive or partial retained for an administrator to inspect. No automatic deletion.','updated_at'=>0); }
        }
        usort($jobs, static function($a,$b){return $b['updated_at']<=>$a['updated_at'];}); return $jobs;
    }
    private static function form($m,$operation,$caption,$confirm=false) {
        echo '<form class="ss-transfer-action" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '"><input type="hidden" name="job" value="' . esc_attr($m['id']) . '"><input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
        wp_nonce_field(self::ACTION . ':' . $m['id']);
        if ($confirm) echo '<label class="ss-checkbox"><input type="checkbox" name="confirm_cleanup" value="yes" required> Confirm removal of this retained local ZIP only after exact remote re-verification.</label>';
        echo '<button class="button" type="submit">' . esc_html($caption) . '</button></form>';
    }
    public static function screen() {
        echo '<section class="ss-panel ss-transfer" aria-labelledby="ss-transfer-title"><header class="ss-panel-heading"><span class="ss-step" aria-hidden="true">05</span><div><h2 id="ss-transfer-title">Retained backups &amp; transport</h2><p>Private encrypted ZIP retention, resumable transfer state, and confirmed cleanup.</p></div></header>';
        if (!self::available()) { echo '<p class="ss-note ss-note-warning"><strong>Private retention not configured.</strong> An administrator must configure a dedicated owner-only storage directory outside all website roots. Direct encrypted download remains available.</p></section>'; return; }
        $provider=self::provider();
        if (!$provider) echo '<p class="ss-note ss-note-warning"><strong>No remote provider connected.</strong> Local retained downloads are available. Google Drive and other services require a separately configured trusted OAuth adapter. No remote upload, verification or cleanup can be claimed.</p>';
        else echo '<p class="ss-note"><strong>Configured transfer adapter:</strong> ' . esc_html($provider->destination_label()) . ' (' . esc_html($provider->provider_id()) . '). Transfer starts only when an administrator selects Start / continue.</p>';
        $result_key='ss_transfer_result_' . get_current_user_id(); $result=get_transient($result_key); if ($result!==false) delete_transient($result_key);
        if ($result==='failed') echo '<p role="alert" class="ss-note ss-note-warning">Action stopped or unavailable. Review the state below. No retained copy is deliberately removed without exact remote verification and confirmation.</p>';
        try { $jobs=self::jobs(); } catch (Throwable $e) { echo '<p role="alert">Local job registry unavailable. No automatic cleanup was attempted.</p></section>'; return; }
        if (!$jobs) echo '<p>No retained backup yet. Enable “Keep private encrypted copy for transport” when preparing a full encrypted backup.</p>';
        foreach ($jobs as $m) {
            echo '<article class="ss-transfer-job"><h3>Job ' . esc_html(substr($m['id'],0,12)) . '</h3><p><strong>' . esc_html(str_replace('_',' ',$m['state'])) . '</strong> · ' . esc_html($m['note']) . '</p>';
            if ($m['state']==='interrupted') { echo '</article>'; continue; }
            echo '<p>Archive: ' . esc_html(size_format($m['bytes'])) . ' · acknowledged remote bytes: ' . esc_html(number_format_i18n($m['offset'])) . ' / ' . esc_html(number_format_i18n($m['bytes'])) . '</p><progress max="' . esc_attr($m['bytes']) . '" value="' . esc_attr($m['offset']) . '" aria-label="Provider-acknowledged bytes; not remote verification"></progress><p class="ss-caption">SHA-256: <code>' . esc_html($m['sha256']) . '</code></p>';
            if ($m['state']==='retry_wait') echo '<p>Retry after ' . esc_html(gmdate('Y-m-d H:i:s',$m['retry_at'])) . ' UTC. Retry attempt ' . esc_html(number_format_i18n($m['attempts'])) . '.</p>';
            if ($m['state']==='cleaned') { echo '<p>Local ZIP removed; manifest retained. Remote verification was successful at the cleanup time only.</p></article>'; continue; }
            if ($m['state']!=='cleanup_pending') self::form($m,'download','Download retained encrypted ZIP');
            $same=$provider && ($m['provider']==='' || $provider->provider_id()===$m['provider']);
            if ($same && $m['state']==='stalled') self::form($m,'resume','Resume after resolving provider issue');
            elseif ($same && in_array($m['state'],array('verified','cleanup_pending'),true)) self::form($m,'cleanup','Reverify remote and remove retained local ZIP',true);
            elseif ($same && ($m['state']!=='retry_wait' || time()>=$m['retry_at'])) self::form($m,'advance','Start / continue transfer or verification');
            echo '</article>';
        }
        echo '<p class="ss-caption">The built-in manager advances one 4 MiB chunk or verification per explicit action. Interrupted jobs keep their acknowledged offset and private copy. No automatic cloud transport or age-based deletion.</p></section>';
    }
    public static function handle() {
        if (!current_user_can('manage_options') || is_multisite()) wp_die('Single-site administrators only.', '', array('response'=>403));
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('POST required.', '', array('response'=>405));
        if (!is_ssl()) wp_die('HTTPS required.', '', array('response'=>400));
        $id=isset($_POST['job'])&&is_string($_POST['job'])?wp_unslash($_POST['job']):'';
        $op=isset($_POST['operation'])&&is_string($_POST['operation'])?wp_unslash($_POST['operation']):'';
        if (!self::job_id($id) || !in_array($op,array('download','advance','resume','cleanup'),true)) wp_die('Invalid transfer action.', '', array('response'=>400));
        check_admin_referer(self::ACTION . ':' . $id);
        if ($op==='download') {
            try {
                $dir=self::dir($id); $guard=self::lock($dir.'/job.lock');
                try {
                    $m=self::load($dir,$id); $p=self::local_archive($dir,$m);
                    if (!hash_equals($m['sha256'],(string)hash_file('sha256',$p)) || headers_sent()) self::fail();
                    nocache_headers(); header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="sparksprint-retained-'.$id.'.zip"'); header('Content-Length: '.$m['bytes']); readfile($p);
                } finally { self::unlock($guard); }
            } catch (Throwable $e) { wp_die('Retained archive not available or failed integrity check.', '', array('response'=>400)); }
            exit;
        }
        try {
            $provider=self::provider();
            if ($op==='advance') self::advance($id,$provider);
            elseif ($op==='resume') self::resume($id);
            else self::cleanup($id,$provider,($_POST['confirm_cleanup']??null)==='yes');
            $result='updated';
        } catch (Throwable $e) { $result='failed'; }
        set_transient('ss_transfer_result_'.get_current_user_id(),$result,MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('tools.php?page=sparksprint-backup')); exit;
    }
}
