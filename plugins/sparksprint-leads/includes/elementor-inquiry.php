<?php
defined('ABSPATH') || exit;
final class SparkSprint_Elementor_Inquiry_Action extends \ElementorPro\Modules\Forms\Classes\Action_Base {
    public function get_name(): string {return 'ss_crm_inquiry';}
    public function get_label(): string {return 'SparkSprint CRM Inquiry';}
    public function register_settings_section($widget): void {
        $widget->start_controls_section('ss_crm_inquiry_section',['label'=>'SparkSprint CRM Inquiry','condition'=>['submit_actions'=>$this->get_name()]]);
        $widget->add_control('ss_crm_service',['label'=>'Inquiry service','type'=>\Elementor\Controls_Manager::SELECT,'options'=>array_combine(SparkSprint_Leads::services(),SparkSprint_Leads::services()),'default'=>'Other']);
        $widget->end_controls_section();
    }
    public function run($record,$ajax_handler): void {
        $service=$record->get_form_settings('ss_crm_service');$fields=$record->get('fields');
        if(!is_string($service)||!SparkSprint_Leads::elementor_capture($fields,$service)){
            $ajax_handler->add_error_message('Your inquiry could not be recorded. Please check the business name, email and contact permission, or contact SparkSprint directly.');
        }
    }
    public function on_export($element): array {return $element;}
}
