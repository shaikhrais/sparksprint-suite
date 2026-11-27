<?php
/** Real WordPress smoke; synthetic data only on isolated local CI. */
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local' ||
    wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'localhost.invalid' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL !== true || !current_user_can('manage_options')) {
    throw new RuntimeException('Run only on isolated local WordPress synthetic CI.');
}
(static function () {
    $assertions=0;
    $check=static function($ok,$message) use (&$assertions) {
        if (!$ok) throw new RuntimeException('FAIL: '.$message);
        ++$assertions;
    };

    SparkSprint_Delivery_Projects::register_types();
    $project_type=get_post_type_object('ss_delivery_project');
    $task_type=get_post_type_object('ss_delivery_task');
    $check($project_type && !$project_type->public && !$project_type->show_in_rest && $task_type && !$task_type->public && !$task_type->show_in_rest,'private project and task types');
    $old_post=$_POST;
    $ids=array();
    try {
        $_POST=array();
        $project=wp_insert_post(array('post_type'=>'ss_delivery_project','post_title'=>'Synthetic project','post_status'=>'publish'),true);
        $check(!is_wp_error($project) && $project,'create project'); $ids[]=$project;
        $check(get_post_status($project)==='private','project write forced private');
        $_POST=wp_slash(array('ss_delivery_nonce'=>wp_create_nonce('ss_delivery_update_'.$project),'ss_delivery_status'=>'active','ss_delivery_assignee'=>(string)get_current_user_id(),'ss_delivery_due'=>'2027-01-01','ss_delivery_scope'=>'Synthetic delivery'));
        SparkSprint_Delivery_Projects::save($project,get_post($project));
        $check(get_post_meta($project,'_ss_delivery_status',true)==='active' && get_post_meta($project,'_ss_delivery_scope',true)==='Synthetic delivery','project metadata saved');
        $_POST=array();
        $task=wp_insert_post(array('post_type'=>'ss_delivery_task','post_title'=>'Synthetic task','post_status'=>'publish'),true);
        $check(!is_wp_error($task) && $task,'create task'); $ids[]=$task;
        $check(get_post_status($task)==='private','task write forced private');
        $_POST=wp_slash(array('ss_delivery_nonce'=>wp_create_nonce('ss_delivery_update_'.$task),'ss_delivery_status'=>'in_progress','ss_delivery_assignee'=>(string)get_current_user_id(),'ss_delivery_due'=>'2027-01-02','ss_delivery_scope'=>'Synthetic delivery task','ss_delivery_project'=>(string)$project));
        SparkSprint_Delivery_Projects::save($task,get_post($task));
        $check((int)get_post_meta($task,'_ss_delivery_project',true)===$project && get_post_meta($task,'_ss_delivery_status',true)==='in_progress','task linked and assigned');
        $_POST['ss_delivery_project']=(string)$task;
        $_POST['ss_delivery_status']='completed';
        SparkSprint_Delivery_Projects::save($task,get_post($task));
        $check((int)get_post_meta($task,'_ss_delivery_project',true)===$project && get_post_meta($task,'_ss_delivery_status',true)==='in_progress','invalid parent leaves existing assignment unchanged');
    } finally {
        $_POST=$old_post;
        foreach (array_reverse($ids) as $id) wp_delete_post($id,true);
    }
    echo "projects: ".$assertions." WordPress assertions passed.\n";
})();
