<?php
/** Compact role-specific navigation. No stage completion, record data or additional authorization. */
defined('ABSPATH') || exit;
final class SparkSprint_Portal_Guided_Actions {
    private static function definitions() {
        return [
            'administrator'=>[
                'title'=>'Run your business','intro'=>'Open the relevant workflow and review its real records.',
                'steps'=>[
                    ['Build pipeline','growth','Review incoming leads, assign follow-up, and prepare consultations.',['Lead management','CRM Kanban','Sales assignments','Consultations']],
                    ['Agree and invoice','doc','Review the proposal and agreement before recording an order.',['Proposals','Contracts and offers','Order / invoice ledger']],
                    ['Deliver approved work','layers','Use the existing customer onboarding, project and approval workflows.',['Customer onboarding','Delivery projects','Delivery tasks','Content approval']],
                    ['Retain customers','users','Review managed accounts, service evidence and renewal status.',['Account manager oversight','Customer monthly reports','Subscriptions','Reporting']]
                ],
            ],
            'sales_manager'=>[
                'title'=>'Manage the sales queue','intro'=>'Start with your authorized sales assignments and follow-up.',
                'steps'=>[
                    ['Review assignments','users','Check assigned sales work and progress.',['Sales assignments, follow-up and activity']],
                    ['Prepare follow-up','phone','Review calling preparation and contact permission before any call.',['Calling preparation']],
                    ['Review communications','mail','Use your assigned mailbox and related follow-up tasks.',['My mailboxes','Email follow-up tasks']],
                ],
            ],
            'sales_agent'=>[
                'title'=>'Work your assigned leads','intro'=>'Use your assigned work queue; no owner access is required.',
                'steps'=>[
                    ['Review lead queue','folder','Open your sales assignments and determine the next follow-up.',['Sales assignments, follow-up and activity']],
                    ['Prepare a contact','phone','Check contact permission and calling preparation first.',['Calling preparation']],
                    ['Record follow-up','mail','Record the outcome in the sales workspace or update your authorized mail tasks.',['Sales assignments, follow-up and activity','My mailboxes','Email follow-up tasks']],
                ],
            ],
            'account_manager'=>[
                'title'=>'Manage your customer portfolio','intro'=>'Use the assigned customer records to decide what needs attention.',
                'steps'=>[
                    ['Review priority customers','users','Open assigned customers and choose the priority or due follow-up queue.',['Priority follow-up queue','My assigned customers']],
                    ['Review delivery and renewal','layers','Read assigned status summaries; review risk and upcoming service dates.',['My assigned customers']],
                    ['Record next contact','mail','Save the follow-up outcome and use only your assigned mailbox.',['My assigned customers','My mailboxes','Email follow-up tasks']],
                ],
            ],
            'delivery_staff'=>[
                'title'=>'Deliver assigned work','intro'=>'Open your assigned tasks and use approved asset handoffs.',
                'steps'=>[
                    ['Review work queue','folder','Check assigned delivery tasks and record progress.',['Assigned delivery tasks and work logs']],
                    ['Prepare creative work','layers','Open the studio and the handoffs available to your role.',['Creative Studio','Assigned creative handoffs']],
                    ['Deliver and follow up','doc','Review private asset delivery requests and your communications.',['Private asset delivery requests','My mailboxes','Email follow-up tasks']],
                ],
            ],
            'customer'=>[
                'title'=>'Your service journey','intro'=>'Use your own business workspace to share requirements, review agreements and track service.',
                'steps'=>[
                    ['Tell us what you need','users','Check your profile, onboarding brief and brand preferences.',['Business profile and service status','Your onboarding brief','Your brand preferences','Request a service']],
                    ['Review the agreement','doc','Review the proposal and shared contract before recording a decision.',['My proposal reviews','My contracts and offers','Invoices and subscriptions']],
                    ['Approve delivered work','layers','Review project updates, artwork and shared delivery milestones.',['Project updates','Monthly artwork and approvals','Project delivery reviews','Approved creative files']],
                    ['Review ongoing service','clock','Read shared reports, request support and record renewal preferences.',['Monthly service reports','Service requests and support','Subscription renewal preferences','Handover inventory']],
                ],
            ],
        ];
    }
    static function render($role,$routes) {
        if(!is_user_logged_in()||!class_exists('SparkSprint_Portal')||
            SparkSprint_Portal::role(wp_get_current_user())!==$role||
            ($role==='administrator'&&(SparkSprint_Portal::admin_view()!=='admin'||!current_user_can('manage_options'))))return;
        $definition=self::definitions()[$role]??null;
        if(!is_array($definition)||!is_array($routes))return;
        if($role==='customer'&&(!is_callable(['SparkSprint_Customers','current_business_id'])||SparkSprint_Customers::current_business_id()<=0)){
            $definition=['title'=>'Confirm your business profile','intro'=>'Your service tools depend on an assigned business profile.',
                'steps'=>[['Check profile','users','If no business appears, contact SparkSprint support to confirm your assignment.',['Business profile and service status']]]];
        }
        $steps=[];
        foreach($definition['steps'] as $step){
            $links=[];
            foreach($step[3] as $label){
                $route=$routes[$label]??null;
                if(is_array($route)&&!empty($route['url'])&&is_string($route['url']))$links[$label]=$route;
            }
            if($links)$steps[]=[$step,$links];
        }
        if(!$steps)return;
        echo '<section class="ss-portal__guided" id="ss-portal-guided-actions" data-ss-guide-role="'.esc_attr($role).'" aria-labelledby="ss-portal-guided-title">';
        echo '<div class="ss-portal__guided-heading"><div><h2 id="ss-portal-guided-title">'.esc_html($definition['title']).'</h2><p>'.esc_html($definition['intro']).'</p></div><span class="ss-portal__guided-note">Workflow guide · not completion status</span></div>';
        echo '<details class="ss-portal__guided-details" open><summary>Show or hide workflow steps</summary><ol class="ss-portal__guided-grid">';
        foreach($steps as $i=>[$step,$links]){
            echo '<li class="ss-portal__guided-card"><div class="ss-portal__guided-step"><span aria-hidden="true">'.SparkSprint_Portal_UI::icon($step[1],20).'</span><small>'.($i+1).'</small></div>';
            echo '<h3>'.esc_html($step[0]).'</h3><p>'.esc_html($step[2]).'</p><ul class="ss-portal__guided-links">';
            $first=true;
            foreach($links as $label=>$route){
                echo '<li><a class="'.($first?'ss-portal__guided-primary':'ss-portal__guided-secondary').'" href="'.esc_url($route['url']).'"><span>'.esc_html($label).'</span>';
                echo SparkSprint_Portal_UI::icon(($route['kind']??'')==='admin'?'external':'arrow',16).'</a></li>';$first=false;
            }
            echo '</ul></li>';
        }
        echo '</ol></details></section>';
    }
}
