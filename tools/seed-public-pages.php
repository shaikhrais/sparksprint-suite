<?php
/**
 * SparkSprint staging-only draft page seeder. Execute via WordPress CLI eval-file.
 * Does not publish, set homepage, alter menus, enable registration, modify
 * options, contact third parties or overwrite authored/modified pages.
 */
defined('ABSPATH') || exit(2);

final class SparkSprint_Public_Page_Seeder {
    const MARKER = '_sparksprint_public_seed_key';
    const HASH = '_sparksprint_public_seed_hash';
    const GATE = '_sparksprint_public_seed_review_gate';

    // Kept separate from I/O for synthetic acceptance tests.
    public static function safe_context($environment, $home, $site, $confirmation, $expected_host, $authorized, $multisite) {
        if (!in_array($environment, array('local', 'staging'), true) || !$authorized || $multisite || $confirmation !== 'YES') {
            return false;
        }
        $expected_host = strtolower(rtrim((string) $expected_host, '.'));
        if ($expected_host === '') return false;
        foreach (array($home, $site) as $url) {
            $parsed = parse_url($url);
            if (!$parsed || !isset($parsed['scheme'], $parsed['host']) ||
                !in_array(strtolower($parsed['scheme']), array('http', 'https'), true) ||
                isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['query']) || isset($parsed['fragment'])) return false;
            $host = strtolower(rtrim($parsed['host'], '.'));
            if (in_array($host, array('sparksprint.ca', 'www.sparksprint.ca'), true) || $host !== $expected_host) return false;
        }
        return true;
    }

    private static function fingerprint($post) {
        // Compare persisted title, body, slug and excerpt; author-edited drafts are not overwritten.
        return hash('sha256', serialize(array(
            (string) $post->post_name, (string) $post->post_title,
            (string) $post->post_content, (string) $post->post_excerpt
        )));
    }

    public static function load_plan($directory) {
        $root = realpath($directory);
        if (!$root || !is_dir($root)) throw new RuntimeException('Content directory unavailable.');
        $raw = file_get_contents($root . '/manifest.json');
        $manifest = json_decode($raw ?: '', true);
        if (!is_array($manifest) || ($manifest['schema_version'] ?? null) !== 1 || empty($manifest['pages']) || !is_array($manifest['pages'])) {
            throw new RuntimeException('Invalid public page manifest.');
        }
        if (count($manifest['pages']) > 100) throw new RuntimeException('Too many page records.');
        $result = array();
        foreach ($manifest['pages'] as $row) {
            if (!is_array($row) || !isset($row['slug'], $row['title'], $row['file'], $row['review_gate']) ||
                !is_string($row['slug']) || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $row['slug']) ||
                !is_string($row['title']) || trim($row['title']) === '' || strlen($row['title']) > 200 ||
                !is_string($row['review_gate']) || !preg_match('/\A[a-z-]+\z/D', $row['review_gate']) ||
                $row['file'] !== 'pages/' . $row['slug'] . '.html' || isset($result[$row['slug']])) {
                throw new RuntimeException('Invalid or duplicate page manifest entry.');
            }
            $candidate = $root . '/' . $row['file'];
            $filename = realpath($candidate);
            if (!$filename || strpos($filename, $root . DIRECTORY_SEPARATOR) !== 0 || is_link($candidate)) {
                throw new RuntimeException('Invalid page content path.');
            }
            $body = file_get_contents($filename);
            if (!is_string($body) || trim($body) === '' || strlen($body) > 100000) {
                throw new RuntimeException('Invalid page content.');
            }
            $row['body'] = $body;
            $result[$row['slug']] = $row;
        }
        foreach ($result as $slug => &$row) {
            $row['body'] = preg_replace_callback('/\{\{site:([a-z0-9-]+)\}\}/', static function($match) use ($result) {
                if (!isset($result[$match[1]])) throw new RuntimeException('Unknown internal link: ' . $match[1]);
                return esc_url(home_url('/' . $match[1] . '/'));
            }, $row['body']);
            $row['body'] = str_replace('{{portal}}', esc_url(add_query_arg('ss_portal', '1', home_url('/'))), $row['body']);
            if (strpos($row['body'], '{{') !== false) throw new RuntimeException('Unresolved content token: ' . $slug);
            preg_match_all('/\[(sparksprint_[a-z_]+)\]/', $row['body'], $matches);
            foreach (array_unique($matches[1]) as $shortcode) {
                if (!in_array($shortcode, array('sparksprint_services','sparksprint_lead_form','sparksprint_consultation','sparksprint_customer'), true) ||
                    !shortcode_exists($shortcode)) throw new RuntimeException('Required shortcode unavailable: ' . $shortcode);
            }
        }
        unset($row);
        if (!class_exists('SparkSprint_Portal') || !is_callable(array('SparkSprint_Portal', 'url'))) {
            throw new RuntimeException('Required portal module unavailable.');
        }
        return $result;
    }

    public static function seed($plan) {
        $existing = get_posts(array(
            'post_type' => 'page',
            'post_status' => array_keys(get_post_stati()),
            'posts_per_page' => 10001,
            'suppress_filters' => true,
        ));
        if (count($existing) > 10000) throw new RuntimeException('Too many pages to safely reconcile.');
        $records = array();
        foreach ($existing as $post) {
            $records[(int) $post->ID] = $post;
        }
        $report = array();
        foreach ($plan as $slug => $row) {
            $matches = array();
            foreach ($records as $id => $post) {
                // Catch old seed markers, renamed/trashed pages and same-title authored pages.
                $original_slug = get_post_meta($id, '_wp_desired_post_slug', true);
                if ($post->post_name === $slug || $original_slug === $slug ||
                    strcasecmp($post->post_title, $row['title']) === 0 ||
                    get_post_meta($id, self::MARKER, true) === $slug) $matches[$id] = $post;
            }
            if (count($matches) > 1) {
                $report[$slug] = 'skipped: multiple matching pages; manual reconciliation required';
                continue;
            }
            $current = $matches ? reset($matches) : null;
            if ($current) {
                $id = (int) $current->ID;
                $saved_hash = get_post_meta($id, self::HASH, true);
                if ($current->post_status !== 'draft' || get_post_meta($id, self::MARKER, true) !== $slug ||
                    !is_string($saved_hash) || $saved_hash === '' || !hash_equals($saved_hash, self::fingerprint($current))) {
                    $report[$slug] = 'skipped: existing authored, modified or non-draft page #' . $id;
                    continue;
                }
                if ($current->post_title === $row['title'] && $current->post_content === $row['body'] && $current->post_name === $slug &&
                    get_post_meta($id, self::GATE, true) === $row['review_gate']) {
                    $report[$slug] = 'unchanged draft #' . $id;
                    continue;
                }
            }
            // Explicit draft even on updates. No status mutation or page settings beyond owned content.
            $postarr = array(
                'post_type' => 'page', 'post_status' => 'draft',
                'post_name' => $slug, 'post_title' => $row['title'], 'post_content' => $row['body'],
            );
            if ($current) {
                // Re-read immediately before writing; run in an exclusive staging session.
                $latest = get_post($id);
                if (!$latest || $latest->post_status !== 'draft' || !hash_equals($saved_hash, self::fingerprint($latest))) {
                    $report[$slug] = 'skipped: draft changed during seed #' . $id;
                    continue;
                }
                $postarr['ID'] = $id;
            }
            $id = $current ? wp_update_post(wp_slash($postarr), true, false) : wp_insert_post(wp_slash($postarr), true, false);
            if (is_wp_error($id) || !$id) throw new RuntimeException('Page write failed: ' . $slug);
            $saved = get_post($id);
            if (!$saved || $saved->post_status !== 'draft' || $saved->post_type !== 'page' ||
                $saved->post_name !== $slug || $saved->post_title !== $row['title'] ||
                $saved->post_content !== $row['body']) {
                throw new RuntimeException('Page write did not match expected draft: ' . $slug . '. Inspect manually before retrying.');
            }
            update_post_meta($id, self::MARKER, $slug);
            update_post_meta($id, self::HASH, self::fingerprint($saved));
            update_post_meta($id, self::GATE, $row['review_gate']);
            if (get_post_meta($id, self::MARKER, true) !== $slug ||
                get_post_meta($id, self::HASH, true) !== self::fingerprint($saved) ||
                get_post_meta($id, self::GATE, true) !== $row['review_gate']) {
                throw new RuntimeException('Page provenance could not be verified: ' . $slug . '. Inspect manually.');
            }
            $records[$id] = $saved;
            $report[$slug] = ($current ? 'updated' : 'created') . ' draft #' . $id;
        }
        return $report;
    }

    public static function run($directory) {
        if (PHP_SAPI !== 'cli' || !defined('WP_CLI') || WP_CLI !== true || !class_exists('WP_CLI') ||
            !self::safe_context(wp_get_environment_type(), home_url('/'), site_url('/'),
                getenv('SPARKSPRINT_SEED_DRAFTS'), getenv('SPARKSPRINT_SEED_HOST'),
                current_user_can('manage_options'), is_multisite())) {
            throw new RuntimeException('Refused: explicit matching staging/local host, WP-CLI administrator and confirmation required. Live host denied.');
        }
        // Block WordPress transport during the operation; staging must also be isolated
        // from external services at the host/network level (third-party hooks may bypass WP APIs).
        add_filter('pre_http_request', static function() {
            return new WP_Error('ss_seed_no_external_http', 'External HTTP disabled during draft seed.');
        }, PHP_INT_MAX);
        add_filter('pre_wp_mail', static function() { return false; }, PHP_INT_MAX);
        $plan = self::load_plan($directory);
        return self::seed($plan);
    }
}
if (!defined('SPARKSPRINT_SEED_UNIT_TEST') || SPARKSPRINT_SEED_UNIT_TEST !== true) {
    try {
        $report = SparkSprint_Public_Page_Seeder::run(dirname(__DIR__) . '/docs/public-pages');
        foreach ($report as $slug => $status) WP_CLI::log($slug . ': ' . $status);
        WP_CLI::success('Draft-only seed/reconciliation finished. Check skips manually; nothing was published.');
    } catch (Throwable $e) {
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) WP_CLI::error($e->getMessage());
        exit(2);
    }
}
