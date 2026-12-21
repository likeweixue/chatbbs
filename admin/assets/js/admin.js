/**
 * ChatBBS 管理后台脚本
 */
(function () {
    'use strict';

    /* 侧栏分组折叠 */
    document.querySelectorAll('[data-toggle-group]').forEach(function (el) {
        el.addEventListener('click', function () {
            el.parentElement.classList.toggle('open');
        });
    });

    /* 全选 */
    document.querySelectorAll('[data-check-all]').forEach(function (box) {
        box.addEventListener('change', function () {
            document.querySelectorAll('input[name="ids[]"]').forEach(function (i) {
                i.checked = box.checked;
            });
        });
    });

    /* 子板块排列：提交时用隐藏字段兜底，避免个别浏览器 select 未随表单提交 */
  document.querySelectorAll('form.adm-form').forEach(function (form) {
    var sel = form.querySelector('#f-forum_columns');
    if (!sel) return;
    form.addEventListener('submit', function () {
      var hidden = form.querySelector('input[type="hidden"][name="forum_columns"]');
      if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'forum_columns';
        form.appendChild(hidden);
      }
      hidden.value = sel.value;
      // 隐藏字段已负责提交，移除原生 select 的 name 防止重复键
      sel.removeAttribute('name');
    });
  });

    /* 提交确认：[data-confirm] 由文件末尾的内置确认弹窗统一接管（仅当页面没有弹窗容器时回退原生 confirm） */

    /* 简易富文本（后台编辑器） */
    document.querySelectorAll('[data-editor]').forEach(function (box) {
        var inputName = box.getAttribute('data-input');
        var hidden = document.getElementById(inputName);
        var bar = document.createElement('div');
        bar.className = 'adm-editor-toolbar';
        var btns = [
            ['bold', 'B'], ['italic', 'I'], ['underline', 'U'], ['strikeThrough', 'S'],
            ['insertUnorderedList', '• 列表'], ['insertOrderedList', '1. 列表'],
            ['formatBlock:h3', 'H3'], ['formatBlock:blockquote', '引用'],
            ['formatBlock:pre', '代码'], ['createLink', '链接'], ['removeFormat', '清格式']
        ];
        btns.forEach(function (b) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = b[1];
            btn.addEventListener('click', function () {
                box.focus();
                var cmd = b[0];
                if (cmd.indexOf('formatBlock:') === 0) {
                    document.execCommand('formatBlock', false, '<' + cmd.split(':')[1] + '>');
                } else if (cmd === 'createLink') {
                    var url = prompt('请输入链接地址', 'https://');
                    if (url) document.execCommand('createLink', false, url);
                } else {
                    document.execCommand(cmd, false, null);
                }
                sync();
            });
            bar.appendChild(btn);
        });
        box.parentNode.insertBefore(bar, box);
        box.setAttribute('contenteditable', 'true');
        if (hidden && hidden.value) box.innerHTML = hidden.value;
        box.setAttribute('placeholder', box.getAttribute('data-placeholder') || '');
        function sync() {
            if (hidden) hidden.value = box.innerHTML;
        }
        box.addEventListener('input', sync);
        box.addEventListener('blur', sync);
    });

    /* 仅自动关闭顶部一次性操作反馈（flash），页面内的常驻提示 / 举报对象详情不自动移除 */
    var alerts = document.querySelectorAll('.adm-alert.adm-flash');
    if (alerts.length) {
        setTimeout(function () {
            alerts.forEach(function (a) {
                a.style.transition = 'opacity .4s';
                a.style.opacity = '0';
                setTimeout(function () { a.remove(); }, 400);
            });
        }, 4000);
    }
})();

/* ---- 暗色模式切换（记忆在 localStorage.adm_theme） ---- */
(function () {
    var btn = document.getElementById('adm-theme-toggle');
    if (!btn) return;
    function paint() {
        var dark = document.documentElement.dataset.admTheme === 'dark';
        btn.title = dark ? '切换到浅色模式' : '切换到暗色模式';
        btn.setAttribute('aria-label', btn.title);
    }
    paint();
    btn.addEventListener('click', function () {
        var dark = document.documentElement.dataset.admTheme === 'dark';
        if (dark) {
            delete document.documentElement.dataset.admTheme;
            try { localStorage.setItem('adm_theme', 'light'); } catch (e) {}
        } else {
            document.documentElement.dataset.admTheme = 'dark';
            try { localStorage.setItem('adm_theme', 'dark'); } catch (e) {}
        }
        paint();
    });
})();

/* ---- 板块排序：上移 / 下移 ---- */
(function () {
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-forum-sort]');
        if (!btn || btn.disabled) return;
        e.preventDefault();
        var body = '_csrf=' + encodeURIComponent(window.CB_ADMIN_CSRF || '')
            + '&id=' + encodeURIComponent(btn.dataset.id || '')
            + '&dir=' + encodeURIComponent(btn.dataset.dir || 'up');
        btn.disabled = true;
        fetch(btn.dataset.url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res.ok) {
                if (res.msg && res.msg.indexOf('已经') === 0) {
                    alert(res.msg);
                    btn.disabled = false;
                    return;
                }
                location.reload();
                return;
            }
            alert(res.msg || '操作失败');
            btn.disabled = false;
        }).catch(function () {
            alert('网络异常');
            btn.disabled = false;
        });
    });

    /* ---- 板块内联改名 + 分区快速新增 ---- */
    (function () {
        var csrf = window.CB_ADMIN_CSRF || '';
        document.addEventListener('keydown', function (e) {
            var input = e.target.closest('.adm-forum-inline');
            if (!input) return;
            if (e.key === 'Enter') {
                e.preventDefault();
                input.blur();
            }
        });
        document.addEventListener('change', function (e) {
            var input = e.target.closest('.adm-forum-inline');
            if (!input) return;
            var id = input.getAttribute('data-forum-id');
            var url = input.getAttribute('data-rename-url');
            var name = input.value.trim();
            if (!name) { input.value = input.defaultValue; return; }
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: '_csrf=' + encodeURIComponent(csrf) + '&id=' + encodeURIComponent(id) + '&name=' + encodeURIComponent(name)
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res.ok) { input.defaultValue = res.name; input.value = res.name; }
                else { input.value = input.defaultValue; alert(res.msg || '改名失败'); }
            }).catch(function () { input.value = input.defaultValue; alert('网络异常'); });
        });
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-forum-add]');
            if (!btn || btn.disabled) return;
            e.preventDefault();
            btn.disabled = true;
            fetch(btn.getAttribute('data-add-url'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: '_csrf=' + encodeURIComponent(csrf) + '&parent_id=' + encodeURIComponent(btn.getAttribute('data-forum-add') || '')
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res.ok) { location.reload(); }
                else { alert(res.msg || '新增失败'); btn.disabled = false; }
            }).catch(function () { alert('网络异常'); btn.disabled = false; });
        });
    })();

    /* 板块树：展开 / 收起 + 全部折叠 / 展开 */
    (function () {
        var rows = Array.prototype.slice.call(document.querySelectorAll('.adm-forum-row'));
        if (!rows.length) return;
        function childrenOf(id) {
            return rows.filter(function (r) { return r.getAttribute('data-parent-id') === String(id); });
        }
        function hideDescendants(id) {
            childrenOf(id).forEach(function (child) {
                child.classList.add('is-tree-hidden');
                child.classList.add('is-collapsed');
                hideDescendants(child.getAttribute('data-forum-id'));
            });
        }
        function showDirect(id) {
            childrenOf(id).forEach(function (child) {
                child.classList.remove('is-tree-hidden');
                var cid = child.getAttribute('data-forum-id');
                if (!child.classList.contains('is-collapsed')) {
                    showDirect(cid);
                }
            });
        }
        document.querySelectorAll('[data-forum-caret]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = btn.closest('.adm-forum-row');
                if (!row) return;
                var id = row.getAttribute('data-forum-id');
                var collapsed = !row.classList.contains('is-collapsed');
                row.classList.toggle('is-collapsed', collapsed);
                if (collapsed) hideDescendants(id); else showDirect(id);
            });
        });
        var allBtn = document.querySelector('[data-forum-collapse-all]');
        if (allBtn) {
            var allCollapsed = false;
            allBtn.addEventListener('click', function () {
                allCollapsed = !allCollapsed;
                rows.forEach(function (row) {
                    if (row.classList.contains('is-child')) {
                        row.classList.toggle('is-tree-hidden', allCollapsed);
                        row.classList.toggle('is-collapsed', allCollapsed);
                    }
                });
                allBtn.textContent = allCollapsed ? '全部展开' : '全部折叠';
            });
        }

        /* 批量移动：弹窗选择目标 */
        var moveBtn = document.querySelector('[data-forum-move]');
        var bulkForm = document.getElementById('bulk-form');
        var source = document.querySelector('[data-forum-move-target]');
        if (moveBtn && bulkForm && source) {
            var mask = document.createElement('div');
            mask.className = 'adm-modal-mask hide';
            mask.innerHTML = '<div class="adm-modal"><h3>移动板块</h3>'
                + '<p>选择目标上级；选择「（作为顶级）」会把板块从当前分区移出。</p>'
                + '<select class="adm-input" data-move-select></select>'
                + '<div class="adm-modal-actions"><button type="button" class="adm-btn" data-move-cancel>取消</button>'
                + '<button type="button" class="adm-btn primary" data-move-ok>移动</button></div></div>';
            document.body.appendChild(mask);
            var sel = mask.querySelector('[data-move-select]');
            source.querySelectorAll('option').forEach(function (o) {
                var c = document.createElement('option');
                c.value = o.value; c.textContent = o.textContent;
                sel.appendChild(c);
            });
            function close() { mask.classList.add('hide'); }
            moveBtn.addEventListener('click', function () {
                var checked = document.querySelectorAll('input[name="ids[]"]:checked');
                if (!checked.length) { alert('请先选择板块'); return; }
                sel.value = '';
                mask.classList.remove('hide');
                sel.focus();
            });
            mask.querySelector('[data-move-cancel]').addEventListener('click', close);
            mask.addEventListener('click', function (e) { if (e.target === mask) close(); });
            mask.querySelector('[data-move-ok]').addEventListener('click', function () {
                if (!sel.value) { alert('请选择移动目标'); return; }
                source.value = sel.value;
                var act = bulkForm.querySelector('input[data-bulk-act]');
                if (!act) {
                    act = document.createElement('input');
                    act.type = 'hidden'; act.name = 'act'; act.setAttribute('data-bulk-act', '');
                    bulkForm.appendChild(act);
                }
                act.value = 'move';
                close();
                bulkForm.submit();
            });
        }
    })();

})();

/* 内置确认弹窗：接管所有 [data-confirm] 的浏览器 confirm */
(function () {
  var modal = document.getElementById('adm-confirm');
  if (!modal) {
    // 没有弹窗容器的页面回退到原生 confirm
    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-confirm]');
      if (el && !confirm(el.getAttribute('data-confirm'))) {
        e.preventDefault();
      }
    });
    return;
  }
  var textEl = modal.querySelector('#adm-confirm-text');
  var okBtn = modal.querySelector('[data-confirm-ok]');
  var cancelBtn = modal.querySelector('[data-confirm-cancel]');
  var pending = null;
  function close() { modal.hidden = true; pending = null; }
  function open(msg, cb) {
    pending = cb;
    textEl.textContent = msg || '确定执行此操作？';
    modal.hidden = false;
    okBtn.focus();
  }
  okBtn.addEventListener('click', function () {
    var cb = pending; close(); if (cb) cb();
  });
  cancelBtn.addEventListener('click', close);
  modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) close(); });
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (!el) return;
    if (el.dataset.cbConfirmed === '1') { delete el.dataset.cbConfirmed; return; }
    e.preventDefault();
    e.stopPropagation();
    open(el.getAttribute('data-confirm'), function () {
      el.dataset.cbConfirmed = '1';
      el.click();
      delete el.dataset.cbConfirmed;
    });
  }, true);
})();
