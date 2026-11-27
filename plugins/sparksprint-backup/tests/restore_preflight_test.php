<?php
// Standalone synthetic fixture tests. Run with PHP 8 and the ZIP extension; no WordPress or site data.
define('ABSPATH', __DIR__ . '/');
class SparkSprint_Backup { const MAX_BYTES = 2147483648; const MAX_FILES = 100000; const MAX_ROWS = 500000; }
require dirname(__DIR__) . '/restore-preflight.php';
if (!class_exists('ZipArchive') || !defined('ZipArchive::EM_AES_256')) { fwrite(STDERR, "SKIP: PHP ZIP AES-256 unavailable\n"); exit(77); }
$password = 'synthetic-password-not-for-production';
$dir = sys_get_temp_dir() . '/ss-test-' . bin2hex(random_bytes(12));
mkdir($dir, 0700);
function make_fixture($path, $password, $mode) {
    $z = new ZipArchive();
    if ($z->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true || !$z->setPassword($password)) throw new RuntimeException('Cannot open synthetic fixture');
    $sql = "-- SparkSprint database export; restore only to an empty isolated database.\nSET FOREIGN_KEY_CHECKS=0;\nCREATE TABLE `synthetic_posts` (`id` int);\nINSERT INTO `synthetic_posts` (`id`) VALUES (X'31');\nSET FOREIGN_KEY_CHECKS=1;\n";
    if ($mode === 'sql-truncated') $sql = substr($sql, 0, 100);
    $assets = array('wp-content/uploads/test.txt' => 'synthetic test content');
    if ($mode === 'unlisted') $assets['unexpected.txt'] = 'unexpected';
    if ($mode === 'symlink') $assets['wp-content/uploads/link.txt'] = 'test.txt';
    if ($mode === 'duplicate-case') $assets['wp-content/uploads/TEST.txt'] = 'case collision';
    if ($mode === 'missing-inventory') $inventory = null;
    else $inventory = json_encode(array('created_utc' => '2026-01-01T00:00:00Z','wordpress_version' => '7.1.5','plugins' => array(),'themes' => array(),'excluded' => array(),'table_count' => 1,'content_files' => $mode === 'wrong-count' ? 42 : count($assets)));
    $entries = array('database.sql' => $sql) + $assets;
    if ($inventory !== null) $entries['inventory.json'] = $inventory;
    foreach ($entries as $name => $data) {
        if (!$z->addFromString($name, $data)) throw new RuntimeException('Cannot write fixture entry');
        if ($mode !== 'unencrypted' || $name !== 'database.sql') {
            if (!$z->setEncryptionName($name, ZipArchive::EM_AES_256)) throw new RuntimeException('Cannot encrypt fixture entry');
        }
        if ($mode === 'symlink' && $name === 'wp-content/uploads/link.txt' && !$z->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0120777 << 16)) throw new RuntimeException('Cannot create metadata fixture');
    }
    if (!$z->close()) throw new RuntimeException('Cannot close fixture');
}
$passed = 0;
try {
    foreach (array('valid','wrong-password','wrong-count','unencrypted','unlisted','symlink','duplicate-case','missing-inventory','sql-truncated') as $mode) {
        $path = $dir . '/' . $mode . '.zip';
        make_fixture($path, $password, $mode);
        $result = null;
        try { $result = SparkSprint_Restore_Preflight::inspect($path, $mode === 'wrong-password' ? 'wrong-synthetic-password' : $password); }
        catch (RuntimeException $e) {}
        if ($mode === 'valid' ? (!$result || $result['files_verified'] !== 1 || $result['tables_claimed'] !== 1) : $result !== null) throw new RuntimeException('Unexpected test result: ' . $mode);
        echo "PASS: {$mode}\n";
        ++$passed;
    }
    foreach (array('database.sql','inventory.json','wp-content/plugins/name.php','wp-content/uploads/hello.txt') as $name) {
        if (!SparkSprint_Restore_Preflight::valid_name($name)) throw new RuntimeException('Known safe path rejected');
        ++$passed;
    }
    // Defensive unit tests exercise rejection directly; no files are extracted.
    foreach (array('nested/database.sql','wp-content/','wp-content//name','wp-content/./name','wp-content/archive.','wp-content/NUL','wp-content/file:name','outside.txt') as $name) {
        if (SparkSprint_Restore_Preflight::valid_name($name)) throw new RuntimeException('Unsafe path accepted');
        ++$passed;
    }
    echo "Passed {$passed} synthetic checks. No database or files restored.\n";
} finally {
    foreach (glob($dir . '/*.zip') as $path) unlink($path);
    rmdir($dir);
}
