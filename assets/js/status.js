(function () {
    var seconds = parseInt(document.body.getAttribute('data-refresh') || '60', 10);
    var countEl = document.getElementById('sp-count');
    var left = seconds;
    setInterval(function () {
        left -= 1;
        if (countEl) {
            countEl.textContent = String(Math.max(0, left));
        }
        if (left <= 0) {
            window.location.reload();
        }
    }, 1000);

    document.querySelectorAll('.sp-row-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var row = btn.closest('.sp-row');
            var open = row.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    document.querySelectorAll('.sp-filter').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.sp-filter').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            var filter = btn.getAttribute('data-filter');
            document.querySelectorAll('.sp-row').forEach(function (row) {
                var state = row.getAttribute('data-state');
                var show = filter === 'all'
                || (filter === 'up' && (state === 'up' || state === 'degraded'))
                || (filter === 'degraded' && state === 'degraded')
                || (filter === 'down' && state === 'down');
                row.classList.toggle('is-hidden', !show);
            });
        });
    });

    var fullBtn = document.getElementById('sp-full');
    if (fullBtn) {
        fullBtn.addEventListener('click', function () {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen();
            } else {
                document.exitFullscreen();
            }
        });
    }

    var copyBtn = document.getElementById('sp-copy');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var url = new URL('status.php', window.location.href).href;
            if (window.location.pathname.indexOf('/admin/') !== -1) {
                url = new URL('../status.php', window.location.href).href;
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(function () {
                    copyBtn.textContent = 'Copied';
                    setTimeout(function () { copyBtn.textContent = 'Copy public link'; }, 1500);
                });
            } else {
                window.prompt('Copy this status page URL', url);
            }
        });
    }

    var soundBtn = document.getElementById('sp-sound');
    var hasDown = document.body.getAttribute('data-has-down') === '1';
    function beep() {
        try {
            var ctx = new (window.AudioContext || window.webkitAudioContext)();
            var osc = ctx.createOscillator();
            var gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = 880;
            gain.gain.value = 0.05;
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            setTimeout(function () { osc.stop(); ctx.close(); }, 220);
        } catch (e) {}
    }
    if (soundBtn) {
        var saved = localStorage.getItem('wms_status_sound') === '1';
        soundBtn.setAttribute('data-on', saved ? '1' : '0');
        soundBtn.textContent = saved ? 'Alert sound on' : 'Alert sound off';
        if (saved && hasDown) {
            beep();
        }
        soundBtn.addEventListener('click', function () {
            var on = soundBtn.getAttribute('data-on') !== '1';
            soundBtn.setAttribute('data-on', on ? '1' : '0');
            soundBtn.textContent = on ? 'Alert sound on' : 'Alert sound off';
            localStorage.setItem('wms_status_sound', on ? '1' : '0');
            if (on) {
                beep();
            }
        });
    }
})();
