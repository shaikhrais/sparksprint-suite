"""Static assurance only; actual native WordPress route and browser exports require the CI browser script."""
from pathlib import Path
import re
p=Path(__file__).resolve().parent.parent
controller=(p/'creative-studio.php').read_text()
view=(p/'creative-studio-view.php').read_text()
entry=(p/'sparksprint-content.php').read_text()
checks=[
    ('controller bootstrap',"require_once __DIR__.'/creative-studio.php';" in entry and 'SparkSprint_Content_Studio::boot();' in entry),
    ('private view guard',"!defined('ABSPATH')" in view and 'SparkSprint_Content_Studio::allowed()' in view),
    ('logged-in check',"!is_user_logged_in()" in controller and "current_user_can('read')" in controller),
    ('exact delivery role',"array('sparksprint_delivery_staff')" in controller and "current_user_can('sparksprint_delivery_work')" in controller),
    ('admin role',"current_user_can('manage_options')" in controller),
    ('no public shortcut',"add_shortcode('sparksprint_staff_creative_studio_link'" in controller and "if(!self::allowed()) return ''" in controller),
    ('request type',"!=='GET'" in controller and "self::deny(405" in controller),
    ('forbidden response',"self::deny(403" in controller),
    ('private cache',"DONOTCACHEPAGE" in controller and "private, no-store" in controller),
    ('no connection CSP',"connect-src 'none'" in controller and "default-src 'none'" in controller and "frame-ancestors 'none'" in controller),
    ('no DB or network writes',not re.search(r'\b(?:wp_insert_post|wp_update_post|update_post_meta|update_option|wp_remote_get|wp_remote_post|wp_mail)\s*\(',controller)),
    ('local files only','FileReader()' in view and 'never uploaded' in view),
    ('no server upload form','<form ' not in view and 'connect-src' in view),
    ('named providers',all(f'label="{n}"' in view for n in ('Facebook','Instagram','TikTok','LinkedIn','YouTube','Pinterest','X','Threads'))),
    ('named presets','platformPresets=Object.freeze' in view and "'pin-portrait':[1000,1500]" in view and "'yt-landscape':[1920,1080]" in view and "'x-wide':[1600,900]" in view),
    ('bounded dimensions','w*h<=2073600' in view and 'validDimensions(...value)' in view),
    ('six original templates',len(re.findall(r"\{key:'[^']+',title:'[^']+',type:",view))==6),
    ('actual gallery image',"thumb.toDataURL('image/png')" in view and 'buildGallery()' in view),
    ('local raster checks','blob.type===mime' in view and "saveRaster('image/webp','webp')" in view),
    ('safe local HTML replay','safeEmbeddedJSON' in view and 'scene-data' in view),
    ('webm detection','MediaRecorder.isTypeSupported' in view and 'canvas.captureStream(24)' in view),
    ('no false MP4','MP4/GIF are not generated in this browser editor' in view),
    ('no approval side effects','No server upload, saved draft, client approval or publishing occurs here' in view),
]
for name,ok in checks:assert ok,name
print(f"Creative Studio: {len(checks)}/{len(checks)} source assertions passed; PHP/WordPress/browser pending.")
