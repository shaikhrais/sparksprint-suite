<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;
final class Designer {
    public static function render(): void {
        if(!current_user_can('manage_options'))return;
        echo '<details class="ss-contract-designer" id="ss-contract-designer"><summary>PDF field designer (draft workspace)</summary>';
        echo '<p>Place fields on a local PDF. Explicit private draft storage is available only when configured. Neither local layout nor stored draft issues or signs an agreement or contacts clients.</p>';
        echo '<div class="ss-cd-toolbar"><label>Choose PDF <input type="file" accept="application/pdf,.pdf" data-cd-file></label><button type="button" class="button" data-cd-export disabled>Export field layout</button><label>Import layout <input type="file" accept="application/json,.json" data-cd-import></label><span role="status" data-cd-status>Choose a PDF to begin.</span></div>';
        PdfDrafts::render();
        echo '<div class="ss-cd-grid"><aside class="ss-cd-panel"><h3>Field palette</h3><label>Assigned to <select data-cd-role><option value="client">Client / recipient</option><option value="agency">Agency / provider</option><option value="prefill">Sender prefill</option><option value="system">System-generated</option></select></label><div data-cd-palette></div></aside><main class="ss-cd-document"><div class="ss-cd-toolbar"><button type="button" class="button" data-cd-prev disabled>Previous</button><span data-cd-page>Page 0 of 0</span><button type="button" class="button" data-cd-next disabled>Next</button></div><div class="ss-cd-sheet" data-cd-sheet><canvas data-cd-canvas></canvas><div class="ss-cd-overlay" data-cd-overlay></div></div></main><aside class="ss-cd-panel"><h3>Field properties</h3><p data-cd-empty>Select a field to edit.</p><div data-cd-properties hidden><label>Field name <input type="text" data-cd-name maxlength="80"></label><label>Assigned to <select data-cd-owner><option value="client">Client</option><option value="agency">Agency</option><option value="prefill">Sender prefill</option><option value="system">System</option></select></label><label><input type="checkbox" data-cd-required> Required</label><label>Width (%) <input type="number" min="1" max="100" data-cd-width></label><label>Height (%) <input type="number" min="1" max="100" data-cd-height></label><label>X (%) <input type="number" min="0" max="99" data-cd-x></label><label>Y (%) <input type="number" min="0" max="99" data-cd-y></label><button type="button" class="button" data-cd-remove>Remove field</button></div><h3>Fields on all pages</h3><ol data-cd-list></ol></aside></div></details>';
        wp_enqueue_style('ss-contract-designer',plugins_url('assets/designer.css',dirname(__DIR__).'/sparksprint-contracts.php'),array(),'0.2.5');
        wp_enqueue_script('ss-contract-designer',plugins_url('assets/designer.js',dirname(__DIR__).'/sparksprint-contracts.php'),array(),'0.2.5',true);
    }
}
