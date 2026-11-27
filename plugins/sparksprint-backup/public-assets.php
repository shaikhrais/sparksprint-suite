<?php
/** Deliberately separate, narrowly scoped public image export. Never includes a database or private content. */
defined('ABSPATH') || exit;

final class SparkSprint_Public_Assets {
    const FOLDER = 'sparksprint-public-backup';
    const SETUP_ACTION = 'sparksprint_setup_public_assets';
    const MAX_FILE_BYTES = 8388608;
    const MAX_BYTES = 67108864;
    const MAX_FILES = 1000;

    public static function valid_name($name) {
        // Flat curated folder: no hidden files, directory entries, compound extensions or executable formats.
        return is_string($name) && (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,119}\.(?:jpe?g|png|gif|webp|avif)$/Di', $name);
    }

    private static function matches_image($name, $data) {
        $mime = array('jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','avif'=>'image/avif');
        $type = $mime[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
        $info = @getimagesizefromstring($data);
        return $type !== null && is_array($info) && ($info['mime'] ?? null) === $type;
    }

    private static function expected_folder() {
        // Use the configured uploads base only when its canonical path lies below this WordPress content directory.
        $uploads = wp_get_upload_dir();
        $content = realpath(WP_CONTENT_DIR);
        $base = isset($uploads['basedir']) && is_string($uploads['basedir']) ? realpath($uploads['basedir']) : false;
        if (!$content || !$base || !is_dir($base) || strpos($base, rtrim($content, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0) throw new RuntimeException('Public asset folder unavailable.');
        return $base . DIRECTORY_SEPARATOR . self::FOLDER;
    }

    private static function existing_folder($expected) {
        clearstatcache(true, $expected);
        $root = realpath($expected);
        if (!$root || $root !== $expected || is_link($expected) || !is_dir($root) || !is_readable($root)) throw new RuntimeException('Public asset folder unavailable.');
        return $root;
    }

    // Non-mutating dashboard state. File content is still checked at export time.
    public static function status() {
        try {
            $expected = self::expected_folder();
            clearstatcache(true, $expected);
            if (!file_exists($expected) && !is_link($expected)) return array('state' => is_writable(dirname($expected)) ? 'missing' : 'blocked', 'count' => 0);
            $root = self::existing_folder($expected);
            list($files, $bytes) = self::scan($root);
            return array('state' => count($files) > 0 ? 'ready' : 'empty', 'count' => count($files));
        } catch (Throwable $e) {
            return array('state' => 'blocked', 'count' => 0);
        }
    }

    // One explicit admin request creates only this directory, never the broader upload root or any content.
    public static function provision() {
        $expected = self::expected_folder();
        clearstatcache(true, $expected);
        $created = false;
        if (!file_exists($expected) && !is_link($expected)) {
            if (!is_writable(dirname($expected))) throw new RuntimeException('Public asset folder unavailable.');
            $created = @mkdir($expected, 0700, false);
        }
        self::existing_folder($expected);
        return $created;
    }

    public static function setup_handler() {
        if (!current_user_can('manage_options') || is_multisite()) wp_die('Single-site administrators only.', '', array('response' => 403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response' => 405));
        check_admin_referer(self::SETUP_ACTION);
        if (!is_ssl()) wp_die('HTTPS required.', '', array('response' => 400));
        try {
            $result = self::provision() ? 'created' : 'existing';
        } catch (Throwable $e) {
            $result = 'failed';
        }
        set_transient('ss_public_setup_result_' . get_current_user_id(), $result, MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('tools.php?page=sparksprint-backup'));
        exit;
    }

    private static function scan($root) {
        $names = array(); $files = array(); $bytes = 0; $scanned = 0;
        foreach (new DirectoryIterator($root) as $file) {
            if (++$scanned > 2000) throw new RuntimeException('Public asset limits exceeded.');
            if ($file->isDot() || !self::valid_name($file->getFilename())) continue;
            $name = $file->getFilename();
            $path = $root . DIRECTORY_SEPARATOR . $name;
            if ($file->isLink() || !$file->isFile() || !$file->isReadable() || realpath($path) !== $path || $file->getSize() < 1 || $file->getSize() > self::MAX_FILE_BYTES || isset($names[strtolower($name)])) throw new RuntimeException('Unsafe or unsupported public asset.');
            $stat = @lstat($path);
            if (!$stat || $stat['nlink'] !== 1 || ($stat['mode'] & 0170000) !== 0100000) throw new RuntimeException('Unsafe or unsupported public asset.');
            $size = $file->getSize();
            $bytes += $size;
            $files[] = array($path, $name, $size);
            $names[strtolower($name)] = true;
            if (count($files) > self::MAX_FILES || $bytes > self::MAX_BYTES) throw new RuntimeException('Public asset limits exceeded.');
        }
        return array($files, $bytes);
    }

    public static function create($archive, $report) {
        // The administrator curates this folder independently; normal WordPress uploads are NEVER scanned.
        $root = self::existing_folder(self::expected_folder());
        $report('Counting assets', null, null, 0, null, null, 0);
        list($files, $bytes) = self::scan($root);
        $count = count($files);
        if (!$count) throw new RuntimeException('No curated public images found.');
        $zip = new ZipArchive();
        if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Cannot initialize public assets ZIP.');
        $report('Adding archive entries', null, null, 0, $count, null, $bytes);
        $added = 0;
        try {
            foreach ($files as $item) {
                clearstatcache(true, $item[0]);
                $before = @lstat($item[0]);
                if (!$before || is_link($item[0]) || realpath($item[0]) !== $item[0] || $before['size'] !== $item[2] || $before['nlink'] !== 1) throw new RuntimeException('Unsafe or unsupported public asset.');
                $stream = @fopen($item[0], 'rb');
                if (!$stream) throw new RuntimeException('Unsafe or unsupported public asset.');
                try {
                    $opened = fstat($stream);
                    if (!$opened || $opened['dev'] !== $before['dev'] || $opened['ino'] !== $before['ino'] || ($opened['mode'] & 0170000) !== 0100000 || $opened['size'] !== $item[2] || $opened['nlink'] !== 1) throw new RuntimeException('Unsafe or unsupported public asset.');
                    // Freeze bounded bytes now instead of giving the ZIP writer a mutable source path.
                    $data = stream_get_contents($stream, self::MAX_FILE_BYTES + 1);
                } finally { fclose($stream); }
                clearstatcache(true, $item[0]);
                $after = @lstat($item[0]);
                if (!$after || $after['dev'] !== $before['dev'] || $after['ino'] !== $before['ino'] || $after['mtime'] !== $before['mtime'] || $after['size'] !== $before['size'] || $after['nlink'] !== 1 || is_link($item[0]) || !is_string($data) || strlen($data) !== $item[2] || !self::matches_image($item[1], $data)) throw new RuntimeException('Unsafe or unsupported public asset.');
                if (!$zip->addFromString('public-assets/' . $item[1], $data)) throw new RuntimeException('Cannot add public asset.');
                unset($data);
                ++$added;
                $report('Adding archive entries', null, null, $added, $count, null, $bytes);
            }
            $warning = "SPARKSPRINT PUBLIC ASSETS ONLY\nUNENCRYPTED: this contains only explicitly curated public images.\nNo database, WordPress code, plugins, themes, configuration, or private uploads.\nNOT A SITE RESTORE COPY. Files retain their original metadata.\n";
            if (!$zip->addFromString('READ-ME-PUBLIC-ASSETS-ONLY.txt', $warning)) throw new RuntimeException('Cannot add public archive notice.');
            $report('Compressing public assets (no encryption)', null, null, $count, $count, null, $bytes);
            if (!$zip->close()) throw new RuntimeException('Cannot finalize archive.');
            $zip = null;
        } finally {
            // If a partial archive exists, caller's private-directory shutdown cleanup removes it; never download it.
            if ($zip instanceof ZipArchive) { @$zip->unchangeAll(); @$zip->close(); }
        }
        return array(null, null, $count, $bytes);
    }
}
