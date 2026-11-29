<?php
/** Native WordPress account lifecycle behind the SparkSprint HTML5 workspace. */
defined('ABSPATH') || exit;
final class SparkSprint_Dashboard_Users {
    const ROLES=['administrator'=>'Administrator','sparksprint_sales_manager'=>'Sales Manager','sparksprint_sales_agent'=>'Telecaller','sparksprint_delivery_staff'=>'Service Delivery Staff','sparksprint_customer'=>'Customer','sparksprint_account_manager'=>'Account Manager'];
    static function allowed(): bool {
        return is_user_logged_in() && class_exists('SparkSprint_Portal') && SparkSprint_Portal::role(wp_get_current_user())==='administrator' && current_user_can('list_users');
    }
    static function roles(): array {
        if(!self::allowed()||!current_user_can('create_users')||!current_user_can('promote_users')||is_multisite())return [];
        require_once ABSPATH.'wp-admin/includes/user.php';
        return array_intersect_key(self::ROLES,get_editable_roles());
    }
    static function render() {
        if(!self::allowed())return;
        $roles=self::roles();
        echo '<section class="ssrd-card" id="ssrd-users"><h3>User account management</h3><p>WordPress authenticates accounts; permissions remain assigned to the registered role.</p>';
        if(isset($_GET['ssrd_user_result'])&&is_string($_GET['ssrd_user_result'])){
            $m=['created'=>'Account created.','invalid'=>'Invalid or duplicate account details.','failed'=>'Account was not created.'];
            $k=sanitize_key(wp_unslash($_GET['ssrd_user_result']));if(isset($m[$k]))echo '<p role="status">'.esc_html($m[$k]).'</p>';
        }
        if($roles){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ssrd_create_user">';
            wp_nonce_field('ssrd_create_user');
            echo '<div class="ssrd-grid"><label>Username<input name="account_login" required autocomplete="off" maxlength="60"></label><label>Email<input name="account_email" type="email" required maxlength="100"></label><label>Role<select name="account_role" required><option value="">Select a role</option>';
            foreach($roles as $key=>$label)echo '<option value="'.esc_attr($key).'">'.esc_html($label).'</option>';
            echo '</select></label><label>Unique temporary password<input name="account_password" type="password" required minlength="16" maxlength="128" autocomplete="new-password"></label></div><p>No invitation email will be sent automatically. Use a separate strong password for every account.</p><button type="submit">Create user account</button></form>';
        }
        $users=get_users(['number'=>50,'orderby'=>'ID','order'=>'DESC','fields'=>'all']);
        echo '<h4>Recent user accounts</h4><div class="ssrd-table-wrap"><table class="ssrd-table"><thead><tr><th>Username</th><th>Role</th><th>Manage</th></tr></thead><tbody>';
        foreach($users as $u){echo '<tr><th scope="row">'.esc_html($u->user_login).'</th><td>'.esc_html(implode(', ',array_map(static function($r){return self::ROLES[$r]??$r;},$u->roles))).'</td><td>';
            if(current_user_can('edit_user',$u->ID))echo '<a href="'.esc_url(get_edit_user_link($u->ID)).'">Edit / reset</a>';
            echo '</td></tr>';}
        if(!$users)echo '<tr><td colspan="3">No users to display.</td></tr>';
        echo '</tbody></table></div><p><a href="'.esc_url(admin_url('users.php')).'">Open complete user directory and administrator recovery</a></p></section>';
    }
    static function field($key){return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    static function submit(){
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::roles())wp_die('Access denied','',['response'=>403]);
        check_admin_referer('ssrd_create_user');
        $login=self::field('account_login');$email=self::field('account_email');$role=self::field('account_role');$pass=self::field('account_password');
        if(!isset(self::roles()[$role])||$login!==sanitize_user($login,true)||!validate_username($login)||strlen($login)>60||!is_email($email)||strlen($email)>100||strlen($pass)<16||strlen($pass)>128||username_exists($login)||email_exists($email))self::redirect('invalid');
        $id=wp_insert_user(['user_login'=>$login,'user_email'=>$email,'user_pass'=>$pass,'role'=>$role]);
        if(is_wp_error($id)||!$id)self::redirect('failed');
        self::redirect('created');
    }
    static function redirect($state){wp_safe_redirect(add_query_arg('ssrd_user_result',$state,SparkSprint_Portal::url()).'#ssrd-users',303);exit;}
}
add_action('admin_post_ssrd_create_user',[SparkSprint_Dashboard_Users::class,'submit']);
