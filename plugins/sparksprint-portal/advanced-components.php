<?php
/** Local advanced reusable UI examples. No records, persistence or network. */
defined('ABSPATH') || exit;
final class SparkSprint_Advanced_UI {
    static function render(): void {
        ?>
        <section id="ssks-advanced" class="ssks-library" aria-label="Advanced components">
            <h2>Advanced components</h2><p class="ssui-muted">Interactive local examples. No business records or external actions.</p>
            <div class="ssks-advanced-grid">
                <article class="ssui-panel" data-ssadv-table>
                    <h3>Searchable data table</h3>
                    <div class="ssadv-filters"><label>Search<input type="search" data-ssadv-search placeholder="Search example projects"></label><label>Status<select data-ssadv-filter><option value="">All</option><option>New</option><option>Review</option><option>Ready</option></select></label><label>Rows<select data-ssadv-size><option>3</option><option>6</option></select></label></div>
                    <div class="ssui-table" tabindex="0" role="region" aria-label="Example project table"><table><thead><tr><th scope="col"><button type="button" data-ssadv-sort="name">Project ↕</button></th><th scope="col"><button type="button" data-ssadv-sort="status">Status ↕</button></th><th scope="col"><button type="button" data-ssadv-sort="effort">Effort ↕</button></th></tr></thead><tbody data-ssadv-rows></tbody></table></div>
                    <div class="ssadv-actions"><button type="button" data-ssadv-prev>Previous</button><output data-ssadv-page role="status"></output><button type="button" data-ssadv-next>Next</button></div>
                </article>
                <article class="ssui-panel" data-ssadv-wizard>
                    <h3>Multi-step intake</h3><ol class="ssadv-wizard-steps"><li aria-current="step">Details</li><li>Scope</li><li>Review</li></ol>
                    <div data-ssadv-step><label>Example project name<input type="text" data-ssadv-name maxlength="60" required placeholder="Example project"></label></div>
                    <div data-ssadv-step hidden><label>Service<select data-ssadv-service><option>Website</option><option>SEO</option><option>Creative</option></select></label></div>
                    <div data-ssadv-step hidden><p data-ssadv-summary></p><p class="ssui-muted">Local preview only; nothing is submitted.</p></div>
                    <div class="ssadv-actions"><button type="button" data-ssadv-back disabled>Back</button><button class="ssui-btn" type="button" data-ssadv-forward>Next</button></div>
                </article>
                <article class="ssui-panel" data-ssadv-editor>
                    <h3>Formatted text editor</h3><div class="ssadv-actions"><button type="button" data-ssadv-format="strong"><strong>B</strong></button><button type="button" data-ssadv-format="em"><em>I</em></button><button type="button" data-ssadv-clear>Clear formatting</button></div>
                    <div class="ssadv-edit" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Example formatted text">Select text and choose a format.</div><small>Plain-text paste. No save or publishing.</small>
                </article>
                <article class="ssui-panel" data-ssadv-kanban>
                    <h3>Kanban board</h3><div class="ssadv-kanban"><div><h4>To do</h4><div data-ssadv-column="todo"><div class="ssadv-ticket" data-ssadv-ticket>Example design<select aria-label="Move example design"><option value="todo">To do</option><option value="review">Review</option><option value="done">Done</option></select></div></div></div><div><h4>Review</h4><div data-ssadv-column="review"><div class="ssadv-ticket" data-ssadv-ticket>Example copy<select aria-label="Move example copy"><option value="todo">To do</option><option value="review" selected>Review</option><option value="done">Done</option></select></div></div></div><div><h4>Done</h4><div data-ssadv-column="done"></div></div></div><output class="ssadv-output" role="status">Move a card using its status control.</output>
                </article>
                <article class="ssui-panel" data-ssadv-chart>
                    <h3>Interactive chart</h3><div class="ssadv-actions"><button type="button" data-ssadv-period="week" aria-pressed="true">Week</button><button type="button" data-ssadv-period="month" aria-pressed="false">Month</button></div>
                    <div class="ssadv-chart-bars" aria-label="Example values"><div><span data-ssadv-label>A</span><meter min="0" max="100" value="33"></meter><output>33</output></div><div><span data-ssadv-label>B</span><meter min="0" max="100" value="62"></meter><output>62</output></div><div><span data-ssadv-label>C</span><meter min="0" max="100" value="48"></meter><output>48</output></div></div><small>Illustrative values, not measurements.</small>
                </article>
                <article class="ssui-panel" data-ssadv-timeline>
                    <h3>Milestones and timeline</h3><ol class="ssadv-timeline"><li><label><input type="checkbox" checked> Project intake</label><small>Example milestone</small></li><li><label><input type="checkbox"> Draft review</label><small>Example milestone</small></li><li><label><input type="checkbox"> Delivery</label><small>Example milestone</small></li></ol><progress value="1" max="3" aria-label="Example milestones completed"></progress><output role="status">1 of 3 complete</output>
                </article>
            </div>
        </section>
        <?php
    }
}
