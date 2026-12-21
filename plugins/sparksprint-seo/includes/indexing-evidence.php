<?php
/** Owner-reviewed Google Search Console evidence; never changes robots or redirects. */
defined('ABSPATH') || exit;
final class SparkSprint_Indexing_Evidence {
    const OPTION='sparkseo_indexing_evidence_v1';
    const REASONS=array('Not found (404)','Blocked by robots.txt','Crawled - currently not indexed');
    static function classify($url,$reason){
        $path=wp_parse_url($url,PHP_URL_PATH)?:'/';
        if($reason==='Not found (404)'&&strpos($path,'*')!==false&&preg_match('~^/(?:wp-content/|wp-[^/]*\.php$)~',$path))
            return array('Expected exclusion','Literal WordPress wildcard is not a content URL; do not redirect it.');
        if($reason==='Blocked by robots.txt'&&preg_match('~^/wp-admin(?:/|$)~',$path))
            return array('Expected exclusion','Administrator route is intentionally excluded; keep authentication and crawler restrictions.');
        if($reason==='Crawled - currently not indexed'&&preg_match('~^/(?:wp-includes|wp-content)/.*\.(?:js|css|png|jpg|jpeg|webp|gif|svg|woff2?)$~i',$path))
            return array('Expected exclusion','Static resource, not a standalone marketing page; no indexing request needed.');
        return array('Review required','Check actual HTTP status, robots/noindex, canonical and public intent before remediation.');
    }
    static function normalize($input,$home){
        if(!is_array($input)||!is_array($input['rows']??null)||count($input['rows'])>500)return null;
        $host=wp_parse_url($home,PHP_URL_HOST);$date=$input['report_date']??'';
        if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))return null;
        $indexed=$input['indexed']??null;$excluded=$input['not_indexed']??null;
        if(!is_int($indexed)||!is_int($excluded)||$indexed<0||$excluded<0||$indexed>10000000||$excluded>10000000)return null;
        $rows=array();$seen=array();
        foreach($input['rows'] as $row){
            if(!is_array($row))return null;
            $url=$row['url']??null;$reason=$row['reason']??null;
            if(!is_string($url)||strlen($url)>2048||preg_match('/[\x00-\x20<>"\x27]/',$url)||!in_array($reason,self::REASONS,true))return null;
            $p=wp_parse_url($url);
            if(!is_array($p)||strtolower($p['host']??'')!==strtolower((string)$host)||!in_array($p['scheme']??'',array('http','https'),true)||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment']))return null;
            if(isset($seen[$url]))return null;$seen[$url]=true;
            $c=self::classify($url,$reason);
            $rows[]=array('url'=>$url,'reason'=>$reason,'classification'=>$c[0],'action'=>$c[1]);
        }
        if(count($rows)>$excluded)return null;
        return array('report_date'=>$date,'indexed'=>$indexed,'not_indexed'=>$excluded,'rows'=>$rows);
    }
    static function boot(){
        add_action('admin_post_ss_indexing_evidence_save',array(__CLASS__,'save'));
    }
    static function save(){
        if(!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Access denied.','',array('response'=>403));
        check_admin_referer('ss_indexing_evidence_save');
        $raw=isset($_POST['evidence'])&&is_string($_POST['evidence'])?wp_unslash($_POST['evidence']):'';
        if(strlen($raw)>1048576)wp_die('Evidence too large.','',array('response'=>400));
        $clean=self::normalize(json_decode($raw,true),home_url('/'));
        if($clean===null)wp_die('Invalid indexing evidence. No changes saved.','',array('response'=>400));
        $clean['saved_utc']=gmdate('c');update_option(self::OPTION,$clean,false);
        wp_safe_redirect(admin_url('options-general.php?page=sparksprint-seo'));exit;
    }
    static function report_rows(){
        $h=array('URL or metric','Google-reported reason','Classification','Recommended action');
        $r=array($h);$s=get_option(self::OPTION,array());
        if(!is_array($s)||empty($s['report_date']))return array($h,array('No saved Search Console evidence','','Not measured','Import owner-reviewed examples and counts; live Google indexing is not inferred from HTTP checks.'));
        $r[]=array('Google report date',$s['report_date'],'Manual evidence','Counts reflect Google report date, not a live API sync.');
        $r[]=array('Indexed pages',(string)$s['indexed'],'Google report','This is a provider-reported count.');
        $r[]=array('Not indexed pages',(string)$s['not_indexed'],'Google report','Reported exclusions may be intentional; '.$s['not_indexed'].' total, '.count($s['rows']).' examples captured.');
        foreach($s['rows'] as $row)$r[]=array($row['url'],$row['reason'],$row['classification'],$row['action']);
        return $r;
    }
    static function render($edit=false){
        if(!current_user_can('manage_options'))return;
        $rows=self::report_rows();
        echo '<section class="sparkseo-card"><h2>Google Search Console indexing evidence</h2><p>Provider-reported exclusions are separate from local HTTP audit failures. No automatic redirects or robots changes.</p><table class="widefat striped"><thead><tr>';
        foreach(array_shift($rows) as $c)echo '<th scope="col">'.esc_html($c).'</th>';
        echo '</tr></thead><tbody>';
        foreach($rows as $row){echo '<tr>';foreach($row as $c)echo '<td>'.esc_html($c).'</td>';echo '</tr>';}
        echo '</tbody></table><p><a href="https://search.google.com/search-console/" target="_blank" rel="noopener noreferrer">Open Google Search Console</a></p>';
        if($edit){
            $existing=get_option(self::OPTION,array());
            $raw=array('report_date'=>$existing['report_date']??'','indexed'=>$existing['indexed']??0,'not_indexed'=>$existing['not_indexed']??0,'rows'=>array());
            foreach((array)($existing['rows']??array()) as $row)$raw['rows'][]=array('url'=>$row['url'],'reason'=>$row['reason']);
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_indexing_evidence_save">';
            wp_nonce_field('ss_indexing_evidence_save');
            echo '<label for="ss-indexing-evidence">Owner-reviewed report JSON (date, counts, URL and reason rows)</label><br><textarea id="ss-indexing-evidence" name="evidence" rows="12" class="large-text code">'.esc_textarea(wp_json_encode($raw,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)).'</textarea>';
            submit_button('Save indexing evidence','secondary');echo '</form>';
        }
        echo '</section>';
    }
}
SparkSprint_Indexing_Evidence::boot();
