<?php
/** Original SparkSprint HTML5 component primitives. No third-party template source or assets. */
defined('ABSPATH') || exit;
final class SparkSprint_Portal_UI {
    const VERSION='1.0.0';
    /** Fixed local token asset for private self-contained renderers (no external fetch). */
    static function tokens_css() {
        $file=__DIR__.'/assets/ui-tokens.css';
        $css=is_readable($file)?file_get_contents($file):false;
        return is_string($css)?$css:'';
    }

    /** Original line icons; fixed internal vocabulary and no caller-supplied SVG markup. */
    static function icon($name,$size=20) {
        $paths=array(
            'menu'=>'M4 6h16M4 12h16M4 18h16',
            'home'=>'m3 10 9-7 9 7v10h-6v-6H9v6H3z',
            'dashboard'=>'M3 3h8v8H3zM13 3h8v5h-8zM3 13h8v8H3zM13 10h8v11h-8z',
            'growth'=>'M4 19h16M6 15l4-4 3 3 6-7m-5 0h5v5',
            'users'=>'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M17 4a4 4 0 0 1 0 7m1 3a5 5 0 0 1 4 5v2',
            'folder'=>'M3 6h7l2 3h9v11H3z',
            'mail'=>'M3 5h18v14H3zM3 6l9 7 9-7',
            'phone'=>'M5 3h4l2 5-3 2c2 4 3 5 7 7l2-3 5 2v4c0 1-1 2-2 2C10 21 3 14 3 5c0-1 1-2 2-2z',
            'settings'=>'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8M10 2h4l1 3 3 1 3-1 2 4-2 2v2l2 2-2 4-3-1-3 1-1 3h-4l-1-3-3-1-3 1-2-4 2-2v-2L1 9l2-4 3 1 3-1z',
            'arrow'=>'M5 12h14m-6-6 6 6-6 6',
            'external'=>'M13 4h7v7m0-7L10 14M20 14v6H4V4h6',
            'library'=>'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
            'check'=>'m5 12 4 4L19 6',
            'clock'=>'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20m0 5v5l4 2',
            'shield'=>'M12 3 3 7v5c0 5 4 8 9 10 5-2 9-5 9-10V7z',
            'search'=>'M10 3a7 7 0 1 0 0 14 7 7 0 0 0 0-14m5 12 6 6',
            'close'=>'m6 6 12 12M18 6 6 18',
            'warning'=>'M12 3 2 20h20zM12 9v4m0 4h.01',
            'info'=>'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20m0 9v6m0-10h.01',
            'doc'=>'M5 3h10l4 4v14H5zM14 3v5h5M8 12h8m-8 4h8',
            'layers'=>'m12 3 10 5-10 5L2 8zm10 9-10 5-10-5m20 4-10 5-10-5',
            'money'=>'M4 6h16v12H4zM8 12h.01m8 0h.01M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6'
        );
        $path=$paths[$name]??$paths['doc'];$size=in_array($size,array(16,20,24,32),true)?$size:20;
        return '<svg class="ssui-icon" width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="'.esc_attr($path).'"/></svg>';
    }
    static function group_icon($group) {
        return array('Dashboard'=>'dashboard','Growth and sales'=>'growth','Clients and operations'=>'users',
            'Marketing and communications'=>'mail','User management'=>'users','System'=>'settings',
            'Overview'=>'home','My assigned work'=>'folder','My delivery work'=>'folder','Customer relationships'=>'users','My business'=>'folder')[$group]??'doc';
    }
    static function nav_icon($label,$group) {
        $text=strtolower((string)$label);
        foreach(array('library'=>'library','founder'=>'growth','report'=>'doc','call'=>'phone','mail'=>'mail',
            'billing'=>'money','invoice'=>'money','subscription'=>'money','audit'=>'shield','backup'=>'shield','user'=>'users',
            'customer'=>'users','workflow'=>'layers','creative'=>'layers','setting'=>'settings','overview'=>'home') as $word=>$icon){
            if(strpos($text,$word)!==false)return $icon;
        }
        return self::group_icon($group);
    }
    static function badge($label,$tone='neutral',$icon='') {
        $tone=in_array($tone,array('neutral','primary','success','warning','danger','info'),true)?$tone:'neutral';
        return '<span class="ssui-badge ssui-badge--'.$tone.'">'.($icon!==''?self::icon($icon,16):'').'<span>'.esc_html($label).'</span></span>';
    }
    static function toolbar($role,$workspace) {
        $label=SparkSprint_Portal::role_label(wp_get_current_user());
        $home=$role==='administrator'?SparkSprint_Portal::admin_entrance():SparkSprint_Portal::url();
        $current=array('founder'=>'Founder reporting','components'=>'UI component library')[$workspace]??'Overview';
        echo '<div class="ssui-toolbar"><div class="ssui-toolbar-main"><button type="button" class="ssui-icon-button" data-ssui-menu-toggle aria-label="Toggle workspace menu" aria-controls="ss-portal-nav-details" aria-expanded="true">'.self::icon('menu').'</button><div class="ssui-toolbar-title"><nav aria-label="Workspace breadcrumb"><a href="'.esc_url($home).'">Workspace</a><span aria-hidden="true">/</span><span aria-current="page">'.esc_html($current).'</span></nav><h1 class="ss-app-title">'.esc_html($label).' dashboard</h1></div></div><div class="ssui-toolbar-actions">'.self::badge('Private session','neutral','shield');
        if($role==='administrator'&&SparkSprint_Portal::admin_view()==='admin'&&current_user_can('manage_options'))echo '<a class="ssui-toolbar-link" href="'.esc_url(SparkSprint_Portal::components_url()).'">'.self::icon('library',20).'<span>UI library</span></a>';
        echo '<span class="ssui-toolbar-account" title="'.esc_attr($label).'">'.self::icon('users',20).'<span>'.esc_html($label).'</span></span></div></div>';
    }

    /** Small original registry, deliberately separate from the reference source inventory. */
    static function families() {
        return array(
            array('App shell and responsive layout','Implemented','Every authenticated portal page'),
            array('Navigation, search and compact toolbar','Implemented','Actual role navigation and owner workspace'),
            array('Design tokens and typography','Implemented','Opt-in private SparkSprint surfaces'),
            array('Cards and page surfaces','Implemented','Owner, staff and customer workspace'),
            array('Buttons and fixed SVG icons','Implemented','Actual navigation and shared catalogue'),
            array('Form controls and validation affordance','Implemented','Existing native module forms'),
            array('Tables and overflow regions','Implemented','Existing reports, records and catalogue'),
            array('Status badges and alerts','Implemented','Workspace chrome and shared catalogue'),
            array('Tabs and keyboard navigation','Implemented','Local component example; reusable'),
            array('Dialog and disclosure','Implemented','Local component example; reusable'),
            array('Progress, meter and state placeholders','Implemented','Local component example; existing metric widgets remain unchanged'),
            array('Private login, authorization and session','Existing WordPress','No new authentication framework'),
            array('Charts and business metrics','Existing modules','Real existing dashboard data; no new chart engine'),
            array('Theme selector and three vendor layout variants','Not ported','Current single responsive native shell'),
            array('React / Material UI runtime and vendor demos','Not ported','No vendor code or assets shipped'),
            array('Advanced route infrastructure and vendor auth examples','Not ported','Existing WordPress routing and record permissions retained')
        );
    }

    /** Component catalogue is a presentation-only owner view, never a record endpoint. */
    static function render_catalog() {
        if(!is_user_logged_in()||!current_user_can('manage_options')||SparkSprint_Portal::admin_view()!=='admin'||SparkSprint_Portal::owner_workspace()!=='components')return;
        echo '<section id="ssui-library" class="ssui-catalog" aria-labelledby="ssui-catalog-title"><header class="ssui-catalog-intro"><div><p class="ssui-kicker">SPARKSPRINT UI SYSTEM · '.esc_html(self::VERSION).'</p><h2 id="ssui-catalog-title">Component library</h2><p>Reusable HTML5 components for the private business workspace. Interaction examples are local previews only; they do not write records, send messages or trigger provider actions.</p></div><a class="ssui-btn ssui-btn--secondary" href="'.esc_url(SparkSprint_Portal::admin_entrance()).'">'.self::icon('home',20).'Back to overview</a></header>';
        echo '<div class="ssui-catalog-grid">';
        echo '<article class="ssui-panel"><h3>01 · Design tokens</h3><p>Consistent neutral surfaces and accessible accents.</p><div class="ssui-palette">';
        foreach(array('navy'=>'Navigation','brand'=>'Primary','surface'=>'Surface','muted'=>'Secondary text','success'=>'Success','warning'=>'Warning','danger'=>'Error','info'=>'Information') as $key=>$label)echo '<div><span class="ssui-swatch ssui-swatch--'.esc_attr($key).'"></span><small>'.esc_html($label).'</small></div>';
        echo '</div><p class="ssui-muted">System typography, 4/8/12/16/24px spacing, reusable border radius and focus rings.</p></article>';
        echo '<article class="ssui-panel"><h3>02 · Buttons &amp; icons</h3><p>Native keyboard-operable controls.</p><div class="ssui-demo-row"><button type="button" class="ssui-btn" data-ssui-demo-result="Primary button activated.">'.self::icon('check',20).'Primary</button><button type="button" class="ssui-btn ssui-btn--secondary" data-ssui-demo-result="Secondary button activated.">Secondary</button><button type="button" class="ssui-btn ssui-btn--ghost" data-ssui-demo-result="Text action activated.">Text action</button><button type="button" class="ssui-btn" disabled>Disabled</button><button type="button" class="ssui-icon-button" aria-label="Preview icon action" data-ssui-demo-result="Icon action activated.">'.self::icon('info').'</button></div><div class="ssui-demo-result" role="status" aria-live="polite">Try an enabled control.</div></article>';
        echo '<article class="ssui-panel"><h3>03 · Status badges</h3><p>Labels remain readable without color.</p><div class="ssui-demo-row">'.self::badge('Ready','success','check').self::badge('Review','warning','clock').self::badge('Blocked','danger','warning').self::badge('Information','info','info').self::badge('Unknown','neutral').self::badge('Active','primary').'</div><div class="ssui-alert ssui-alert--info">'.self::icon('info').'<span>These are component states, not business record statuses.</span></div></article>';
        echo '<article class="ssui-panel"><h3>04 · Form controls</h3><p>HTML labels, constraints and keyboard support. No submission endpoint.</p><div class="ssui-form-grid"><label>Text field<input type="text" placeholder="Example text" maxlength="80"></label><label>Select option<select><option>Choose a sample option</option><option>Option A</option><option>Option B</option></select></label><label>Date<input type="date"></label><label>Number<input type="number" min="0" step="1" placeholder="0"></label></div><label class="ssui-check"><input type="checkbox">Sample checkbox</label><fieldset><legend>Sample radio controls</legend><label class="ssui-check"><input type="radio" name="ssui_demo_choice">Option A</label><label class="ssui-check"><input type="radio" name="ssui_demo_choice">Option B</label></fieldset><label>Multiline note<textarea rows="2" placeholder="Local preview only"></textarea></label></article>';
        echo '<article class="ssui-panel"><h3>05 · Tab navigation</h3><p>Arrow, Home and End keyboard support; each tab controls a local panel.</p><div class="ssui-tabs" data-ssui-tabs><div role="tablist" aria-label="Sample tabs"><button type="button" role="tab" id="ssui-tab-overview" aria-selected="true" aria-controls="ssui-panel-overview">Overview</button><button type="button" role="tab" id="ssui-tab-details" aria-selected="false" aria-controls="ssui-panel-details" tabindex="-1">Details</button><button type="button" role="tab" id="ssui-tab-notes" aria-selected="false" aria-controls="ssui-panel-notes" tabindex="-1">Notes</button></div><div role="tabpanel" id="ssui-panel-overview" aria-labelledby="ssui-tab-overview" tabindex="0">Overview panel preview.</div><div role="tabpanel" id="ssui-panel-details" aria-labelledby="ssui-tab-details" tabindex="0" hidden>Details panel preview.</div><div role="tabpanel" id="ssui-panel-notes" aria-labelledby="ssui-tab-notes" tabindex="0" hidden>Notes panel preview.</div></div></article>';
        echo '<article class="ssui-panel"><h3>06 · Dialog &amp; disclosure</h3><p>Native modal focus, Escape close and expandable details.</p><button type="button" class="ssui-btn ssui-btn--secondary" data-ssui-dialog-open="ssui-example-dialog">'.self::icon('layers').'Open dialog</button><details class="ssui-disclosure"><summary>Expandable details</summary><p>Useful when a workflow includes optional configuration.</p></details><dialog id="ssui-example-dialog" aria-labelledby="ssui-dialog-title"><div class="ssui-dialog-head"><h3 id="ssui-dialog-title">Component preview</h3><button type="button" class="ssui-icon-button" data-ssui-dialog-close aria-label="Close dialog">'.self::icon('close').'</button></div><p>This is a local demonstration; there is no record action.</p><button type="button" class="ssui-btn" data-ssui-dialog-close>Close</button></dialog></article>';
        echo '<article class="ssui-panel ssui-panel--wide"><h3>07 · Responsive table</h3><p>Component properties, not fabricated customer or financial data.</p><div class="ssui-table" tabindex="0" role="region" aria-label="Example component table"><table><thead><tr><th scope="col">Component</th><th scope="col">Semantics</th><th scope="col">Accessibility</th><th scope="col">Type</th></tr></thead><tbody>';
        foreach(array(array('Primary action','button','Keyboard focus','Control'),array('Disclosure','details / summary','Native expanded state','Navigation'),array('Status label','Text + icon','Color-independent meaning','Feedback'),array('Data table','table / th','Column headings','Information')) as $row){echo '<tr>';foreach($row as $i=>$cell)echo $i===0?'<th scope="row">'.esc_html($cell).'</th>':'<td>'.esc_html($cell).'</td>';echo '</tr>';}
        echo '</tbody></table></div></article>';
        echo '<article class="ssui-panel"><h3>08 · Progress and state</h3><p>Native progress, meter and placeholder previews. Values are arbitrary component examples, not measured business results.</p><label>Sample progress <progress value="3" max="5">3 of 5</progress><small>Component preview · 3 of 5</small></label><label>Sample level <meter min="0" max="10" value="6">6 of 10</meter><small>Component preview · 6 of 10</small></label><div class="ssui-placeholder" role="img" aria-label="Example static loading placeholder"><span></span><span></span><span></span></div><p class="ssui-muted">Static state preview, not an actual pending request.</p></article>';
        echo '<article class="ssui-panel"><h3>09 · Identity and empty states</h3><p>Generic identity icon, role labels and an empty-state illustration.</p><div class="ssui-identity-example"><span class="ssui-user-mark">'.self::icon('users',24).'</span><div><strong>Example identity</strong><br><small>Component preview only</small></div></div><div class="ssui-empty">'.self::icon('folder',32).'<strong>Empty state</strong><p>Explain what is missing and offer a real next step in a business screen.</p></div></article>';
        echo '<article class="ssui-panel ssui-panel--wide"><h3>10 · Implemented component inventory</h3><p>Reference inventory reviewed for architecture only. The vendor inventory includes 389 separate source entries; that is not a claim that every vendor component has been ported. Original reusable families and retained existing workspaces are listed separately.</p><div class="ssui-table" tabindex="0" role="region" aria-label="Original component inventory"><table><thead><tr><th scope="col">Family</th><th scope="col">Status</th><th scope="col">Applied scope</th></tr></thead><tbody>';
        foreach(self::families() as $family)echo '<tr><th scope="row">'.esc_html($family[0]).'</th><td>'.self::badge($family[1],$family[1]==='Implemented'?'success':($family[1]==='Not ported'?'warning':'neutral')).'</td><td>'.esc_html($family[2]).'</td></tr>';
        echo '</tbody></table></div><ul class="ssui-family-list"><li>'.self::badge('Native HTML5','primary').'</li><li>'.self::badge('No vendor source','neutral').'</li><li>'.self::badge('No external network','success').'</li><li>'.self::badge('Existing role gates','info').'</li></ul></article>';
        echo '</div></section>';
    }
}
