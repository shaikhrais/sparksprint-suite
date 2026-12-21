(function () {
    'use strict';
    // In-memory state only. Nothing here submits a form, calls a service or writes storage.
    function createState(initial, stages) {
        const allowed = new Set(stages);
        const start = new Map(initial);
        const cards = new Map(start);
        return {
            move(id, target) {
                if (!cards.has(id) || !allowed.has(target)) return false;
                cards.set(id, target);
                return true;
            },
            stage(id) { return cards.get(id); },
            reset() { start.forEach((stage, id) => cards.set(id, stage)); },
            count(stage) {
                return Array.from(cards.values()).filter(value => value === stage).length;
            }
        };
    }
    if (typeof module !== 'undefined' && module.exports) module.exports = createState;
    if (typeof document === 'undefined') return;
    const board = document.getElementById('ss-demo-board');
    if (!board) return;
    const columns = Array.from(board.querySelectorAll('[data-demo-stage]'));
    const cards = Array.from(board.querySelectorAll('[data-demo-id]'));
    const status = document.getElementById('ss-demo-status');
    const state = createState(cards.map(card => [card.dataset.demoId, card.dataset.demoInitial]), columns.map(column => column.dataset.demoStage));
    function render() {
        cards.forEach(card => {
            const stage = state.stage(card.dataset.demoId);
            const column = columns.find(item => item.dataset.demoStage === stage);
            column.querySelector('[data-demo-cards]').appendChild(card);
            card.querySelector('[data-demo-target]').value = stage;
        });
        columns.forEach(column => {
            column.querySelector('[data-demo-count]').textContent = String(state.count(column.dataset.demoStage));
        });
    }
    cards.forEach(card => {
        const selector = card.querySelector('[data-demo-target]');
        const button = card.querySelector('[data-demo-move]');
        selector.disabled = false;
        button.disabled = false;
        button.addEventListener('click', () => {
            const target = selector.value;
            if (!state.move(card.dataset.demoId, target)) return;
            render();
            button.focus();
            status.textContent = card.querySelector('h3').textContent + ' moved to ' + target + ' in practice only.';
        });
    });
    document.getElementById('ss-demo-reset').addEventListener('click', () => {
        state.reset();
        render();
        status.textContent = 'Practice board reset. No real records affected.';
    });
})();
