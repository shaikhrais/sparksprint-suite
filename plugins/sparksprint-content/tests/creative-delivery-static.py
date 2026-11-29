"""Structural checks; actual full raster decode and auth are exercised in PHP/WP tests."""
from pathlib import Path
s=(Path(__file__).resolve().parent.parent/'creative-delivery.php').read_text()
required=[
    "'accepted'","SparkSprint_Creative_Handoff::normalize_submission","SparkSprint_Creative_Handoff::source_current",
    "SparkSprint_Content::selected_variant_current","SparkSprint_Content::brand_review_current","SparkSprint_Content::current_customer_id",
    "SparkSprint_Customers::exact_assigned_user","array('sparksprint_customer')","$h['assignee']!==(int)get_current_user_id()",
    "self::source_stamp","request_digest","release_digest","self::hash_data($submission)","self::expected_evidence",
    "imagecreatefromstring($bytes)","imagesx($decoded)","imagesy($decoded)","imagedestroy($decoded)",
    "hash_equals($expected['sha256'],hash('sha256',$bytes))","MAX_PIXELS=4000000","MAX_BYTES=96000","MAX_EDGE=4096",
    "self::verify_all($current,$source)","self::verify_raster($source['variant']['previews']",
    "add_post_meta($id,self::META","update_post_meta($id,self::META","add_option($lock,'locked'",
    "check_admin_referer(self::ACTION.'_'.$id)","check_admin_referer(self::DOWNLOAD.'_'.$id.'_'.$position)",
    "Content-Disposition: attachment","Content-Length: ","private, no-store","X-Content-Type-Options: nosniff",
    "$r['release']['owner']","$r['state']!=='released'","sparksprint_customer_asset_delivery","No raw customer bytes",
]
for v in required:assert v in s,v
for v in ('wp_remote_','wp_mail(','wp_handle_upload(','move_uploaded_file(','file_get_contents(','file_put_contents(','readfile(','shell_exec(','exec(','register_rest_route(','admin_post_nopriv'):
    assert v not in s,v
print(f"Creative delivery: {len(required)+11} source assertions passed; actual GD/WP tests follow.")
