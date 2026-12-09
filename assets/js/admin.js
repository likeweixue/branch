/* ============================================================================
 * ZUPÚ 后台管理逻辑
 * ========================================================================== */
(function () {
  'use strict';
  var STATE = window.ZP_ADMIN || { members: [], settings: {} };
  var users = [];

  function api(action, data, cb) {
    fetch('api.php?action=' + action, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data || {})
    }).then(function (r) { return r.json(); }).then(cb).catch(function () { toast('网络错误'); });
  }
  function toast(msg) { var t = document.getElementById('zpToast'); t.textContent = msg; t.classList.add('on'); setTimeout(function () { t.classList.remove('on'); }, 2200); }

  /* ---------- 内置确认 / 输入弹窗（替代浏览器 confirm / prompt） ---------- */
  var askDlg = (function () {
    var mask = document.getElementById('adDlgMask');
    var titleEl = document.getElementById('adDlgTitle');
    var msgEl = document.getElementById('adDlgMsg');
    var input = document.getElementById('adDlgInput');
    var okBtn = document.getElementById('adDlgOk');
    var cancelBtn = document.getElementById('adDlgCancel');
    var cb = null, isPrompt = false;
    if (!mask) return { open: function (o, done) { done(o && o.value !== undefined ? window.prompt(o.message || '', o.value || '') : window.confirm(o.message || '')); } };
    function close() { mask.classList.remove('on'); cb = null; }
    function open(opts, done) {
      cb = done;
      isPrompt = Object.prototype.hasOwnProperty.call(opts, 'value');
      titleEl.textContent = opts.title || '请确认';
      msgEl.textContent = opts.message || '';
      msgEl.style.display = opts.message ? '' : 'none';
      input.style.display = isPrompt ? 'block' : 'none';
      input.value = isPrompt ? (opts.value || '') : '';
      okBtn.textContent = opts.okText || '确定';
      cancelBtn.textContent = opts.cancelText || '取消';
      mask.classList.add('on');
      setTimeout(function () { if (isPrompt) { input.focus(); input.select(); } else okBtn.focus(); }, 30);
    }
    function finish(val) { var f = cb; close(); if (f) f(val); }
    okBtn.addEventListener('click', function () { finish(isPrompt ? input.value : true); });
    cancelBtn.addEventListener('click', function () { finish(isPrompt ? null : false); });
    mask.addEventListener('click', function (e) { if (e.target === mask) finish(isPrompt ? null : false); });
    document.addEventListener('keydown', function (e) {
      if (!mask.classList.contains('on')) return;
      if (e.key === 'Escape') { e.preventDefault(); finish(isPrompt ? null : false); }
      else if (e.key === 'Enter') { e.preventDefault(); finish(isPrompt ? input.value : true); }
    });
    return { open: open };
  })();
  function ask(opts, cb) { askDlg.open(opts || {}, cb || function () {}); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function byId(id) { return STATE.members.find(function (m) { return m.id === id; }); }
  function nameOf(id) { var m = byId(id); return m ? m.name : '—'; }
  function defaultTreeValue() {
    var s = document.getElementById('m_tree');
    return s && s.options.length ? s.options[0].value : '';
  }
  function treeName(slug) {
    var ts = (STATE.settings && STATE.settings.trees) || [];
    if (!slug) {
      var m = ts.filter(function (x) { return x.slug === '' || x.id === 'main'; })[0];
      return m ? m.name : '主谱';
    }
    var t = ts.filter(function (x) { return x.slug === slug || x.id === slug; })[0];
    return t ? t.name : '—';
  }
  /* ---------- 按家族分组（后台各列表共用） ---------- */
  function treeSlugOf(row) { return (row && row.tree_id) || ''; }
  function treeLabel(slug) {
    slug = slug || '';
    if (!slug) return treeName('');
    var n = treeName(slug);
    return n === '—' ? slug : n;
  }
  function groupByTree(rows) {
    var order = [], map = {};
    function push(slug) { if (!map[slug]) { map[slug] = []; order.push(slug); } }
    push('');
    ((STATE.settings && STATE.settings.trees) || []).forEach(function (t) { push(t.slug || ''); });
    (rows || []).forEach(function (r) { var s = treeSlugOf(r); push(s); map[s].push(r); });
    var out = [];
    order.forEach(function (s) {
      if (!map[s] || !map[s].length) return;
      out.push({ slug: s, name: treeLabel(s), rows: map[s] });
    });
    return out;
  }
  function groupedHtml(rows, heads, rowFn, emptyText) {
    if (!rows || !rows.length) return '<p class="ad-muted" style="padding:12px 0">' + (emptyText || '还没有记录') + '</p>';
    return groupByTree(rows).map(function (g) {
      return '<div class="ad-sub tree-group">' +
        '<button type="button" class="ad-sub-sum">' +
          '<b>' + esc(g.name) + '</b><span>' + g.rows.length + ' 条</span><i>展开</i>' +
        '</button>' +
        '<div class="ad-sub-body"><table class="ad-t"><thead><tr>' +
          heads.map(function (h) { return '<th>' + h + '</th>'; }).join('') +
        '</tr></thead><tbody>' + g.rows.map(rowFn).join('') + '</tbody></table></div>' +
      '</div>';
    }).join('');
  }
  function groupedCards(rows, cardFn) {
    if (!rows || !rows.length) return '<p class="ad-muted" style="padding:12px 0">还没有记录</p>';
    return groupByTree(rows).map(function (g) {
      return '<div class="ad-sub tree-group">' +
        '<button type="button" class="ad-sub-sum">' +
          '<b>' + esc(g.name) + '</b><span>' + g.rows.length + ' 本</span><i>展开</i>' +
        '</button>' +
        '<div class="ad-sub-body">' + g.rows.map(cardFn).join('') + '</div>' +
      '</div>';
    }).join('');
  }
  document.addEventListener('click', function (e) {
    var sum = e.target.closest ? e.target.closest('.tree-group > .ad-sub-sum') : null;
    if (!sum) return;
    var card = sum.parentElement;
    card.classList.toggle('open');
    var tip = sum.querySelector('i');
    if (tip) tip.textContent = card.classList.contains('open') ? '收起' : '展开';
  });

  /* ---------- 通用：图片预览（头像 / 相册链接） ---------- */
  function avaCell(url, name) {
    if (url) return '<span class="ad-thumb"><img src="' + esc(url) + '" alt="" loading="lazy" referrerpolicy="no-referrer"></span>';
    return '<span class="ad-thumb is-empty"><i>' + esc(String(name || '?').slice(0, 1)) + '</i></span>';
  }
  function bindPreview(inputId, prevId, phText) {
    var input = document.getElementById(inputId);
    var prev = document.getElementById(prevId);
    if (!input || !prev) return;
    function draw() {
      var u = input.value.trim();
      if (!u) { prev.innerHTML = '<span>' + esc(phText) + '</span>'; return; }
      prev.innerHTML = '<img src="' + esc(u) + '" alt="">';
      var img = prev.querySelector('img');
      img.addEventListener('error', function () { prev.innerHTML = '<span>加载失败</span>'; });
    }
    input.addEventListener('input', draw);
    input.addEventListener('change', draw);
    input.__draw = draw;
    draw();
  }

  /* ---------- 标签切换（支持 #quotes / #history 直达） ---------- */
  function activateTab(name) {
    var btn = document.querySelector('.ad-nav button[data-tab="' + name + '"]');
    var panel = document.getElementById('tab-' + name);
    if (!btn || !panel) return false;
    document.querySelectorAll('.ad-nav button').forEach(function (x) { x.classList.remove('on'); });
    document.querySelectorAll('.ad-panel').forEach(function (x) { x.classList.remove('on'); });
    btn.classList.add('on');
    panel.classList.add('on');
    return true;
  }
  document.querySelectorAll('.ad-nav button').forEach(function (b) {
    b.addEventListener('click', function () {
      activateTab(b.dataset.tab);
      if (history.replaceState) history.replaceState(null, '', '#' + b.dataset.tab);
    });
  });

  /* ---------- 下拉填充 ---------- */
  function fillMemberSelect(sel, excludeId, withNone) {
    var html = withNone ? '<option value="">（无）</option>' : '';
    STATE.members.forEach(function (m) {
      if (excludeId && m.id === excludeId) return;
      html += '<option value="' + m.id + '">' + esc(m.name) + (m.zi_bei ? '（' + esc(m.zi_bei) + '）' : '') + '</option>';
    });
    sel.innerHTML = html;
  }
  function fillSpouseBox(box, excludeId, selected) {
    box.innerHTML = '';
    STATE.members.forEach(function (m) {
      if (excludeId && m.id === excludeId) return;
      var id = 'sp_' + m.id;
      var lab = document.createElement('label');
      lab.innerHTML = '<input type="checkbox" id="' + id + '" value="' + m.id + '"' + (selected.indexOf(m.id) !== -1 ? ' checked' : '') + '>' + esc(m.name) + (m.zi_bei ? '（' + esc(m.zi_bei) + '）' : '');
      box.appendChild(lab);
    });
  }
  function fillZibeiDatalist() {
    var dl = document.getElementById('zbList');
    if (!dl) return;
    dl.innerHTML = (STATE.settings.zi_bei || []).map(function (z) { return '<option value="' + esc(z) + '">'; }).join('');
  }

  /* ---------- 成员列表 ---------- */
  function renderMembers() {
    var tb = document.getElementById('mList');
    var q = ((document.getElementById('mSearch') || {}).value || '').trim();
    var list = STATE.members.filter(function (m) {
      if (!q) return true;
      var hay = [
        m.name, m.zi_bei, m.birth, m.death, m.note, m.bio,
        m.father_id ? nameOf(m.father_id) : '',
        m.mother_id ? nameOf(m.mother_id) : '',
        (m.spouse_ids || []).map(nameOf).join(' ')
      ].join(' ').toLowerCase();
      return hay.indexOf(q.toLowerCase()) !== -1;
    });
    tb.innerHTML = '';
    list.forEach(function (m) {
      var tr = document.createElement('tr');
      var spouse = (m.spouse_ids || []).map(nameOf).join('、') || '—';
      var parents = [m.father_id ? nameOf(m.father_id) : null, m.mother_id ? nameOf(m.mother_id) : null].filter(Boolean).join(' / ') || '—';
      tr.innerHTML =
        '<td>' + avaCell(m.avatar, m.name) + '</td>' +
        '<td>' + esc(m.name) + '</td>' +
        '<td>' + esc(treeName(m.tree_id)) + '</td>' +
        '<td>' + (m.zi_bei ? esc(m.zi_bei) : '—') + '</td>' +
        '<td>' + (m.gender === 'female' ? '女' : '男') + '</td>' +
        '<td>' + (m.birth || '?') + (m.death ? ' ～ ' + m.death : '') + '</td>' +
        '<td>' + esc(parents) + '</td>' +
        '<td>' + esc(spouse) + '</td>' +
        '<td><span class="ad-act" data-edit="' + m.id + '">编辑</span><span class="ad-act del" data-del="' + m.id + '">删除</span></td>';
      tb.appendChild(tr);
    });
    if (!list.length) tb.innerHTML = '<tr class="ad-empty"><td colspan="9">没有匹配的成员</td></tr>';
    tb.querySelectorAll('[data-edit]').forEach(function (e) {
      e.addEventListener('click', function () { openMemberForm(e.dataset.edit); });
    });
    tb.querySelectorAll('[data-del]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '确定删除「' + nameOf(e.dataset.del) + '」？相关亲属指向会一并清理。', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_member', { id: e.dataset.del }, function (r) { if (r.ok) { toast('已删除'); loadAll(); } else toast(r.msg || '删除失败'); });
        });
      });
    });
  }

  function openMemberForm(id) {
    var f = document.getElementById('adMemberForm');
    f.style.display = 'grid';
    fillMemberSelect(document.getElementById('m_father'), id, true);
    fillMemberSelect(document.getElementById('m_mother'), id, true);
    if (id) {
      var m = byId(id);
      document.getElementById('m_id').value = m.id;
      document.getElementById('m_name').value = m.name || '';
      document.getElementById('m_zibei').value = m.zi_bei || '';
      document.getElementById('m_gender').value = m.gender || 'male';
      document.getElementById('m_tree').value = m.tree_id || defaultTreeValue();
      document.getElementById('m_birth').value = m.birth || '';
      document.getElementById('m_death').value = m.death || '';
      document.getElementById('m_father').value = m.father_id || '';
      document.getElementById('m_mother').value = m.mother_id || '';
      document.getElementById('m_order').value = m.order || 1;
      document.getElementById('m_linktype').value = m.link_type || '';
      document.getElementById('m_bio').value = m.bio || '';
      document.getElementById('m_avatar').value = m.avatar || '';
      fillSpouseBox(document.getElementById('m_spouse'), id, m.spouse_ids || []);
      if (document.getElementById('m_avatar').__draw) document.getElementById('m_avatar').__draw();
    } else {
      document.getElementById('m_id').value = '';
      ['m_name','m_zibei','m_birth','m_death','m_bio','m_avatar'].forEach(function (k) { document.getElementById(k).value = ''; });
      document.getElementById('m_gender').value = 'male';
      document.getElementById('m_tree').value = defaultTreeValue();
      document.getElementById('m_father').value = '';
      document.getElementById('m_mother').value = '';
      document.getElementById('m_order').value = 1;
      document.getElementById('m_linktype').value = '';
      fillSpouseBox(document.getElementById('m_spouse'), null, []);
      if (document.getElementById('m_avatar').__draw) document.getElementById('m_avatar').__draw();
    }
    f.scrollIntoView({ behavior: 'smooth' });
  }

  document.getElementById('adAddMember').addEventListener('click', function () { openMemberForm(null); });
  document.getElementById('mCancel').addEventListener('click', function () { document.getElementById('adMemberForm').style.display = 'none'; });
  document.getElementById('mSave').addEventListener('click', function () {
    var spouse = [];
    document.querySelectorAll('#m_spouse input:checked').forEach(function (c) { spouse.push(c.value); });
    var data = {
      id: document.getElementById('m_id').value,
      name: document.getElementById('m_name').value.trim(),
      zi_bei: document.getElementById('m_zibei').value.trim(),
      gender: document.getElementById('m_gender').value,
      tree_id: document.getElementById('m_tree').value || '',
      birth: document.getElementById('m_birth').value.trim(),
      death: document.getElementById('m_death').value.trim(),
      father_id: document.getElementById('m_father').value || '',
      mother_id: document.getElementById('m_mother').value || '',
      spouse_ids: spouse,
      order: parseInt(document.getElementById('m_order').value, 10) || 1,
      link_type: document.getElementById('m_linktype').value || '',
      bio: document.getElementById('m_bio').value.trim(),
      avatar: document.getElementById('m_avatar').value.trim(),
    };
    if (!data.name) { toast('请填写姓名'); return; }
    api('save_member', data, function (r) { if (r.ok) { toast('已保存'); document.getElementById('adMemberForm').style.display = 'none'; loadAll(); } else toast(r.msg || '保存失败'); });
  });

  /* ---------- 字辈 / 排列 ---------- */
  function zbChars(text) {
    return Array.from(String(text).replace(/[\s,，、;；/|]+/g, '')).filter(function (c) { return c.trim() !== ''; });
  }
  function zbCardAdd(card) {
    var box = document.getElementById('zbSets');
    if (!box || !card) return;
    var id = 'zb' + Date.now().toString(36) + Math.random().toString(36).slice(2, 5);
    card.dataset.id = id;
    var r = card.querySelector('input[name="zb_default"]');
    if (r) r.value = id;
    card.classList.add('open');
    var tip = card.querySelector('.zb-set-sum i');
    if (tip) tip.textContent = '收起';
    box.appendChild(card);
    syncZbCard(card);
    var name = card.querySelector('.zb-set-name');
    if (name) name.focus();
  }
  function syncZbCard(card) {
    if (!card) return;
    var nameEl = card.querySelector('.zb-set-name');
    var treeEl = card.querySelector('.zb-set-tree');
    var charsEl = card.querySelector('.zb-set-chars');
    var defEl = card.querySelector('input[name="zb_default"]');
    var name = nameEl ? (nameEl.value || '').trim() : '';
    var bind = '不绑定';
    if (treeEl && treeEl.value !== '__none' && treeEl.selectedIndex >= 0) {
      bind = treeEl.options[treeEl.selectedIndex].text;
    }
    var n = charsEl ? zbChars(charsEl.value).length : 0;
    var b = card.querySelector('.zb-sum-name');
    var m = card.querySelector('.zb-sum-meta');
    if (b) b.textContent = name || '未命名字辈';
    if (m) m.textContent = '绑定 ' + bind + ' · ' + n + ' 个字辈' + (defEl && defEl.checked ? ' · 默认' : '');
  }
  var zbAdd = document.getElementById('zbAddSet');
  if (zbAdd) zbAdd.addEventListener('click', function () {
    var tpl = document.getElementById('zbSetTpl');
    if (!tpl) return;
    zbCardAdd(tpl.content.firstElementChild.cloneNode(true));
  });
  var zbBox = document.getElementById('zbSets');
  if (zbBox) {
    zbBox.addEventListener('click', function (e) {
      var sum = e.target.closest ? e.target.closest('.zb-set-sum') : null;
      if (sum) {
        var card = sum.closest('.zb-set');
        card.classList.toggle('open');
        var tip = sum.querySelector('i');
        if (tip) tip.textContent = card.classList.contains('open') ? '收起' : '展开';
        return;
      }
      var btn = e.target.closest ? e.target.closest('.zb-set-del') : null;
      if (!btn) return;
      card = btn.closest('.zb-set');
      if (!card) return;
      card.remove();
      if (!zbBox.querySelector('input[name="zb_default"]:checked')) {
        var first = zbBox.querySelector('input[name="zb_default"]');
        if (first) first.checked = true;
      }
    });
    zbBox.addEventListener('input', function (e) {
      var card = e.target.closest ? e.target.closest('.zb-set') : null;
      if (card) syncZbCard(card);
    });
    zbBox.addEventListener('change', function (e) {
      if (e.target && e.target.name === 'zb_default') {
        zbBox.querySelectorAll('.zb-set').forEach(syncZbCard);
      } else {
        var card = e.target.closest ? e.target.closest('.zb-set') : null;
        if (card) syncZbCard(card);
      }
    });
  }

  document.getElementById('zbSave').addEventListener('click', function () {
    var cards = Array.prototype.slice.call(document.querySelectorAll('#zbSets .zb-set'));
    var sets = cards.map(function (card, i) {
      var treeEl = card.querySelector('.zb-set-tree');
      return {
        id: card.dataset.id || ('zb' + (i + 1)),
        name: (card.querySelector('.zb-set-name').value || '').trim() || '字辈表',
        tree: treeEl && treeEl.value !== '__none' ? treeEl.value : null,
        chars: zbChars(card.querySelector('.zb-set-chars').value),
        view: {
          size: card.querySelector('.zb-set-size').value,
          font: card.querySelector('.zb-set-font').value,
          direction: card.querySelector('.zb-set-dir').value,
          cols: parseInt(card.querySelector('.zb-set-cols').value, 10) || 5
        }
      };
    }).filter(function (s) { return s.chars.length; });
    var checked = document.querySelector('#zbSets input[name="zb_default"]:checked');
    var defId = checked ? checked.value : (sets[0] ? sets[0].id : '');
    var defSet = null;
    sets.forEach(function (s) { if (s.id === defId) defSet = s; });
    if (!defSet) defSet = sets[0] || null;
    var data = {
      zi_bei: defSet ? defSet.chars : [],
      zibei_sets: sets,
      zibei_default: defSet ? defSet.id : '',
      layout: document.getElementById('zb_layout').value
    };
    api('save_settings', data, function (r) { if (r.ok) { toast('已保存'); loadAll(); } else toast(r.msg || '保存失败'); });
  });

  /* ---------- 族史（多套 · Markdown 编辑 + 预览） ---------- */
  (function () {
    var box = document.getElementById('chSets');
    var tpl = document.getElementById('chSetTpl');
    if (!box) return;

    function lineStart(s, pos) { return s.lastIndexOf('\n', pos - 1) + 1; }
    function syncCard(card) {
      var titleEl = card.querySelector('.ch-set-title');
      var sel = card.querySelector('.ch-set-tree');
      var ta = card.querySelector('.ch-set-content');
      var nameEl = card.querySelector('.ch-sum-name');
      var metaEl = card.querySelector('.ch-sum-meta');
      if (nameEl) nameEl.textContent = (titleEl.value.trim() || '未命名族史');
      var bindName = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex].text : '';
      if (metaEl) metaEl.textContent = '绑定 ' + bindName + ' · ' + (ta.value || '').length + ' 字';
    }
    function refreshPreview(card) {
      var ta = card.querySelector('.ch-set-content');
      var prev = card.querySelector('.ch-preview');
      api('preview_md', { content: ta.value }, function (r) {
        prev.innerHTML = r && r.ok ? (r.html || '<p class="ad-muted">（还没有内容）</p>') : '<p class="ad-muted">预览失败</p>';
      });
    }
    function showPreview(card, on) {
      var ta = card.querySelector('.ch-set-content');
      var prev = card.querySelector('.ch-preview');
      var editBtn = card.querySelector('.ch-edit-btn');
      var prevBtn = card.querySelector('.ch-prev-btn');
      prev.hidden = !on;
      ta.hidden = on;
      if (prevBtn) prevBtn.classList.toggle('on', on);
      if (editBtn) editBtn.classList.toggle('on', !on);
      if (on) refreshPreview(card);
    }
    function openCard(card) {
      card.classList.add('open');
      var tip = card.querySelector('.ch-set-sum i');
      if (tip) tip.textContent = '收起';
    }
    function addCard(data, focus) {
      var wrap = document.createElement('div');
      wrap.innerHTML = tpl ? tpl.innerHTML.trim() : '';
      var card = wrap.firstElementChild;
      if (!card) return;
      var empty = box.querySelector('p.ad-muted');
      if (empty) empty.remove();
      card.dataset.id = (data && data.id) || ('ch' + Date.now());
      card.querySelector('.ch-set-title').value = (data && data.title) || '族史';
      var sel = card.querySelector('.ch-set-tree');
      var tree = data && Object.prototype.hasOwnProperty.call(data, 'tree') && data.tree !== null ? String(data.tree) : '__none';
      sel.value = tree;
      if (sel.selectedIndex < 0) sel.value = '__none';
      card.querySelector('.ch-set-content').value = (data && data.content) || '';
      card.querySelector('.ch-set-updated').textContent = data && data.updated ? '最后更新 ' + data.updated : '';
      syncCard(card);
      box.appendChild(card);
      if (focus) {
        openCard(card);
        card.querySelector('.ch-set-title').focus();
        card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    }
    box.addEventListener('click', function (e) {
      if (!e.target.closest) return;
      var sum = e.target.closest('.ch-set-sum');
      if (sum) {
        var card = sum.closest('.ch-set');
        card.classList.toggle('open');
        var tip = sum.querySelector('i');
        if (tip) tip.textContent = card.classList.contains('open') ? '收起' : '展开';
        return;
      }
      var del = e.target.closest('.ch-set-del');
      if (del) {
        var c0 = del.closest('.ch-set');
        if (c0) c0.remove();
        return;
      }
      var btn = e.target.closest('button[data-md]');
      if (btn) {
        var c1 = btn.closest('.ch-set');
        var ta = c1.querySelector('.ch-set-content');
        var type = btn.dataset.md;
        if (type === 'hr') {
          var s0 = ta.selectionStart, e0 = ta.selectionEnd;
          ta.setRangeText('\n\n---\n\n', s0, e0, 'end');
        } else if (type === 'h2' || type === 'ul' || type === 'ol' || type === 'quote') {
          var pre = type === 'h2' ? '## ' : type === 'ul' ? '- ' : type === 'ol' ? '1. ' : '> ';
          var start = ta.selectionStart;
          var ls = lineStart(ta.value, start);
          ta.value = ta.value.slice(0, ls) + pre + ta.value.slice(ls);
          ta.selectionStart = ta.selectionEnd = start + pre.length;
        } else {
          var map = {
            bold: ['**', '**', '粗体'],
            italic: ['*', '*', '斜体'],
            link: ['[', '](https://)', '链接文字']
          };
          var m = map[type];
          if (!m) return;
          var a = ta.selectionStart, b = ta.selectionEnd;
          var sel = ta.value.slice(a, b) || m[2];
          ta.setRangeText(m[0] + sel + m[1], a, b, 'end');
        }
        ta.focus();
        if (!c1.querySelector('.ch-preview').hidden) refreshPreview(c1);
        syncCard(c1);
        return;
      }
      var eb = e.target.closest('.ch-edit-btn');
      if (eb) {
        var c2 = eb.closest('.ch-set');
        showPreview(c2, false);
        c2.querySelector('.ch-set-content').focus();
        return;
      }
      var pb = e.target.closest('.ch-prev-btn');
      if (pb) showPreview(pb.closest('.ch-set'), true);
    });
    box.addEventListener('input', function (e) {
      var card = e.target.closest ? e.target.closest('.ch-set') : null;
      if (card) syncCard(card);
    });
    box.addEventListener('change', function (e) {
      var card = e.target.closest ? e.target.closest('.ch-set') : null;
      if (card) syncCard(card);
    });
    var addBtn = document.getElementById('chAddSet');
    if (addBtn) addBtn.addEventListener('click', function () { addCard(null, true); });
    var saveBtn = document.getElementById('chSave');
    if (saveBtn) saveBtn.addEventListener('click', function () {
      var sets = [];
      box.querySelectorAll('.ch-set').forEach(function (card) {
        sets.push({
          id: card.dataset.id,
          title: card.querySelector('.ch-set-title').value.trim(),
          tree: card.querySelector('.ch-set-tree').value,
          content: card.querySelector('.ch-set-content').value
        });
      });
      api('save_settings', { chronicle_sets: sets }, function (r) {
        if (r.ok) { toast('族史已保存'); setTimeout(function () { location.reload(); }, 400); }
        else toast(r.msg || '保存失败');
      });
    });
  })();

  /* ---------- 设置：启动页 / 前台菜单 ---------- */
  var NAV_ITEMS = [
    ['tree', '族谱'], ['zibei', '字辈'], ['chronicle', '族史'], ['quotes', '语录'], ['album', '相册'], ['history', '历史'],
    ['land', '土地'], ['grave', '坟茔'], ['gifts', '礼尚往来'], ['submit', '续谱']
  ];
  function navOrder() {
    var all = NAV_ITEMS.map(function (it) { return it[0]; });
    var saved = (STATE.settings && STATE.settings.nav_order) || [];
    var out = [];
    (Array.isArray(saved) ? saved : []).forEach(function (k) {
      if (all.indexOf(k) !== -1 && out.indexOf(k) === -1) out.push(k);
    });
    // 新增菜单按默认位置就近插入，避免总是落到最后
    all.forEach(function (k, idx) {
      if (out.indexOf(k) !== -1) return;
      var pos = out.length, placed = false;
      for (var j = idx - 1; j >= 0; j--) {
        var p = out.indexOf(all[j]);
        if (p !== -1) { pos = p + 1; placed = true; break; }
      }
      if (!placed) {
        for (var m = idx + 1; m < all.length; m++) {
          var q = out.indexOf(all[m]);
          if (q !== -1) { pos = q; break; }
        }
      }
      out.splice(pos, 0, k);
    });
    return out;
  }
  function bindNavDrag(box) {
    var dragEl = null;
    box.querySelectorAll('label').forEach(function (l) {
      l.addEventListener('dragstart', function (e) {
        dragEl = l;
        l.classList.add('dragging');
        if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', l.dataset.key || ''); }
      });
      l.addEventListener('dragend', function () {
        l.classList.remove('dragging');
        box.querySelectorAll('.drag-over').forEach(function (x) { x.classList.remove('drag-over'); });
        dragEl = null;
      });
      l.addEventListener('dragover', function (e) {
        if (!dragEl || dragEl === l) return;
        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
        box.querySelectorAll('.drag-over').forEach(function (x) { if (x !== l) x.classList.remove('drag-over'); });
        l.classList.add('drag-over');
      });
      l.addEventListener('dragleave', function () { l.classList.remove('drag-over'); });
      l.addEventListener('drop', function (e) {
        if (!dragEl || dragEl === l) return;
        e.preventDefault();
        var r = l.getBoundingClientRect();
        var after = (e.clientX - r.left) > r.width / 2;
        if (after) l.after(dragEl); else l.before(dragEl);
        l.classList.remove('drag-over');
      });
    });
  }
  function renderNavMenu() {
    var box = document.getElementById('navMenuList');
    if (!box) return;
    var hidden = (STATE.settings && STATE.settings.nav_hidden) || [];
    var map = {};
    NAV_ITEMS.forEach(function (it) { map[it[0]] = it[1]; });
    box.innerHTML = navOrder().map(function (k) {
      return '<label draggable="true" data-key="' + k + '"><span class="ad-switch sm"><input type="checkbox" value="' + k + '"' +
        (hidden.indexOf(k) === -1 ? ' checked' : '') +
        '><span class="ad-switch-track"></span></span>' + map[k] + '</label>';
    }).join('');
    bindNavDrag(box);
  }
  var setSave = document.getElementById('setSave');
  if (setSave) setSave.addEventListener('click', function () {
    var hidden = [];
    document.querySelectorAll('#navMenuList input[type=checkbox]').forEach(function (c) { if (!c.checked) hidden.push(c.value); });
    var regEl = document.getElementById('reg_enabled');
    var nav_order = Array.prototype.map.call(document.querySelectorAll('#navMenuList label'), function (l) { return l.dataset.key; });
    var data = {
      nav_hidden: hidden,
      nav_order: nav_order,
      register_enabled: regEl ? regEl.checked : true,
      startup: {
        enabled: document.getElementById('su_enabled').checked,
        mode: document.getElementById('su_mode').value,
        brand1: document.getElementById('su_b1').value,
        brand2: document.getElementById('su_b2').value,
        brand3: document.getElementById('su_b3').value,
        org: document.getElementById('su_org').value
      }
    };
    api('save_settings', data, function (r) { if (r.ok) { toast('设置已保存'); loadAll(); } else toast(r.msg || '保存失败'); });
  });

  /* ---------- 族谱图管理 ---------- */
  function trees() { return (STATE.settings && STATE.settings.trees) || []; }
  function treeCount(slug) {
    return STATE.members.filter(function (m) { return (m.tree_id || '') === slug; }).length;
  }
  function renderTrees() {
    var tb = document.getElementById('treeList');
    if (!tb) return;
    tb.innerHTML = '';
    trees().forEach(function (t) {
      var slug = (t.slug === '' || t.id === 'main') ? '' : (t.slug || t.id);
      var editorHref = slug === '' ? 'editor.php' : 'editor.php?tree=' + encodeURIComponent(slug);
      var frontHref = slug === '' ? 'index.php' : 'index.php?tree=' + encodeURIComponent(slug);
      var tr = document.createElement('tr');
      tr.innerHTML = '<td>' + esc(t.name) + '</td>' +
        '<td class="ad-muted">' + (slug === '' ? '主谱' : esc(slug)) + '</td>' +
        '<td class="ad-muted">' + treeCount(slug) + '</td>' +
        '<td>' + (t.enabled ? '是' : '否') + '</td>' +
        '<td><a class="ad-act" href="' + editorHref + '">画布</a>' +
        '<a class="ad-act" href="' + frontHref + '" target="_blank">前台</a>' +
        '<span class="ad-act" data-tredit="' + esc(t.id) + '">编辑</span>' +
        '<span class="ad-act del" data-trdel="' + esc(t.id) + '">删除</span></td>';
      tb.appendChild(tr);
    });
    if (!trees().length) tb.innerHTML = '<tr class="ad-empty"><td colspan="5">还没有族谱，点上方「新建」创建一张。</td></tr>';
    tb.querySelectorAll('[data-tredit]').forEach(function (e) { e.addEventListener('click', function () { openTree(e.dataset.tredit); }); });
    tb.querySelectorAll('[data-trdel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '删除这张族谱图？谱内成员会保留，但不再显示，需要时可重新建同名图恢复。', okText: '删除' }, function (ok) {
          if (!ok) return;
          var list = trees().filter(function (t) { return t.id !== e.dataset.trdel; });
          saveTrees(list, '已删除');
        });
      });
    });
  }
  function openTree(id) {
    var t = trees().filter(function (x) { return x.id === id; })[0] || { id: '', name: '', slug: '', enabled: true };
    document.getElementById('tr_id').value = t.id || '';
    document.getElementById('tr_name').value = t.name || '';
    document.getElementById('tr_slug').value = t.slug || '';
    document.getElementById('tr_enabled').checked = t.enabled !== false;
    document.getElementById('treeForm').style.display = 'grid';
  }
  function saveTrees(list, msg) {
    api('save_settings', { trees: list }, function (r) {
      if (r.ok) { toast(msg || '已保存'); loadAll(); } else toast(r.msg || '保存失败');
    });
  }
  var addTree = document.getElementById('adAddTree');
  if (addTree) addTree.addEventListener('click', function () { openTree(''); });
  var trCancel = document.getElementById('trCancel');
  if (trCancel) trCancel.addEventListener('click', function () { document.getElementById('treeForm').style.display = 'none'; });
  var trSave = document.getElementById('trSave');
  if (trSave) trSave.addEventListener('click', function () {
    var name = document.getElementById('tr_name').value.trim();
    if (!name) { toast('请填写族谱名称'); return; }
    var id = document.getElementById('tr_id').value || ('tr' + Date.now());
    var item = {
      id: id, name: name,
      slug: document.getElementById('tr_slug').value.trim(),
      enabled: document.getElementById('tr_enabled').checked
    };
    var list = trees().slice();
    var idx = -1;
    list.forEach(function (t, i) { if (t.id === id) idx = i; });
    if (idx >= 0) list[idx] = item; else list.push(item);
    document.getElementById('treeForm').style.display = 'none';
    saveTrees(list, '族谱图已保存');
  });

  /* ---------- 自定义前台菜单 ---------- */
  function menus() { return (STATE.settings && STATE.settings.menus) || []; }
  function renderMenus() {
    var box = document.getElementById('menuList');
    if (!box) return;
    box.innerHTML = '';
    var list = menus();
    list.forEach(function (m) {
      var row = document.createElement('div');
      row.className = 'ad-menu-row';
      row.innerHTML = '<b>' + esc(m.label) + '</b>' +
        '<span class="u">' + esc(m.url) + '</span>' +
        '<span class="ad-muted">' + (m.target === '_blank' ? '新窗口' : '本窗口') + '</span>' +
        '<span class="ad-act" data-mnedit="' + esc(m.id) + '">编辑</span>' +
        '<span class="ad-act del" data-mndel="' + esc(m.id) + '">删除</span>';
      box.appendChild(row);
    });
    if (!list.length) box.innerHTML = '<p class="ad-muted">还没有自定义菜单。</p>';
    box.querySelectorAll('[data-mnedit]').forEach(function (e) { e.addEventListener('click', function () { openMenu(e.dataset.mnedit); }); });
    box.querySelectorAll('[data-mndel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '删除这个菜单？', okText: '删除' }, function (ok) {
          if (!ok) return;
          saveMenus(menus().filter(function (m) { return m.id !== e.dataset.mndel; }), '已删除');
        });
      });
    });
  }
  function openMenu(id) {
    var m = menus().filter(function (x) { return x.id === id; })[0] || { id: '', label: '', url: '', target: '_self' };
    document.getElementById('mn_id').value = m.id || '';
    document.getElementById('mn_label').value = m.label || '';
    document.getElementById('mn_url').value = m.url || '';
    document.getElementById('mn_target').value = m.target === '_blank' ? '_blank' : '_self';
    document.getElementById('menuForm').style.display = 'grid';
  }
  function saveMenus(list, msg) {
    api('save_settings', { menus: list }, function (r) {
      if (r.ok) { toast(msg || '已保存'); loadAll(); } else toast(r.msg || '保存失败');
    });
  }
  var addMenu = document.getElementById('adAddMenu');
  if (addMenu) addMenu.addEventListener('click', function () { openMenu(''); });
  var mnCancel = document.getElementById('mnCancel');
  if (mnCancel) mnCancel.addEventListener('click', function () { document.getElementById('menuForm').style.display = 'none'; });
  var mnSave = document.getElementById('mnSave');
  if (mnSave) mnSave.addEventListener('click', function () {
    var label = document.getElementById('mn_label').value.trim();
    var url = document.getElementById('mn_url').value.trim();
    if (!label || !url) { toast('名称和链接都要填'); return; }
    var id = document.getElementById('mn_id').value || ('mn' + Date.now());
    var item = { id: id, label: label, url: url, target: document.getElementById('mn_target').value };
    var list = menus().slice();
    var idx = -1;
    list.forEach(function (m, i) { if (m.id === id) idx = i; });
    if (idx >= 0) list[idx] = item; else list.push(item);
    document.getElementById('menuForm').style.display = 'none';
    saveMenus(list, '菜单已保存');
  });

  /* ---------- 连线类型（可增删改） ---------- */
  var LT = (STATE.line_types || []).map(function (t) {
    return { id: t.id, label: t.label, color: t.color, kind: t.kind || '' };
  });

  function renderLineTypes() {
    var box = document.getElementById('lnList');
    if (!box) return;
    box.innerHTML = '';
    LT.forEach(function (t, i) {
      var base = (t.kind === 'parent' || t.kind === 'marriage');
      var row = document.createElement('div');
      row.className = 'ad-line-row';
      row.innerHTML =
        '<input type="color" value="' + esc(t.color) + '" data-i="' + i + '">' +
        '<input type="text" value="' + esc(t.label) + '" maxlength="24" data-i="' + i + '" placeholder="这条线叫什么">' +
        '<div class="ln-prev"><i style="background:' + esc(t.color) + '"></i><span>' + (t.kind === 'parent' ? '父子线' : t.kind === 'marriage' ? '姻亲线' : '自定义') + '</span></div>' +
        '<div class="ln-kind">' + (base ? '基础' : '可选用') + '</div>' +
        '<button class="ln-del" type="button" data-i="' + i + '"' + (base ? ' disabled title="基础线不可删除"' : ' title="删除这条线"') + '>✕</button>';
      box.appendChild(row);
    });
    box.querySelectorAll('input[type=color]').forEach(function (inp) {
      inp.addEventListener('input', function () {
        LT[+inp.dataset.i].color = inp.value;
        var prev = inp.parentNode.querySelector('.ln-prev i');
        if (prev) prev.style.background = inp.value;
      });
    });
    box.querySelectorAll('input[type=text]').forEach(function (inp) {
      inp.addEventListener('input', function () { LT[+inp.dataset.i].label = inp.value; });
    });
    box.querySelectorAll('.ln-del').forEach(function (b) {
      if (b.disabled) return;
      b.addEventListener('click', function () {
        LT.splice(+b.dataset.i, 1);
        renderLineTypes();
      });
    });
  }
  renderLineTypes();

  var lnAdd = document.getElementById('lnAdd');
  if (lnAdd) lnAdd.addEventListener('click', function () {
    LT.push({ id: 'lt' + Date.now().toString(36).slice(-5), label: '', color: '#7a8797', kind: '' });
    renderLineTypes();
    var rows = document.querySelectorAll('#lnList .ad-line-row');
    var last = rows[rows.length - 1];
    if (last) last.querySelector('input[type=text]').focus();
  });

  var lnSave = document.getElementById('lnSave');
  if (lnSave) lnSave.addEventListener('click', function () {
    var clean = LT.filter(function (t) { return String(t.label || '').trim() !== ''; });
    if (!clean.length) { toast('至少保留一条线'); return; }
    api('save_settings', {
      line_types: clean,
      lines: { self: document.getElementById('ln_self').value }
    }, function (r) {
      if (r.ok) { toast('已保存连线类型'); setTimeout(function () { location.reload(); }, 500); }
      else toast(r.msg || '保存失败');
    });
  });

  /* ---------- 用户管理 ---------- */
  function renderUsers() {
    var tb = document.getElementById('uList');
    var q = ((document.getElementById('uSearch') || {}).value || '').trim().toLowerCase();
    var list = users.filter(function (u) {
      if (!q) return true;
      var hay = [u.username, u.role === 'admin' ? '管理员' : '普通成员', u.member_id ? nameOf(u.member_id) : '', u.created].join(' ').toLowerCase();
      return hay.indexOf(q) !== -1;
    });
    tb.innerHTML = '';
    list.forEach(function (u) {
      var tr = document.createElement('tr');
      tr.innerHTML =
        '<td>' + esc(u.username) + '</td>' +
        '<td>' + (u.role === 'admin' ? '管理员' : '普通成员') + '</td>' +
        '<td>' + (u.member_id ? esc(nameOf(u.member_id)) : '—') + '</td>' +
        '<td>' + esc(u.created) + '</td>' +
        '<td><span class="ad-act" data-uedit="' + u.id + '">编辑</span><span class="ad-act del" data-udel="' + u.id + '">删除</span></td>';
      tb.appendChild(tr);
    });
    if (!list.length) tb.innerHTML = '<tr class="ad-empty"><td colspan="5">没有匹配的用户</td></tr>';
    tb.querySelectorAll('[data-uedit]').forEach(function (e) { e.addEventListener('click', function () { openUserForm(e.dataset.uedit); }); });
    tb.querySelectorAll('[data-udel]').forEach(function (e) { e.addEventListener('click', function () {
      ask({ message: '确定删除该用户？', okText: '删除' }, function (ok) {
        if (!ok) return;
        api('delete_user', { id: e.dataset.udel }, function (r) { if (r.ok) { toast('已删除'); loadAll(); } else toast(r.msg || '删除失败'); });
      });
    }); });
  }
  function openUserForm(id) {
    var f = document.getElementById('adUserForm');
    f.style.display = 'grid';
    fillMemberSelect(document.getElementById('u_member'), null, true);
    if (id) {
      var u = users.find(function (x) { return x.id === id; });
      document.getElementById('u_id').value = u.id;
      document.getElementById('u_name').value = u.username;
      document.getElementById('u_pass').value = '';
      document.getElementById('u_role').value = u.role;
      document.getElementById('u_member').value = u.member_id || '';
    } else {
      document.getElementById('u_id').value = '';
      document.getElementById('u_name').value = '';
      document.getElementById('u_pass').value = '';
      document.getElementById('u_role').value = 'member';
      document.getElementById('u_member').value = '';
    }
    f.scrollIntoView({ behavior: 'smooth' });
  }
  document.getElementById('adAddUser').addEventListener('click', function () { openUserForm(null); });
  document.getElementById('uCancel').addEventListener('click', function () { document.getElementById('adUserForm').style.display = 'none'; });
  document.getElementById('uSave').addEventListener('click', function () {
    var data = {
      id: document.getElementById('u_id').value,
      username: document.getElementById('u_name').value.trim(),
      password: document.getElementById('u_pass').value,
      role: document.getElementById('u_role').value,
      member_id: document.getElementById('u_member').value || '',
    };
    if (!data.username) { toast('请填写用户名'); return; }
    api('save_user', data, function (r) { if (r.ok) { toast('已保存'); document.getElementById('adUserForm').style.display = 'none'; loadAll(); } else toast(r.msg || '保存失败'); });
  });

  /* ---------- 语录管理 ---------- */
  var quotes = (STATE.quotes || []).slice();

  function qSpeaker(q) {
    if (q.member_id) { var m = byId(q.member_id); if (m) return m.name; }
    return (q.speaker || '').trim() || '佚名';
  }
  function cut(s, n) {
    s = String(s == null ? '' : s);
    return s.length > n ? s.slice(0, n) + '…' : s;
  }
  function renderQuotes() {
    var tb = document.getElementById('qList');
    if (!tb) return;
    tb.innerHTML = groupedHtml(quotes, ['讲述人', '内容', '场合 / 年份', '操作'], function (q) {
      var meta = [q.context, q.year].filter(function (s) { return s && String(s).trim(); }).join(' · ') || '—';
      return '<tr>' +
        '<td>' + esc(qSpeaker(q)) + (q.relation ? '<span class="ad-muted"> · ' + esc(q.relation) + '</span>' : '') + '</td>' +
        '<td>' + esc(cut(q.text, 40)) + '</td>' +
        '<td>' + esc(meta) + '</td>' +
        '<td><span class="ad-act" data-qedit="' + q.id + '">编辑</span><span class="ad-act del" data-qdel="' + q.id + '">删除</span></td>' +
      '</tr>';
    }, '还没有语录');
    tb.querySelectorAll('[data-qedit]').forEach(function (e) {
      e.addEventListener('click', function () { openQuoteForm(e.dataset.qedit); });
    });
    tb.querySelectorAll('[data-qdel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '确定删除这条语录？', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_quote', { id: e.dataset.qdel }, function (r) {
            if (r.ok) { toast('已删除'); loadAll(); } else toast(r.msg || '删除失败');
          });
        });
      });
    });
  }
  function openQuoteForm(id) {
    var f = document.getElementById('adQuoteForm');
    if (!f) return;
    f.style.display = 'grid';
    fillMemberSelect(document.getElementById('q_member'), null, true);
    var q = id ? quotes.filter(function (x) { return x.id === id; })[0] : null;
    document.getElementById('q_id').value = q ? q.id : '';
    document.getElementById('q_member').value = q && q.member_id ? q.member_id : '';
    document.getElementById('q_tree').value = q ? (q.tree_id || '') : '';
    document.getElementById('q_relation').value = q ? (q.relation || '') : '';
    document.getElementById('q_speaker').value = q ? (q.speaker || '') : '';
    document.getElementById('q_year').value = q ? (q.year || '') : '';
    document.getElementById('q_text').value = q ? (q.text || '') : '';
    document.getElementById('q_context').value = q ? (q.context || '') : '';
    document.getElementById('q_text').focus();
    f.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  document.getElementById('adAddQuote').addEventListener('click', function () { openQuoteForm(null); });
  document.getElementById('qCancel').addEventListener('click', function () { document.getElementById('adQuoteForm').style.display = 'none'; });
  document.getElementById('qSave').addEventListener('click', function () {
    var data = {
      id: document.getElementById('q_id').value,
      tree_id: document.getElementById('q_tree').value,
      member_id: document.getElementById('q_member').value || '',
      relation: document.getElementById('q_relation').value.trim(),
      speaker: document.getElementById('q_speaker').value.trim(),
      year: document.getElementById('q_year').value.trim(),
      text: document.getElementById('q_text').value.trim(),
      context: document.getElementById('q_context').value.trim(),
    };
    if (!data.text) { toast('请填写语录内容'); return; }
    api('save_quote', data, function (r) {
      if (r.ok) { toast('已保存'); document.getElementById('adQuoteForm').style.display = 'none'; loadAll(); }
      else toast(r.msg || '保存失败');
    });
  });

  /* ---------- 历史管理 ---------- */
  var events = (STATE.events || []).slice();

  function fillEventMembers(selected) {
    var box = document.getElementById('ev_members');
    if (!box) return;
    box.innerHTML = '';
    STATE.members.forEach(function (m) {
      var lab = document.createElement('label');
      lab.innerHTML = '<input type="checkbox" value="' + m.id + '"' + (selected.indexOf(m.id) !== -1 ? ' checked' : '') + '>' + esc(m.name);
      box.appendChild(lab);
    });
  }
  function renderEvents() {
    var tb = document.getElementById('evList');
    if (!tb) return;
    tb.innerHTML = groupedHtml(events, ['年代', '标题', '分类', '关联成员', '操作'], function (ev) {
      var mem = (ev.member_ids || []).map(function (id) { return byId(id) ? byId(id).name : null; }).filter(Boolean).join('、') || '—';
      return '<tr>' +
        '<td>' + (String(ev.date || '').trim() ? esc(ev.date) : '待考') + '</td>' +
        '<td>' + esc(ev.title) + '</td>' +
        '<td>' + (String(ev.category || '').trim() ? esc(ev.category) : '—') + '</td>' +
        '<td>' + esc(mem) + '</td>' +
        '<td><span class="ad-act" data-evedit="' + ev.id + '">编辑</span><span class="ad-act del" data-evdel="' + ev.id + '">删除</span></td>' +
      '</tr>';
    }, '还没有历史记录');
    tb.querySelectorAll('[data-evedit]').forEach(function (e) {
      e.addEventListener('click', function () { openEventForm(e.dataset.evedit); });
    });
    tb.querySelectorAll('[data-evdel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '确定删除这条历史记录？', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_event', { id: e.dataset.evdel }, function (r) {
            if (r.ok) { toast('已删除'); loadAll(); } else toast(r.msg || '删除失败');
          });
        });
      });
    });
  }
  function openEventForm(id) {
    var f = document.getElementById('adEventForm');
    if (!f) return;
    var ev = id ? events.filter(function (x) { return x.id === id; })[0] : null;
    f.style.display = 'grid';
    document.getElementById('ev_id').value = ev ? ev.id : '';
    document.getElementById('ev_date').value = ev ? (ev.date || '') : '';
    document.getElementById('ev_cat').value = ev ? (ev.category || '') : '';
    document.getElementById('ev_tree').value = ev ? (ev.tree_id || '') : '';
    document.getElementById('ev_title').value = ev ? (ev.title || '') : '';
    document.getElementById('ev_text').value = ev ? (ev.text || '') : '';
    fillEventMembers(ev ? (ev.member_ids || []) : []);
    document.getElementById('ev_title').focus();
    f.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  document.getElementById('adAddEvent').addEventListener('click', function () { openEventForm(null); });
  document.getElementById('evCancel').addEventListener('click', function () { document.getElementById('adEventForm').style.display = 'none'; });
  document.getElementById('evSave').addEventListener('click', function () {
    var ids = [];
    document.querySelectorAll('#ev_members input:checked').forEach(function (c) { ids.push(c.value); });
    var data = {
      id: document.getElementById('ev_id').value,
      tree_id: document.getElementById('ev_tree').value,
      date: document.getElementById('ev_date').value.trim(),
      category: document.getElementById('ev_cat').value.trim(),
      title: document.getElementById('ev_title').value.trim(),
      text: document.getElementById('ev_text').value.trim(),
      member_ids: ids,
    };
    if (!data.title) { toast('请填写事件标题'); return; }
    api('save_event', data, function (r) {
      if (r.ok) { toast('已保存'); document.getElementById('adEventForm').style.display = 'none'; loadAll(); }
      else toast(r.msg || '保存失败');
    });
  });

  /* ---------- 相册管理 ---------- */
  var photos = (STATE.photos || []).slice();

  function fillPhotoMembers(selected) {
    var box = document.getElementById('ph_members');
    if (!box) return;
    box.innerHTML = '';
    STATE.members.forEach(function (m) {
      var lab = document.createElement('label');
      lab.innerHTML = '<input type="checkbox" value="' + m.id + '"' + (selected.indexOf(m.id) !== -1 ? ' checked' : '') + '>' + esc(m.name);
      box.appendChild(lab);
    });
  }
  function renderPhotos() {
    var tb = document.getElementById('phList');
    if (!tb) return;
    tb.innerHTML = groupedHtml(photos, ['照片', '标题', '时间', '地点', '人物', '操作'], function (ph) {
      var who = (ph.member_ids || []).map(function (id) { return byId(id) ? byId(id).name : null; }).filter(Boolean).join('、') || '—';
      return '<tr>' +
        '<td>' + avaCell(ph.url, ph.title || '照').replace('ad-thumb', 'ad-thumb ad-thumb-wide') + '</td>' +
        '<td>' + (String(ph.title || '').trim() ? esc(ph.title) : '（未命名）') +
          (String(ph.note || '').trim() ? '<div class="ad-muted">' + esc(cut(ph.note, 26)) + '</div>' : '') + '</td>' +
        '<td>' + (String(ph.date || '').trim() ? esc(ph.date) : '待考') + '</td>' +
        '<td>' + (String(ph.place || '').trim() ? esc(ph.place) : '—') + '</td>' +
        '<td>' + esc(who) + '</td>' +
        '<td><span class="ad-act" data-phedit="' + ph.id + '">编辑</span><span class="ad-act del" data-phdel="' + ph.id + '">删除</span></td>' +
      '</tr>';
    }, '还没有照片');
    tb.querySelectorAll('[data-phedit]').forEach(function (e) {
      e.addEventListener('click', function () { openPhotoForm(e.dataset.phedit); });
    });
    tb.querySelectorAll('[data-phdel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '确定从相册删除这张照片？（只删链接，不影响图床上的原图）', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_photo', { id: e.dataset.phdel }, function (r) {
            if (r.ok) { toast('已删除'); loadAll(); } else toast(r.msg || '删除失败');
          });
        });
      });
    });
  }
  function openPhotoForm(id) {
    var f = document.getElementById('adPhotoForm');
    if (!f) return;
    var ph = id ? photos.filter(function (x) { return x.id === id; })[0] : null;
    f.style.display = 'grid';
    document.getElementById('ph_id').value = ph ? ph.id : '';
    document.getElementById('ph_url').value = ph ? (ph.url || '') : '';
    document.getElementById('ph_title').value = ph ? (ph.title || '') : '';
    document.getElementById('ph_tree').value = ph ? (ph.tree_id || '') : '';
    document.getElementById('ph_date').value = ph ? (ph.date || '') : '';
    document.getElementById('ph_place').value = ph ? (ph.place || '') : '';
    document.getElementById('ph_note').value = ph ? (ph.note || '') : '';
    fillPhotoMembers(ph ? (ph.member_ids || []) : []);
    if (document.getElementById('ph_url').__draw) document.getElementById('ph_url').__draw();
    (ph ? document.getElementById('ph_title') : document.getElementById('ph_url')).focus();
    f.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  var addPhotoBtn = document.getElementById('adAddPhoto');
  if (addPhotoBtn) addPhotoBtn.addEventListener('click', function () { openPhotoForm(null); });
  var phCancel = document.getElementById('phCancel');
  if (phCancel) phCancel.addEventListener('click', function () { document.getElementById('adPhotoForm').style.display = 'none'; });
  var phSave = document.getElementById('phSave');
  if (phSave) phSave.addEventListener('click', function () {
    var ids = [];
    document.querySelectorAll('#ph_members input:checked').forEach(function (c) { ids.push(c.value); });
    var data = {
      id: document.getElementById('ph_id').value,
      tree_id: document.getElementById('ph_tree').value,
      url: document.getElementById('ph_url').value.trim(),
      title: document.getElementById('ph_title').value.trim(),
      date: document.getElementById('ph_date').value.trim(),
      place: document.getElementById('ph_place').value.trim(),
      note: document.getElementById('ph_note').value.trim(),
      member_ids: ids,
    };
    if (!data.url) { toast('请填写图片链接'); return; }
    api('save_photo', data, function (r) {
      if (r.ok) { toast('已保存'); document.getElementById('adPhotoForm').style.display = 'none'; loadAll(); }
      else toast(r.msg || '保存失败');
    });
  });

  /* ---------- 通用：多选成员 / 图片上传 ---------- */
  function fillMemberChecks(box, selected) {
    if (!box) return;
    box.innerHTML = '';
    var sel = selected || [];
    STATE.members.forEach(function (m) {
      var lab = document.createElement('label');
      lab.innerHTML = '<input type="checkbox" value="' + m.id + '"' +
        (sel.indexOf(m.id) !== -1 ? ' checked' : '') + '>' +
        esc(m.name) + (m.zi_bei ? '（' + esc(m.zi_bei) + '）' : '');
      box.appendChild(lab);
    });
  }

  function bindUpload(fileId, taId) {
    var input = document.getElementById(fileId);
    var ta = document.getElementById(taId);
    if (!input || !ta) return;
    input.addEventListener('change', function () {
      var files = Array.prototype.slice.call(input.files || []);
      if (!files.length) return;
      input.disabled = true;
      var urls = [], done = 0;
      files.forEach(function (f) {
        var fd = new FormData();
        fd.append('file', f);
        fetch('api.php?action=upload_image', { method: 'POST', body: fd })
          .then(function (r) { return r.json(); })
          .then(function (r) { if (r.ok) urls.push(r.url); else toast(r.msg || '上传失败'); })
          .catch(function () { toast('上传失败'); })
          .then(function () {
            done++;
            if (done < files.length) return;
            if (urls.length) {
              ta.value = (ta.value.trim() ? ta.value.trim() + '\n' : '') + urls.join('\n');
            }
            input.value = '';
            input.disabled = false;
            toast(urls.length ? '已上传 ' + urls.length + ' 张' : '没有成功上传的图片');
          });
      });
    });
  }
  function photosOf(taId) {
    return document.getElementById(taId).value.split('\n')
      .map(function (s) { return s.trim(); }).filter(function (s) { return s; });
  }
  fillMemberChecks(document.getElementById('gv_members'), []);
  fillMemberChecks(document.getElementById('ld_owners'), []);
  bindUpload('ld_file', 'ld_photos');
  bindUpload('gv_file', 'gv_photos');

  /* ---------- 土地 ---------- */
  var lands = STATE.lands || [];

  function addHistRow(data) {
    var wrap = document.getElementById('ld_hist');
    if (!wrap) return;
    var row = document.createElement('div');
    row.className = 'ad-hist-row';
    row.innerHTML =
      '<input type="text" class="h-date" placeholder="1982 / 1980 年代" value="' + esc(data && data.date || '') + '">' +
      '<input type="text" class="h-event" placeholder="分家 / 卖出 / 征收" value="' + esc(data && data.event || '') + '">' +
      '<div class="h-to"></div>' +
      '<input type="text" class="h-note" placeholder="为什么分、怎么分" value="' + esc(data && data.note || '') + '">' +
      '<button type="button" class="h-del" title="删掉这条">✕</button>';
    fillMemberChecks(row.querySelector('.h-to'), (data && data.to_ids) || (data && data.to) || []);
    row.querySelector('.h-del').addEventListener('click', function () { row.remove(); });
    wrap.appendChild(row);
  }
  function collectHist() {
    var out = [];
    document.querySelectorAll('#ld_hist .ad-hist-row').forEach(function (row) {
      var to = [];
      row.querySelectorAll('.h-to input:checked').forEach(function (c) { to.push(c.value); });
      out.push({
        date: row.querySelector('.h-date').value.trim(),
        event: row.querySelector('.h-event').value.trim(),
        note: row.querySelector('.h-note').value.trim(),
        to_ids: to
      });
    });
    return out;
  }

  function openLandForm(id) {
    var f = document.getElementById('adLandForm');
    if (!f) return;
    var l = id ? lands.filter(function (x) { return x.id === id; })[0] : null;
    f.style.display = 'grid';
    document.getElementById('ld_id').value = l ? l.id : '';
    document.getElementById('ld_name').value = l ? (l.name || '') : '';
    document.getElementById('ld_tree').value = l ? (l.tree_id || '') : '';
    document.getElementById('ld_status').value = l ? (l.status || '在册') : '在册';
    document.getElementById('ld_area').value = l ? (l.area || '') : '';
    document.getElementById('ld_unit').value = l ? (l.unit || '亩') : '亩';
    document.getElementById('ld_location').value = l ? (l.location || '') : '';
    document.getElementById('ld_lat').value = (l && l.lat != null) ? l.lat : '';
    document.getElementById('ld_lng').value = (l && l.lng != null) ? l.lng : '';
    document.getElementById('ld_note').value = l ? (l.note || '') : '';
    document.getElementById('ld_photos').value = l ? (l.photos || []).join('\n') : '';
    fillMemberChecks(document.getElementById('ld_owners'), l ? (l.owner_ids || []) : []);
    document.getElementById('ld_hist').innerHTML = '';
    ((l && l.history) || []).forEach(addHistRow);
    if (!l || !(l.history || []).length) addHistRow(null);
    document.getElementById('ld_name').focus();
    f.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  var addLandBtn = document.getElementById('adAddLand');
  if (addLandBtn) addLandBtn.addEventListener('click', function () { openLandForm(null); });
  var ldCancel = document.getElementById('ldCancel');
  if (ldCancel) ldCancel.addEventListener('click', function () { document.getElementById('adLandForm').style.display = 'none'; });
  var ldAddHist = document.getElementById('ld_addHist');
  if (ldAddHist) ldAddHist.addEventListener('click', function () { addHistRow(null); });

  var ldSave = document.getElementById('ldSave');
  if (ldSave) ldSave.addEventListener('click', function () {
    var owners = [];
    document.querySelectorAll('#ld_owners input:checked').forEach(function (c) { owners.push(c.value); });
    var data = {
      id: document.getElementById('ld_id').value,
      tree_id: document.getElementById('ld_tree').value,
      name: document.getElementById('ld_name').value.trim(),
      status: document.getElementById('ld_status').value,
      area: document.getElementById('ld_area').value.trim(),
      unit: document.getElementById('ld_unit').value.trim() || '亩',
      location: document.getElementById('ld_location').value.trim(),
      lat: document.getElementById('ld_lat').value.trim(),
      lng: document.getElementById('ld_lng').value.trim(),
      note: document.getElementById('ld_note').value.trim(),
      photos: photosOf('ld_photos'),
      owner_ids: owners,
      history: collectHist()
    };
    if (!data.name) { toast('请填写地块名称'); return; }
    api('save_land', data, function (r) {
      if (r.ok) {
        toast('已保存');
        document.getElementById('adLandForm').style.display = 'none';
        api('list_lands', {}, function (x) { if (x.ok) { lands = x.lands; renderLands(); } });
      } else toast(r.msg || '保存失败');
    });
  });

  function renderLands() {
    var tb = document.getElementById('ldList');
    if (!tb) return;
    tb.innerHTML = groupedHtml(lands, ['名称', '面积', '位置', '状态', '归属', '流转', '操作'], function (l) {
      var own = (l.owner_ids || []).map(nameOf).filter(function (n) { return n !== '—'; }).join('、') || '—';
      return '<tr>' +
        '<td>' + esc(l.name) + '</td>' +
        '<td>' + (l.area ? esc(l.area + ' ' + (l.unit || '亩')) : '—') + '</td>' +
        '<td>' + (l.location ? esc(l.location) : '—') + '</td>' +
        '<td>' + esc(l.status || '在册') + '</td>' +
        '<td>' + esc(own) + '</td>' +
        '<td class="ad-muted">' + ((l.history || []).length) + ' 条</td>' +
        '<td><span class="ad-act" data-ldedit="' + l.id + '">编辑</span><span class="ad-act del" data-lddel="' + l.id + '">删除</span></td>' +
      '</tr>';
    }, '还没有土地记录');
    tb.querySelectorAll('[data-ldedit]').forEach(function (e) {
      e.addEventListener('click', function () { openLandForm(e.getAttribute('data-ldedit')); });
    });
    tb.querySelectorAll('[data-lddel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '确定删除这块地的记录？', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_land', { id: e.getAttribute('data-lddel') }, function (r) {
            if (r.ok) { toast('已删除'); api('list_lands', {}, function (x) { if (x.ok) { lands = x.lands; renderLands(); } }); }
            else toast(r.msg || '删除失败');
          });
        });
      });
    });
  }

  /* ---------- 坟茔 ---------- */
  var graves = STATE.graves || [];

  function openGraveForm(id) {
    var f = document.getElementById('adGraveForm');
    if (!f) return;
    var g = id ? graves.filter(function (x) { return x.id === id; })[0] : null;
    f.style.display = 'grid';
    document.getElementById('gv_id').value = g ? g.id : '';
    document.getElementById('gv_name').value = g ? (g.name || '') : '';
    document.getElementById('gv_type').value = g ? (g.type || '土坟') : '土坟';
    document.getElementById('gv_tree').value = g ? (g.tree_id || '') : '';
    document.getElementById('gv_place').value = g ? (g.place || '') : '';
    document.getElementById('gv_facing').value = g ? (g.facing || '') : '';
    document.getElementById('gv_address').value = g ? (g.address || '') : '';
    document.getElementById('gv_lat').value = (g && g.lat != null) ? g.lat : '';
    document.getElementById('gv_lng').value = (g && g.lng != null) ? g.lng : '';
    document.getElementById('gv_date').value = g ? (g.date || '') : '';
    document.getElementById('gv_visited').value = g ? (g.visited || '') : '';
    document.getElementById('gv_note').value = g ? (g.note || '') : '';
    document.getElementById('gv_photos').value = g ? (g.photos || []).join('\n') : '';
    fillMemberChecks(document.getElementById('gv_members'), g ? (g.member_ids || []) : []);
    document.getElementById('gv_name').focus();
    f.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  var addGraveBtn = document.getElementById('adAddGrave');
  if (addGraveBtn) addGraveBtn.addEventListener('click', function () { openGraveForm(null); });
  var gvCancel = document.getElementById('gvCancel');
  if (gvCancel) gvCancel.addEventListener('click', function () { document.getElementById('adGraveForm').style.display = 'none'; });

  var gvSave = document.getElementById('gvSave');
  if (gvSave) gvSave.addEventListener('click', function () {
    var who = [];
    document.querySelectorAll('#gv_members input:checked').forEach(function (c) { who.push(c.value); });
    var data = {
      id: document.getElementById('gv_id').value,
      tree_id: document.getElementById('gv_tree').value,
      name: document.getElementById('gv_name').value.trim(),
      type: document.getElementById('gv_type').value,
      place: document.getElementById('gv_place').value.trim(),
      facing: document.getElementById('gv_facing').value.trim(),
      address: document.getElementById('gv_address').value.trim(),
      lat: document.getElementById('gv_lat').value.trim(),
      lng: document.getElementById('gv_lng').value.trim(),
      date: document.getElementById('gv_date').value.trim(),
      visited: document.getElementById('gv_visited').value.trim(),
      note: document.getElementById('gv_note').value.trim(),
      photos: photosOf('gv_photos'),
      member_ids: who
    };
    if (!data.name && !who.length) { toast('请填写墓名，或勾选安葬的家人'); return; }
    api('save_grave', data, function (r) {
      if (r.ok) {
        toast('已保存');
        document.getElementById('adGraveForm').style.display = 'none';
        api('list_graves', {}, function (x) { if (x.ok) { graves = x.graves; renderGraves(); } });
      } else toast(r.msg || '保存失败');
    });
  });

  function renderGraves() {
    var tb = document.getElementById('gvList');
    if (!tb) return;
    tb.innerHTML = groupedHtml(graves, ['墓名', '安葬人', '地名', '坐标', '祭扫', '操作'], function (g) {
      var who = (g.member_ids || []).map(nameOf).filter(function (n) { return n !== '—'; }).join('、') || '—';
      var geo = (g.lat != null && g.lng != null) ? (Number(g.lat).toFixed(4) + ', ' + Number(g.lng).toFixed(4)) : '—';
      return '<tr>' +
        '<td>' + esc(g.name) + '</td>' +
        '<td>' + esc(who) + '</td>' +
        '<td>' + (g.place ? esc(g.place) : '—') + '</td>' +
        '<td class="ad-muted">' + geo + '</td>' +
        '<td>' + (g.visited ? esc(g.visited) : '—') + '</td>' +
        '<td><span class="ad-act" data-gvedit="' + g.id + '">编辑</span><span class="ad-act del" data-gvdel="' + g.id + '">删除</span></td>' +
      '</tr>';
    }, '还没有坟茔记录');
    tb.querySelectorAll('[data-gvedit]').forEach(function (e) {
      e.addEventListener('click', function () { openGraveForm(e.getAttribute('data-gvedit')); });
    });
    tb.querySelectorAll('[data-gvdel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '确定删除这座坟的记录？', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_grave', { id: e.getAttribute('data-gvdel') }, function (r) {
            if (r.ok) { toast('已删除'); api('list_graves', {}, function (x) { if (x.ok) { graves = x.graves; renderGraves(); } }); }
            else toast(r.msg || '删除失败');
          });
        });
      });
    });
  }

  /* ---------- 全局 ---------- */
  document.getElementById('zpLogout').addEventListener('click', function () { api('logout', {}, function () { location.href = 'index.php'; }); });

  function loadAll() {
    api('get_tree', {}, function (r) {
      if (r.ok) { STATE.members = r.members; STATE.settings = r.settings; fillZibeiDatalist(); renderMembers(); renderTrees(); renderNavMenu(); renderMenus(); }
    });
    api('list_users', {}, function (r) { if (r.ok) { users = r.users; renderUsers(); } });
    api('list_quotes', {}, function (r) { if (r.ok) { quotes = r.quotes; renderQuotes(); } });
    api('list_events', {}, function (r) { if (r.ok) { events = r.events; renderEvents(); } });
    api('list_photos', {}, function (r) { if (r.ok) { photos = r.photos; renderPhotos(); } });
    api('list_lands', {}, function (r) { if (r.ok) { lands = r.lands; renderLands(); } });
    api('list_graves', {}, function (r) { if (r.ok) { graves = r.graves; renderGraves(); } });
    giftReload();
  }

  /* ---------- 礼尚往来 ---------- */
  var GIFTS = { books: [], entries: [] };

  function giftReload(cb) {
    api('list_gifts', {}, function (r) {
      if (r.ok) { GIFTS = r.gifts || { books: [], entries: [] }; renderGiftBooks(); renderGiftEntries(); }
      if (cb) cb();
    });
  }

  function fillGeBooks() {
    var f = document.getElementById('geFilter');
    var s = document.getElementById('ge_book');
    if (!f || !s) return;
    var keepF = f.value, keepS = s.value;
    var opts = GIFTS.books.map(function (b) {
      return '<option value="' + b.id + '">' + esc(b.name) + '（' + (b.type === 'out' ? '送礼' : '收礼') + '）</option>';
    }).join('');
    f.innerHTML = '<option value="">全部礼簿</option>' + opts;
    s.innerHTML = opts;
    if (keepF) f.value = keepF;
    if (keepS) s.value = keepS;
  }

  function renderGiftBooks() {
    var box = document.getElementById('giftBooks');
    if (!box) return;
    box.innerHTML = groupedCards(GIFTS.books, function (b) {
      var n = GIFTS.entries.filter(function (e) { return e.book_id === b.id; }).length;
      return '<div class="gift-book">' +
        '<b>' + esc(b.name) + '</b>' +
        '<span class="g-type ' + (b.type === 'out' ? 'out' : 'in') + '">' + (b.type === 'out' ? '送礼' : '收礼') + '</span>' +
        (b.note ? '<span class="ad-muted">' + esc(b.note) + '</span>' : '') +
        '<span class="g-n">' + n + ' 条</span>' +
        '<span class="ad-act" data-gedit="' + b.id + '">编辑</span>' +
        '<span class="ad-act del" data-gdel="' + b.id + '">删除</span>' +
      '</div>';
    });
    box.querySelectorAll('[data-gedit]').forEach(function (e) {
      e.addEventListener('click', function () { openGiftBook(e.dataset.gedit); });
    });
    box.querySelectorAll('[data-gdel]').forEach(function (e) {
      e.addEventListener('click', function () {
        ask({ message: '删除礼簿会连同里面的记录一起删除，确定？', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_gift_book', { id: e.dataset.gdel }, function (r) {
            if (r.ok) { toast('礼簿已删除'); giftReload(); } else toast(r.msg || '删除失败');
          });
        });
      });
    });
    fillGeBooks();
  }

  function renderGiftEntries() {
    var tb = document.getElementById('giftEntries');
    if (!tb) return;
    var filter = (document.getElementById('geFilter') || {}).value || '';
    var q = ((document.getElementById('geSearch') || {}).value || '').trim().toLowerCase();
    var bookName = function (id) {
      var b = (GIFTS.books || []).filter(function (x) { return x.id === id; })[0];
      return b ? b.name : '';
    };
    var list = GIFTS.entries.filter(function (e) {
      if (filter && e.book_id !== filter) return false;
      if (!q) return true;
      var hay = [e.name, e.gift, e.address, e.date, e.note, bookName(e.book_id)].join(' ').toLowerCase();
      return hay.indexOf(q) !== -1;
    })
      .sort(function (a, b) { return String(b.date || '').localeCompare(String(a.date || '')); });
    tb.innerHTML = list.map(function (e) {
      return '<tr><td>' + esc(e.name) + '</td><td>' + esc(e.gift || '—') + '</td><td>' + esc(e.address || '—') +
        '</td><td>' + esc(e.date || '—') + '</td><td>' + esc(e.note || '—') +
        '</td><td><span class="ad-act" data-geedit="' + e.id + '">编辑</span><span class="ad-act del" data-gedel="' + e.id + '">删除</span></td></tr>';
    }).join('') || '<tr><td colspan="6" class="ad-muted">还没有记录</td></tr>';
    tb.querySelectorAll('[data-geedit]').forEach(function (x) {
      x.addEventListener('click', function () { openGiftEntry(x.dataset.geedit); });
    });
    tb.querySelectorAll('[data-gedel]').forEach(function (x) {
      x.addEventListener('click', function () {
        ask({ message: '删除这条记录？', okText: '删除' }, function (ok) {
          if (!ok) return;
          api('delete_gift_entry', { id: x.dataset.gedel }, function (r) {
            if (r.ok) { toast('已删除'); giftReload(); } else toast(r.msg || '删除失败');
          });
        });
      });
    });
    var cnt = document.getElementById('geCount');
    if (cnt) cnt.textContent = '共 ' + list.length + ' 条';
  }

  function openGiftBook(id) {
    var b = id ? GIFTS.books.filter(function (x) { return x.id === id; })[0] : null;
    document.getElementById('gb_id').value = b ? b.id : '';
    document.getElementById('gb_name').value = b ? b.name : '';
    document.getElementById('gb_type').value = b ? (b.type || 'in') : 'in';
    document.getElementById('gb_tree').value = b ? (b.tree_id || '') : '';
    document.getElementById('gb_note').value = b ? (b.note || '') : '';
    document.getElementById('giftBookForm').style.display = 'grid';
  }

  function openGiftEntry(id) {
    var e = id ? GIFTS.entries.filter(function (x) { return x.id === id; })[0] : null;
    fillGeBooks();
    document.getElementById('ge_id').value = e ? e.id : '';
    document.getElementById('ge_book').value = e ? e.book_id : (document.getElementById('geFilter').value || (GIFTS.books[0] || {}).id || '');
    document.getElementById('ge_name').value = e ? e.name : '';
    document.getElementById('ge_gift').value = e ? (e.gift || '') : '';
    document.getElementById('ge_address').value = e ? (e.address || '') : '';
    document.getElementById('ge_date').value = e ? (e.date || '') : new Date().toISOString().slice(0, 10);
    document.getElementById('ge_note').value = e ? (e.note || '') : '';
    document.getElementById('giftEntryForm').style.display = 'grid';
  }

  var gp = document.getElementById('giftsPublic');
  if (gp) {
    gp.addEventListener('change', function () {
      var on = gp.checked;
      api('save_settings', { gifts_public: on ? 1 : 0 }, function (r) {
        if (r.ok) { toast(on ? '已设为所有人可见' : '已设为仅管理员可见'); if (STATE.settings) STATE.settings.gifts_public = on; }
        else { gp.checked = !on; toast(r.msg || '保存失败'); }
      });
    });
  }
  var gbAdd = document.getElementById('gbAdd');
  if (gbAdd) gbAdd.addEventListener('click', function () { openGiftBook(null); });
  var gbCancel = document.getElementById('gbCancel');
  if (gbCancel) gbCancel.addEventListener('click', function () { document.getElementById('giftBookForm').style.display = 'none'; });
  var gbSave = document.getElementById('gbSave');
  if (gbSave) gbSave.addEventListener('click', function () {
    var data = {
      id: document.getElementById('gb_id').value,
      tree_id: document.getElementById('gb_tree').value,
      name: document.getElementById('gb_name').value.trim(),
      type: document.getElementById('gb_type').value,
      note: document.getElementById('gb_note').value.trim()
    };
    if (!data.name) { toast('请填写礼簿名称'); return; }
    api('save_gift_book', data, function (r) {
      if (r.ok) { toast('礼簿已保存'); document.getElementById('giftBookForm').style.display = 'none'; giftReload(); }
      else toast(r.msg || '保存失败');
    });
  });
  var geAdd = document.getElementById('geAdd');
  if (geAdd) geAdd.addEventListener('click', function () {
    if (!GIFTS.books.length) { toast('请先新建一本礼簿'); return; }
    openGiftEntry(null);
  });
  var geCancel = document.getElementById('geCancel');
  if (geCancel) geCancel.addEventListener('click', function () { document.getElementById('giftEntryForm').style.display = 'none'; });
  var geSave = document.getElementById('geSave');
  if (geSave) geSave.addEventListener('click', function () {
    var data = {
      id: document.getElementById('ge_id').value,
      book_id: document.getElementById('ge_book').value,
      name: document.getElementById('ge_name').value.trim(),
      gift: document.getElementById('ge_gift').value.trim(),
      address: document.getElementById('ge_address').value.trim(),
      date: document.getElementById('ge_date').value.trim(),
      note: document.getElementById('ge_note').value.trim()
    };
    if (!data.book_id) { toast('请选择礼簿'); return; }
    if (!data.name) { toast('请填写姓名'); return; }
    api('save_gift_entry', data, function (r) {
      if (r.ok) { toast('记录已保存'); document.getElementById('giftEntryForm').style.display = 'none'; giftReload(); }
      else toast(r.msg || '保存失败');
    });
  });
  var geFilter = document.getElementById('geFilter');
  if (geFilter) geFilter.addEventListener('change', renderGiftEntries);
  var geSearch = document.getElementById('geSearch');
  if (geSearch) geSearch.addEventListener('input', renderGiftEntries);
  var mSearch = document.getElementById('mSearch');
  if (mSearch) mSearch.addEventListener('input', renderMembers);
  var uSearch = document.getElementById('uSearch');
  if (uSearch) uSearch.addEventListener('input', renderUsers);

  /* ---------- 续谱审核 ---------- */
  document.querySelectorAll('[data-approve]').forEach(function (b) {
    b.addEventListener('click', function () {
      ask({ message: '批准后这条会直接写进族谱，确定？', okText: '批准' }, function (ok) {
        if (!ok) return;
        b.disabled = true;
        api('review_submission', { id: b.dataset.approve, action: 'approve' }, function (r) {
          toast(r.msg || (r.ok ? '已合并' : '操作失败'));
          if (r.ok) setTimeout(function () { location.reload(); }, 600); else b.disabled = false;
        });
      });
    });
  });
  document.querySelectorAll('[data-reject]').forEach(function (b) {
    b.addEventListener('click', function () {
      ask({ title: '驳回续谱', message: '驳回原因（可留空，只做留档）：', value: '', okText: '确定驳回' }, function (note) {
        if (note === null) return;
        b.disabled = true;
        api('review_submission', { id: b.dataset.reject, action: 'reject', note: note }, function (r) {
          toast(r.msg || '已驳回');
          if (r.ok) setTimeout(function () { location.reload(); }, 600); else b.disabled = false;
        });
      });
    });
  });

  /* ---------- 所有编辑表单统一用弹窗 ---------- */
  (function () {
    var mask = document.getElementById('adModalMask');
    var body = document.getElementById('adModalBody');
    var titleEl = document.getElementById('adModalTitle');
    var xBtn = document.getElementById('adModalX');
    if (!mask || !body) return;
    var TITLES = {
      adMemberForm: '成员资料', adUserForm: '用户账号', adQuoteForm: '语录',
      adEventForm: '历史事件', adPhotoForm: '照片', adLandForm: '土地',
      adGraveForm: '坟茔', giftBookForm: '礼簿', giftEntryForm: '随礼记录', treeForm: '族谱图', menuForm: '自定义菜单'
    };
    var homes = new Map();
    var cur = null;
    document.querySelectorAll('.ad-form').forEach(function (f) {
      homes.set(f, { p: f.parentNode, n: f.nextSibling });
    });
    function restore(f) {
      var h = homes.get(f);
      if (h && h.p) h.p.insertBefore(f, h.n && h.n.parentNode === h.p ? h.n : null);
    }
    function close() {
      if (!cur) return;
      var f = cur; cur = null;
      f.style.display = 'none';
      restore(f);
      mask.classList.remove('on');
      document.body.style.overflow = '';
    }
    function open(f) {
      if (cur && cur !== f) { cur.style.display = 'none'; restore(cur); }
      cur = f;
      titleEl.textContent = TITLES[f.id] || '编辑';
      body.appendChild(f);
      mask.classList.add('on');
      document.body.style.overflow = 'hidden';
    }
    document.querySelectorAll('.ad-form').forEach(function (f) {
      new MutationObserver(function () {
        var shown = f.style.display && f.style.display !== 'none';
        if (shown && cur !== f) open(f);
        else if (!shown && cur === f) close();
      }).observe(f, { attributes: true, attributeFilter: ['style'] });
    });
    xBtn.addEventListener('click', close);
    mask.addEventListener('click', function (e) { if (e.target === mask) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && cur) close(); });
    window.__adCloseModal = close;
  })();

  /* ---------- 续谱审核：紧凑行，点击展开 ---------- */
  document.querySelectorAll('[data-sub-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var box = b.closest('.ad-sub');
      box.classList.toggle('open');
      b.querySelector('i').textContent = box.classList.contains('open') ? '收起' : '展开';
    });
  });

  /* 后台表单：把输入框上方的提示文字收进 placeholder，节省纵向空间 */
  function inlineFormLabels() {
    document.querySelectorAll('.ad-form').forEach(function (form) {
      form.querySelectorAll('label').forEach(function (lb) {
        if (lb.querySelector('input,select,textarea')) return;  // 勾选/单选标签不动
        var f = lb.nextElementSibling;
        if (!f) return;
        var txt = (lb.textContent || '').replace(/\s*\*+\s*$/, '').trim();
        if (!txt) return;
        var tag = f.tagName.toLowerCase();
        // 下拉 / 数字框：把标签做成框内前缀，整体仍是一个输入框
        if (tag === 'select' || (tag === 'input' && f.type === 'number')) {
          if (f.parentNode && f.parentNode.classList.contains('ad-infield')) { lb.style.display = 'none'; return; }
          var wrap = document.createElement('div');
          wrap.className = 'ad-infield';
          var t = document.createElement('span');
          t.className = 'ad-infield-t';
          t.textContent = txt;
          f.parentNode.insertBefore(wrap, f);
          wrap.appendChild(t);
          wrap.appendChild(f);
          lb.style.display = 'none';
          return;
        }
        if (tag === 'input' || tag === 'textarea') {
          if (f.type === 'hidden' || f.type === 'checkbox' || f.type === 'radio') return;
          f.placeholder = f.placeholder ? txt + ' · ' + f.placeholder : txt;
          lb.style.display = 'none';
          return;
        }
        // 标签后面是容器（如头像预览行）：把提示塞进容器里的文本框
        if (f.querySelector) {
          var inner = f.querySelector('input[type=text],input:not([type]),textarea');
          if (inner) {
            inner.placeholder = inner.placeholder ? txt + ' · ' + inner.placeholder : txt;
            lb.style.display = 'none';
          }
        }
      });
    });
  }

  // 初始渲染
  fillZibeiDatalist();
  inlineFormLabels();
  bindPreview('m_avatar', 'm_avatar_prev', '未设置');
  bindPreview('ph_url', 'ph_prev', '预览');
  renderMembers();
  renderQuotes();
  renderEvents();
  renderPhotos();
  renderLands();
  renderGraves();
  renderTrees();
  renderNavMenu();
  renderMenus();
  var hashTab = (location.hash || '').replace(/^#/, '');
  if (hashTab) activateTab(hashTab);
  loadAll(); // 拉取最新成员、用户、语录、历史
})();
