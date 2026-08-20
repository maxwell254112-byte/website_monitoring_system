document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-toggle-password]');
    if (!button) {
        return;
    }
    event.preventDefault();
    var input = document.getElementById(button.getAttribute('data-toggle-password'));
    if (!input) {
        return;
    }
    var hidden = input.type === 'password';
    input.type = hidden ? 'text' : 'password';
    button.textContent = hidden ? 'Hide' : 'Show';
});

(function () {
    var select = document.querySelector('[data-auto-refresh]');
    if (!select) {
        return;
    }
    var key = 'wms_auto_refresh';
    var saved = localStorage.getItem(key);
    if (saved !== null) {
        select.value = saved;
    }
    var timer = null;
    function schedule() {
        if (timer) {
            clearTimeout(timer);
            timer = null;
        }
        var seconds = parseInt(select.value, 10) || 0;
        localStorage.setItem(key, String(seconds));
        if (seconds > 0) {
            timer = setTimeout(function () {
                window.location.reload();
            }, seconds * 1000);
        }
    }
    select.addEventListener('change', schedule);
    schedule();
})();

(function () {
    if (document.body.getAttribute('data-heartbeat') !== '1') {
        return;
    }
    var banner = document.getElementById('heartbeat-banner');
    function render(data) {
        if (!banner) {
            return;
        }
        var html = '';
        (data.notes || []).forEach(function (note) {
            var cls = note.ok ? 'alert-success' : 'alert-error';
            html += '<div class="alert ' + cls + '">' + String(note.text || '').replace(/[<>&]/g, function (c) {
                return ({ '<': '&lt;', '>': '&gt;', '&': '&amp;' })[c];
            }) + '</div>';
        });
        if (!html && data.down > 0) {
            html = '<div class="alert alert-error">' + data.down + ' website(s) currently DOWN. Telegram retry runs from this page.</div>';
        }
        banner.innerHTML = html;
    }
    setInterval(function () {
        fetch('heartbeat.php', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (res) { return res.json(); })
            .then(render)
            .catch(function () {});
    }, 45000);
})();
