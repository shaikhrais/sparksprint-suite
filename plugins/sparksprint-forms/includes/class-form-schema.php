<?php
/**
 * Original SparkSprint Forms field schema. No persistence or external tracking.
 */
if (!defined('ABSPATH')) exit;

final class SparkSprint_Form_Schema {
    const TYPES = ['text', 'email', 'tel', 'url', 'textarea', 'number', 'date', 'select', 'radio', 'checkbox'];
    const MAX_FIELDS = 60;

    public static function normalize(array $fields): array {
        if (count($fields) > self::MAX_FIELDS) throw new InvalidArgumentException('Too many fields.');
        $result = [];
        foreach ($fields as $field) {
            if (!is_array($field)) throw new InvalidArgumentException('Invalid field.');
            $id = $field['id'] ?? '';
            $type = $field['type'] ?? '';
            $label = $field['label'] ?? '';
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $id) || isset($result[$id]) ||
                !is_string($type) || !in_array($type, self::TYPES, true) || !is_string($label) ||
                trim($label) === '' || strlen($label) > 180) {
                throw new InvalidArgumentException('Invalid field definition.');
            }
            $choices = [];
            if (in_array($type, ['select', 'radio'], true)) {
                $raw = $field['choices'] ?? [];
                if (!is_array($raw) || !$raw || count($raw) > 100) throw new InvalidArgumentException('Invalid choices.');
                foreach ($raw as $choice) {
                    if (!is_string($choice) || trim($choice) === '' || strlen($choice) > 180) throw new InvalidArgumentException('Invalid choice.');
                    $choices[] = $choice;
                }
                $choices = array_values(array_unique($choices));
            }
            $result[$id] = ['id' => $id, 'type' => $type, 'label' => trim($label),
                'required' => ($field['required'] ?? false) === true, 'choices' => $choices];
        }
        return $result;
    }

    /** Validate only configured fields; input must already be unslashed by the controller. */
    public static function validate(array $schema, array $input): array {
        $values = []; $errors = [];
        foreach ($schema as $id => $field) {
            $raw = $input[$id] ?? '';
            if (!is_string($raw)) { $errors[$id] = 'Invalid value.'; continue; }
            $raw = trim($raw);
            if ($raw === '') {
                if ($field['required']) $errors[$id] = 'This field is required.';
                else $values[$id] = '';
                continue;
            }
            if (strlen($raw) > ($field['type'] === 'textarea' ? 8000 : 500)) {
                $errors[$id] = 'Value is too long.'; continue;
            }
            $valid = true;
            switch ($field['type']) {
                case 'email': $valid = is_email($raw) !== false; break;
                case 'url': $valid = filter_var($raw, FILTER_VALIDATE_URL) !== false && in_array(strtolower((string) wp_parse_url($raw, PHP_URL_SCHEME)), ['http', 'https'], true); break;
                case 'number': $valid = is_numeric($raw) && is_finite((float) $raw); break;
                case 'date':
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new DateTimeZone('UTC'));
                    $valid = $date !== false && $date->format('Y-m-d') === $raw; break;
                case 'select': case 'radio': $valid = in_array($raw, $field['choices'], true); break;
                case 'checkbox': $valid = $raw === '1'; break;
            }
            if (!$valid) { $errors[$id] = 'Enter a valid value.'; continue; }
            $values[$id] = $field['type'] === 'textarea' ? sanitize_textarea_field($raw) : sanitize_text_field($raw);
        }
        return ['values' => $values, 'errors' => $errors];
    }
}
