/* Local pointer convenience only: dropping selects a stage, never sends a request. */
(function () {
    'use strict';
    var board = document.querySelector('.ss-kanban-board');
    var live = document.getElementById('ss-kanban-live');
    if (!board || !live) return;
    var dragged = null;
    board.addEventListener('dragstart', function (event) {
        var card = event.target.closest && event.target.closest('.ss-kanban-card');
        if (!card || !board.contains(card) || !event.dataTransfer) return;
        dragged = card;
        event.dataTransfer.effectAllowed = 'move';
        // No customer data in drag payload.
        event.dataTransfer.setData('text/plain', 'sparksprint-kanban-card');
    });
    function clear() {
        board.querySelectorAll('.is-target').forEach(function (column) { column.classList.remove('is-target'); });
    }
    board.addEventListener('dragover', function (event) {
        var column = event.target.closest && event.target.closest('.ss-kanban-column');
        if (!dragged || !column || !board.contains(column)) return;
        event.preventDefault();
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
        clear();
        column.classList.add('is-target');
    });
    board.addEventListener('drop', function (event) {
        var column = event.target.closest && event.target.closest('.ss-kanban-column');
        if (!dragged || !column || !board.contains(column)) return;
        event.preventDefault();
        var selector = dragged.querySelector('select[name="to_status"]');
        var button = dragged.querySelector('button[type="submit"]');
        var target = column.getAttribute('data-ss-stage') || '';
        if (selector && Array.from(selector.options).some(function (option) { return option.value === target; })) {
            board.querySelectorAll('.is-pending').forEach(function (card) { card.classList.remove('is-pending'); });
            selector.value = target;
            dragged.classList.add('is-pending');
            live.textContent = 'Stage selected: ' + target + '. Select Move stage to confirm. No change saved yet.';
            if (button) button.focus();
        }
        clear();
        dragged = null;
    });
    board.addEventListener('dragend', function () { clear(); dragged = null; });
})();
