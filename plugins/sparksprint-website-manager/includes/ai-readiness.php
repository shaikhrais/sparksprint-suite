<?php
defined('ABSPATH') || exit;
/** Public robots policy interpretation, not impersonation or proof of a crawler visit. */
final class SparkSprint_AI_Readiness {
    public static function groups($body){
        $body=preg_replace('/^\xEF\xBB\xBF/','',(string)$body);
        $groups=array();$group=array('agents'=>array(),'rules'=>array());$has_rules=false;
        foreach(preg_split('/\r\n|\r|\n/',(string)$body) as $line){
            $line=trim(explode('#',$line,2)[0]);if(strpos($line,':')===false)continue;
            list($key,$value)=array_map('trim',explode(':',$line,2));$key=strtolower($key);
            if($key==='user-agent'){
                if(!preg_match('/^(?:[A-Za-z0-9_-]+|\*)$/D',$value))continue;
                if($has_rules){if($group['agents'])$groups[]=$group;$group=array('agents'=>array(),'rules'=>array());$has_rules=false;}
                if($value!=='')$group['agents'][]=strtolower($value);
            }elseif(in_array($key,array('allow','disallow'),true)&&$group['agents']){
                $has_rules=true;if($value!==''&&$value[0]==='/')$group['rules'][]=array($key,self::normalize_path($value));
            }
        }
        if($group['agents'])$groups[]=$group;
        return $groups;
    }
    public static function policy($body,$agent,$path='/'){
        if(!self::is_robots_document($body))return 'Unknown';
        return self::decision(self::rules_for(self::groups($body),$agent),$path);
    }
    private static function rules_for($groups,$agent){
        $agent=strtolower($agent);$specific=array();$generic=array();
        foreach($groups as $g){
            if(in_array($agent,$g['agents'],true))$specific=array_merge($specific,array($g));
            elseif(in_array('*',$g['agents'],true))$generic=array_merge($generic,array($g));
        }
        $rules=array();foreach($specific?:$generic as $g)foreach($g['rules'] as $rule){
            list($kind,$pattern)=$rule;$end=substr($pattern,-1)==='$';if($end)$pattern=substr($pattern,0,-1);
            $regex='~^'.str_replace('\\*','.*',preg_quote($pattern,'~')).($end?'$':'').'~';
            $rules[]=array($kind,$regex,strlen(str_replace('*','',$pattern)));
        }
        return $rules;
    }
    private static function decision($rules,$path){
        $path=self::normalize_path($path);$best=-1;$decision='Allowed';
        foreach($rules as $rule){
            list($kind,$regex,$length)=$rule;
            $match=preg_match($regex,$path);if($match===false)return 'Unknown';if(!$match)continue;
            if($length>$best||($length===$best&&$kind==='allow')){$best=$length;$decision=$kind==='allow'?'Allowed':'Disallowed';}
        }
        return $decision;
    }
    /** HTML/challenge pages are not usable robots policy evidence. Empty robots is valid. */
    public static function is_robots_document($body) {
        if(!is_string($body)||strlen($body)>524288||preg_match('//u',$body)!==1||preg_match('/[\x00\x01-\x08\x0b\x0c\x0e-\x1f]/',$body)
            ||preg_match('~<\s*(?:!doctype|html|head|body|script)\b~i',$body))return false;
        $plain=trim(preg_replace('/#[^\r\n]*/','',preg_replace('/^\xEF\xBB\xBF/','',$body)));
        // A 200 response containing only an error message is not a robots document.
        return $plain===''||preg_match('/^\s*(?:User-agent|Sitemap)\s*:/mi',$plain)===1;
    }
    private static function normalize_path($path) {
        $path=preg_replace_callback('/%([0-9a-fA-F]{2})/',static function($m){
            $byte=chr(hexdec($m[1]));return preg_match('/^[A-Za-z0-9._~-]$/D',$byte)?$byte:strtoupper($m[0]);
        },(string)$path);
        return preg_replace_callback('/[\x80-\xff]/',static function($m){return sprintf('%%%02X',ord($m[0]));},$path);
    }
    /** Only public, non-transactional paths; the audit never fetches these excluded routes. */
    public static function public_path($path) {
        if(!is_string($path)||$path===''||strlen($path)>2048||$path[0]!=='/')return false;
        $decoded=rawurldecode($path);
        if(preg_match('~[\x00-\x20\x7f?#]~',$decoded)||strpos($decoded,'%')!==false||strpos($decoded,chr(92))!==false||strpos($decoded,'//')!==false||preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$decoded))return false;
        // Exclude private/login/dashboard and transactional slugs even when nested or encoded.
        return !preg_match('~(?:^|/)(?:wp-admin|wp-login(?:\.php)?|wp-json|wp-content|wp-includes|admin|private|login|logout|register|registration|customer-registration|customer-login|dashboard|account|my-account|cart|checkout|portal|customer|staff|ssstage|staging|preview|order-pay|order-received|lost-password|reset-password)(?:/|$)~i',$decoded);
    }

    private static function catalog() {
        // Third value: robots enforcement semantics, distinct from confirmed visits.
        return array(
            'Googlebot'=>array('Google Search discovery; prerequisite for Google Search AI features','search','robots'),
            'bingbot'=>array('Bing search; Copilot grounding may use Bing search','search','robots'),
            'OAI-SearchBot'=>array('ChatGPT search discovery (not training)','search','robots'),
            'Claude-SearchBot'=>array('Claude search discovery (not training)','search','robots'),
            'PerplexityBot'=>array('Perplexity search and source links (not foundation training)','search','robots'),
            'Claude-User'=>array('Claude user-directed retrieval; not automatic search crawling','user','robots'),
            'ChatGPT-User'=>array('ChatGPT user-directed retrieval; robots rules may not apply','user','advisory'),
            'Perplexity-User'=>array('Perplexity user-directed retrieval; generally ignores robots rules','user','advisory'),
            'GPTBot'=>array('OpenAI foundation-model training preference','training','robots'),
            'ClaudeBot'=>array('Anthropic training preference; broader training signal may also apply','training','robots'),
            'Google-Extended'=>array('Gemini/non-Search AI grounding and training preference; no separate HTTP bot','training','token'),
            'Google Search AI features'=>array('AI Overviews / AI Mode grounding; separate Search Console control','search','external'),
            'Brave Search'=>array('Independent search index; no differentiated crawler user agent','search','external')
        );
    }

    public static function policies($body,$paths=array('/')){
        if(!self::is_robots_document($body))return array();
        $paths=array_values(array_unique(array_filter($paths,array(__CLASS__,'public_path'))));
        $result=array();$groups=self::groups($body);
        foreach(self::catalog() as $agent=>$info){
            list($purpose,$class,$mode)=$info;
            if($mode==='external'){$result[]=array($agent,$purpose,'','','Not directly measured');continue;}
            $rules=self::rules_for($groups,$agent);$home=self::decision($rules,'/');
            if($mode==='advisory'){$result[]=array($agent,$purpose,'','','Advisory only: '.$home);continue;}
            $allowed=0;$denied=0;$examples=array();$unknown=false;foreach($paths as $path){$value=self::decision($rules,$path);if($value==='Allowed')$allowed++;elseif($value==='Disallowed'){$denied++;if(count($examples)<5)$examples[]=$path;}else $unknown=true;}
            $result[]=array($agent,$purpose,$unknown?'':$allowed,$unknown?'':$denied,$home,$unknown?'':implode(', ',$examples));
        }
        return $result;
    }

    /** Recorded robots decisions are not a search citation, crawl receipt or index verdict. */
    private static function guidance($agent,$info,$row){
        $mode=$info[2];$class=$info[1];
        if($agent==='Brave Search')return array('Not directly measurable','Review Googlebot public crawlability, public links and sitemaps; no differentiated Brave crawler or general force-index control documented.');
        if($agent==='Google Search AI features')return array('Search Console setting not connected','Review Search generative AI control in Search Console and page noindex/snippet settings. Google-Extended is a separate control.');
        if($mode==='advisory')return array('Advisory; user retrieval not measured','Keep login and private routes protected with authentication; use verified hosting evidence for real visits, not robots permission.');
        if(!$row||!is_numeric($row[2]??null)||!is_numeric($row[3]??null))return array('Not checked','Run the sitemap / robots audit for public pages.');
        if($mode==='token')return array('Usage preference only','Review Google-Extended policy deliberately; do not open it merely for Search AI visibility. No separate crawler visits exist for this token.');
        if($class==='training')return array('Owner preference; not a search error','Review training permissions independently; do not enable training automatically to improve AI search.');
        if((int)$row[3]>0)return array('Review blocked public paths','Review the named bot group and longest matching rule for intended public pages only; preserve private and authentication protections, then rerun the audit.'.(!empty($row[5])?' Public examples: '.$row[5]:''));
        return array('Public policy permits selected paths','Check anonymous page HTTP status, noindex/canonical and site indexing evidence; use verified hosting logs for real crawler access. No automatic force-index request for AI.');
    }

    public static function activity_rows(){
        $r=array(array('Provider / agent','Last confirmed crawl (UTC)','Evidence source','Available request or next step'));
        $r[]=array('Googlebot','Not connected','Search Console URL Inspection / verified hosting logs','Request indexing for recently changed page in Search Console');
        $r[]=array('bingbot','Not connected','Bing Webmaster URL Inspection or verified hosting logs','Request changed URL in Bing Webmaster Tools or IndexNow');
        $r[]=array('OAI-SearchBot','Not connected','Verified hosting logs with official crawler identity','No public force-crawl endpoint');
        $r[]=array('Claude-SearchBot','Not connected','Verified hosting logs with official crawler identity','No public force-crawl endpoint');
        $r[]=array('PerplexityBot','Not connected','Verified hosting logs with official crawler identity','No public force-crawl endpoint');
        $r[]=array('Claude-User','Not connected','Verified hosting logs; user-requested visit, not search indexing','No public force-crawl endpoint');
        $r[]=array('ChatGPT-User','Not connected','Verified hosting logs; user-requested visit, not search indexing','No public force-crawl endpoint');
        $r[]=array('Perplexity-User','Not connected','Verified hosting logs; user-requested visit, not search indexing','No public force-crawl endpoint');
        $r[]=array('GPTBot / ClaudeBot','Not connected','Verified hosting logs; training crawl, not search indexing','Deliberately review training policy');
        $r[]=array('Google-Extended','Not applicable','No standalone HTTP crawler; policy token only','Review usage policy; no crawl timestamp exists');
        $r[]=array('Google Search AI features','Not connected','Search Console AI feature setting; not a standalone crawl date','Review Search Console setting; Google Search indexing is separate');
        $r[]=array('Brave Search','Not attributable','No distinct crawler user agent; Googlebot policy is a prerequisite only','Review public discovery; no general force-index request documented');
        return $r;
    }

    private static function table($rows){
        echo '<div class="sswa-table"><table class="widefat striped"><thead><tr>';
        foreach(array_shift($rows) as $v)echo '<th scope="col">'.esc_html($v).'</th>';
        echo '</tr></thead><tbody>';
        foreach($rows as $row){echo '<tr>';foreach($row as $v)echo '<td>'.esc_html((string)$v).'</td>';echo '</tr>';}
        echo '</tbody></table></div>';
    }

    public static function activity(){
        echo '<section class="sswa-widget"><h3>Last search crawler activity &amp; indexing requests</h3><p>Real visits require independently verified provider or hosting evidence. The local robots audit does not impersonate bots and supplies no crawl dates. No indexing or AI citation is inferred from crawler permissions or submission receipts.</p>';
        self::table(self::activity_rows());
        echo '<p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="https://search.google.com/search-console/">Google: inspect URL / request indexing</a> <a class="button button-primary" target="_blank" rel="noopener noreferrer" href="https://www.bing.com/webmasters/">Bing: inspect URL / request indexing</a> <a class="button" target="_blank" rel="noopener noreferrer" href="https://www.bing.com/indexnow/getstarted">IndexNow setup</a></p><p>Google and Bing actions require owner permissions. AI providers do not offer a documented general force-index endpoint here. Never relax access control or allow a user-agent alone through firewall protections.</p></section>';
    }

    public static function rows($state){
        $saved=$state['sitemaps']['robots.txt']['crawler_policies']??array();
        $time=(string)($state['sitemap_checked']??'Not checked');
        $by_agent=array();foreach((array)$saved as $row){if(is_array($row)&&isset($row[0]))$by_agent[$row[0]]=$row;}
        $rows=array(array('Crawler / control','Purpose','Public paths allowed','Public paths disallowed','Homepage robots policy','Policy evidence UTC','Status','Specific next step'));
        foreach(self::catalog() as $agent=>$info){
            $r=$by_agent[$agent]??null;
            list($status,$next)=self::guidance($agent,$info,$r);
            $measured=$r&&$info[2]!=='external';
            $rows[]=array($agent,$info[0],$r[2]??'',$r[3]??'',$r[4]??($info[2]==='external'?'Not directly measured':'Unknown'),$measured?$time:'Not checked',$status,$next);
        }
        return $rows;
    }
    public static function render($state){
        echo '<section id="ss-ai-search-visibility" class="sswa-widget"><h3>AI search visibility &amp; crawler readiness</h3><p>Saved robots decisions cover only selected public paths. They are not verified visits, indexed status, rankings or AI citations. A permitted training preference is not a prerequisite for ChatGPT, Claude or Google Search visibility; Google-Extended combines non-Search Gemini grounding and training control.</p>';
        self::table(self::rows($state));
        echo '<p>Provider documentation: <a href="https://developers.google.com/search/docs/fundamentals/gen-ai-controls" target="_blank" rel="noopener noreferrer">Google AI controls</a> · <a href="https://developers.google.com/crawling/docs/google-extended" target="_blank" rel="noopener noreferrer">Google-Extended</a> · <a href="https://developers.openai.com/api/docs/bots" target="_blank" rel="noopener noreferrer">OpenAI crawlers</a> · <a href="https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler" target="_blank" rel="noopener noreferrer">Claude crawlers</a> · <a href="https://docs.perplexity.ai/docs/resources/perplexity-crawlers" target="_blank" rel="noopener noreferrer">Perplexity crawlers</a> · <a href="https://search.brave.com/help/brave-search-crawler" target="_blank" rel="noopener noreferrer">Brave crawler</a> · <a href="https://www.bing.com/webmasters/help/webmaster-guidelines-30fba23a" target="_blank" rel="noopener noreferrer">Bing guidelines</a>.</p></section>'; self::activity();
    }
}
