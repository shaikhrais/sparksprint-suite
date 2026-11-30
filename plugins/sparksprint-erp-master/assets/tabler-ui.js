(function(){
'use strict';
// Apply Tabler class vocabulary to existing authorized server-rendered UI; never change data or requests.
function enhance() {
 const root=document.querySelector('.ss-portal-app .ss-portal')||document.querySelector('body.ss-backend-ui #wpbody-content');
 if(!root)return;
 root.classList.add('ss-tabler-scope');
 const map=[
 ['.ss-portal__card,.ss-portal__workflow-card,.ssrd-card,.ssrd-kpi,.ssui-panel,.ss-backend-group','.card'],
 ['.ssui-btn:not(.ssui-btn--secondary):not(.ssui-btn--ghost),.ss-portal__hero-primary,.ssrd-button','.btn.btn-primary'],
 ['.ssui-btn--secondary,.ss-portal__button--outline','.btn.btn-outline-secondary'],
 ['.ssui-btn--ghost,.ssui-icon-button','.btn.btn-ghost-secondary'],
 ['.ssui-badge,.ssrd-badge','.badge'],
 ['.ss-portal__side-nav a','.nav-link'],
 ['.ssui-user-mark','.avatar'],
 ['.ss-portal__workspace-content input[type=text],.ss-portal__workspace-content input[type=search],.ss-portal__workspace-content input[type=email],.ss-portal__workspace-content input[type=date],.ss-portal__workspace-content input[type=number],.ss-portal__workspace-content textarea','.form-control'],
 ['.ss-portal__workspace-content select','.form-select'],
 ['.ssrd-table,.ssui-table table,.ss-backend-group table,table.wp-list-table','.table.table-vcenter'],
 ['.ssui-alert','.alert']
 ];
 for(const [selector,classes] of map)root.querySelectorAll(selector).forEach(node=>node.classList.add(...classes.slice(1).split('.')));
}
document.addEventListener('DOMContentLoaded',enhance);
document.addEventListener('ss-portal-content-ready',enhance);
if(document.readyState!=='loading')enhance();
})();
