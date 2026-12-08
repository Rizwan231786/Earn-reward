/* Admin behaviour — sidebar, confirms, clickable rows, chart tooltips, product form helpers. */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

  // sidebar (mobile)
  var side = $('#side'), scrim = $('.side-scrim');
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-side-open]')) { side.classList.add('open'); scrim.classList.add('on'); }
    else if (e.target.closest('[data-side-close]')) { side.classList.remove('open'); scrim.classList.remove('on'); }
  });

  // confirm destructive actions
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-confirm]');
    if (f && !confirm(f.getAttribute('data-confirm'))) e.preventDefault();
  });

  // clickable table rows (ignore clicks on controls)
  document.addEventListener('click', function (e) {
    var tr = e.target.closest('tr[data-href]');
    if (!tr || e.target.closest('a, button, input, select, label, form')) return;
    location.href = tr.getAttribute('data-href');
  });
  $$('[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // chart tooltips (hover + keyboard-free touch)
  $$('[data-chart]').forEach(function (ch) {
    var tip = ch.querySelector('.chart-tip'), svg = ch.querySelector('svg');
    function show(bar, evt) {
      $$('.bar.on', ch).forEach(function (b) { b.classList.remove('on'); });
      bar.classList.add('on');
      tip.textContent = bar.getAttribute('data-tip');
      var r = ch.getBoundingClientRect(), br = bar.querySelector('.hit').getBoundingClientRect();
      tip.style.left = Math.min(r.width - 70, Math.max(70, br.left - r.left + br.width / 2)) + 'px';
      tip.style.top = (br.top - r.top + 6) + 'px';
      tip.classList.add('on');
    }
    $$('.bar', svg).forEach(function (b) { b.addEventListener('mouseenter', function (e) { show(b, e); }); b.addEventListener('click', function (e) { show(b, e); }); });
    svg.addEventListener('mouseleave', function () { tip.classList.remove('on'); $$('.bar.on', ch).forEach(function (b) { b.classList.remove('on'); }); });
  });

  // ---------------- product form ----------------
  var pf = $('#productForm');
  if (pf) {
    // size presets
    $$('[data-sizes]').forEach(function (b) { b.addEventListener('click', function () { $('#sizesInput').value = b.getAttribute('data-sizes'); }); });
    // colour rows
    var rows = $('#colorRows'), tpl = $('#colorRowTpl');
    $('#addColor').addEventListener('click', function () { rows.appendChild(tpl.content.cloneNode(true)); rows.lastElementChild.querySelector('[name="color_name[]"]').focus(); });
    rows.addEventListener('click', function (e) { var b = e.target.closest('[data-remove-row]'); if (b) b.closest('.color-row').remove(); });
    // image previews for new uploads, with "main image" choice
    var input = $('#imgInput'), prev = $('#newPreviews'), add = $('#mediaAdd');
    function renderPreviews() {
      prev.innerHTML = '';
      var files = Array.prototype.slice.call(input.files || []);
      var hasPrimary = !!pf.querySelector('[name="img_primary"]:checked');
      files.forEach(function (f, i) {
        var d = document.createElement('div'); d.className = 'media media-new';
        var img = document.createElement('img'); img.alt = ''; img.src = URL.createObjectURL(f);
        var lab = document.createElement('label'); lab.className = 'media-primary';
        lab.innerHTML = '<input type="radio" name="img_primary" value="new' + i + '"' + (!hasPrimary && i === 0 ? ' checked' : '') + '> Main';
        var t = document.createElement('span'); t.className = 'tag'; t.textContent = 'New';
        var fs = document.createElement('div'); fs.className = 'media-fields'; fs.innerHTML = '<small class="muted"></small>';
        fs.firstChild.textContent = f.name + ' · ' + Math.round(f.size / 1024) + ' KB';
        d.appendChild(img); d.appendChild(lab); d.appendChild(t); d.appendChild(fs); prev.appendChild(d);
      });
    }
    input.addEventListener('change', renderPreviews);
    ['dragenter', 'dragover'].forEach(function (ev) { add.addEventListener(ev, function () { add.classList.add('drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { add.addEventListener(ev, function () { add.classList.remove('drag'); }); });
    // warn on unsaved changes
    var dirty = false;
    pf.addEventListener('input', function () { dirty = true; });
    pf.addEventListener('submit', function () { dirty = false; var b = pf.querySelector('.head-actions .btn-primary'); if (b) { b.disabled = true; b.textContent = 'Saving…'; } });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  }

  // ---------------- Settings → AI ----------------
  var prov = $('[data-ai-provider]'), compat = $('[data-ai-compatible]');
  function syncProv() { if (compat && prov) compat.hidden = prov.value !== 'compatible'; }
  if (prov) { prov.addEventListener('change', syncProv); syncProv(); }
  var test = $('[data-ai-test]');
  if (test) test.addEventListener('click', function () {
    var out = $('[data-ai-test-result]'); test.disabled = true; out.className = 'small'; out.textContent = 'Testing…';
    var fd = new FormData(); fd.append('do', 'ai_test');
    fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': ($('meta[name="csrf-token"]') || {}).content || '', 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: 'Connection problem.' }; })
      .then(function (r) { test.disabled = false; out.textContent = r.ok ? '✓ ' + r.message : '✗ ' + r.error; out.className = 'small ' + (r.ok ? 'text-ok' : 'text-danger'); });
  });
})();
