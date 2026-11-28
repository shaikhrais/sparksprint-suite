<?php
/** Real WordPress smoke; synthetic data only on isolated local CI. */
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local' ||
    wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'localhost.invalid' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL !== true || !current_user_can('manage_options')) {
    throw new RuntimeException('Run only on isolated local WordPress synthetic CI.');
}
(static function () {
    $assertions=0;
    $check=static function($ok,$message) use (&$assertions) {
        if (!$ok) throw new RuntimeException('FAIL: '.$message);
        ++$assertions;
    };

    $check(SparkSprint_SEO::clean_url('https://example.invalid/page')==='https://example.invalid/page','canonical URL validation');
    $check(SparkSprint_SEO::clean_url('https://example.invalid/page#section')==='' && SparkSprint_SEO::clean_url('ftp://example.invalid')==='','invalid canonical rejected');
    $check(SparkSprint_SEO::local_business_schema(array('enabled'=>'1','confirmed'=>'0','name'=>'Synthetic business'))===array(),'schema requires owner confirmation');
    $schema=SparkSprint_SEO::local_business_schema(array('enabled'=>'1','confirmed'=>'1','name'=>'Synthetic business','url'=>'https://example.invalid','street'=>'Synthetic street'));
    $check($schema['name']==='Synthetic business' && !isset($schema['address']),'partial address not published');
    $old_post=$_POST; $id=0;
    try {
        $_POST=array();
        $id=wp_insert_post(array('post_type'=>'page','post_status'=>'draft','post_title'=>'Synthetic SEO draft'),true);
        $check(!is_wp_error($id) && $id,'private synthetic draft created');
        $_POST=wp_slash(array('sparkseo_nonce'=>wp_create_nonce('sparkseo_save_'.$id),'sparkseo_title'=>'Synthetic title','sparkseo_social_image'=>'https://example.invalid/preview.png','sparkseo_description'=>'Synthetic description','sparkseo_canonical'=>'https://example.invalid/canonical'));
        SparkSprint_SEO::save_meta($id,get_post($id));
        $check(get_post_meta($id,SparkSprint_SEO::DESCRIPTION,true)==='Synthetic description','description persisted');
        $check(get_post_meta($id,SparkSprint_SEO::TITLE,true)==='Synthetic title','search title persisted independently');
        $check(get_post_meta($id,SparkSprint_SEO::SOCIAL_IMAGE,true)==='https://example.invalid/preview.png','social image persisted');
        $check(get_post($id)->post_title==='Synthetic SEO draft','post title unchanged');
        $asset=0;
        $upload=wp_upload_bits('ss-seo-synthetic.png',null,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jJo8AAAAASUVORK5CYII='));
        $check(empty($upload['error']) && is_file($upload['file']),'synthetic image uploaded in disposable WordPress');
        try {
            $asset=wp_insert_attachment(array('post_title'=>'Synthetic image','post_mime_type'=>'image/png','post_status'=>'inherit'),$upload['file'],0,true);
            $check(!is_wp_error($asset) && $asset,'synthetic image attachment created');
            $check(SparkSprint_SEO::alt_review_eligible(get_post($asset)) && !SparkSprint_SEO::alt_review_eligible(get_post($id)),'image review only accepts image attachments');
            $alt=array('apply'=>'1','hash'=>SparkSprint_SEO::alt_review_hash($asset),'alt'=>'Synthetic illustration','review'=>'informative');
            $unchecked=$alt; unset($unchecked['apply']);
            $check(SparkSprint_SEO::save_alt_rows(array($asset=>$unchecked))===array('saved'=>0,'skipped'=>0),'unchecked image unchanged');
            $bad=$alt; $bad['alt']='';
            $check(SparkSprint_SEO::save_alt_rows(array($asset=>$bad))===array('saved'=>0,'skipped'=>1),'informative image requires text');
            $check(SparkSprint_SEO::save_alt_rows(array($asset=>$alt))===array('saved'=>1,'skipped'=>0),'informative image review persisted');
            $check(SparkSprint_SEO::alt_review_snapshot($asset)===array('alt'=>'Synthetic illustration','review'=>'informative'),'native WP alt and review read back');
            $check(SparkSprint_SEO::save_alt_rows(array($asset=>$alt))===array('saved'=>0,'skipped'=>1),'stale image review rejected');
            $alt['hash']=SparkSprint_SEO::alt_review_hash($asset); $alt['review']='decorative';
            $check(SparkSprint_SEO::save_alt_rows(array($asset=>$alt))===array('saved'=>0,'skipped'=>1),'decorative with nonempty text rejected');
            $alt['alt']='';
            $check(SparkSprint_SEO::save_alt_rows(array($asset=>$alt))===array('saved'=>1,'skipped'=>0),'explicit decorative empty alt saved');
            $check(SparkSprint_SEO::alt_review_snapshot($asset)===array('alt'=>'','review'=>'decorative'),'decorative decision persists without forced text');
            update_post_meta($asset,'_wp_attachment_image_alt','Edited outside plugin');
            $check(SparkSprint_SEO::alt_review_snapshot($asset)===array('alt'=>'Edited outside plugin','review'=>''),'external alt change requires fresh review');
            ob_start(); SparkSprint_SEO::render_alt_page(); $html=ob_get_clean();
            $check(strpos($html,'Image accessibility review')!==false && strpos($html,'sparkseo_alt_nonce')!==false && strpos($html,'Synthetic image')!==false,'image admin HTML contains editable fixture');
        } finally {
            if($asset && !is_wp_error($asset)) wp_delete_attachment($asset,true);
            if(is_file($upload['file'])) unlink($upload['file']);
        }

        $check(get_post_meta($id,SparkSprint_SEO::CANONICAL,true)==='https://example.invalid/canonical','canonical metadata persisted');
        $_POST['sparkseo_canonical']='https://example.invalid/#fragment';
        $_POST['sparkseo_social_image']='javascript:alert(1)';
        SparkSprint_SEO::save_meta($id,get_post($id));
        $check(get_post_meta($id,SparkSprint_SEO::CANONICAL,true)==='https://example.invalid/canonical','invalid change preserves prior canonical');
        $check(get_post_meta($id,SparkSprint_SEO::SOCIAL_IMAGE,true)==='https://example.invalid/preview.png','invalid image preserves previous value');
        $_POST['sparkseo_nonce']='invalid';
        $_POST['sparkseo_description']='Should not save';
        SparkSprint_SEO::save_meta($id,get_post($id));
        $check(get_post_meta($id,SparkSprint_SEO::DESCRIPTION,true)==='Synthetic description','invalid nonce leaves metadata unchanged');
        $row=array('apply'=>'1','hash'=>SparkSprint_SEO::metadata_hash($id),'title'=>'Bulk title','description'=>'Bulk description','image'=>'https://example.invalid/new.png');
        $check(SparkSprint_SEO::save_bulk_rows(array($id=>$row))===array('saved'=>0,'skipped'=>1),'bulk excludes draft');
        $_POST=array();
        wp_update_post(array('ID'=>$id,'post_status'=>'publish'));
        $unchecked=$row; unset($unchecked['apply']);
        $check(SparkSprint_SEO::save_bulk_rows(array($id=>$unchecked))===array('saved'=>0,'skipped'=>0),'unchecked row preserved');
        $check(get_post_meta($id,SparkSprint_SEO::TITLE,true)==='Synthetic title','unchecked value unchanged');
        $bad_image=$row; $bad_image['image']='javascript:alert(1)';
        $check(SparkSprint_SEO::save_bulk_rows(array($id=>$bad_image))===array('saved'=>0,'skipped'=>1),'invalid image rejects full bulk row');
        $check(SparkSprint_SEO::save_bulk_rows(array($id=>$row))===array('saved'=>1,'skipped'=>0),'selected valid row saved');
        $check(get_post_meta($id,SparkSprint_SEO::TITLE,true)==='Bulk title' && get_post_meta($id,SparkSprint_SEO::DESCRIPTION,true)==='Bulk description' && get_post_meta($id,SparkSprint_SEO::SOCIAL_IMAGE,true)==='https://example.invalid/new.png','bulk metadata persisted');
        $check(SparkSprint_SEO::save_bulk_rows(array($id=>$row))===array('saved'=>0,'skipped'=>1),'stale bulk row rejected');
        $check(get_post_meta($id,SparkSprint_SEO::CANONICAL,true)==='https://example.invalid/canonical','bulk leaves canonical unchanged');
        $row['hash']=SparkSprint_SEO::metadata_hash($id); $row['image']='';
        $check(SparkSprint_SEO::save_bulk_rows(array($id=>$row))===array('saved'=>1,'skipped'=>0) && get_post_meta($id,SparkSprint_SEO::SOCIAL_IMAGE,true)==='','explicit selected blank clears image override');
        $prior=get_option(SparkSprint_SEO::SETTINGS,false);$prior_public=get_option('blog_public');
        $utility=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Synthetic utility','post_name'=>'ssstage'));
        try {
            update_option(SparkSprint_SEO::SETTINGS,array('clean_sitemap'=>1,'hide_author_sitemap'=>1),false);
            $args=SparkSprint_SEO::sitemap_query_args(array('post__not_in'=>array(999999)),'page');
            $check(in_array($utility,$args['post__not_in'],true) && in_array(999999,$args['post__not_in'],true) && $args['has_password']===false,'native sitemap preserves exclusions and excludes utility pages');
            $check(SparkSprint_SEO::sitemap_provider(new stdClass(),'users')===false,'opt-in author sitemap exclusion');
            $check(SparkSprint_SEO::html_sitemap()==='','private test site directory suppressed');
            update_option('blog_public',1);
            $directory=SparkSprint_SEO::html_sitemap();
            $check(strpos($directory,'Synthetic SEO draft')!==false && strpos($directory,'Synthetic utility')===false,'HTML directory includes published public pages only');
        } finally {
            update_option('blog_public',$prior_public);
            if($prior===false)delete_option(SparkSprint_SEO::SETTINGS);else update_option(SparkSprint_SEO::SETTINGS,$prior,false);
            if($utility)wp_delete_post($utility,true);
        }
    } finally {
        $_POST=$old_post;
        if ($id && !is_wp_error($id)) wp_delete_post($id,true);
    }
    echo "seo: ".$assertions." WordPress assertions passed.\n";
})();
