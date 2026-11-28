<?php
defined('ABSPATH') || exit;
/** Public robots policy interpretation, not impersonation or proof of a crawler visit. */
final class SparkSprint_AI_Readiness {
    public static function groups($body){
        $groups=array();$group=array('agents'=>array(),'rules'=>array());$has_rules=false;
        foreach(preg_split('/\r\n|\r|\n/',(string)$body) as $line){
            $line=trim(explode('#',$line,2)[0]);if(strpos($line,':')===false)continue;
            list($key,$value)=array_map('trim',explode(':',$line,2));$key=strtolower($key);
            if($key==='user-agent'){
                if($has_rules){if($group['agents'])$groups[]=$group;$group=array('agents'=>array(),'rules'=>array());$has_rules=false;}
                if($value!=='')$group['agents'][]=strtolower($value);
            }elseif(in_array($key,array('allow','disallow'),true)&&$group['agents']){
                $has_rules=true;if($value!=='')$group['rules'][]=array($key,$value);
            }
        }
        if($group['agents'])$groups[]=$group;
        return $groups;
    }
    public static function policy($body,$agent,$path='/'){
        $agent=strtolower($agent);$specific=array();$generic=array();
        foreach(self::groups($body) as $g){
            if(in_array($agent,$g['agents'],true))$specific=array_merge($specific,array($g));
            elseif(in_array('*',$g['agents'],true))$generic=array_merge($generic,array($g));
        }
        $groups=$specific?:$generic;$best=-1;$decision='Allowed';
        foreach($groups as $g)foreach($g['rules'] as $rule){
            list($kind,$pattern)=$rule;$end=substr($pattern,-1)==='$';if($end)$pattern=substr($pattern,0,-1);
            $regex='~^'.str_replace('\\*','.*',preg_quote($pattern,'~')).($end?'$':'').'~';
            if(!preg_match($regex,$path))continue;
            $length=strlen(str_replace('*','',$pattern));if($length>$best||($length===$best&&$kind==='allow')){$best=$length;$decision=$kind==='allow'?'Allowed':'Disallowed';}
        }
        return $decision;
    }
    public static function policies($body,$paths=array('/')){
        $bots=array('Googlebot'=>'Google Search / AI search','bingbot'=>'Bing search / grounding','OAI-SearchBot'=>'ChatGPT search','GPTBot'=>'OpenAI training (separate choice)','Claude-SearchBot'=>'Claude search','ClaudeBot'=>'Anthropic training (separate choice)','PerplexityBot'=>'Perplexity search');
        $result=array();foreach($bots as $agent=>$purpose){$allowed=0;$denied=0;foreach($paths as $path){if(self::policy($body,$agent,$path)==='Allowed')$allowed++;else $denied++;}
            $result[]=array($agent,$purpose,$allowed,$denied,self::policy($body,$agent,'/'));
        }return $result;
    }
    public static function activity_rows(){
        $r=array(array('Provider','Last confirmed crawl (UTC)','Evidence source','Available request'));
        $r[]=array('Googlebot','Not connected','Google Search Console URL Inspection / verified access logs','Request indexing for selected URL in Search Console');
        $r[]=array('Bingbot','Not connected','Bing Webmaster URL Inspection or Site Explorer / verified access logs','Request indexing in Bing Webmaster Tools');
        $r[]=array('OAI-SearchBot','Not connected','Verified hosting access logs matched to official published crawler addresses','No public force-crawl endpoint');
        return $r;
    }
    public static function activity(){
        echo '<section class="sswa-widget"><h3>Last search crawler activity &amp; indexing requests</h3><p>Real crawl dates are not inferred from our internal checks. Open the authorized provider console, inspect a URL, and request indexing only when it has changed. A submission is not proof of crawling or indexing.</p><div class="sswa-table"><table class="widefat striped"><thead><tr>';
        $rows=self::activity_rows();foreach(array_shift($rows) as $cell)echo '<th scope="col">'.esc_html($cell).'</th>';echo '</tr></thead><tbody>';
        foreach($rows as $row){echo '<tr>';foreach($row as $cell)echo '<td>'.esc_html((string)$cell).'</td>';echo '</tr>';}echo '</tbody></table></div>';
        echo '<p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="https://search.google.com/search-console/">Google: inspect URL / request indexing</a> <a class="button button-primary" target="_blank" rel="noopener noreferrer" href="https://www.bing.com/webmasters/">Bing: inspect URL / request indexing</a> <a class="button" target="_blank" rel="noopener noreferrer" href="https://www.bing.com/indexnow/getstarted">IndexNow setup</a> <a class="button" target="_blank" rel="noopener noreferrer" href="https://developers.openai.com/api/docs/bots">ChatGPT crawler verification</a></p><p>Google and Bing actions require owner permissions. ChatGPT discovery uses OAI-SearchBot; GPTBot training settings are separate.</p></section>';
    }
    public static function rows($state){
        $p=$state['sitemaps']['robots.txt']['crawler_policies']??array();
        $rows=array(array('Crawler','Purpose','Public paths allowed','Public paths disallowed','Homepage policy'));
        if(!$p)return array_merge($rows,array(array('Not checked','Run sitemap/robots audit','','','Unknown')));
        return array_merge($rows,$p);
    }
    public static function render($state){
        echo '<section class="sswa-widget"><h3>AI and search crawler readiness</h3><p>Robots policy for the selected public paths only. It does not prove actual bot access, indexing, citation, or ranking. Training access is a separate decision.</p><div class="sswa-table"><table class="widefat striped"><thead><tr>';
        $rows=self::rows($state);foreach(array_shift($rows) as $v)echo '<th scope="col">'.esc_html($v).'</th>';echo '</tr></thead><tbody>';
        foreach($rows as $row){echo '<tr>';foreach($row as $v)echo '<td>'.esc_html((string)$v).'</td>';echo '</tr>';}
        echo '</tbody></table></div><p><a href="https://developers.google.com/search/docs/fundamentals/ai-optimization-guide">Google AI SEO guide</a> · <a href="https://developers.openai.com/api/docs/bots">OpenAI crawler guide</a> · <a href="https://www.bing.com/webmasters/help/webmaster-guidelines-30fba23a">Bing guidelines</a></p></section>'; self::activity();
    }
}
