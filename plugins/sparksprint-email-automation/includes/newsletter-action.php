<?php
defined('ABSPATH') || exit;
final class SparkSprint_Newsletter_Action extends \ElementorPro\Modules\Forms\Classes\Action_Base {
    public function get_name(): string {return 'ss_newsletter_signup';}
    public function get_label(): string {return 'SparkSprint Newsletter Signup';}
    public function register_settings_section($w): void{
        $w->start_controls_section('ss_newsletter_signup_section',['label'=>'SparkSprint Newsletter Signup','condition'=>['submit_actions'=>$this->get_name()]]);
        $w->add_control('ss_newsletter_source',['label'=>'Signup source','type'=>\Elementor\Controls_Manager::SELECT,'options'=>[''=>'Select source']+SparkSprint_Newsletter::SOURCES,'default'=>'']);
        $w->end_controls_section();
    }
    public function run($record,$handler): void{
        $source=$record->get_form_settings('ss_newsletter_source');
        if(!is_string($source)||!SparkSprint_Newsletter::record($source,$record->get('fields'))) $handler->add_error_message('Your newsletter signup could not be recorded. Please check your consent and email, or contact SparkSprint.');
    }
    public function on_export($element): array {return $element;}
}
