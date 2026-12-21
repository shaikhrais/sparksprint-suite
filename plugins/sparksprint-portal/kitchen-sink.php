<?php
/** Original HTML5 component showcase, not vendor code. No records or outbound requests. */
defined('ABSPATH') || exit;
require_once __DIR__.'/advanced-components.php';
final class SparkSprint_Kitchen_Sink {
    static function examples(): array {
        return [
            'Accordion'=>'<details><summary>Section one</summary><p>Expandable content.</p></details><details><summary>Section two</summary><p>Another panel.</p></details>',
            'Alert'=>'<div class="ssui-alert ssui-alert--info">Information</div><div class="ssks-alert">Review required</div>',
            'App bar'=>'<div class="ssks-appbar"><span>☰</span><strong>Workspace</strong><span>●</span></div>',
            'Autocomplete'=>'<label>Service<input list="ssks-services" placeholder="Type service"></label><datalist id="ssks-services"><option>Website</option><option>SEO</option><option>Design</option></datalist>',
            'Avatars'=>'<div class="ssks-row"><span class="ssks-avatar">RS</span><span class="ssks-avatar ssks-green">AM</span><span class="ssks-avatar ssks-blue">+2</span></div>',
            'Backdrop'=>'<button type="button" class="ssui-btn" data-ssui-dialog-open="ssks-backdrop">Show backdrop</button><dialog id="ssks-backdrop"><p>Backdrop and focus preview.</p><button type="button" class="ssui-btn" data-ssui-dialog-close>Close</button></dialog>',
            'Badges'=>'<div class="ssks-row"><span class="ssui-badge ssui-badge--success">Ready</span><span class="ssui-badge ssui-badge--warning">Review</span></div>',
            'Bottom navigation'=>'<nav class="ssks-bottom"><a href="#ssks-demo">Overview</a><a href="#ssks-cards">Cards</a><a href="#ssks-charts">Charts</a></nav>',
            'Box'=>'<div class="ssks-box">Padded surface</div>',
            'Breadcrumbs'=>'<nav aria-label="Example breadcrumb"><a href="#ssks-demo">Library</a> / <span aria-current="page">Examples</span></nav>',
            'Button group'=>'<div class="ssks-group"><button type="button" data-ssks-choice aria-pressed="true">Day</button><button type="button" data-ssks-choice aria-pressed="false">Week</button><button type="button" data-ssks-choice aria-pressed="false">Month</button></div>',
            'Buttons'=>'<div class="ssks-row"><button type="button" class="ssui-btn" data-ssks-feedback>Primary</button><button type="button" class="ssui-btn ssui-btn--secondary" data-ssks-feedback>Outline</button><button type="button" disabled>Disabled</button></div><output class="ssks-output">Local preview</output>',
            'Cards'=>'<div class="ssks-mini-card"><strong>Project summary</strong><p>Example only</p><progress value="3" max="5"></progress></div>',
            'Checkboxes'=>'<label class="ssks-row"><input type="checkbox" checked> Approved</label><label class="ssks-row"><input type="checkbox"> Pending</label>',
            'Chips'=>'<div class="ssks-row"><span class="ssui-badge">Website</span><span class="ssui-badge ssui-badge--primary">SEO</span><span class="ssui-badge ssui-badge--success">Active</span></div>',
            'Container'=>'<div class="ssks-box"><div class="ssks-mini-card">Contained content</div></div>',
            'Dialogs'=>'<button type="button" class="ssui-btn ssui-btn--secondary" data-ssui-dialog-open="ssks-dialog">Open</button><dialog id="ssks-dialog"><h4>Local confirmation</h4><p>No business changes.</p><button type="button" class="ssui-btn" data-ssui-dialog-close>Done</button></dialog>',
            'Dividers'=>'<span>First section</span><hr><span>Second section</span>',
            'Drawers'=>'<details class="ssks-drawer"><summary>Open panel</summary><nav><a href="#ssks-demo">Overview</a><br><a href="#ssks-cards">Cards</a></nav></details>',
            'Floating action button'=>'<button type="button" class="ssks-fab" data-ssks-feedback aria-label="Example add">+</button><output class="ssks-output">Local preview</output>',
            'Grid'=>'<div class="ssks-minigrid"><span>One</span><span>Two</span><span>Three</span></div>',
            'Grid legacy'=>'<div class="ssks-flexgrid"><span>One</span><span>Two</span><span>Three</span></div>',
            'Image list'=>'<div class="ssks-minigrid"><span class="ssks-media">A</span><span class="ssks-media">B</span><span class="ssks-media">C</span></div>',
            'Links'=>'<a href="#ssks-cards">Go to card examples</a>',
            'Lists'=>'<ul class="ssks-list"><li>Website design</li><li>Content</li><li>Reporting</li></ul>',
            'Masonry'=>'<div class="ssks-masonry"><span>One</span><span>Longer sample panel</span><span>Three</span><span>Four</span></div>',
            'Menus'=>'<details><summary>Actions</summary><ul class="ssks-list"><li><button type="button" data-ssks-feedback>Review</button></li><li><button type="button" data-ssks-feedback>Preview</button></li></ul></details><output class="ssks-output">Local preview</output>',
            'Modal'=>'<button type="button" class="ssui-btn" data-ssui-dialog-open="ssks-modal">Open modal</button><dialog id="ssks-modal"><p>Only the local preview is active.</p><button type="button" class="ssui-btn" data-ssui-dialog-close>Close</button></dialog>',
            'Number field'=>'<label>Quantity<input type="number" min="0" max="10" value="2"></label>',
            'Pagination'=>'<div class="ssks-group"><button type="button" data-ssks-choice aria-pressed="true">1</button><button type="button" data-ssks-choice aria-pressed="false">2</button><button type="button" data-ssks-choice aria-pressed="false">3</button></div>',
            'Paper'=>'<div class="ssks-mini-card">Elevated surface</div><div class="ssks-box">Outlined surface</div>',
            'Popover'=>'<details><summary>More information</summary><p class="ssks-mini-card">Context information</p></details>',
            'Popper'=>'<details><summary>Anchor + panel</summary><div class="ssks-mini-card">Local anchored content</div></details>',
            'Progress'=>'<label>Complete <progress value="60" max="100">60%</progress></label><meter min="0" max="100" value="40">40%</meter>',
            'Radio buttons'=>'<fieldset><legend>Option</legend><label><input type="radio" name="ssks-radio" checked> A</label><label><input type="radio" name="ssks-radio"> B</label></fieldset>',
            'Rating'=>'<label>Rating <input type="range" min="1" max="5" value="3" data-ssks-range><output class="ssks-output">3 / 5</output></label>',
            'Selects'=>'<label>Category<select><option>All</option><option>Website</option><option>Marketing</option></select></label>',
            'Skeleton'=>'<div class="ssui-placeholder" role="img" aria-label="Static loading placeholder"><span></span><span></span><span></span></div>',
            'Slider'=>'<label>Level<input type="range" min="0" max="100" value="25" data-ssks-range><output class="ssks-output">25</output></label>',
            'Snackbars'=>'<button type="button" class="ssui-btn" data-ssks-feedback>Show message</button><output class="ssks-output" role="status">Local preview</output>',
            'Speed dial'=>'<details><summary class="ssks-fab" aria-label="Show actions">+</summary><div class="ssks-row"><button type="button" data-ssks-feedback>Task</button><button type="button" data-ssks-feedback>Note</button></div></details><output class="ssks-output">Local preview</output>',
            'Stack'=>'<div class="ssks-stack"><span>First</span><span>Second</span><span>Third</span></div>',
            'Steppers'=>'<ol class="ssks-steps"><li>Intake</li><li>Review</li><li>Delivery</li></ol>',
            'Switches'=>'<label class="ssks-row"><input type="checkbox" role="switch" checked> Enabled</label>',
            'Table'=>'<table><thead><tr><th>Item</th><th>Status</th></tr></thead><tbody><tr><td>Example</td><td>Ready</td></tr></tbody></table>',
            'Tabs'=>'<div class="ssks-group"><button type="button" data-ssks-choice aria-pressed="true">Overview</button><button type="button" data-ssks-choice aria-pressed="false">Details</button></div><small>Full keyboard tabs shown above.</small>',
            'Text fields'=>'<label>Text<input type="text" placeholder="Example"></label><label>Note<textarea rows="2"></textarea></label>',
            'Timeline'=>'<ol class="ssks-timeline"><li>Intake</li><li>Review</li><li>Delivery</li></ol>',
            'Toggle button'=>'<div class="ssks-group"><button type="button" data-ssks-choice aria-pressed="true">List</button><button type="button" data-ssks-choice aria-pressed="false">Grid</button></div>',
            'Tooltips'=>'<button type="button" title="Example tooltip" aria-describedby="ssks-tooltip">Hover or focus</button><small id="ssks-tooltip">Example tooltip</small>',
            'Transfer list'=>'<label>Available<select multiple><option>A</option><option>B</option></select></label><button type="button" data-ssks-transfer>Move selected →</button><label>Selected<select multiple data-ssks-target></select></label>',
            'Transitions'=>'<details class="ssks-transition"><summary>Expand</summary><div class="ssks-box">Reduced-motion friendly preview</div></details>',
            'Typography'=>'<strong class="ssks-display">Heading</strong><p>Body text</p><small>Secondary caption</small>',
        ];
    }
    static function charts(): array {
        $line='<polyline points="10,88 45,70 80,75 115,43 150,50 190,15" fill="none" stroke="#6554d9" stroke-width="4"/>';
        return [
            'Area'=>'<path d="M10 88L45 70L80 75L115 43L150 50L190 15V100H10Z" fill="#e5e1ff"/>'.$line,
            'Line'=>$line,
            'Column'=>'<g fill="#6554d9"><rect x="20" y="70" width="24" height="30" rx="3"/><rect x="65" y="45" width="24" height="55" rx="3"/><rect x="110" y="62" width="24" height="38" rx="3"/><rect x="155" y="15" width="24" height="85" rx="3"/></g>',
            'Bar'=>'<g fill="#6554d9"><rect x="10" y="10" width="140" height="18" rx="3"/><rect x="10" y="40" width="85" height="18" rx="3"/><rect x="10" y="70" width="170" height="18" rx="3"/></g>',
            'Donut'=>'<circle cx="100" cy="50" r="35" fill="none" stroke="#e4e7ec" stroke-width="13"/><circle cx="100" cy="50" r="35" fill="none" stroke="#6554d9" stroke-width="13" pathLength="100" stroke-dasharray="65 35" transform="rotate(-90 100 50)"/><text x="100" y="55" text-anchor="middle">65%</text>',
            'Radial'=>'<path d="M45 90A55 55 0 0 1 155 90" fill="none" stroke="#e4e7ec" stroke-width="12"/><path d="M45 90A55 55 0 0 1 155 90" fill="none" stroke="#6554d9" stroke-width="12" pathLength="100" stroke-dasharray="75 100"/><text x="100" y="82" text-anchor="middle">75%</text>'
        ];
    }
    static function card_examples(): array {
        return [
            'Basic'=>'<strong>Project summary</strong><p>Example card.</p>',
            'Outlined'=>'<div class="ssks-box">Outlined information</div>',
            'Image media'=>'<div class="ssks-media">Image placeholder</div><strong>Portfolio item</strong>',
            'Media'=>'<div class="ssks-media">Media preview</div><p>Original placeholder only.</p>',
            'Action area'=>'<a href="#ssks-charts" class="ssks-mini-card">View charts →</a>',
            'Multiple actions'=>'<div class="ssks-row"><button type="button" class="ssui-btn" data-ssks-feedback>Preview</button><button type="button" data-ssks-feedback>Review</button></div><output class="ssks-output">Local preview</output>',
            'Selectable'=>'<label class="ssks-box"><input type="checkbox"> Select example</label>',
            'Review'=>'<span class="ssks-avatar">AM</span><p>Sample rating: 4 / 5</p>',
            'Media control'=>'<label>Sample volume<input type="range" min="0" max="100" value="50" data-ssks-range><output class="ssks-output">50</output></label>',
        ];
    }
    /** Reference dashboard patterns, never connected to fictional accounts or transactions. */
    static function widgets(): array {
        return [
            'Project'=>['Summary'=>'number','Overdue'=>'number','Issues'=>'number','Features'=>'number','Issue activity'=>'Area','Task distribution'=>'Donut','Schedule'=>'list','Team members'=>'list','Yearly expenses'=>'Column','Budget details'=>'table','Weekly expenses'=>'Line','Budget distribution'=>'Donut','Monthly expenses'=>'Bar'],
            'Finance'=>['Current statement'=>'number','Budget'=>'Radial','Account balance'=>'number','Previous statement'=>'number','Recent transactions'=>'table'],
            'Analytics'=>['Language'=>'Bar','Visitors vs page views'=>'Area','Age'=>'Column','Conversions'=>'number','New vs returning'=>'Donut','Visits'=>'Line','Gender'=>'Donut','Impressions'=>'number','Visitor overview'=>'Area'],
            'Market reference'=>['Watchlist'=>'list','Market chart'=>'Line','Value summary'=>'number','Buy/sell form'=>'excluded']
        ];
    }
    static function widget_preview($kind): string {
        $charts=self::charts();
        if(isset($charts[$kind]))return '<svg viewBox="0 0 200 108" role="img" aria-label="Fictional chart example">'.$charts[$kind].'</svg>';
        if($kind==='number')return '<strong class="ssks-display">24</strong><p>Example value</p>';
        if($kind==='list')return '<ul class="ssks-list"><li>Sample item A</li><li>Sample item B</li></ul>';
        if($kind==='table')return '<table><thead><tr><th>Example</th><th>Value</th></tr></thead><tbody><tr><td>A</td><td>2</td></tr><tr><td>B</td><td>4</td></tr></tbody></table>';
        return '<p>Not applicable to the agency. No trading or transaction action.</p>';
    }
    static function render(): void {
        echo '<section id="ssks-demo" class="ssks-library" aria-label="Extended component showcase"><h2>Kitchen sink</h2><p class="ssui-muted">Original local examples of 53 reference families. No record changes, provider requests or vendor source. Some advanced frameworks are represented by simpler native equivalents.</p><div class="ssks-grid">';
        foreach(self::examples() as $name=>$body)echo '<article class="ssui-panel ssks-example" data-ssks-family="'.esc_attr($name).'"><h3>'.esc_html($name).'</h3>'.$body.'</article>';
        echo '</div><h2 id="ssks-cards">Card variations</h2><div class="ssks-grid">';
        foreach(self::card_examples() as $name=>$body)echo '<article class="ssui-panel ssks-example" data-ssks-card><h3>'.esc_html($name).'</h3>'.$body.'</article>';
        echo '</div><h2 id="ssks-charts">Chart examples</h2><p class="ssui-muted">All values are fictional component previews. The owner dashboard uses real saved records.</p><div class="ssks-grid">';
        foreach(self::charts() as $name=>$svg)echo '<article class="ssui-panel ssks-example" data-ssks-chart><h3>'.esc_html($name).'</h3><svg viewBox="0 0 200 108" role="img" aria-label="'.esc_attr($name.' example with fictional data').'">'.$svg.'</svg></article>';
        echo '</div><h2 id="ssks-widgets">Dashboard widget patterns</h2><p class="ssui-muted">Fictional sample values, not business records. Market/trading actions are excluded.</p>';
        foreach(self::widgets() as $group=>$widgets){
            echo '<h3>'.esc_html($group).'</h3><div class="ssks-grid">';
            foreach($widgets as $name=>$kind)echo '<article class="ssui-panel ssks-example" data-ssks-widget><h3>'.esc_html($name).'</h3>'.self::widget_preview($kind).'</article>';
            echo '</div>';
        }
        SparkSprint_Advanced_UI::render(); echo '</section>';
    }
}
