/* ============================================================================
 * 胶囊伸缩：默认收起只露当前项，点一下展开，选择其它项后自动收起
 * 结构：<div class="zp-capsule is-collapsed"> 子项中带 .on 的为当前项
 * ========================================================================== */
(function () {
  'use strict';
  var caps = Array.prototype.slice.call(document.querySelectorAll('.zp-capsule'));
  if (!caps.length) return;

  function collapse(cap) { cap.classList.add('is-collapsed'); }

  caps.forEach(function (cap) {
    /* 没有任何当前项时，把第一项当作默认项，避免收起后整条空掉 */
    if (!cap.querySelector(':scope > .on')) {
      var first = cap.firstElementChild;
      if (first) first.classList.add('on');
    }

    cap.addEventListener('click', function (e) {
      var item = e.target.closest('.zp-capsule > *');
      if (!item || item.parentElement !== cap) return;
      if (e.target.tagName === 'INPUT') return;     // 输入框内点击不收起

      if (cap.classList.contains('is-collapsed')) {
        /* 收起状态：只展开，不触发这一项原本的动作 */
        e.preventDefault();
        e.stopPropagation();
        cap.classList.remove('is-collapsed');
        var input = cap.querySelector('input');
        if (input) setTimeout(function () { input.focus(); }, 30);
        return;
      }

      /* 展开状态：先让原动作执行，再收起；标记 keep 的项保持展开 */
      if (!item.hasAttribute('data-capsule-keep')) {
        setTimeout(function () { collapse(cap); }, 0);
      }
    }, true);

    cap.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' || e.keyCode === 27) collapse(cap);
    });
  });

  /* 点击胶囊外任意处收起 */
  document.addEventListener('click', function (e) {
    caps.forEach(function (cap) {
      if (!cap.contains(e.target)) collapse(cap);
    });
  });
})();
