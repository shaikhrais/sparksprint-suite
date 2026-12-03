<?php
if (!defined('ABSPATH')) exit;

/**
 * Presentation only. The submission controller owns storage and validation.
 */
final class SparkSprint_Form_Renderer {
    public static function fields(array $schema, string $instance, array $values = [], array $errors = []): string {
        $html = '';
        foreach ($schema as $key => $field) {
            $id = $instance . '-' . $key;
            $name = 'ss_fields[' . $key . ']';
            $value = is_string($values[$key] ?? null) ? $values[$key] : '';
            $error = is_string($errors[$key] ?? null) ? $errors[$key] : '';
            $type = $field['type'];
            $required = $field['required'] ? ' required' : '';
            $invalid = $error !== '' ? ' aria-invalid="true" aria-describedby="' . esc_attr($id . '-error') . '"' : '';
            $label = esc_html($field['label']) . ($field['required'] ? ' <span aria-hidden="true">*</span>' : '');
            $common = ' id="' . esc_attr($id) . '" name="' . esc_attr($name) . '"' . $required . $invalid;
            $html .= '<div class="ss-form-field">';
            if ($type === 'radio') {
                $html .= '<fieldset><legend>' . $label . '</legend>';
                foreach ($field['choices'] as $index => $choice) {
                    $choice_id = $id . '-' . $index;
                    $html .= '<label for="' . esc_attr($choice_id) . '"><input type="radio" id="' . esc_attr($choice_id) . '" name="' . esc_attr($name) . '" value="' . esc_attr($choice) . '"' . checked($value, $choice, false) . $required . $invalid . '> ' . esc_html($choice) . '</label>';
                }
                $html .= '</fieldset>';
            } elseif ($type === 'checkbox') {
                $html .= '<label for="' . esc_attr($id) . '"><input type="checkbox" value="1"' . $common . checked($value, '1', false) . '> ' . $label . '</label>';
            } else {
                $html .= '<label for="' . esc_attr($id) . '">' . $label . '</label>';
                if ($type === 'textarea') {
                    $html .= '<textarea maxlength="8000"' . $common . '>' . esc_textarea($value) . '</textarea>';
                } elseif ($type === 'select') {
                    $html .= '<select' . $common . '><option value="">Choose an option</option>';
                    foreach ($field['choices'] as $choice) {
                        $html .= '<option value="' . esc_attr($choice) . '"' . selected($value, $choice, false) . '>' . esc_html($choice) . '</option>';
                    }
                    $html .= '</select>';
                } else {
                    $html .= '<input type="' . esc_attr($type) . '" value="' . esc_attr($value) . '"' . $common . (in_array($type, ['number','date'], true) ? '' : ' maxlength="500"') . ($type === 'number' ? ' step="any"' : '') . '>';
                }
            }
            if ($error !== '') $html .= '<p class="ss-form-error" id="' . esc_attr($id . '-error') . '" role="alert">' . esc_html($error) . '</p>';
            $html .= '</div>';
        }
        return $html;
    }
}
