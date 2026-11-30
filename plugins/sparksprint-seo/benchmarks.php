<?php
defined( 'ABSPATH' ) || exit;

/**
 * Independent, evidence-labelled editorial benchmarks. No crawler, remote API,
 * third-party plugin scoring emulation, search ranking prediction or automatic fixes.
 */
final class SparkSprint_SEO_Benchmarks {
    const OPTION = 'sparkseo_benchmark_snapshot';
    const SLUG = 'sparksprint-seo-benchmarks';
    const LIMIT = 100;
    const MAX_SOURCE_BYTES = 524288; // limit analysis per eligible stored document.
    const FORMAT = 1;
    const GOOGLE_SEO = 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide';
    const RANK_MATH = 'https://rankmath.com/kb/score-100-in-tests/';
    const RANK_MATH_AUDIT = 'https://rankmath.com/kb/seo-analysis/';
    const YOAST = 'https://yoast.com/features/seo-analysis/';
    const YOAST_READABILITY = 'https://yoast.com/help/customize-your-yoast-seo-experience/';
    const LIGHTHOUSE = 'https://developer.chrome.com/docs/lighthouse';
    const PSI = 'https://developers.google.com/speed/docs/insights/v5/about';
    const CWV = 'https://developers.google.com/search/docs/appearance/core-web-vitals';
    const GSC = 'https://developers.google.com/search/blog/2022/10/performance-data-deep-dive';
    const W3C = 'https://www.w3.org/WAI/tutorials/images/decision-tree/';
    const GOOGLE_THIRD_PARTY = 'https://developers.google.com/search/docs/fundamentals/third-party-seo';
    const GOOGLE_SCHEMA = 'https://developers.google.com/search/docs/appearance/structured-data/sd-policies';
    const GOOGLE_ADS_QUALITY = 'https://support.google.com/google-ads/answer/6167118';

    public static function boot() {
        add_action( 'admin_post_sparkseo_benchmark_run', array( __CLASS__, 'handle_run' ) );
        add_action( 'admin_post_sparkseo_benchmark_export', array( __CLASS__, 'handle_export' ) );
    }

    public static function text( $value ) {
        if ( ! is_string( $value ) || ! preg_match( '//u', $value ) ) return '';
        $value = html_entity_decode( strip_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( preg_replace( '/\s+/u', ' ', $value ) ?? '' );
    }
    public static function characters( $value ) {
        if ( function_exists( 'mb_strlen' ) ) return mb_strlen( $value, 'UTF-8' );
        return preg_match_all( '/./us', $value ) ?: 0;
    }
    public static function words( $value ) {
        return preg_match_all( '/[\p{L}\p{N}]+(?:[\x{2019}\x{27}\-][\p{L}\p{N}]+)*/u', $value ) ?: 0;
    }
    public static function phrase_mentions( $haystack, $phrase ) {
        $haystack=self::text( $haystack ); $phrase=self::text( $phrase );
        if ( '' === $phrase ) return null;
        // Editorial exact phrase only, not synonyms, search intent, density scoring or language-specific stemming.
        return preg_match_all( '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}])/iu', $haystack ) ?: 0;
    }
    private static function normalize_duplicate( $value ) {
        $text=self::text( $value );
        if ( function_exists( 'mb_strtolower' ) ) return mb_strtolower( $text, 'UTF-8' );
        return strtolower( $text );
    }
    private static function count_nodes( $xpath, $query ) {
        $nodes=$xpath->query( $query );
        return $nodes ? $nodes->length : 0;
    }

    /**
     * Analyze only saved static HTML. Do not execute shortcodes or block rendering,
     * visit links, fetch assets or resolve external entities.
     */
    public static function analyze_source( $raw, $site_host, $phrase='' ) {
        if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_SOURCE_BYTES || ! preg_match( '//u', $raw ) )
            return array( 'status'=>'not_measured', 'reason'=>'Saved source too large or invalid UTF-8.' );
        if ( ! class_exists( 'DOMDocument' ) || ! class_exists( 'DOMXPath' ) )
            return array( 'status'=>'not_measured', 'reason'=>'DOM parser is unavailable on this PHP installation.' );
        if ( '' === trim( $raw ) ) return array( 'status'=>'not_measured', 'reason'=>'No stored content source; template-generated content was not assessed.' );
        // Never accept a document type or external entity declaration from content.
        if ( preg_match( '/<!\s*(?:DOCTYPE|ENTITY)\b/i', $raw ) )
            return array( 'status'=>'not_measured', 'reason'=>'Stored source declares an unsupported document type/entity.' );
        if (preg_match('/\[(?:\/)?[A-Za-z][A-Za-z0-9_-]*(?:\s[^\]\r\n]*)?\]/',$raw))
            return array('status'=>'not_measured','reason'=>'Stored source contains possible shortcodes; actual content was not rendered.');
        $dom = new DOMDocument();
        $prior = libxml_use_internal_errors( true );
        try {
            $ok = $dom->loadHTML( '<html><head><meta charset="UTF-8"></head><body>' . $raw . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
        } finally { libxml_clear_errors(); libxml_use_internal_errors( $prior ); }
        if ( ! $ok ) return array( 'status'=>'not_measured', 'reason'=>'Saved source could not be parsed.' );
        $xpath=new DOMXPath( $dom );
        $body=$xpath->query( '//body' )->item(0);
        if (!$body) return array( 'status'=>'not_measured', 'reason'=>'Saved body could not be isolated.' );
        foreach ( $xpath->query( '//body//script|//body//style|//body//template|//body//noscript|//body//textarea|//body//iframe|//body//svg' ) as $node ) {
            if ( $node->parentNode ) $node->parentNode->removeChild( $node );
        }
        // DOM textContent joins block nodes without spaces. Insert text boundaries for counts only.
        $block_nodes=$xpath->query('//body//p|//body//div|//body//li|//body//br|//body//h1|//body//h2|//body//h3|//body//h4|//body//h5|//body//h6|//body//td|//body//section|//body//article');
        foreach($block_nodes as $node) {
            if(!$node->parentNode) continue;
            $parent=$node->parentNode; $parent->insertBefore($dom->createTextNode(' '),$node);
            $parent->insertBefore($dom->createTextNode(' '),$node->nextSibling);
        }
        $visible=self::text( $body->textContent );
        $paragraphs=$xpath->query('//body//p');
        $long_paragraphs=0;
        foreach($paragraphs as $p) if(self::words(self::text($p->textContent))>150) ++$long_paragraphs;
        $sentences=array_filter(preg_split('/[.!?]+(?:\s+|$)/u',$visible) ?: array(),static function($s){return self::words($s)>0;});
        $long_sentences=0;
        foreach($sentences as $sentence) if(self::words($sentence)>20) ++$long_sentences;
        $headings=array();
        for($n=1;$n<=6;++$n) $headings['h'.$n]=self::count_nodes($xpath,'//body//h'.$n);
        $images=0; $missing_alt=0; $empty_alt=0; $described=0;
        foreach($xpath->query('//body//img') as $img) {
            ++$images;
            if(!$img->hasAttribute('alt')) ++$missing_alt;
            elseif(''===trim($img->getAttribute('alt'))) ++$empty_alt;
            else ++$described;
        }
        $internal=0;$outbound=0;
        $site_host=strtolower((string)$site_host);
        foreach($xpath->query('//body//a[@href]') as $a) {
            $href=trim($a->getAttribute('href'));
            if(''===$href || '#'===$href[0] || '?'===$href[0]) continue;
            $parts=wp_parse_url($href);
            if(!is_array($parts) || (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']),array('http','https'),true))
                || isset($parts['user']) || isset($parts['pass'])) continue;
            if(isset($parts['host'])) { if(strtolower($parts['host'])===$site_host) ++$internal; else ++$outbound; }
            elseif(!isset($parts['scheme']) && !empty($parts['path'])) ++$internal;
        }
        $heading_text=array();
        foreach($xpath->query('//body//h1|//body//h2|//body//h3|//body//h4|//body//h5|//body//h6') as $h) $heading_text[]=$h->textContent;
        return array('status'=>'measured','reason'=>'Saved HTML only; no templates, CSS visibility, scripts or dynamic block/shortcode rendering.',
            'words'=>self::words($visible),'paragraphs'=>$paragraphs->length,'paragraphs_over_150'=>$long_paragraphs,
            'sentences_approx'=>count($sentences),'sentences_over_20_approx'=>$long_sentences,'headings'=>$headings,
            'images'=>$images,'alt_missing'=>$missing_alt,'alt_empty'=>$empty_alt,'alt_nonempty'=>$described,
            'internal_links'=>$internal,'outbound_links'=>$outbound,'focus_in_content'=>self::phrase_mentions($visible,$phrase),
            'focus_in_headings'=>self::phrase_mentions(implode(' ',$heading_text),$phrase));
    }

    private static function post_row( $post ) {
        $id=(int)$post->ID;
        $saved_title=SparkSprint_SEO::text_value(get_post_meta($id,SparkSprint_SEO::TITLE,true),120);
        $title=''!==$saved_title ? $saved_title : SparkSprint_SEO::text_value($post->post_title,320);
        $saved_desc=SparkSprint_SEO::text_value(get_post_meta($id,SparkSprint_SEO::DESCRIPTION,true));
        $description=''!==$saved_desc ? $saved_desc : SparkSprint_SEO::text_value($post->post_excerpt);
        $focus=SparkSprint_SEO::text_value(get_post_meta($id,SparkSprint_SEO::FOCUS,true),160);
        $elementor_data=get_post_meta($id,'_elementor_data',true);
        $builder='builder'===get_post_meta($id,'_elementor_edit_mode',true) || !empty($elementor_data);
        // A named Shop/blog archive is generated by the theme/commerce provider, not by its saved page source.
        $archive=(int)get_option('page_for_posts',0)===$id || (function_exists('wc_get_page_id') && (int)wc_get_page_id('shop')===$id);
        $source=($builder || $archive)
            ? array('status'=>'not_measured','reason'=>$builder ? 'Elementor page builder: rendered content not measured here.' : 'Generated archive: rendered content not measured here.')
            : self::analyze_source($post->post_content,wp_parse_url(home_url('/'),PHP_URL_HOST),$focus);
        $image=SparkSprint_SEO::clean_url(get_post_meta($id,SparkSprint_SEO::SOCIAL_IMAGE,true));
        $has_image=''!==$image || (int)get_post_thumbnail_id($id)>0;
        $canonical=SparkSprint_SEO::clean_url(get_post_meta($id,SparkSprint_SEO::CANONICAL,true));
        return array('id'=>$id,'url'=>get_permalink($id) ?: '', 'post_title'=>SparkSprint_SEO::text_value($post->post_title,320),
            'modified_utc'=>(string)$post->post_modified_gmt,'title'=>$title,'title_source'=>''!==$saved_title ? 'Manual SparkSprint title' : 'Stored WordPress title (not rendered title)',
            'title_characters'=>self::characters($title),'description'=>$description,'description_source'=>''!==$saved_desc ? 'Manual SparkSprint description' : (''!==$description?'Stored explicit excerpt':'Missing'),
            'description_characters'=>self::characters($description),'focus_phrase'=>$focus,'focus_title_mentions'=>self::phrase_mentions($title,$focus),
            'focus_description_mentions'=>self::phrase_mentions($description,$focus),'focus_slug_mentions'=>self::phrase_mentions(str_replace('-',' ',rawurldecode((string)$post->post_name)),$focus),
            'canonical_mode'=>''!==$canonical?'Configured override':'WordPress default (not rendered)','social_image_available'=>$has_image,'source'=>$source);
    }

    /** Read-only, bounded administrator snapshot. Values concern saved content, not live crawler output. */
    public static function capture( $type='page' ) {
        if(!current_user_can('manage_options')) return array();
        if(!is_string($type)||!in_array($type,array('page','post','product'),true)||!post_type_exists($type)) return array();
        $args=array('post_type'=>$type,'post_status'=>'publish','has_password'=>false,'numberposts'=>self::LIMIT+1,'orderby'=>'ID','order'=>'ASC','suppress_filters'=>true);
        if('page'===$type) $args['post__not_in']=SparkSprint_SEO::excluded_page_ids();
        $posts=get_posts($args);
        $rows=array();
        foreach(array_slice($posts,0,self::LIMIT) as $post) {
            if(!SparkSprint_SEO::bulk_eligible_page($post)||!current_user_can('edit_post',$post->ID)) continue;
            $rows[]=self::post_row($post);
        }
        $settings=SparkSprint_SEO::sanitize_settings(get_option(SparkSprint_SEO::SETTINGS,array()));
        return array('format'=>self::FORMAT,'captured_utc'=>gmdate('c'),'scope'=>$type,'limit'=>self::LIMIT,
            'capped'=>count($posts)>self::LIMIT,'blog_public'=>(string)get_option('blog_public','1')!=='0',
            'competing_seo'=>SparkSprint_SEO::competing_seo(),
            'schema_configured'=>!empty(SparkSprint_SEO::local_business_schema($settings)),
            'clean_sitemap_configured'=>!empty($settings['clean_sitemap']),
            'author_sitemap_exclusion_configured'=>!empty($settings['hide_author_sitemap']),'rows'=>$rows,
            'external_status'=>'not_measured','source'=>'Saved WordPress records; not rendered HTML or third-party scores.');
    }

    private static function duplicates( $rows, $field ) {
        $counts=array();
        foreach($rows as $row) {
            $key=self::normalize_duplicate($row[$field] ?? '');
            if(''!==$key) $counts[$key]=($counts[$key] ?? 0)+1;
        }
        $groups=0;$affected=0;
        foreach($counts as $n) if($n>1) {++$groups;$affected+=$n;}
        return array($groups,$affected);
    }
    private static function result( $category,$check,$status,$evidence,$action,$reference ) {
        return array($category,$check,$status,$evidence,$action,$reference);
    }

    /** Plain scalar rows shared by SEO snapshots and the Website Manager's HTML/PDF/history. */
    public static function rows_from_snapshot( $snapshot ) {
        $out=array(array('Category','Check','Status','Evidence','Next action','Reference'));
        $rows=$snapshot['rows'] ?? array();
        $n=count($rows);
        $scope=(string)($snapshot['scope'] ?? '');
        $cap=!empty($snapshot['capped'])?' Sample capped at '.self::LIMIT.'.':'';
        $captured=(string)($snapshot['captured_utc'] ?? 'Not captured');
        $out[]=self::result('Coverage','Saved content sample',$n>0?'Passed':'Not Connected',"$n eligible published $scope records inspected at $captured UTC.$cap",'Compare only the same scope and coverage. Rendered URLs require a separate test.',self::GOOGLE_SEO);
        $out[]=self::result('Indexing configuration','WordPress visibility setting',!empty($snapshot['blog_public'])?'Passed':'Warning',
            !empty($snapshot['blog_public'])?'WordPress does not discourage indexing. This does not prove crawl or index status.':'WordPress discourages search indexing; no external index status measured.',
            'Verify live robots directives and URL Inspection. Never automatically change private-site settings.',self::GOOGLE_SEO);
        $out[]=self::result('Indexing configuration','Native sitemap settings','Passed',
            (!empty($snapshot['clean_sitemap_configured'])?'Utility/password exclusion enabled.':'Utility/password exclusion not enabled.').' '.
            (!empty($snapshot['author_sitemap_exclusion_configured'])?'Author exclusion enabled.':'Author exclusion not enabled.'). ' Generated XML and submitted sitemap status not measured.',
            'Use Website Manager and Search Console to validate the actual sitemap; settings are not indexing evidence.',self::GOOGLE_SEO);
        $out[]=self::result('Structured data','Optional homepage schema configuration',!empty($snapshot['schema_configured'])?'Passed':'Not Connected',
            !empty($snapshot['schema_configured'])?'Saved owner-confirmed business schema is configured. Rendered/eligible rich results not measured.':'No enabled owner-confirmed business schema found; no schema output assumed.',
            'Only use accurate details; never invent an office address. Inspect rendered structured data and Rich Results Test.',self::GOOGLE_SCHEMA);
        $out[]=self::result('Metadata','Active SEO provider conflict',!empty($snapshot['competing_seo'])?'Warning':'Passed',
            !empty($snapshot['competing_seo'])?'Competing SEO plugin detected; saved SparkSprint metadata may not render.':'No known competing SEO plugin detected by existing checks; rendered metadata still unverified.',
            'Inspect live source before changing provider settings.',self::GOOGLE_SEO);
        if($n>0) {
            $titles=0;$descs=0;$social=0;$focus=0;$focus_title=0;$focus_desc=0;$focus_slug=0;$manual=0;$canon=0;
            $source_rows=array();
            foreach($rows as $row) {
                if(''!==$row['title']) ++$titles;
                if(''!==$row['description']) ++$descs;
                if(!empty($row['social_image_available'])) ++$social;
                if('Manual SparkSprint title'===$row['title_source']) ++$manual;
                if('Configured override'===$row['canonical_mode']) ++$canon;
                if(''!==$row['focus_phrase']) {++$focus;if($row['focus_title_mentions']>0)++$focus_title;if($row['focus_description_mentions']>0)++$focus_desc;if($row['focus_slug_mentions']>0)++$focus_slug;}
                if(($row['source']['status'] ?? '')==='measured') $source_rows[]=$row;
            }
            $out[]=self::result('Metadata','Saved title available',$titles===$n?'Passed':'Warning',"$titles / $n records have a nonempty saved title candidate ($manual manual SparkSprint titles); actual rendered title/pixel width not measured.",'Write accurate unique titles; inspect rendered title and Google snippets.',self::GOOGLE_SEO);
            $out[]=self::result('Metadata','Saved description available',$descs===$n?'Passed':'Warning',"$descs / $n records have a saved description or explicit excerpt.",'Provide concise unique descriptions; Search may choose a different snippet.',self::GOOGLE_SEO);
            foreach(array('title'=>'Titles','description'=>'Descriptions') as $key=>$label) {
                $d=self::duplicates($rows,$key);
                $out[]=self::result('Metadata','Repeated saved '.$key,$n<2?'Not Connected':($d[0]?'Warning':'Passed'),
                    "$d[0] exact normalized duplicate groups; $d[1] affected records in this sample (empty values excluded).",
                    'Review duplicate text in its actual content context; do not automatically rewrite.',self::GOOGLE_SEO);
            }
            $out[]=self::result('Metadata','Social image candidate',$social===$n?'Passed':'Warning',"$social / $n have configured image URL or featured image; image retrieval and rendered social cards not measured.",'Review licensed images and verify real sharing previews.',self::RANK_MATH_AUDIT);
            $out[]=self::result('Metadata','Canonical configuration inventory','Passed',"$canon manual overrides; ".($n-$canon)." use the default. Rendered canonical and search-selected canonical not measured.",'Verify canonical consistency on live pages and URL Inspection.',self::GOOGLE_SEO);
            $out[]=self::result('Editorial focus','Owner-entered focus phrase',$focus===$n?'Passed':'Warning',"$focus / $n have an explicitly entered focus phrase. No phrase is guessed or emitted as meta keywords.",'Use a relevant natural topic only where useful; focus phrases are editorial guidance.',self::YOAST);
            $out[]=self::result('Editorial focus','Literal focus phrase match',$focus===0?'Not Connected':(($focus_title===$focus&&$focus_desc===$focus)?'Passed':'Warning'),
                $focus ? "$focus_title / $focus saved titles, $focus_desc / $focus saved descriptions and $focus_slug / $focus stored slugs contain the exact phrase. No synonym or keyword-density score." : 'No focus phrase configured; no match assessed.',
                'Review natural wording; never stuff keywords or change established URLs merely to satisfy a check.',self::RANK_MATH);
            $m=count($source_rows);
            $out[]=self::result('Stored HTML','Source analysis coverage',$m===0?'Not Connected':($m===$n?'Passed':'Warning'),"$m / $n stored content sources analyzed; ".($n-$m)." unavailable (builder/archives, missing/invalid source or missing parser).",'Use Website Manager/rendered-page audits for excluded or dynamic content.',self::LIGHTHOUSE);
            if($m>0) {
                $totals=array_fill_keys(array('words','paragraphs','paragraphs_over_150','sentences_approx','sentences_over_20_approx','images','alt_missing','alt_empty','internal_links','outbound_links'),0);
                $with_links=0;$h1=0;$other_headings=0;$focused_source=0;$focus_content=0;$focus_headings=0;
                foreach($source_rows as $row) {
                    $s=$row['source'];
                    foreach($totals as $key=>$v) $totals[$key]+=$s[$key];
                    if($s['internal_links']>0)++$with_links;
                    $h1+=$s['headings']['h1'];
                    for($h=2;$h<=6;++$h) $other_headings+=$s['headings']['h'.$h];
                    if(''!==$row['focus_phrase']) {++$focused_source;if($s['focus_in_content']>0)++$focus_content;if($s['focus_in_headings']>0)++$focus_headings;}
                }
                $out[]=self::result('Stored HTML','Heading inventory','Passed',"$h1 H1 and $other_headings H2–H6 elements in $m saved sources (not complete page headings).",'Review heading hierarchy and the actual rendered main heading. No fixed heading count imposed.',self::GOOGLE_SEO);
                $out[]=self::result('Stored HTML','Image alt attributes',$totals['images']===0?'Not Connected':($totals['alt_missing']>0?'Warning':'Passed'),
                    $totals['images'].' stored image elements; '.$totals['alt_missing'].' omit alt; '.$totals['alt_empty'].' have an explicit empty alt (may be decorative).',
                    'Check context; descriptive text for meaningful images, empty alt for decorative images. Never auto-fill from keywords.',self::W3C);
                $out[]=self::result('Stored HTML','Link inventory',$with_links===$m?'Passed':'Warning',"$with_links / $m stored sources contain internal links; ".$totals['internal_links'].' internal and '.$totals['outbound_links'].' outbound HTTP(S) or relative links counted. Destinations not visited.',
                    'Review helpful contextual navigation and verify actual links separately; no mandatory link ratio.',self::GOOGLE_SEO);
                $out[]=self::result('Readability review','Approximate saved-text structure','Passed',$totals['words'].' words across '.$m.' measured sources; '.$totals['paragraphs'].' HTML paragraphs, '.$totals['sentences_approx'].' approximate sentences.',
                    'Review whether each page answers user needs; there is no universal optimal word count.',self::YOAST_READABILITY);
                $out[]=self::result('Readability review','Long text prompts',($totals['paragraphs_over_150']+$totals['sentences_over_20_approx'])?'Warning':'Passed',
                    $totals['paragraphs_over_150'].' stored paragraphs exceed 150 words; '.$totals['sentences_over_20_approx'].' approximate sentences exceed 20 words. Heuristics, not a readability grade.',
                    'Read naturally and simplify where helpful; verify shortcodes, languages and formatting manually.',self::YOAST_READABILITY);
                $out[]=self::result('Editorial focus','Literal phrase in saved content/headings',$focused_source===0?'Not Connected':(($focus_content===$focused_source)?'Passed':'Warning'),
                    "$focus_content / $focused_source focused measured sources contain the phrase; $focus_headings / $focused_source in their stored headings.",
                    'Review topic relevance manually; not a ranking signal or vendor score.',self::YOAST);
            }
        }
        $out[]=self::result('Vendor benchmarks','Rank Math content score and SEO Analyzer','Not Connected','Independent vendor scores have not been measured. Local checks above are not Rank Math tests or scores.','Run the official analyzer separately if authorized; avoid simultaneous conflicting SEO output.',self::RANK_MATH_AUDIT);
        $out[]=self::result('Vendor benchmarks','Yoast SEO and readability analysis','Not Connected','Yoast analysis and traffic-light results not measured. Local counts are limited exact/approximate editorial indicators.','Use the official Yoast assessment if authorized; do not imitate its score.',self::YOAST);
        $out[]=self::result('Vendor benchmarks','Ranking prediction','Not Connected','No ranking probability or third-party score inferred. No magic word count or score guarantees a ranking.','Use original useful content and actual search performance, not a made-up 100/100.',self::GOOGLE_THIRD_PARTY);
        foreach(array('Performance','Accessibility','Best practices','SEO') as $category)
            $out[]=self::result('External browser metrics','Lighthouse '.$category.' (mobile/desktop)','Not Connected',
                'No actual browser Lighthouse run imported into this report; category score unavailable.',
                'Run Lighthouse/PageSpeed for the exact public URL and device; keep dated results, not a local proxy score.',self::LIGHTHOUSE);
        $out[]=self::result('External browser metrics','Lab diagnostic metrics','Not Connected','No real lab FCP, LCP, Total Blocking Time, Speed Index or CLS measured here.',
            'Record actual PageSpeed/Lighthouse sample and environment. Lab category scores ≥ 90 are conventionally good; they do not prove real-user experience.',self::PSI);
        foreach(array('LCP'=>'≤ 2500 ms','INP'=>'≤ 200 ms','CLS'=>'≤ 0.10') as $name=>$threshold)
            $out[]=self::result('External field metrics',$name.' (CrUX 75th percentile)','Not Connected','No field value available. Good reference threshold: '.$threshold.'.',
                'Use actual URL-level or origin-level field data where sufficient; page lab values and HTTP latency are not substitutes.',self::CWV);
        foreach(array('Clicks'=>'Search-result clicks','Impressions'=>'Search-result impressions','CTR'=>'Clicks ÷ impressions (only when impressions > 0)','Average position'=>'Average search-result position','Indexing'=>'Actual URL index/coverage status') as $name=>$definition)
            $out[]=self::result('External search data','Search Console '.$name,'Not Connected','No Search Console dataset supplied to this report. '.$definition.'.',
                'Open the verified Search Console property and document date range, URL/query/device scope (or URL Inspection). Existing Site Kit access elsewhere is not imported here.',self::GSC);
        $out[]=self::result('External advertising','Google Ads Quality Score','Not Connected','No keyword-level Google Ads diagnostic imported. Quality Score is a 1–10 keyword diagnostic, not website SEO score or KPI.',
            'Inspect authorized Ads account keyword diagnostics separately; this plugin does not launch campaigns or imply spend authorization.',self::GOOGLE_ADS_QUALITY);
        return $out;
    }

    /** Admin-only integration API: read-only, current saved-page evidence. */
    public static function report_rows() {
        if(!current_user_can('manage_options')) return array();
        $snapshot=self::capture('page');
        return $snapshot ? self::rows_from_snapshot($snapshot) : array(
            array('Category','Check','Status','Evidence','Next action','Reference'),
            self::result('Coverage','Saved content sample','Not Connected','Local content snapshot unavailable.','Open SEO Benchmarks as an authorized admin.',self::GOOGLE_SEO));
    }

    private static function authorized_post( $action ) {
        if(!current_user_can('manage_options')) wp_die('Permission required.','',array('response'=>403));
        if(($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer($action);
    }
    public static function saved_snapshot() {
        if(!current_user_can('manage_options')) return array();
        $saved=get_option(self::OPTION,array());
        return is_array($saved) && ($saved['format'] ?? null)===self::FORMAT && is_array($saved['rows'] ?? null) && count($saved['rows'])<=self::LIMIT ? $saved : array();
    }
    public static function handle_run() {
        self::authorized_post('sparkseo_benchmark_run');
        $type=isset($_POST['content_type'])&&is_string($_POST['content_type'])?wp_unslash($_POST['content_type']):'';
        $snapshot=self::capture($type);
        if(!$snapshot) wp_die('Choose a valid content type.','',array('response'=>400));
        update_option(self::OPTION,$snapshot,false);
        if(self::saved_snapshot()!==$snapshot) wp_die('Snapshot could not be verified after saving.','',array('response'=>500));
        wp_safe_redirect(admin_url('options-general.php?page='.self::SLUG),303);exit;
    }
    public static function csv_cell( $value ) {
        $value=is_scalar($value)?(string)$value:'';
        // Neutralize spreadsheet formula interpretation for user-controlled text.
        return preg_match('/^[\x00-\x20]*[=+\-@]/',$value) ? "'".$value : $value;
    }
    public static function handle_export() {
        self::authorized_post('sparkseo_benchmark_export');
        $snapshot=self::saved_snapshot();
        $kind=isset($_POST['format'])&&is_string($_POST['format'])?wp_unslash($_POST['format']):'';
        if(!$snapshot||!in_array($kind,array('csv','json'),true)) wp_die('Saved snapshot or export format unavailable.','',array('response'=>400));
        nocache_headers(); send_nosniff_header();
        header('Content-Disposition: attachment; filename="sparksprint-seo-benchmarks.'.$kind.'"');
        if('json'===$kind) {
            header('Content-Type: application/json; charset=UTF-8');
            echo wp_json_encode(array('snapshot'=>$snapshot,'benchmark_rows'=>self::rows_from_snapshot($snapshot)),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/csv; charset=UTF-8');
            $stream=fopen('php://output','w');
            foreach(self::rows_from_snapshot($snapshot) as $row) fputcsv($stream,array_map(array(__CLASS__,'csv_cell'),$row),',','"','');
            fclose($stream);
        }
        exit;
    }

    public static function render_page() {
        if(!current_user_can('manage_options')) return;
        echo '<div class="wrap sparkseo-admin"><header class="sparkseo-header"><h1>SEO benchmarks</h1><p>Measured saved content, not a third-party score or ranking prediction.</p></header>';
        echo '<p><a href="'.esc_url(admin_url('options-general.php?page=sparksprint-seo-pages')).'">Edit content metadata</a> | <a href="'.esc_url(admin_url('options-general.php?page=sparksprint-seo-images')).'">Review image accessibility</a></p>';
        echo '<section class="sparkseo-card"><h2>Capture saved-content evidence</h2><p>Choose one type. Up to 100 eligible published records are measured. Elementor/builders and generated archives are not rendered by this check; no external services are contacted. This replaces the previous local snapshot only.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sparkseo_benchmark_run">';
        wp_nonce_field('sparkseo_benchmark_run');
        echo '<label>Content type <select name="content_type">';
        foreach(array('page'=>'Pages','post'=>'Posts','product'=>'Products') as $value=>$label) if(post_type_exists($value)) printf('<option value="%s">%s</option>',esc_attr($value),esc_html($label));
        echo '</select></label>'; submit_button('Run and save benchmark snapshot'); echo '</form></section>';
        $snapshot=self::saved_snapshot(); $saved=!!$snapshot;
        if(!$saved) $snapshot=self::capture('page');
        echo '<h2>'.esc_html($saved?'Saved benchmark snapshot':'Current read-only page preview (not saved)').'</h2>';
        if(!$snapshot) {echo '<p>No eligible snapshot is available.</p></div>';return;}
        if($saved) {
            foreach(array('csv'=>'Export summary CSV','json'=>'Export full snapshot JSON') as $format=>$label) {
                echo '<form method="post" style="display:inline-block;margin-right:1rem" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sparkseo_benchmark_export"><input type="hidden" name="format" value="'.esc_attr($format).'">';
                wp_nonce_field('sparkseo_benchmark_export');
                echo '<button class="button">'.esc_html($label).'</button></form>';
            }
        }
        echo '<div class="sparkseo-table"><table class="widefat striped"><thead><tr>';
        $report=self::rows_from_snapshot($snapshot);
        foreach(array_shift($report) as $heading) echo '<th scope="col">'.esc_html($heading).'</th>';
        echo '</tr></thead><tbody>';
        foreach($report as $row) {
            echo '<tr>';
            foreach($row as $i=>$value) {
                if($i===5) echo '<td><a href="'.esc_url($value).'" target="_blank" rel="noopener noreferrer">Official guidance</a></td>';
                else echo '<td>'.esc_html($value).'</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div><h2>Per-content evidence</h2><p>Title and description character counts are not pixel widths or required ranking targets. Focus phrase matching is literal. Empty alt may be intentionally decorative.</p>';
        echo '<div class="sparkseo-table"><table class="widefat striped"><thead><tr><th>Page and edit link</th><th>Saved title and description</th><th>Focus phrase matches</th><th>Stored content measurements</th></tr></thead><tbody>';
        foreach($snapshot['rows'] as $row) {
            $url=get_edit_post_link($row['id'],'raw');
            echo '<tr><th scope="row">'.($url?'<a href="'.esc_url($url).'">'.esc_html($row['post_title']).'</a>':esc_html($row['post_title'])).'<br>'.esc_html($row['url']).'</th>';
            printf('<td>%s (%d characters; %s)<br>%s (%d characters; %s)<br>%s</td>',esc_html($row['title']),$row['title_characters'],esc_html($row['title_source']),esc_html($row['description']),$row['description_characters'],esc_html($row['description_source']),esc_html($row['canonical_mode']));
            if(''===$row['focus_phrase']) echo '<td>Not measured: phrase not entered.</td>';
            else printf('<td>%s<br>Title: %d; description: %d; slug: %d.</td>',esc_html($row['focus_phrase']),$row['focus_title_mentions'],$row['focus_description_mentions'],$row['focus_slug_mentions']);
            $s=$row['source'];
            if($s['status']!=='measured') echo '<td>Not measured: '.esc_html($s['reason']).'</td>';
            else printf('<td>%d words; %d paragraphs; %d approximate sentences<br>%d H1; %d H2; %d H3<br>%d images; %d missing alt; %d empty alt<br>%d internal; %d outbound links</td>',
                $s['words'],$s['paragraphs'],$s['sentences_approx'],$s['headings']['h1'],$s['headings']['h2'],$s['headings']['h3'],$s['images'],$s['alt_missing'],$s['alt_empty'],$s['internal_links'],$s['outbound_links']);
            echo '</tr>';
        }
        echo '</tbody></table></div></div>';
    }
}
SparkSprint_SEO_Benchmarks::boot();
