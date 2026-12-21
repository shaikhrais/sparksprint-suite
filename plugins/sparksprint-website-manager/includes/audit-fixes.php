<?php
/** Explicit, conservative SEO remediation for persisted public audit rows. */
defined('ABSPATH') || exit;
final class SparkSprint_Audit_Fixes {
    static function image_candidate($id,$row,$fallback=0) {
        if (!class_exists('SparkSprint_SEO') || SparkSprint_SEO::competing_seo() || ($row['status']??null)!==200 || ($row['seo']['noindex']??true) || ($row['seo']['og_image']??null)!==false) return '';
        $post=get_post($id);
        if (!SparkSprint_SEO::bulk_eligible_page($post) || !current_user_can('edit_post',$id) || !get_option('blog_public') || ($row['url']??'')!==get_permalink($id) || metadata_exists('post',$id,SparkSprint_SEO::SOCIAL_IMAGE)) return '';
        if (in_array($post->post_name,array('sample-page','strategy-2'),true)) return '';
        $attachment=(int)get_post_thumbnail_id($id) ?: (int)$fallback;
        if (!$attachment || !wp_attachment_is_image($attachment)) return '';
        $url=wp_get_attachment_image_url($attachment,'full');
        return is_string($url)&&SparkSprint_Website_Manager::safe_url($url,home_url('/'))?$url:'';
    }
    static function metadata_action($id,$row,$issue) {
        if (($row['status']??null)!==200 || !current_user_can('edit_post',$id)) return array('Review status',admin_url('tools.php?page=sparksprint-website-performance'));
        if (strpos($issue,'alt attribute')!==false) return array('Review images',admin_url('options-general.php?page=sparksprint-seo-images'));
        if (strpos($issue,'Expected tag')===0) return array('Verify tag','https://tagassistant.google.com/');
        if (strpos($issue,'Server fetch')===0 || strpos($issue,'HTML may be')===0) return array('Review performance',admin_url('tools.php?page=sparksprint-website-performance'));
        if (strpos($issue,'JSON-LD')!==false) return array('Review schema',admin_url('options-general.php?page=sparksprint-seo'));
        if (strpos($issue,'heading structure')!==false || strpos($issue,'links without')!==false || strpos($issue,'HTML language')!==false || strpos($issue,'viewport')!==false) return array('Review page',get_edit_post_link($id,'raw'));
        return array('Review / fix metadata',get_edit_post_link($id,'raw'));
    }
    static function apply($rows,$id,$fallback) {
        $result=array('changed'=>0,'skipped'=>0);
        if (!current_user_can('manage_options')) return $result;
        foreach ((array)$rows as $key=>$row) {
            $key=(int)$key;
            if ($id && $key!==$id) continue;
            $url=self::image_candidate($key,$row,$fallback);
            if (!$url) {++$result['skipped'];continue;}
            // Add-only: never replace an existing metadata value.
            if (add_post_meta($key,SparkSprint_SEO::SOCIAL_IMAGE,wp_slash($url),true) && get_post_meta($key,SparkSprint_SEO::SOCIAL_IMAGE,true)===$url) ++$result['changed'];
            else ++$result['skipped'];
        }
        return $result;
    }
    static function render($rows) {
        if (!current_user_can('manage_options')) return;
        echo '<h3>Audit fix center</h3><p>Fix All adds missing social preview images only from existing featured images or a default Media Library image you select. It never overwrites a saved image, changes layout, deletes pages or alters indexing. Other findings have review links. Use Run remaining pages to verify changes.</p>';
        echo '<form id="ss-audit-fix-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_fix">';
        wp_nonce_field('ss_website_fix');
        echo '<label for="ss-fix-image">Optional approved default image attachment ID</label> <input id="ss-fix-image" name="fallback" type="number" min="1" step="1"> <a href="'.esc_url(admin_url('upload.php')).'">Media Library</a> ';
        echo '<button class="button button-primary" name="target" value="0">Fix All safe recommendations</button></form>';
    }
    static function finding($id,$row,$issue) {
        $label=self::metadata_action($id,$row,$issue);
        echo '<li>'.esc_html($issue).' ';
        if ($issue==='Open Graph image not detected' && class_exists('SparkSprint_SEO') && ($row['seo']['noindex']??true)===false && current_user_can('edit_post',$id)) {
            echo '<button form="ss-audit-fix-form" class="button button-small" name="target" value="'.esc_attr($id).'">Fix image</button> ';
        }
        if (is_string($label[1])&&$label[1]!=='') echo '<a class="button button-small" href="'.esc_url($label[1]).'">'.esc_html($label[0]).'</a>';
        echo '</li>';
    }
}
