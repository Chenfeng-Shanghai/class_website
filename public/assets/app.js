/* ==========================================================
   班级网 通用 UI 增强
   把原生文件选择、确认框、复选框等替换成站点自己的样式
   ========================================================== */
(function () {
    'use strict';

    /* ---------- 1. 文件选择器 ---------- */
    var FILE_ICON = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">'
        + '<path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
        + '<path d="M4 16v2.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';

    function humanSize(bytes) {
        if (!bytes) return '';
        var units = ['B', 'KB', 'MB', 'GB'];
        var i = 0;
        while (bytes >= 1024 && i < units.length - 1) { bytes /= 1024; i++; }
        return (i === 0 ? bytes : bytes.toFixed(1)) + ' ' + units[i];
    }

    function enhanceFile(input) {
        if (input.dataset.enhanced) return;
        input.dataset.enhanced = '1';
        input.classList.add('u-file-input');

        var wrap = document.createElement('div');
        wrap.className = 'u-file';

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'u-file-btn';
        btn.innerHTML = FILE_ICON + '<span>选择文件</span>';

        var name = document.createElement('span');
        name.className = 'u-file-name';
        name.textContent = '未选择文件';

        wrap.appendChild(btn);
        wrap.appendChild(name);
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        function refresh() {
            var f = input.files && input.files[0];
            if (!f) {
                name.textContent = '未选择文件';
                name.classList.remove('has-file');
                wrap.classList.remove('has-file');
                return;
            }
            name.textContent = f.name + ' · ' + humanSize(f.size);
            name.classList.add('has-file');
            wrap.classList.add('has-file');
        }

        btn.addEventListener('click', function (e) { e.preventDefault(); input.click(); });
        input.addEventListener('change', refresh);

        ['dragenter', 'dragover'].forEach(function (ev) {
            wrap.addEventListener(ev, function (e) { e.preventDefault(); wrap.classList.add('is-dragover'); });
        });
        ['dragleave', 'drop'].forEach(function (ev) {
            wrap.addEventListener(ev, function (e) { e.preventDefault(); wrap.classList.remove('is-dragover'); });
        });
        wrap.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                try { input.files = e.dataTransfer.files; } catch (err) {}
                refresh();
            }
        });

        refresh();
    }

    /* ---------- 2. 自定义确认框 ---------- */
    function confirmDialog(message) {
        return new Promise(function (resolve) {
            var mask = document.createElement('div');
            mask.className = 'u-modal-mask';

            var box = document.createElement('div');
            box.className = 'u-modal';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');

            var text = document.createElement('p');
            text.className = 'u-modal-text';
            text.textContent = message;

            var actions = document.createElement('div');
            actions.className = 'u-modal-actions';

            var cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'btn btn-sm';
            cancel.textContent = '取消';

            var ok = document.createElement('button');
            ok.type = 'button';
            ok.className = 'btn btn-sm btn-danger';
            ok.textContent = '确定';

            actions.appendChild(cancel);
            actions.appendChild(ok);
            box.appendChild(text);
            box.appendChild(actions);
            mask.appendChild(box);
            document.body.appendChild(mask);
            requestAnimationFrame(function () { mask.classList.add('is-open'); });
            ok.focus();

            function close(result) {
                mask.classList.remove('is-open');
                document.removeEventListener('keydown', onKey);
                setTimeout(function () { mask.remove(); }, 180);
                resolve(result);
            }
            function onKey(e) {
                if (e.key === 'Escape') close(false);
                if (e.key === 'Enter') close(true);
            }

            cancel.addEventListener('click', function () { close(false); });
            ok.addEventListener('click', function () { close(true); });
            mask.addEventListener('click', function (e) { if (e.target === mask) close(false); });
            document.addEventListener('keydown', onKey);
        });
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        var msg = form.getAttribute('data-confirm');
        if (!msg || form.dataset.confirmed === '1') return;
        e.preventDefault();
        confirmDialog(msg).then(function (ok) {
            if (!ok) return;
            form.dataset.confirmed = '1';
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        });
    }, true);

    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-confirm-click]');
        if (!el) return;
        e.preventDefault();
        confirmDialog(el.getAttribute('data-confirm-click')).then(function (ok) {
            if (!ok) return;

            // 表单提交按钮：带上按钮的 name/value 再提交
            var form = el.form;
            if (form) {
                if (el.name) {
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = el.name;
                    hidden.value = el.value;
                    form.appendChild(hidden);
                }
                form.dataset.confirmed = '1';
                if (typeof form.requestSubmit === 'function') form.requestSubmit();
                else form.submit();
                return;
            }

            var href = el.getAttribute('href') || el.dataset.href;
            if (href) window.location.href = href;
        });
    });

    /* ---------- 3. 深浅色切换 ---------- */
    function initTheme() {
        var btn = document.getElementById('themeToggle');
        if (!btn) return;

        function current() {
            return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        }
        function label() {
            btn.setAttribute('aria-label', current() === 'dark' ? '切换到浅色模式' : '切换到深色模式');
            btn.setAttribute('title', current() === 'dark' ? '切换到浅色模式' : '切换到深色模式');
        }

        btn.addEventListener('click', function () {
            var next = current() === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            try { localStorage.setItem('classsite:theme', next); } catch (e) {}
            label();
        });
        label();
    }

    /* ---------- 4. 启动 ---------- */
    function boot() {
        document.querySelectorAll('input[type="file"]').forEach(enhanceFile);
        initTheme();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    window.uConfirm = confirmDialog;
})();
