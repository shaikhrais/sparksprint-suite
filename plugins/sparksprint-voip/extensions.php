<?php
/** Internal extension plan; no carrier routing or public directory. */
defined('ABSPATH') || exit;
final class SparkSprint_VoIP_Extensions {
    const ROLES=['administrator','sales_agent','sales_manager','account_manager','delivery_staff'];
    public static function extension_for_id($id): string {
        // Stable, unique per WordPress user ID. No reuse across role changes or deletions.
        if(!is_int($id)||$id<1||$id>999899)return '';
        return (string)(100+$id);
    }
    public static function row($user): ?array {
        if(!is_object($user)||!isset($user->ID)||!class_exists('SparkSprint_Portal'))return null;
        $role=SparkSprint_Portal::role($user);
        if(!in_array($role,self::ROLES,true))return null;
        $ext=self::extension_for_id((int)$user->ID);
        if($ext==='')return null;
        return ['id'=>(int)$user->ID,'name'=>(string)$user->display_name,'role'=>$role,'extension'=>$ext];
    }
    public static function directory(): array {
        if(!current_user_can('manage_options'))return [];
        $users=get_users(['role__in'=>['administrator','sparksprint_sales_agent','sparksprint_sales_manager','sparksprint_account_manager','sparksprint_delivery_staff'],'orderby'=>'ID','order'=>'ASC','number'=>200]);
        $rows=[];foreach($users as $user){$row=self::row($user);if($row)$rows[]=$row;}
        return $rows;
    }
    public static function own_extension(): string {
        if(!is_user_logged_in())return '';
        $row=self::row(wp_get_current_user());return $row['extension']??'';
    }
    public static function receptionist_spec(): array {
        return [
            'name'=>'SparkSprint Receptionist',
            'first_message'=>'Thank you for calling SparkSprint Media. I am the automated receptionist. How can I help you today?',
            'routes'=>['New business enquiry'=>'Sales or owner','Existing customer'=>'Account manager','Project or creative update'=>'Delivery team','Billing or support'=>'Human owner or support','Specific extension'=>'Approved internal extension','No answer or unavailable'=>'Offer message or voicemail'],
            'rules'=>['Disclose automated identity.','Never promise prices, contracts, refunds, outcomes or bookings without verified current information.','Do not expose customer records or private staff numbers.','Ask only for necessary contact details and callback consent.','Honor opt-outs and human requests; no outbound campaign.','Do not record unless applicable consent and authorized settings are confirmed.','A transfer requires an approved reachable destination and current carrier availability; otherwise offer a message.']
        ];
    }
    public static function render(): void {
        if(!current_user_can('manage_options'))return;
        echo '<section id="ss-voip-extensions"><h2>Staff extensions</h2><p>Stable internal extension IDs for existing staff accounts. Customers have no internal extension. Carrier routing not configured.</p><table class="widefat striped"><thead><tr><th>Staff</th><th>Role</th><th>Extension</th><th>Routing</th></tr></thead><tbody>';
        $rows=self::directory();
        foreach($rows as $row)printf('<tr><th scope="row">%s</th><td>%s</td><td>%s</td><td>Not connected</td></tr>',esc_html($row['name']),esc_html(ucwords(str_replace('_',' ',$row['role']))),esc_html($row['extension']));
        if(!$rows)echo '<tr><td colspan="4">No eligible staff accounts found.</td></tr>';
        echo '</tbody></table></section>';
        $spec=self::receptionist_spec();echo '<section id="ss-voip-ai-receptionist"><h2>AI receptionist setup</h2><p><strong>Draft only · not connected.</strong> Provider authorization, compliant identity, secure credentials, authenticated routing, and an isolated call test are required before activation.</p><h3>Greeting</h3><p>'.esc_html($spec['first_message']).'</p><h3>Call routing</h3><table class="widefat striped"><thead><tr><th>Caller request</th><th>Intended destination</th></tr></thead><tbody>';
        foreach($spec['routes'] as $intent=>$route)echo '<tr><th scope="row">'.esc_html($intent).'</th><td>'.esc_html($route).'</td></tr>';
        echo '</tbody></table><h3>Receptionist instructions</h3><ul>';foreach($spec['rules'] as $rule)echo '<li>'.esc_html($rule).'</li>';echo '</ul></section>';
    }
}
