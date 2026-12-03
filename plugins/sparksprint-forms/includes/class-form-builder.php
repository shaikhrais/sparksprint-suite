<?php
if (!defined('ABSPATH')) exit;

final class SparkSprint_Form_Builder {
    const OPTION = 'sparksprint_forms_draft_schema';
    const ACTION = 'sparksprint_forms_save_draft';
    const CATALOG = 'sparksprint_forms_draft_catalog';
    const MAX_FORMS = 50;

    public static function boot(): void {
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
        add_action('admin_post_sparksprint_forms_new_draft', [self::class, 'new_draft']);
    }

    public static function defaults(): array {
        return [
            ['id'=>'name','type'=>'text','label'=>'Contact name','required'=>true],
            ['id'=>'email','type'=>'email','label'=>'Email','required'=>true],
            ['id'=>'service','type'=>'select','label'=>'Service','choices'=>['SEO','Website design','Social media','Other']],
            ['id'=>'message','type'=>'textarea','label'=>'Message'],
            ['id'=>'consent','type'=>'checkbox','label'=>'I agree to be contacted about this enquiry.','required'=>true]
        ];
    }

    public static function catalog(): array {
        $stored = get_option(self::CATALOG, []);
        $result = ['default' => 'Default form'];
        if (!is_array($stored)) return $result;
        foreach ($stored as $key => $label) {
            if (is_string($key) && preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $key) && is_string($label) && $key !== 'default') $result[$key] = $label;
            if (count($result) >= self::MAX_FORMS) break;
        }
        return $result;
    }

    public static function draft(string $key = 'default'): array {
        if (!isset(self::catalog()[$key])) $key = 'default';
        $stored = get_option($key === 'default' ? self::OPTION : self::OPTION . '_' . $key, self::defaults());
        if (!is_array($stored)) return SparkSprint_Form_Schema::normalize(self::defaults());
        try { return SparkSprint_Form_Schema::normalize($stored); }
        catch (InvalidArgumentException $e) { return SparkSprint_Form_Schema::normalize(self::defaults()); }
    }

    public static function save(): void {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', ['response'=>403]);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Method not allowed.', '', ['response'=>405]);
        check_admin_referer(self::ACTION);
        $key = isset($_POST['ss_form_key']) && is_string($_POST['ss_form_key']) ? wp_unslash($_POST['ss_form_key']) : 'default';
        if (!isset(self::catalog()[$key])) wp_die('Unknown form.', '', ['response'=>400]);
        $rows = $_POST['ss_builder_fields'] ?? [];
        $fields = [];
        $status = 'saved';
        try {
            if (!is_array($rows) || count($rows) > SparkSprint_Form_Schema::MAX_FIELDS) throw new InvalidArgumentException('Too many fields.');
            foreach ($rows as $row) {
                if (!is_array($row)) throw new InvalidArgumentException('Invalid field.');
                if (($row['remove'] ?? '') === '1') continue;
                $id = $row['id'] ?? ''; $label = $row['label'] ?? ''; $type = $row['type'] ?? '';
                if (!is_string($id) || !is_string($label) || !is_string($type)) throw new InvalidArgumentException('Invalid field.');
                $id = trim(wp_unslash($id)); $label = trim(wp_unslash($label)); $type = wp_unslash($type);
                if ($id === '' && $label === '') continue;
                $raw = $row['choices'] ?? '';
                if (!is_string($raw)) throw new InvalidArgumentException('Invalid choices.');
                $choices = array_values(array_filter(array_map('trim', explode("\n", wp_unslash($raw))), static function ($v) { return $v !== ''; }));
                $fields[] = ['id'=>$id, 'label'=>sanitize_text_field($label), 'type'=>$type,
                    'required'=>($row['required'] ?? '') === '1', 'choices'=>array_map('sanitize_text_field', $choices)];
            }
            if (!$fields) throw new InvalidArgumentException('At least one field is required.');
            $schema = SparkSprint_Form_Schema::normalize($fields);
            $option = $key === 'default' ? self::OPTION : self::OPTION . '_' . $key;
            update_option($option, array_values($schema), false);
            if (get_option($option) !== array_values($schema)) $status = 'error';
        } catch (InvalidArgumentException $e) { $status = 'error'; }
        wp_safe_redirect(add_query_arg(['page'=>'sparksprint-forms','ss_builder'=>$status,'ss_form'=>$key], admin_url('admin.php')), 303);
        exit;
    }

    public static function new_draft(): void {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', ['response'=>403]);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Method not allowed.', '', ['response'=>405]);
        check_admin_referer('sparksprint_forms_new_draft');
        $label = isset($_POST['ss_form_label']) && is_string($_POST['ss_form_label']) ? sanitize_text_field(wp_unslash($_POST['ss_form_label'])) : '';
        $catalog = self::catalog();
        if ($label === '' || strlen($label) > 180 || count($catalog) >= self::MAX_FORMS) {
            wp_safe_redirect(add_query_arg(['page'=>'sparksprint-forms','ss_builder'=>'error'], admin_url('admin.php')), 303);
            exit;
        }
        $key = 'form_' . str_replace('-', '', wp_generate_uuid4());
        $catalog[$key] = $label;
        update_option(self::CATALOG, $catalog, false);
        $status = isset(self::catalog()[$key]) ? 'saved' : 'error';
        wp_safe_redirect(add_query_arg(['page'=>'sparksprint-forms','ss_builder'=>$status,'ss_form'=>$key], admin_url('admin.php')), 303);
        exit;
    }

    public static function screen(): void {
        $catalog = self::catalog();
        $key = isset($_GET['ss_form']) && is_string($_GET['ss_form']) ? wp_unslash($_GET['ss_form']) : 'default';
        if (!isset($catalog[$key])) $key = 'default';
        $draft = self::draft($key);
        echo '<h2>Saved drafts</h2><ul>';
        foreach ($catalog as $id => $title) {
            echo '<li><a href="' . esc_url(add_query_arg(['page'=>'sparksprint-forms','ss_form'=>$id], admin_url('admin.php'))) . '">' . esc_html($title) . '</a>' . ($id === $key ? ' (editing)' : '') . '</li>';
        }
        echo '</ul><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="sparksprint_forms_new_draft">';
        wp_nonce_field('sparksprint_forms_new_draft');
        echo '<label>New form name <input name="ss_form_label" maxlength="180" required></label> <button class="button">Create draft</button></form>';
        $status = isset($_GET['ss_builder']) && is_string($_GET['ss_builder']) ? sanitize_key(wp_unslash($_GET['ss_builder'])) : '';
        if ($status === 'published') echo '<div class="notice notice-success"><p>Published revision saved.</p></div>';
        if ($status === 'saved') echo '<div class="notice notice-success"><p>Draft saved.</p></div>';
        if ($status === 'error') echo '<div class="notice notice-error"><p>Draft was not saved. Check field identifiers, labels, types and choices.</p></div>';
        echo '<h2>Form builder — draft</h2><p>Edit fields below. Use a unique lowercase identifier. Choices use one option per line. This draft does not change any live form.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="ss_form_key" value="' . esc_attr($key) . '">';
        echo '<table class="widefat striped"><thead><tr><th>Identifier</th><th>Label</th><th>Type</th><th>Required</th><th>Choices</th><th>Remove</th></tr></thead><tbody>';
        $rows = array_values($draft);
        if (count($rows) < SparkSprint_Form_Schema::MAX_FIELDS) $rows[] = ['id'=>'','label'=>'','type'=>'text','required'=>false,'choices'=>[]];
        foreach ($rows as $index => $field) {
            $prefix = 'ss_builder_fields[' . $index . ']';
            echo '<tr><td><input aria-label="Field identifier" name="' . esc_attr($prefix . '[id]') . '" value="' . esc_attr($field['id']) . '" maxlength="40"></td>';
            echo '<td><input aria-label="Field label" name="' . esc_attr($prefix . '[label]') . '" value="' . esc_attr($field['label']) . '" maxlength="180"></td>';
            echo '<td><select aria-label="Field type" name="' . esc_attr($prefix . '[type]') . '">';
            foreach (SparkSprint_Form_Schema::TYPES as $type) echo '<option value="' . esc_attr($type) . '"' . selected($field['type'], $type, false) . '>' . esc_html($type) . '</option>';
            echo '</select></td><td><input aria-label="Required field" type="checkbox" name="' . esc_attr($prefix . '[required]') . '" value="1"' . checked($field['required'], true, false) . '></td>';
            echo '<td><textarea aria-label="Choice options" name="' . esc_attr($prefix . '[choices]') . '" rows="3">' . esc_textarea(implode("\n",$field['choices'])) . '</textarea></td>';
            echo '<td><input aria-label="Remove field" type="checkbox" name="' . esc_attr($prefix . '[remove]') . '" value="1"></td></tr>';
        }
        echo '</tbody></table><p><button type="submit" class="button button-primary">Save draft</button></p></form>';
        echo '<h2>Saved form preview</h2><p>Preview only. No submission or data storage.</p><div style="max-width:640px"><fieldset disabled>';
        echo SparkSprint_Form_Renderer::fields($draft, 'ss-builder-preview');
        echo '</fieldset></div>';
        SparkSprint_Form_Revisions::controls($key);
    }
}
