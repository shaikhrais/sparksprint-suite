from pathlib import Path
p=Path(__file__).resolve().parents[1]
php=(p/'includes/screenshot-pdf.php').read_text()
main=(p/'sparksprint-website-manager.php').read_text()
ui=(p/'assets/screenshot-pdf.js').read_text()
core=(p/'assets/screenshot-pdf-core.js').read_text()
checks={
'Existing plugin module': "require_once __DIR__.'/includes/screenshot-pdf.php'" in main and 'SparkSprint_Screenshot_PDF::boot()' in main,
'Owner capability': "current_user_can('manage_options')" in php and "wp_die('Access denied.'" in php,
'Fixed menu route': "const PAGE='sparksprint-screenshot-pdf'" in php,
'Public published pages only': "'post_type'=>'page','post_status'=>'publish','has_password'=>false" in php and 'public_page_url($url,$home)' in php,
'No arbitrary URL input': 'get_permalink($post)' in php and 'data-kind=' in php and 'type="url"' not in php,
'Private route disclosure': 'human-selected images' in php,
'Privacy acknowledgment': 'id="ss-shot-ack"' in php and 'validateSelection(row)' in ui and '!ack.checked' in ui,
'Explicit capture permission': 'getDisplayMedia({video:true,audio:false})' in ui and ".addEventListener('click',()=>run(row,capture))" in ui,
'Browser support check': 'window.isSecureContext===true' in ui and "typeof navigator.mediaDevices?.getDisplayMedia" in ui,
'All tracks stopped': 'finally {' in ui and 'stream.getTracks().forEach(track=>track.stop())' in ui,
'Local import decoded': 'createImageBitmap(file)' in ui and '20*1024*1024' in ui,
'Bounded captures': 'MAX_IMAGES = 100' in core and 'MAX_BYTES = 64 * 1024 * 1024' in core and 'MAX_DIMENSION = 2400' in core,
'Local PDF genuine bytes': '%PDF-1.4' in core and '/DCTDecode' in core and 'startxref' in core and "type:'application/pdf'" in ui,
'No remote images or persistence': all(x not in ui+core for x in ['fetch(', 'XMLHttpRequest', 'sendBeacon', 'localStorage', 'sessionStorage', 'indexedDB']),
'No server capture or upload handler': all(x not in php for x in ['admin_post_', 'wp_ajax_', 'wp_remote_', 'wp_handle_upload(', 'wp_insert_attachment(']),
'Images released on navigation': "window.addEventListener('pagehide'" in ui and 'URL.revokeObjectURL' in ui,
'No false indexing evidence': 'not independently verified' in php and 'Human-selected, not verified' in core,
'Partial progress explicit': 'Download captured PDF (partial ' in ui,
}
failed=[label for label,ok in checks.items() if not ok]
assert not failed,failed
print(f"Screenshot and PDF: {len(checks)} source checks passed.")
