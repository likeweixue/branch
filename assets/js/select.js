/* ============================================================================
 * 自定义下拉：把原生 select 的弹层换成纯色方角面板（后台 / 画布共用）
 * 原生 select 仍保留在页面上作为触发器，宽度和表单取值都不受影响。
 * ========================================================================== */
(function () {
  'use strict';

  var open = null;

  function close() {
    if (!open) return;
    open.menu.remove();
    open.sel.setAttribute('aria-expanded', 'false');
    open = null;
  }

  function openMenu(sel) {
    close();
    var rect = sel.getBoundingClientRect();
    if (!rect.width) return;

    var menu = document.createElement('div');
    menu.className = 'zs-menu';
    Array.prototype.forEach.call(sel.options, function (o, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'zs-opt' + (i === sel.selectedIndex ? ' on' : '');
      b.textContent = o.textContent;
      b.disabled = o.disabled;
      b.addEventListener('click', function () {
        sel.selectedIndex = i;
        sel.dispatchEvent(new Event('change', { bubbles: true }));
        sel.dispatchEvent(new Event('input', { bubbles: true }));
        close();
      });
      menu.appendChild(b);
    });
    document.body.appendChild(menu);

    var w = Math.max(rect.width, 180);
    var left = Math.max(8, Math.min(rect.left, window.innerWidth - w - 8));
    menu.style.minWidth = w + 'px';
    menu.style.left = left + 'px';

    var mh = menu.getBoundingClientRect().height;
    var top = rect.bottom + 4;
    if (top + mh > window.innerHeight - 8) top = Math.max(8, rect.top - mh - 4);
    menu.style.top = top + 'px';

    sel.setAttribute('aria-expanded', 'true');
    open = { sel: sel, menu: menu };
  }

  function enhance(sel) {
    if (sel.__zsReady || sel.multiple || sel.size > 1) return;
    sel.__zsReady = true;
    sel.classList.add('zs-native');
    sel.style.appearance = 'none';
    sel.style.webkitAppearance = 'none';
    sel.style.backgroundImage = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 8'%3E%3Cpath d='M1 1.5 6 6.5 11 1.5' fill='none' stroke='%239a9183' stroke-width='1.4' stroke-linecap='round'/%3E%3C/svg%3E\")";
    sel.style.backgroundRepeat = 'no-repeat';
    sel.style.backgroundPosition = 'right 10px center';
    sel.style.backgroundSize = '10px 7px';
    sel.style.paddingRight = '28px';
    sel.style.cursor = 'pointer';
    sel.setAttribute('aria-haspopup', 'listbox');
    sel.setAttribute('aria-expanded', 'false');

    /* 阻止浏览器自带的弹层，点击时用自己的面板 */
    sel.addEventListener('mousedown', function (e) { e.preventDefault(); });
    sel.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (open && open.sel === sel) close();
      else openMenu(sel);
    });
    sel.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
        e.preventDefault();
        openMenu(sel);
      }
    });
  }

  function scan(root) {
    if (!root || root.nodeType !== 1) return;
    if (root.matches && root.matches('select')) enhance(root);
    if (root.querySelectorAll) {
      Array.prototype.forEach.call(root.querySelectorAll('select'), enhance);
    }
  }

  document.addEventListener('click', function (e) {
    if (!open) return;
    if (open.menu.contains(e.target) || open.sel.contains(e.target)) return;
    close();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') close();
  });
  window.addEventListener('resize', close);
  document.addEventListener('scroll', function (e) {
    if (open && open.menu.contains(e.target)) return;
    close();
  }, true);

  if (window.MutationObserver) {
    new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        Array.prototype.forEach.call(m.addedNodes, function (n) { scan(n); });
      });
    }).observe(document.body, { childList: true, subtree: true });
  }
  scan(document.body);
})();
