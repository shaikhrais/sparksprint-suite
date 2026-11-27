<?php
// Synthetic, local-only archive fixture; never consults real WordPress files or database.
$dir = sys_get_temp_dir() . '/ss-public-test-' . bin2hex(random_bytes(12));
define('ABSPATH', __DIR__ . '/');
define('WP_CONTENT_DIR', $dir . '/wp-content');
function wp_get_upload_dir() { return array('basedir'=>WP_CONTENT_DIR . '/uploads'); }
require dirname(__DIR__) . '/public-assets.php';
if (!class_exists('ZipArchive') || !function_exists('getimagesizefromstring')) { fwrite(STDERR,"SKIP: PHP ZIP/image support unavailable\n"); exit(77); }
$uploads = WP_CONTENT_DIR . '/uploads';
$curated = $uploads . '/' . SparkSprint_Public_Assets::FOLDER;
mkdir($uploads, 0700, true);
if (SparkSprint_Public_Assets::status()['state'] !== 'missing') throw new RuntimeException('Missing folder state not detected');
if (file_exists($curated)) throw new RuntimeException('Status unexpectedly created a folder');
if (!SparkSprint_Public_Assets::provision()) throw new RuntimeException('Setup did not create folder');
if (!is_dir($curated) || count(scandir($curated)) !== 2) throw new RuntimeException('Setup created unexpected content');
if (SparkSprint_Public_Assets::status() !== array('state'=>'empty','count'=>0)) throw new RuntimeException('Empty folder state not detected');
if (SparkSprint_Public_Assets::provision()) throw new RuntimeException('Setup was not idempotent');
$emptyFailed = false;
try { SparkSprint_Public_Assets::create($dir.'/empty.zip', static function (...$args) {}); } catch (RuntimeException $e) { $emptyFailed = true; }
if (!$emptyFailed || file_exists($dir.'/empty.zip')) throw new RuntimeException('Empty folder unexpectedly produced an archive');
echo "PASS: explicit setup creates only an empty folder, is idempotent, and empty export is blocked\n";
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWQAAAABJRU5ErkJggg==');
file_put_contents($curated . '/sample.png', $png);
file_put_contents($uploads . '/private.png', $png);
file_put_contents($curated . '/private.txt', 'synthetic excluded non-image');
if (SparkSprint_Public_Assets::status() !== array('state'=>'ready','count'=>1)) throw new RuntimeException('Candidate count incorrect');
$archive=$dir.'/public.zip';
$events=array();
try {
    $result = SparkSprint_Public_Assets::create($archive, static function(...$args) use (&$events) { $events[]=$args; });
    if ($result[0] !== null || $result[1] !== null || $result[2] !== 1 || $result[3] !== strlen($png)) throw new RuntimeException('Incorrect public archive counts');
    $zip = new ZipArchive();
    if ($zip->open($archive) !== true) throw new RuntimeException('Cannot open fixture output');
    if ($zip->numFiles !== 2 || $zip->getFromName('public-assets/sample.png') !== $png || $zip->getFromName('READ-ME-PUBLIC-ASSETS-ONLY.txt') === false) throw new RuntimeException('Public archive included unexpected files or omitted notice');
    if ($zip->getFromName('public-assets/private.png') !== false || $zip->getFromName('public-assets/private.txt') !== false || $zip->getFromName('database.sql') !== false) throw new RuntimeException('Private data included');
    $zip->close();
    foreach ($events as $event) if ($event[1] !== null || $event[2] !== null || $event[5] !== null) throw new RuntimeException('Unexpected database counts');
    echo "PASS: only curated public image and notice; no database, private upload or text file\n";
} finally {
    foreach (array($archive,$curated.'/sample.png',$curated.'/private.txt',$uploads.'/private.png') as $f) if (is_file($f)) unlink($f);
    foreach (array($curated,$uploads,WP_CONTENT_DIR,$dir) as $d) rmdir($d);
}
