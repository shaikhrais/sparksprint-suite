<?php
if (!defined('ABSPATH')) exit;

final class SparkSprint_Form_Builder {
    const OPTION = 'sparksprint_forms_draft_schema';
    const ACTION = 'sparksprint_forms_save_draft';

    public static function boot(): void {
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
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

    public static function draft(): array {
        $stored = get_option(self::OPTION, self::defaults());
        if (!is_array($stored)) return SparkSprint_Form_Schema::normalize(self::defaults());
        try { return SparkSprint_Form_Schema::normalize($stored); }
        catch (InvalidArgumentException $e) { return SparkSprint_Form_Schema::normalize(self::defaults()); }
    }

    public static function save(): void {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', ['response'=>403]);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Method not allowed.', '', ['response'=>405]);
        check_admin_referer(self::ACTION);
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
            update_option(self::OPTION, array_values($schema), false);
            if (get_option(self::OPTION) !== array_values($schema)) $status = 'error';
        } catch (InvalidArgumentException $e) { $status = 'error'; }
        wp_safe_redirect(add_query_arg(['page'=>'sparksprint-forms','ss_builder'=>$status], admin_url('admin.php')), 303);
        exit;
    }

    public static function screen(): void {
        $draft = self::draft();
        $status = isset($_GET['ss_builder']) && is_string($_GET['ss_builder']) ? sanitize_key(wp_unslash($_GET['ss_builder'])) : '';
        if ($status === 'saved') echo '<div class="notice notice-success"><p>Draft saved.</p></div>';
        if ($status === 'error') echo '<div class="notice notice-error"><p>Draft was not saved. Check field identifiers, labels, types and choices.</p></div>';
        echo '<h2>Form builder — draft</h2><p>Edit fields below. Use a unique lowercase identifier. Choices use one option per line. This draft does not change any live form.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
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
    }
}
