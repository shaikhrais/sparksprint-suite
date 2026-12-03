<?php
/**
 * Plugin Name: SparkSprint Forms
 * Description: Central registry for public enquiry forms; delegates validation and storage to existing SparkSprint CRM and Booking controllers.
 * Version: 0.1.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-forms
 */
if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/includes/class-form-schema.php';
require_once __DIR__ . '/includes/class-form-renderer.php';

final class SparkSprint_Forms {
    const VERSION = '0.1.1';

    public static function definitions(): array {
        return [
            'contact' => ['label' => 'Contact enquiry', 'shortcode' => 'sparksprint_lead_form', 'attributes' => []],
            'audit' => ['label' => 'Free website audit', 'shortcode' => 'sparksprint_lead_form', 'attributes' => ['audit' => '1']],
            'consultation' => ['label' => 'Consultation request', 'shortcode' => 'sparksprint_consultation', 'attributes' => []],
            'service' => ['label' => 'Service enquiry', 'shortcode' => 'sparksprint_lead_form', 'attributes' => []],
            'social' => ['label' => 'Social media quotation', 'shortcode' => 'sparksprint_lead_form', 'attributes' => ['social_plan' => '1']],
        ];
    }

    public static function boot(): void {
        add_shortcode('sparksprint_form', [self::class, 'render']);
        add_action('admin_menu', [self::class, 'menu']);
    }

    public static function render($attributes = []): string {
        $attributes = shortcode_atts(['type' => 'contact'], $attributes, 'sparksprint_form');
        $definitions = self::definitions();
        $type = $attributes['type'];
        if (!is_string($type) || !isset($definitions[$type])) return '';
        $form = $definitions[$type];
        if (!shortcode_exists($form['shortcode'])) {
            return '<p role="status">' . esc_html__('This form is temporarily unavailable.', 'sparksprint-forms') . '</p>';
        }
        $shortcode = '[' . $form['shortcode'];
        foreach ($form['attributes'] as $name => $value) {
            $shortcode .= ' ' . $name . '="' . $value . '"';
        }
        return do_shortcode($shortcode . ']');
    }

    public static function menu(): void {
        add_menu_page('SparkSprint Forms', 'SparkSprint Forms', 'manage_options', 'sparksprint-forms', [self::class, 'screen'], 'dashicons-feedback', 59);
    }

    public static function screen(): void {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>SparkSprint Forms</h1><p>Central public form catalog. Existing CRM and Booking controllers remain authoritative; this plugin does not install tracking scripts or alter existing pages.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Form</th><th>Shortcode</th><th>Controller available</th></tr></thead><tbody>';
        foreach (self::definitions() as $key => $form) {
            printf('<tr><td>%s</td><td><code>%s</code></td><td>%s</td></tr>', esc_html($form['label']), esc_html('[sparksprint_form type="' . $key . '"]'), shortcode_exists($form['shortcode']) ? 'Yes' : 'No');
        }
        echo '</tbody></table><p>Registration, account, contract and payment forms are outside this public enquiry registry.</p>';
        $schema = SparkSprint_Form_Schema::normalize([
            ['id'=>'name','type'=>'text','label'=>'Contact name','required'=>true],
            ['id'=>'email','type'=>'email','label'=>'Email','required'=>true],
            ['id'=>'service','type'=>'select','label'=>'Service','choices'=>['SEO','Website design','Social media','Other']],
            ['id'=>'message','type'=>'textarea','label'=>'Message'],
            ['id'=>'consent','type'=>'checkbox','label'=>'I agree to be contacted about this enquiry.','required'=>true]
        ]);
        echo '<h2>Standalone field preview</h2><p>Preview only. Values are not submitted or saved.</p><div class="ss-forms-preview" style="max-width:640px"><fieldset disabled>';
        echo SparkSprint_Form_Renderer::fields($schema, 'ss-preview');
        echo '</fieldset></div></div>';
    }
}
SparkSprint_Forms::boot();
