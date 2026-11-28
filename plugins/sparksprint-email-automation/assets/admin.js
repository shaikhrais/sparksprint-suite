(function () {
    'use strict';
    function refresh(step) {
        var select = step.querySelector('.ss-ea-type select');
        if (!select) return;
        step.querySelectorAll('[data-type]').forEach(function (group) {
            var active = group.dataset.type === select.value;
            group.hidden = !active;
            group.querySelectorAll('input,select,textarea').forEach(function (input) {
                input.disabled = !active;
            });
        });
        step.classList.toggle('ss-ea-unused', !select.value);
    }
    document.querySelectorAll('.ss-ea-step').forEach(function (step) {
        var select = step.querySelector('.ss-ea-type select');
        if (select) select.addEventListener('change', function () { refresh(step); });
        refresh(step);
    });
})();
