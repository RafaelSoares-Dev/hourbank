/**
 * @license GPL-3.0-or-later
 *
 * Tasks card of the GLPI dashboards: level filter, search and CSV link.
 * Cards are loaded by AJAX, so events are delegated from the document (bound once).
 */
(function () {
    if (window.hourbankTasksCard) {
        return;
    }
    window.hourbankTasksCard = true;

    var apply = function (box) {
        var level = (box.querySelector('[data-hb-level]') || {}).value || '';
        var term = ((box.querySelector('[data-hb-search]') || {}).value || '').toLowerCase().trim();
        var shown = 0;
        box.querySelectorAll('tbody tr[data-level]').forEach(function (r) {
            var ok = (!level || r.dataset.level === level)
                && (!term || r.dataset.title.indexOf(term) !== -1 || r.dataset.ticket.indexOf(term) !== -1);
            r.classList.toggle('d-none', !ok);
            if (ok) { shown++; }
        });
        var count = box.querySelector('[data-hb-count]');
        if (count) { count.textContent = shown; }
        // the CSV follows the chosen level
        var exp = box.querySelector('[data-hb-export]');
        if (exp) {
            var base = exp.getAttribute('href').replace(/&level=\d+/, '');
            exp.setAttribute('href', base + (level ? '&level=' + level.substring(1) : ''));
        }
    };
    var handler = function (e) {
        var box = e.target.closest && e.target.closest('[data-hb-card-tasks]');
        if (box && (e.target.matches('[data-hb-level]') || e.target.matches('[data-hb-search]'))) {
            apply(box);
        }
    };
    document.addEventListener('input', handler);
    document.addEventListener('change', handler);
})();

/**
 * The "Hour bank" dashboard is removed only by uninstalling the plugin (the server refuses it too):
 * its "Delete this dashboard" button is hidden while it is the current dashboard.
 */
(function () {
    if (window.hourbankNoDelete) {
        return;
    }
    window.hourbankNoDelete = true;

    var sync = function () {
        document.querySelectorAll('.dashboard').forEach(function (dash) {
            var select = dash.querySelector('.dashboard_select');
            var ours = select ? select.value === 'plugin-hourbank' : document.querySelector('[data-hb-report]') !== null;
            dash.querySelectorAll('.delete-dashboard').forEach(function (btn) {
                btn.classList.toggle('d-none', ours);
            });
        });
    };
    document.addEventListener('DOMContentLoaded', sync);
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('.dashboard_select')) {
            setTimeout(sync, 0);
        }
    });
    if (window.jQuery) {
        window.jQuery(document).ajaxComplete(sync);
    }
    sync();
})();
