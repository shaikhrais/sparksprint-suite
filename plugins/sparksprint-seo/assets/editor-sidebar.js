(function (wp, report) {
    'use strict';
    if (!report || !wp || !wp.element || !wp.plugins) return;
    const editor = wp.editor && wp.editor.PluginSidebar ? wp.editor : wp.editPost;
    if (!editor || !editor.PluginSidebar || !editor.PluginSidebarMoreMenuItem) return;
    const h = wp.element.createElement;
    const panelName = 'sparkseo-saved-checklist';
    const content = h('div', {className: 'sparkseo-editor-checklist'},
        h('p', {className: 'sparkseo-score'}, report.score === null ? 'Not measured' : report.score + '/100'),
        h('p', null, h('strong', null, 'Saved-content checklist'), h('br'), report.measured + ' scored / ' + report.rows.length + ' total checks'),
        h('p', null, 'Editorial checklist only; not a ranking prediction. Save/update and reload to refresh. Edit values in the SparkSprint SEO metadata box below the content editor.'),
        (report.links || []).map(function (link) {
            return h('p', {key: link.url}, h('a', {href: link.url,
                target: link.new_tab ? '_blank' : undefined, rel: link.new_tab ? 'noopener noreferrer' : undefined
            }, link.label));
        }),
        report.rendered ? h('p', null, h('strong', null, 'Separate rendered audit evidence'), h('br'), report.rendered.summary) : null,
        h('ul', null, report.rows.map(function (row, i) {
            return h('li', {key: i, className: 'sparkseo-check-' + row.status},
                h('strong', null, row.status.charAt(0).toUpperCase() + row.status.slice(1) + ' — ' + row.label),
                h('br'), row.evidence,
                row.status !== 'pass' && row.action ? h('p', null, row.action) : null
            );
        })),
        report.ai_search ? h('details', null,
            h('summary', null, h('strong', null, 'AI search visibility')),
            h('p', null, report.ai_search.summary),
            h('p', null, report.ai_search.sitemap),
            report.ai_search.audit_url ? h('p', null, h('a', {href: report.ai_search.audit_url, target: '_blank', rel: 'noopener noreferrer'}, 'Review AI search crawler evidence')) : null,
            h('ul', null, report.ai_search.providers.map(function (row) {
                return h('li', {key: row[0]}, h('strong', null, row[0]), ' (' + row[2] + ')', row[1] ? ': ' + row[1] : '', h('br'), row[3], h('br'), row[5], ' ', h('a', {href: row[4], target: '_blank', rel: 'noopener noreferrer'}, 'Official guidance'));
            }))
        ) : null
    );
    wp.plugins.registerPlugin('sparkseo-editor-checklist', {
        render: function () {
            return h(wp.element.Fragment, null,
                h(editor.PluginSidebarMoreMenuItem, {target: panelName, icon: 'chart-bar'}, 'SparkSprint SEO'),
                h(editor.PluginSidebar, {name: panelName, title: 'SparkSprint SEO Checklist', icon: 'chart-bar'}, content)
            );
        }, icon: 'chart-bar'
    });
}(window.wp, window.sparkseoSavedChecklist));
