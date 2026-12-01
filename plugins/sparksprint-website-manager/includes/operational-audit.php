<?php
/** Bounded, read-only configuration and public homepage regression evidence. */
defined('ABSPATH') || exit;
final class SparkSprint_Operational_Audit {
    const CATEGORY='WordPress operational checks';
    const FUNNEL='Homepage and lead readiness';
    private static function row($cat,$name,$status,$evidence,$action,$help=''){
        return array($cat,$name,$status,$evidence,$action,$help);
    }
    /** The exact regression profile applies only to SparkSprint's approved homepage. No raw public text, URLs or HTML are stored. */
    static function homepage($x,$home,$url,$complete){
        if(!$complete||strtolower((string)wp_parse_url($home,PHP_URL_HOST))!=='sparksprint.ca'||rtrim($url,'/')!==rtrim($home,'/'))return null;
        $expected=array('social media'=>'/social-media','seo'=>'/seo','ppc'=>'/ppc','strategy'=>'/strategy','web design'=>'/web-design','content marketing'=>'/content-marketing');
        $normalize=static function($s){return strtolower(trim(preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u',' ',(string)$s)));};
        $path=static function($href)use($home){
            if(!is_string($href)||$href===''||$href[0]==='#')return '';
            if($href[0]==='/'&&substr($href,0,2)!=='//')$href=rtrim($home,'/').$href;
            if(!SparkSprint_Website_Manager::safe_url($href,$home))return '';
            return rtrim((string)wp_parse_url($href,PHP_URL_PATH),'/');
        };
        $matched=array();$found=array();$wrong=0;
        foreach($x->query('//body//a[@href]') as $a){
            if($normalize($a->textContent)!=='learn more')continue;
            for($p=$a->parentNode,$i=0;$p instanceof DOMElement&&$i<10;$p=$p->parentNode,$i++){
                $headings=$x->query('.//h3',$p);
                if($headings->length!==1)continue;
                $heading=$normalize($headings->item(0)->textContent);
                if(!isset($expected[$heading]))continue;
                $found[$heading]=true;
                if($path($a->getAttribute('href'))===$expected[$heading])$matched[$heading]=true;else $wrong++;
                break;
            }
        }
        $quotes=0;$quoteCorrect=0;
        foreach($x->query('//body//a[contains(concat(" ",normalize-space(@class)," ")," elementor-price-table__button ")]') as $a){
            $quotes++;
            if($normalize($a->textContent)==='request a quote'&&$path($a->getAttribute('href'))==='/contact-us')$quoteCorrect++;
        }
        $body=$x->query('//body')->item(0);$text=$body?$normalize($body->textContent):'';
        $markers=0;foreach(array('timothy powell','lisa r. boone','sophie leonard','herman norton','amanda parks','meet our clients','what our clients have to say') as $marker)if(strpos($text,$marker)!==false)$markers++;
        $templateLinks=0;foreach($x->query('//body//a[@href]') as $a)if(strtolower((string)wp_parse_url($a->getAttribute('href'),PHP_URL_HOST))==='library.elementor.com')$templateLinks++;
        return array('service_found'=>count($found),'service_correct'=>count($matched),'service_wrong'=>$wrong,'quotes_found'=>$quotes,'quotes_correct'=>$quoteCorrect,'placeholder_markers'=>$markers,'template_links'=>$templateLinks,'founder'=>strpos($text,'founder-led by ray shaikh')!==false,'process'=>strpos($text,'discover your goals')!==false,'portfolio'=>strpos($text,'past professional experience')!==false);
    }
    /** Initial public HTML only; reports counts, never stores snippets or rewrites content. */
    static function page_content($x,$home,$url,$complete){
        if(!$complete)return null;
        $root=$x->query('//main | //*[@role="main"]')->item(0)?:$x->query('//body')->item(0);
        if(!$root)return null;
        $text=array();
        foreach($x->query('.//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template or ancestor::svg or ancestor::nav or ancestor::header or ancestor::footer)]',$root) as $node)$text[]=trim($node->nodeValue);
        $plain=implode(' ',$text);
        $placeholder=preg_match_all('/\blorem\s+ipsum\b|\[\s*insert\s+province\b[^\]]*\]/iu',$plain);
        $result=array('placeholder_occurrences'=>$placeholder===false?null:$placeholder,'service_cards_found'=>null,'service_cards_wrong'=>null);
        if(strtolower((string)wp_parse_url($home,PHP_URL_HOST))!=='sparksprint.ca'||rtrim((string)wp_parse_url($url,PHP_URL_PATH),'/')!=='/services')return $result;
        $expected=array('social media'=>'/social-media','seo'=>'/seo','ppc'=>'/ppc','strategy'=>'/strategy','web design'=>'/web-design','content marketing'=>'/content-marketing','graphic design'=>'/graphic-design','research'=>'/research');
        $norm=static function($v){return strtolower(trim(preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u',' ',(string)$v)));};
        $found=0;$wrong=0;
        foreach($x->query('.//a[@href]',$root) as $a){
            if($norm($a->textContent)!=='learn more')continue;
            for($p=$a->parentNode,$i=0;$p instanceof DOMElement&&$i<10;$p=$p->parentNode,$i++){
                $h=$x->query('.//h3',$p);if($h->length!==1)continue;
                $key=$norm($h->item(0)->textContent);if(!isset($expected[$key]))continue;
                $found++;$href=trim($a->getAttribute('href'));
                if(substr($href,0,1)==='/'&&substr($href,0,2)!=='//')$href=rtrim($home,'/').$href;
                if(!SparkSprint_Website_Manager::safe_url($href,$home)||rtrim((string)wp_parse_url($href,PHP_URL_PATH),'/')!==$expected[$key])$wrong++;
                break;
            }
        }
        $result['service_cards_found']=$found;$result['service_cards_wrong']=$wrong;return $result;
    }
    static function homepage_rows($state,$home){
        $result=null;foreach((array)($state['checked']??array()) as $r)if(($r['status']??null)===200&&rtrim((string)($r['url']??''),'/')===rtrim($home,'/')&&is_array($r['seo']['homepage_regression']??null)){$result=$r['seo']['homepage_regression'];break;}
        $unknown='No complete homepage regression evidence. Run the full page audit on the SparkSprint homepage.';
        $cat=self::FUNNEL;$rows=array();$known=is_array($result);
        $rows[]=self::row($cat,'Six approved service card links',$known?($result['service_found']===6&&$result['service_correct']===6&&$result['service_wrong']===0?'Passed':'Warning'):'Not Connected',$known?$result['service_correct'].'/6 approved card destinations matched; '.$result['service_found'].' cards found; '.$result['service_wrong'].' mismatched anchor(s). Static HTML, not interactive navigation.':$unknown,'Review the Elementor service buttons; do not automatically rewrite page content.');
        $rows[]=self::row($cat,'Three pricing quote buttons',$known?($result['quotes_found']===3&&$result['quotes_correct']===3?'Passed':'Warning'):'Not Connected',$known?$result['quotes_correct'].'/3 price-table buttons link to Contact Us with Request a Quote; '.$result['quotes_found'].' buttons found. No payments tested.':$unknown,'Review price-table footer links and test Contact Us.');
        $rows[]=self::row($cat,'Known template placeholders',$known?($result['placeholder_markers']===0&&$result['template_links']===0?'Passed':'Warning'):'Not Connected',$known?$result['placeholder_markers'].' known placeholder text markers and '.$result['template_links'].' Elementor library links found. This is not verification of every business claim.':$unknown,'Manually review team, references, testimonials, client logos and portfolio claims.');
        $rows[]=self::row($cat,'Founder, process and portfolio copy',$known?'Warning':'Not Connected',$known?'Approved text markers: '.((int)$result['founder']+(int)$result['process']+(int)$result['portfolio']).'/3. Text presence cannot prove truth, consent, ownership or client results.':$unknown,'Owner reviews all claims before campaigns.');
        $rows[]=self::row($cat,'Anonymous contact form and conversion delivery','Not Connected','No verified anonymous browser submission, receipt, consent decision or analytics event in this report.','Use an authorized anonymous browser and a clearly labeled approved test inquiry; verify receipt and analytics separately.',admin_url('options-general.php?page=sparksprint-contact-conversion'));
        return $rows;
    }
    /** Core caches JSON counts without a reliable observation timestamp. Never mark a cached count as a fresh test. */
    static function native_health_counts($raw){
        if(!is_string($raw)||strlen($raw)>1024)return null;
        $a=json_decode($raw,true);if(!is_array($a))return null;
        $out=array();foreach(array('good','recommended','critical') as $key){
            $n=$a[$key]??null;if(!is_int($n)&&!(is_string($n)&&ctype_digit($n)))return null;
            if((int)$n<0||(int)$n>10000)return null;$out[$key]=(int)$n;
        }
        return $out;
    }
    static function configuration_rows($plugins,$active,$network){
        $cat=self::CATEGORY;$r=array();$inactive=0;
        foreach($plugins as $file=>$p)if(!in_array($file,$active,true)&&!array_key_exists($file,$network))$inactive++;
        $r[]=self::row($cat,'Inactive plugins',$inactive?'Warning':'Passed',$inactive.' inactive installed plugin(s). Inactive does not imply safe to delete.','Review dependencies, stored settings and backups; remove only approved unused plugins.',admin_url('plugins.php'));
        $themes=wp_get_themes();$current=get_stylesheet();$parent=get_template();$default=is_callable(array('WP_Theme','get_core_default_theme'))?WP_Theme::get_core_default_theme():false;
        $fallback=$default instanceof WP_Theme&&$default->exists()&&!$default->errors();$defaultSlug=$fallback?$default->get_stylesheet():'';$unused=0;
        foreach($themes as $slug=>$theme)if($slug!==$current&&$slug!==$parent&&$slug!==$defaultSlug)$unused++;
        $r[]=self::row($cat,'Default fallback theme',$fallback?'Passed':'Warning',$fallback?'Recognized usable default theme installed; active theme not switched.':'No recognized usable default theme found.','Review Appearance > Themes; never activate a different theme merely for a score.',admin_url('themes.php'));
        $r[]=self::row($cat,'Other inactive themes',$unused?'Warning':'Passed',$unused.' other inactive theme(s), excluding active child/parent and recognized defaults.','Review whether a custom theme is retained for testing before removal.',admin_url('themes.php'));
        if(function_exists('wc_shipping_enabled')){
            $enabled=wc_shipping_enabled();
            $r[]=self::row($cat,'WooCommerce shipping',$enabled?'Warning':'Passed',$enabled?'Shipping enabled; methods, physical-product requirements and checkout need separate review.':'Shipping disabled in WooCommerce settings. Does not prove order or payment success.','Confirm store fulfillment model and review checkout before changing shipping.',admin_url('admin.php?page=wc-settings&tab=general'));
        }else $r[]=self::row($cat,'WooCommerce shipping','Not Connected','WooCommerce shipping API unavailable.','Review the commerce configuration.');
        $external=function_exists('wp_using_ext_object_cache')&&wp_using_ext_object_cache();
        $r[]=self::row($cat,'Persistent object cache','Warning',$external?'WordPress reports an external object cache in use; performance and persistence not measured.':'WordPress does not report an external object cache in use.','Check hosting support and verify cache isolation on staging.',admin_url('site-health.php'));
        $cache=defined('WP_CACHE')&&WP_CACHE;
        $r[]=self::row($cat,'Page cache configuration','Warning',$cache?'WP_CACHE is enabled; no actual page-cache hit or private-route isolation proven.':'WP_CACHE is not enabled; a server/CDN cache may still exist.','Measure repeat anonymous responses and exclude protected, form and checkout routes before enabling a cache.',admin_url('site-health.php'));
        $native=self::native_health_counts(get_transient('health-check-site-status-result'));
        $r[]=self::row($cat,'Native Site Health cached summary',$native?'Warning':'Not Connected',$native?$native['critical'].' critical, '.$native['recommended'].' recommended, '.$native['good'].' good (WordPress cached counts; observation time unknown).':'No valid cached counts; the native tests have not been run by this report.','Open the native Site Health report to refresh checks and review individual findings.',admin_url('site-health.php'));
        $r[]=self::row($cat,'Scheduled events and Consent API declarations','Not Connected','Individual native scheduled-event and compatibility results are not exposed in the cached counts. No background jobs were invoked.','Open Site Health to review the specific warnings; do not run unknown jobs or falsely assert compatibility.',admin_url('site-health.php'));
        $bridge=class_exists('SparkSprint_SiteKit_Consent',false)&&is_callable(array('SparkSprint_SiteKit_Consent','enabled'))?SparkSprint_SiteKit_Consent::enabled():null;
        $r[]=self::row($cat,'Visitor consent bridge',$bridge===null?'Not Connected':'Warning',$bridge===null?'Consent bridge API not detected.':($bridge?'Consent bridge enabled.':'Consent bridge disabled.').' Actual accept, reject and withdrawal behavior not verified.','Check the privacy prompt and real tracking in an authorized anonymous browser.',admin_url('options-general.php?page=sparksprint-sitekit-consent'));
        $conversion=get_option('sparksprint_elementor_lead_v1',array());
        $r[]=self::row($cat,'Contact conversion configuration','Warning',is_array($conversion)&&!empty($conversion['enabled'])?'Live conversion switch enabled; no independent event receipt verified.':'Live conversion switch disabled or not configured.','Require actual successful form receipt and consent verification before enabling.',admin_url('options-general.php?page=sparksprint-contact-conversion'));
        return $r;
    }
}
