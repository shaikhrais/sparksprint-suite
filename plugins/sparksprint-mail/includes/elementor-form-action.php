<?php
defined('ABSPATH') || exit;
final class SparkSprint_Elementor_Form_Action extends \ElementorPro\Modules\Forms\Classes\Action_Base {
    public function get_name(): string {return 'ss_form_notification';}
    public function get_label(): string {return 'SparkSprint Form Notification';}
    public function register_settings_section($widget): void {
        $widget->start_controls_section('ss_form_notification_section',['label'=>'SparkSprint Form Notification','condition'=>['submit_actions'=>$this->get_name()]]);
        $widget->add_control('ss_form_kind',['label'=>'Form type','type'=>\Elementor\Controls_Manager::SELECT,'options'=>[''=>'Select form type']+SparkSprint_Form_Notifications::KINDS,'default'=>'']);
        $widget->end_controls_section();
    }
    public function run($record,$ajax_handler): void {
        $kind=$record->get_form_settings('ss_form_kind');
        $fields=$record->get('fields');
        if(!is_string($kind)||!SparkSprint_Form_Notifications::send($kind,$fields)){
            $ajax_handler->add_error_message('The site notification could not be sent. Your submitted details may have been saved. Please contact SparkSprint if needed.');
        }
    }
    public function on_export($element): array {
        if(isset($element['settings']['ss_form_kind']))unset($element['settings']['ss_form_kind']);
        return $element;
    }
}
