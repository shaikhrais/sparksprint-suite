<?php
if (!defined('ABSPATH')) exit;

final class SparkSprint_Form_Revisions {
    const PREFIX = 'sparksprint_forms_published_';

    public static function boot(): void {
        add_action('admin_post_sparksprint_forms_publish', [self::class, 'publish']);
    }

    public static function current(string $key): ?array {
        if (!isset(SparkSprint_Form_Builder::catalog()[$key])) return null;
        $saved = get_option(self::PREFIX . $key, null);
        if (!is_array($saved) || !isset($saved['revision'], $saved['fields'], $saved['title'])
            || !is_string($saved['revision']) || !is_string($saved['title']) || !is_array($saved['fields'])) return null;
        try {
            $saved['fields'] = SparkSprint_Form_Schema::normalize($saved['fields']);
            return $saved['fields'] ? $saved : null;
        } catch (InvalidArgumentException $e) { return null; }
    }

    public static function snapshot(string $title, array $fields, string $revision): array {
        if ($title === '' || !preg_match('/^[a-f0-9]{32}$/D', $revision)) throw new InvalidArgumentException('Invalid revision.');
        $schema = SparkSprint_Form_Schema::normalize($fields);
        if (!$schema) throw new InvalidArgumentException('Empty schema.');
        return ['title'=>$title, 'revision'=>$revision, 'fields'=>array_values($schema)];
    }

    public static function publish(): void {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', ['response'=>403]);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Method not allowed.', '', ['response'=>405]);
        check_admin_referer('sparksprint_forms_publish');
        $key = isset($_POST['ss_form_key']) && is_string($_POST['ss_form_key']) ? wp_unslash($_POST['ss_form_key']) : '';
        $catalog = SparkSprint_Form_Builder::catalog();
        if (!isset($catalog[$key])) wp_die('Unknown form.', '', ['response'=>400]);
        $status = 'published';
        try {
            $snapshot = self::snapshot($catalog[$key], array_values(SparkSprint_Form_Builder::draft($key)), str_replace('-', '', wp_generate_uuid4()));
            update_option(self::PREFIX . $key, $snapshot, false);
            if (get_option(self::PREFIX . $key) !== $snapshot) $status = 'error';
        } catch (InvalidArgumentException $e) { $status = 'error'; }
        wp_safe_redirect(add_query_arg(['page'=>'sparksprint-forms','ss_builder'=>$status,'ss_form'=>$key], admin_url('admin.php')), 303);
        exit;
    }

    public static function controls(string $key): void {
        $published = self::current($key);
        echo '<h2>Published revision</h2><p>' . ($published ? 'A separately saved revision is available.' : 'No revision saved.') . ' Draft edits do not change this snapshot. Public submission is not enabled yet.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="sparksprint_forms_publish"><input type="hidden" name="ss_form_key" value="' . esc_attr($key) . '">';
        wp_nonce_field('sparksprint_forms_publish');
        echo '<button type="submit" class="button">Save published revision</button></form>';
    }
}
