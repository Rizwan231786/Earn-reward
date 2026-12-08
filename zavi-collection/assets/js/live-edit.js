/* Live editor — drives the storefront preview iframe (same origin).
   State model (mirrors what live-edit.php?action=save accepts):
     texts    { key: "new text" }      only changed keys
     images   { key: "uploads/…" }     only changed keys
     sections { hero: 1, … }
     styles   { desktop:{key:{prop:val}}, tablet:{…}, mobile:{…} }
     theme    { heading_font, body_font, bg, text, accent, dark, base_size }  */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var CSRF = $('meta[name="csrf-token"]').content;
  var DEVICES = { desktop: null, tablet: 1024, mobile: 640 };
  var SECTION_LABELS = { announcement: 'Announcement bar', hero: 'Hero campaign', categories: 'Category showcase', featured: 'Featured products', 'new': 'New arrivals', campaign: 'Promotional campaign', story: 'Brand story', bestsellers: 'Best sellers', newsletter: 'Newsletter' };
  var TEXT_HINTS = { 's.announcements': 'One message per line — they rotate in the bar.', 's.store_name': 'Also used in page titles. If a logo image is uploaded it is shown instead.' };

  var frame = $('#leFrame'), wrap = $('#leWrap');
  var FD = null;                 // iframe document
  var server = null;             // data from ?action=state
  var cur = null;                // current editable state
  var baseline = '';             // JSON of last saved state
  var originals = {};            // key -> original text / src as rendered
  var hist = [], hi = -1, pushT = null;
  var device = 'desktop', selKey = null, selEl = null;

  function toast(msg, err) { var t = $('#leToast'); t.textContent = msg; t.classList.toggle('err', !!err); t.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(function () { t.classList.remove('on'); }, 2800); }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function snap() { return JSON.stringify(cur); }
  function isDirty() { return snap() !== baseline; }
  function refreshButtons() {
    $('#leSave').disabled = !isDirty();
    $('#leUndo').disabled = hi <= 0;
    $('#leRedo').disabled = hi >= hist.length - 1;
  }
  function pushHistory(now) {
    clearTimeout(pushT);
    var go = function () { var s = snap(); if (hist[hi] === s) return refreshButtons(); hist = hist.slice(0, hi + 1); hist.push(s); if (hist.length > 100) hist.shift(); hi = hist.length - 1; refreshButtons(); };
    if (now) go(); else pushT = setTimeout(go, 350);
    refreshButtons();
  }

  // ------------------------------------------------------------ CSS build (mirror of le_build_css)
  function buildCss() {
    var t = cur.theme;
    var css = ':root{--bg:' + t.bg + ';--ink:' + t.text + ';--accent:' + t.accent + ';--espresso:' + t.dark + ';--font-display:"' + t.heading_font + '",Georgia,serif;--font-body:"' + t.body_font + '",system-ui,sans-serif;--base:' + t.base_size + 'px}';
    Object.keys(DEVICES).forEach(function (dev) {
      var bucket = cur.styles[dev] || {}, block = '';
      Object.keys(bucket).forEach(function (key) {
        var decl = '';
        Object.keys(bucket[key]).forEach(function (p) {
          var v = bucket[key][p];
          if (p === 'font-family') v = v === 'display' ? 'var(--font-display)' : 'var(--font-body)';
          decl += p + ':' + v + ' !important;';
        });
        if (decl) block += '[data-le="' + key + '"]{' + decl + '}';
      });
      if (block) css += DEVICES[dev] ? '@media (max-width:' + DEVICES[dev] + 'px){' + block + '}' : block;
    });
    return css;
  }
  function fontsHref() {
    return 'https://fonts.googleapis.com/css2?family=' + server.font_urls.heading[cur.theme.heading_font] + '&family=' + server.font_urls.body[cur.theme.body_font] + '&display=swap';
  }
  function applyToFrame() {
    if (!FD || !cur) return;
    var st = FD.getElementById('le-live');
    if (!st) { st = FD.createElement('style'); st.id = 'le-live'; FD.head.appendChild(st); }
    st.textContent = buildCss();
    var fl = FD.getElementById('le-fonts');
    if (!fl) { fl = FD.createElement('link'); fl.id = 'le-fonts'; fl.rel = 'stylesheet'; FD.head.appendChild(fl); }
    if (fl.href !== fontsHref()) fl.href = fontsHref();
    // sections
    $$('[data-le-section]', FD).forEach(function (s) {
      var k = s.getAttribute('data-le-section');
      if (cur.sections[k] === 0) s.setAttribute('data-le-hidden', '1'); else s.removeAttribute('data-le-hidden');
    });
    // texts & images (current value or original)
    $$('[data-le]', FD).forEach(function (el) {
      var key = el.getAttribute('data-le'), type = el.getAttribute('data-le-type') || 'text';
      if (type === 'text') { var v = cur.texts.hasOwnProperty(key) ? cur.texts[key] : originals[key]; if (v !== undefined) setText(el, key, v); }
      else if (type === 'image') { var p = cur.images[key]; el.src = p ? (p.indexOf('http') === 0 ? p : imgUrl(p)) : originals[key]; el.removeAttribute('srcset'); }
    });
  }
  function imgUrl(path) { return (server.base || '') + path; }
  function getText(el, key) {
    if (key === 's.announcements') return $$('.announce-item', el).map(function (p) { return p.textContent; }).join('\n');
    if (el.querySelector('img') && key === 's.store_name') return el.getAttribute('aria-label').replace(/ home$/, '');
    return el.textContent.replace(/\s+/g, ' ').trim();
  }
  function setText(el, key, v) {
    if (key === 's.announcements') {
      var lines = v.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
      el.innerHTML = '';
      lines.forEach(function (l, i) { var p = FD.createElement('p'); p.className = 'announce-item' + (i === 0 ? ' on' : ''); p.textContent = l; el.appendChild(p); });
      return;
    }
    if (el.querySelector('img')) return; // logo image stays; name is still saved
    el.textContent = v;
  }

  // ------------------------------------------------------------ iframe wiring
  frame.addEventListener('load', function () {
    try { FD = frame.contentDocument; } catch (e) { FD = null; }
    if (!FD || !FD.body) return;
    FD.body.classList.add('le-on');
    var saved = FD.getElementById('le-saved'); if (saved) saved.textContent = '';
    // remember original texts/images once per key
    $$('[data-le]', FD).forEach(function (el) {
      var key = el.getAttribute('data-le'), type = el.getAttribute('data-le-type') || 'text';
      if (originals.hasOwnProperty(key)) return;
      if (type === 'text') originals[key] = getText(el, key);
      else if (type === 'image') originals[key] = el.currentSrc || el.src;
    });
    // click to select; block navigation and form submits inside the preview
    FD.addEventListener('click', function (e) {
      var el = e.target.closest('[data-le]');
      if (e.target.closest('a, button, form, input, label, summary')) e.preventDefault();
      // Background photos sit under text layers: if no text was hit, pick the image under the pointer.
      if (!el || (el.getAttribute('data-le-type') === 'block')) {
        var under = FD.elementsFromPoint(e.clientX, e.clientY).filter(function (n) { return n.matches && n.matches('[data-le-type="image"]'); })[0];
        if (under) el = under;
      }
      if (!el || !cur) return;
      e.preventDefault(); e.stopPropagation();
      // prefer the innermost text/image over a section block
      select(el);
    }, true);
    FD.addEventListener('submit', function (e) { e.preventDefault(); }, true);
    applyToFrame();
    if (selKey) { var again = FD.querySelector('[data-le="' + selKey + '"]'); if (again) select(again); else deselect(); }
  });

  // ------------------------------------------------------------ selection + element panel
  function deselect() { selKey = null; selEl = null; $('#leEditor').hidden = true; $('#leEmpty').hidden = false; }
  function select(el) {
    if (selEl && selEl.ownerDocument === FD) selEl.classList.remove('le-sel');
    selEl = el; selKey = el.getAttribute('data-le');
    el.classList.add('le-sel');
    showTab('element');
    var type = el.getAttribute('data-le-type') || 'text';
    $('#leEmpty').hidden = true; $('#leEditor').hidden = false;
    $('#leLabel').textContent = el.getAttribute('data-le-label') || labelFor(selKey);
    $('#leKey').textContent = selKey;
    $('#leTextBox').hidden = type !== 'text';
    $('#leImgBox').hidden = type !== 'image';
    if (type === 'text') {
      var ta = $('#leText');
      ta.value = cur.texts.hasOwnProperty(selKey) ? cur.texts[selKey] : (originals[selKey] || '');
      ta.rows = selKey === 's.announcements' || ta.value.length > 80 ? 5 : 2;
      $('#leTextHint').textContent = TEXT_HINTS[selKey] || '';
    }
    if (type === 'image') $('#leImgPrev').src = el.currentSrc || el.src;
    fillStyleControls();
  }
  function labelFor(k) {
    if (k.indexOf('sec.') === 0) return SECTION_LABELS[k.slice(4)] || 'Section';
    return k.replace(/^[a-z]+\./, '').replace(/[._]/g, ' ');
  }
  function bucket(create) {
    if (!cur.styles[device]) { if (!create) return {}; cur.styles[device] = {}; }
    if (!cur.styles[device][selKey]) { if (!create) return {}; cur.styles[device][selKey] = {}; }
    return cur.styles[device][selKey];
  }
  function fillStyleControls() {
    var b = bucket(false);
    $('#leDevName').textContent = device.charAt(0).toUpperCase() + device.slice(1);
    $$('[data-prop]').forEach(function (inp) {
      var p = inp.getAttribute('data-prop'), v = b[p], unit = inp.getAttribute('data-unit') || '';
      if (inp.type === 'color') {
        var cs = selEl ? frame.contentWindow.getComputedStyle(selEl)[p === 'color' ? 'color' : 'backgroundColor'] : '';
        inp.value = v && v[0] === '#' ? expandHex(v) : rgbToHex(cs) || '#000000';
        inp.parentNode.classList.toggle('unset', !v);
      } else inp.value = v !== undefined ? String(v).replace(unit, '') : '';
    });
  }
  function expandHex(h) { return h.length === 4 ? '#' + h[1] + h[1] + h[2] + h[2] + h[3] + h[3] : h; }
  function rgbToHex(c) { var m = /rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?/.exec(c || ''); if (!m || m[4] === '0') return ''; return '#' + [m[1], m[2], m[3]].map(function (x) { return ('0' + (+x).toString(16)).slice(-2); }).join(''); }
  function setProp(p, v) {
    if (!selKey) return;
    var b = bucket(true);
    if (v === '' || v === null) delete b[p]; else b[p] = v;
    if (!Object.keys(b).length) delete cur.styles[device][selKey];
    applyToFrame(); pushHistory();
  }
  $$('[data-prop]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var p = inp.getAttribute('data-prop'), unit = inp.getAttribute('data-unit') || '', v = inp.value.trim();
      if (inp.type === 'color') { inp.parentNode.classList.remove('unset'); setProp(p, v); return; }
      if (v === '') return setProp(p, '');
      if (inp.type === 'number') { var n = parseFloat(v); if (isNaN(n)) return; v = (unit === 'em' ? n.toFixed(2).replace(/\.?0+$/, '') : String(n)) + unit; }
      setProp(p, v);
    });
    if (inp.tagName === 'SELECT') inp.addEventListener('change', function () { setProp(inp.getAttribute('data-prop'), inp.value); });
  });
  $$('[data-clear]').forEach(function (b) { b.addEventListener('click', function () { setProp(b.getAttribute('data-clear'), ''); fillStyleControls(); }); });
  $('#leClearEl').addEventListener('click', function () { if (cur.styles[device]) delete cur.styles[device][selKey]; applyToFrame(); fillStyleControls(); pushHistory(true); });

  $('#leText').addEventListener('input', function () {
    var v = this.value.replace(/\r/g, '');
    if (v === originals[selKey]) delete cur.texts[selKey]; else cur.texts[selKey] = v;
    $$('[data-le="' + selKey + '"]', FD).forEach(function (el) { setText(el, selKey, v); });
    pushHistory();
  });
  $('#leImgFile').addEventListener('change', function () {
    var f = this.files[0]; if (!f) return;
    if (f.size > window.LE_CFG.maxMb * 1048576) { toast('Image is larger than ' + window.LE_CFG.maxMb + ' MB.', true); this.value = ''; return; }
    var fd = new FormData(); fd.append('image', f); fd.append('_csrf', CSRF);
    var inp = this; toast('Uploading…');
    fetch('live-edit.php?action=upload', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      inp.value = '';
      if (!r.ok) { toast(r.error || 'Upload failed', true); return; }
      cur.images[selKey] = r.path;
      server.base = r.url.slice(0, r.url.length - r.path.length);
      $('#leImgPrev').src = r.url;
      applyToFrame(); pushHistory(true); toast('Image replaced — remember to save.');
    }).catch(function () { toast('Upload failed', true); });
  });

  // ------------------------------------------------------------ tabs, sections, theme
  function showTab(name) {
    $$('.le-tabs button').forEach(function (b) { b.classList.toggle('on', b.dataset.tab === name); });
    $$('.le-tab').forEach(function (t) { t.hidden = t.dataset.tab !== name; });
  }
  $$('.le-tabs button').forEach(function (b) { b.addEventListener('click', function () { showTab(b.dataset.tab); }); });
  function renderSections() {
    var ul = $('#leSections'); ul.innerHTML = '';
    Object.keys(SECTION_LABELS).forEach(function (k) {
      var on = cur.sections[k] !== 0;
      var li = document.createElement('li'); li.className = on ? '' : 'off';
      var s = document.createElement('span'); s.textContent = SECTION_LABELS[k];
      var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm'; b.textContent = on ? 'Hide' : 'Show';
      b.addEventListener('click', function () { cur.sections[k] = on ? 0 : 1; renderSections(); applyToFrame(); pushHistory(true); });
      li.appendChild(s); li.appendChild(b); ul.appendChild(li);
    });
  }
  function renderTheme() {
    var h = $('#leHFont'), bf = $('#leBFont');
    if (!h.options.length) {
      server.fonts.heading.forEach(function (f) { h.add(new Option(f, f)); });
      server.fonts.body.forEach(function (f) { bf.add(new Option(f, f)); });
    }
    $$('[data-theme]').forEach(function (i) { i.value = cur.theme[i.getAttribute('data-theme')]; });
  }
  $$('[data-theme]').forEach(function (i) {
    i.addEventListener(i.tagName === 'SELECT' ? 'change' : 'input', function () {
      var k = i.getAttribute('data-theme'), v = i.value;
      if (k === 'base_size') { v = String(Math.max(13, Math.min(18, parseInt(v, 10) || 15))); }
      cur.theme[k] = v; applyToFrame(); pushHistory();
    });
  });

  // ------------------------------------------------------------ devices / pages
  $$('.le-devices button').forEach(function (b) {
    b.addEventListener('click', function () {
      device = b.dataset.dev;
      $$('.le-devices button').forEach(function (x) { x.classList.toggle('on', x === b); });
      wrap.className = 'le-frame-wrap' + (device === 'desktop' ? '' : ' ' + device);
      if (selKey) fillStyleControls();
    });
  });
  $('#lePage').addEventListener('change', function () {
    if (isDirty() && !confirm('You have unsaved changes. Leave this page without saving?')) { this.value = new URLSearchParams(location.search).get('page') || 'home'; return; }
    baseline = snap(); location.href = 'live-edit.php?page=' + encodeURIComponent(this.value);
  });

  // ------------------------------------------------------------ undo / redo / discard / save / reset
  function restore(s) { cur = JSON.parse(s); applyToFrame(); renderSections(); renderTheme(); if (selEl) select(selEl); refreshButtons(); }
  $('#leUndo').addEventListener('click', function () { if (hi > 0) { hi--; restore(hist[hi]); } });
  $('#leRedo').addEventListener('click', function () { if (hi < hist.length - 1) { hi++; restore(hist[hi]); } });
  document.addEventListener('keydown', function (e) {
    if (!(e.ctrlKey || e.metaKey) || e.target.matches('textarea, input')) return;
    if (e.key.toLowerCase() === 'z') { e.preventDefault(); $(e.shiftKey ? '#leRedo' : '#leUndo').click(); }
    if (e.key.toLowerCase() === 'y') { e.preventDefault(); $('#leRedo').click(); }
    if (e.key.toLowerCase() === 's') { e.preventDefault(); if (isDirty()) save(); }
  });
  $('#leDiscard').addEventListener('click', function () {
    if (!isDirty()) return toast('No unsaved changes.');
    if (!confirm('Discard all unsaved changes?')) return;
    restore(baseline); pushHistory(true); toast('Changes discarded.');
  });
  function save() {
    var btn = $('#leSave'); btn.disabled = true; btn.textContent = 'Saving…';
    fetch('live-edit.php?action=save', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: snap() })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        btn.textContent = 'Save';
        if (!r.ok) { toast(r.error || 'Could not save.', true); refreshButtons(); return; }
        // texts/images are now the originals
        Object.keys(cur.texts).forEach(function (k) { originals[k] = cur.texts[k]; });
        Object.keys(cur.images).forEach(function (k) { originals[k] = imgUrl(cur.images[k]); });
        cur.texts = {}; cur.images = {};
        baseline = snap(); hist = [baseline]; hi = 0; refreshButtons();
        toast(r.message || 'Saved.');
      })
      .catch(function () { btn.textContent = 'Save'; refreshButtons(); toast('Connection problem — not saved.', true); });
  }
  $('#leSave').addEventListener('click', save);
  $('#leResetDesign').addEventListener('click', function () {
    if (!confirm('Remove every style change and restore the default fonts and colours? Text and images are kept.')) return;
    fetch('live-edit.php?action=reset_design', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': CSRF } }).then(function (r) { return r.json(); }).then(function (r) {
      if (!r.ok) return toast(r.error || 'Reset failed', true);
      baseline = snap(); location.reload();
    });
  });
  window.addEventListener('beforeunload', function (e) { if (cur && isDirty()) { e.preventDefault(); e.returnValue = ''; } });

  // ------------------------------------------------------------ boot
  fetch('live-edit.php?action=state', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
    if (!r.ok) { toast(r.error || 'Could not load editor', true); return; }
    server = r;
    var a = document.createElement('a'); a.href = 'index.php'; server.base = a.pathname.replace(/index\.php$/, '');
    var styles = Array.isArray(r.styles) ? {} : r.styles;
    cur = { texts: {}, images: {}, sections: r.sections, styles: { desktop: styles.desktop || {}, tablet: styles.tablet || {}, mobile: styles.mobile || {} }, theme: r.theme };
    baseline = snap(); hist = [baseline]; hi = 0;
    renderSections(); renderTheme(); refreshButtons();
    if (FD) applyToFrame();
  });
})();
