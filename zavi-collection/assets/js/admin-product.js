/* ZAVI COLLECTION — product creation & section editor. No dependencies. */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var CSRF = ($('meta[name="csrf-token"]') || {}).content || '';

  function api(data, onProgress) {
    var fd = data instanceof FormData ? data : (function () { var f = new FormData(); Object.keys(data).forEach(function (k) { var v = data[k]; if (Array.isArray(v)) v.forEach(function (x) { f.append(k + '[]', x); }); else f.append(k, v); }); return f; })();
    return new Promise(function (resolve) {
      var x = new XMLHttpRequest();
      x.open('POST', 'admin.php');
      x.setRequestHeader('X-CSRF-Token', CSRF); x.setRequestHeader('X-Requested-With', 'fetch');
      if (onProgress && x.upload) x.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded / e.total); };
      x.onload = function () { var r; try { r = JSON.parse(x.responseText); } catch (e) { r = { ok: false, error: x.status === 413 ? 'The file is too large for the server.' : 'Unexpected server response (HTTP ' + x.status + '). Please try again.' }; } resolve(r); };
      x.onerror = function () { resolve({ ok: false, error: 'Connection problem. Check your internet connection and try again.' }); };
      x.timeout = 180000; x.ontimeout = function () { resolve({ ok: false, error: 'The request took too long. Please try again.' }); };
      x.send(fd);
    });
  }
  var toastT;
  function toast(msg, err) {
    var t = $('#peToast') || (function () { var d = document.createElement('div'); d.id = 'peToast'; d.className = 'pe-toast'; document.body.appendChild(d); return d; })();
    t.textContent = msg; t.classList.toggle('err', !!err); t.classList.add('on');
    clearTimeout(toastT); toastT = setTimeout(function () { t.classList.remove('on'); }, err ? 6500 : 3500);
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  var MAXMB = 5;

  // =================================================================
  //  1. Products → Add New Product (title + photos)
  // =================================================================
  var card = $('#pnCard');
  if (card) {
    MAXMB = parseInt(card.dataset.maxMb || '5', 10);
    var title = $('#pnTitle'), input = $('#pnFiles'), drop = $('#pnDrop'), list = $('#pnThumbs'), brief = $('#pnBrief');
    var genBtn = $('#pnGenerate'), manBtn = $('#pnManual'), hint = $('#pnHint'), prog = $('#pnProgress');
    var aiReady = card.dataset.aiReady === '1', canSee = card.dataset.vision === '1';
    var files = []; // [{file, url}]
    function hasBrief() { return brief && brief.value.trim().length >= 10; }
    function refresh() {
      var hasTitle = title.value.trim().length >= 3;
      var ok = hasTitle && (files.length > 0 || hasBrief());
      genBtn.disabled = !ok || !aiReady; manBtn.disabled = !hasTitle;
      genBtn.classList.toggle('is-ready', ok && aiReady);
      hint.textContent = !hasTitle ? 'Product ka title likhein (ya upar Roman Urdu mein describe karein).'
        : !ok ? 'Ab photos add karein, ya upar Roman Urdu mein thora describe karein — dono mein se kuch bhi.'
        : !aiReady ? 'AI set up nahi hai — "Create manually" use karein, ya Settings → AI mein key daalein.'
        : (files.length ? ('Ready. AI ' + files.length + ' photo' + (files.length > 1 ? 's' : '') + (hasBrief() ? ' + aap ki tafseel' : '') + (canSee ? '' : ' (title/tafseel se, photos read nahi hotin)') + ' use kar ke sab bharega.')
                        : 'Ready. AI aap ki tafseel se saara content bharega (photos baad mein add kar sakte hain).');
    }
    if (brief) brief.addEventListener('input', refresh);
    function render() {
      list.innerHTML = '';
      files.forEach(function (f, i) {
        var li = document.createElement('li'); li.className = 'pn-thumb'; li.draggable = true; li.dataset.i = i;
        li.innerHTML = '<img alt="" src="' + f.url + '">' + (i === 0 ? '<span class="pe-main-tag">Main</span>' : '') +
          '<div class="pn-thumb-tools"><button type="button" class="icon-btn" data-mv="-1" aria-label="Move earlier">‹</button>' +
          (i ? '<button type="button" class="btn btn-sm btn-ghost" data-main title="Use as the main photo">Set main</button>' : '') +
          '<button type="button" class="icon-btn" data-mv="1" aria-label="Move later">›</button><button type="button" class="icon-btn" data-del aria-label="Remove photo">×</button></div>';
        list.appendChild(li);
      });
      refresh();
    }
    function addFiles(fl) {
      var bad = [];
      Array.prototype.forEach.call(fl || [], function (f) {
        if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { bad.push(f.name + ' (not JPG/PNG/WebP)'); return; }
        if (f.size > MAXMB * 1048576) { bad.push(f.name + ' (over ' + MAXMB + ' MB)'); return; }
        if (files.length >= 12) { bad.push(f.name + ' (max 12 photos)'); return; }
        files.push({ file: f, url: URL.createObjectURL(f) });
      });
      if (bad.length) toast('Skipped: ' + bad.join(', '), true);
      render();
    }
    input.addEventListener('change', function () { addFiles(input.files); input.value = ''; });
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag'); }); });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files) addFiles(e.dataTransfer.files); });
    title.addEventListener('input', refresh);
    list.addEventListener('click', function (e) {
      var li = e.target.closest('.pn-thumb'); if (!li) return; var i = parseInt(li.dataset.i, 10);
      if (e.target.closest('[data-del]')) { files.splice(i, 1); render(); }
      else if (e.target.closest('[data-main]')) { files.unshift(files.splice(i, 1)[0]); render(); }
      else if (e.target.closest('[data-mv]')) { var j = i + parseInt(e.target.closest('[data-mv]').dataset.mv, 10); if (j >= 0 && j < files.length) { var t = files[i]; files[i] = files[j]; files[j] = t; render(); } }
    });
    var dragI = null;
    list.addEventListener('dragstart', function (e) { var li = e.target.closest('.pn-thumb'); if (li) { dragI = parseInt(li.dataset.i, 10); e.dataTransfer.effectAllowed = 'move'; } });
    list.addEventListener('dragover', function (e) { if (dragI !== null) e.preventDefault(); });
    list.addEventListener('drop', function (e) { var li = e.target.closest('.pn-thumb'); if (dragI === null || !li) return; e.preventDefault(); e.stopPropagation(); var to = parseInt(li.dataset.i, 10); files.splice(to, 0, files.splice(dragI, 1)[0]); dragI = null; render(); });
    function setProg(pct, text) { prog.hidden = false; prog.querySelector('span').style.width = Math.round(pct * 100) + '%'; prog.querySelector('p').textContent = text; }
    function start(useAi) {
      genBtn.disabled = manBtn.disabled = true; title.disabled = true;
      setProg(0.03, 'Creating draft…');
      api({ do: 'pe_draft_create', title: title.value.trim(), brief: brief ? brief.value.trim() : '' }).then(function (r) {
        if (!r.ok) throw new Error(r.error);
        var id = r.id, editor = r.editor, i = 0, failed = [];
        function next() {
          if (i >= files.length) {
            setProg(1, failed.length ? 'Saved, but some photos failed: ' + failed.join(', ') : (useAi ? 'Photos saved. Opening the editor and starting AI…' : 'Draft saved. Opening the editor…'));
            setTimeout(function () { location.href = editor + (useAi ? '&ai=1' : '') ; }, failed.length ? 2500 : 300);
            return;
          }
          var f = files[i], fd = new FormData();
          fd.append('do', 'pe_image_upload'); fd.append('id', id); fd.append('image', f.file, f.file.name);
          api(fd, function (p) { setProg(0.05 + 0.9 * ((i + p) / files.length), 'Uploading photo ' + (i + 1) + ' of ' + files.length + '…'); }).then(function (u) {
            if (!u.ok) failed.push(f.file.name + ' — ' + u.error);
            i++; next();
          });
        }
        next();
      }).catch(function (err) { toast(err.message || 'Could not create the product.', true); title.disabled = false; prog.hidden = true; refresh(); });
    }
    genBtn.addEventListener('click', function () { if (!genBtn.disabled) start(true); });
    manBtn.addEventListener('click', function () { if (!manBtn.disabled) start(false); });
    $$('[data-brief]', card).forEach(function (chip) {
      chip.addEventListener('click', function () {
        if (brief) { brief.value = chip.getAttribute('data-brief'); brief.focus(); }
        if (title.value.trim() === '') title.value = chip.textContent.trim();
        refresh();
      });
    });
    window.addEventListener('beforeunload', function (e) { if ((files.length || hasBrief()) && !title.disabled) { e.preventDefault(); e.returnValue = ''; } });
    refresh(); title.focus();
  }

  // =================================================================
  //  2. Section editor
  // =================================================================
  var pe = $('#pe');
  if (!pe) return;
  var PID = pe.dataset.id;
  MAXMB = parseInt(pe.dataset.maxMb || '5', 10);
  var dirty = {};
  var modal = $('#peModal'), busyEl = $('#peBusy');
  function busy(on, text) { if (!busyEl) return; busyEl.hidden = !on; if (text) busyEl.querySelector('p').textContent = text; }
  function openModal(title, bodyHtml, buttons) {
    modal.querySelector('h2').textContent = title;
    modal.querySelector('.pe-modal-body').innerHTML = bodyHtml;
    var foot = modal.querySelector('.pe-modal-foot'); foot.innerHTML = '';
    buttons.forEach(function (b) { var el = document.createElement('button'); el.type = 'button'; el.className = 'btn ' + (b.cls || ''); el.textContent = b.label; el.addEventListener('click', function () { b.onClick ? b.onClick(modal) : closeModal(); }); foot.appendChild(el); });
    modal.hidden = false; var f = foot.querySelector('.btn-primary') || foot.querySelector('button'); if (f) f.focus();
  }
  function closeModal() { modal.hidden = true; }
  modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) closeModal(); });
  function reloadTo(section, msg) {
    if (msg) try { sessionStorage.setItem('peFlash', msg); } catch (e) {}
    dirty = {};
    location.href = 'admin.php?p=product&id=' + PID + (section ? '&open=' + section + '#sec-' + section : '');
  }
  try { var fl = sessionStorage.getItem('peFlash'); if (fl) { sessionStorage.removeItem('peFlash'); setTimeout(function () { toast(fl); }, 200); } } catch (e) {}

  // accordion
  pe.addEventListener('click', function (e) {
    var h = e.target.closest('.pe-sec-head'); if (!h) return;
    var sec = h.closest('.pe-sec'), body = sec.querySelector('.pe-sec-body'), open = h.getAttribute('aria-expanded') !== 'true';
    h.setAttribute('aria-expanded', open ? 'true' : 'false'); body.hidden = !open; sec.classList.toggle('open', open);
  });
  if (location.hash && /^#sec-/.test(location.hash)) { var t = $(location.hash); if (t) setTimeout(function () { t.scrollIntoView({ block: 'start' }); }, 50); }

  // dirty tracking
  $$('.pe-form').forEach(function (f) {
    f.addEventListener('input', function (e) { markDirty(f); var fld = e.target.closest('.pe-fld'); if (fld) { var b = fld.querySelector('.ai-badge'); if (b) b.classList.add('edited'); } });
    f.addEventListener('change', function () { markDirty(f); });
  });
  window.peDirty = function () { return Object.keys(dirty).length > 0; };
  function markDirty(f) { var s = f.dataset.section; if (s === 'publishing') return; dirty[s] = true; var m = f.querySelector('[data-saved]'); if (m) { m.textContent = 'Unsaved changes'; m.classList.add('text-warn'); } }
  window.addEventListener('beforeunload', function (e) { if (Object.keys(dirty).length) { e.preventDefault(); e.returnValue = ''; } });

  function updateStatus(status) {
    if (!status) return; var done = 0;
    Object.keys(status).forEach(function (k) {
      var st = status[k], sec = $('#sec-' + k); if (st.done) done++; if (!sec) return;
      var pill = sec.querySelector('[data-pill]'), num = sec.querySelector('.pe-sec-num');
      pill.className = 'pe-pill st-' + st.state; num.className = 'pe-sec-num st-' + st.state;
      pill.textContent = ({ done: 'Complete', review: 'Review AI', todo: k === 'publishing' ? 'Draft' : 'Incomplete' })[st.state] + (st.ai ? ' · ' + st.ai + ' AI' : '');
      num.textContent = st.state === 'todo' ? (Object.keys(status).indexOf(k) + 1) : '✓';
    });
    var dc = $('[data-done-count]'); if (dc) dc.textContent = done;
    var pb = $('[data-progress]'); if (pb) pb.style.width = (done * 10) + '%';
  }
  function saveSection(sec, quiet) {
    var f = $('.pe-form[data-section="' + sec + '"]'); if (!f) return Promise.resolve({ ok: true });
    if (sec === 'images') syncOrder();
    var fd = new FormData(f); fd.append('do', 'pe_section_save'); fd.append('id', PID); fd.append('section', sec);
    var btn = f.querySelector('[data-save]'); if (btn) { btn.disabled = true; btn.dataset.l = btn.textContent; btn.textContent = 'Saving…'; }
    return api(fd).then(function (r) {
      if (btn) { btn.disabled = false; btn.textContent = btn.dataset.l; }
      var m = f.querySelector('[data-saved]');
      if (!r.ok) { if (m) { m.textContent = r.error; m.classList.add('text-warn'); } toast(r.error, true); return r; }
      delete dirty[sec];
      if (m) { m.classList.remove('text-warn'); m.textContent = 'Saved ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); }
      // fields the admin edited are now theirs: remove their AI badges
      $$('.pe-fld', f).forEach(function (fld) { if (r.ai_owned.indexOf(fld.dataset.field) < 0) { var b = fld.querySelector('.ai-badge'); if (b) b.remove(); } });
      updateStatus(r.status);
      if (!quiet) toast(r.message);
      if (r.reload && !quiet && (sec === 'variants' || (sec === 'basic' && r.changed.indexOf('name') > -1))) reloadTo(sec, r.message);
      return r;
    });
  }
  function saveDirty() {
    var keys = Object.keys(dirty), chain = Promise.resolve({ ok: true });
    keys.forEach(function (k) { chain = chain.then(function (prev) { if (!prev.ok) return prev; return saveSection(k, true); }); });
    return chain;
  }
  pe.addEventListener('click', function (e) { var b = e.target.closest('[data-save]'); if (b) saveSection(b.closest('.pe-form').dataset.section); });

  // ------------------------------------------------ AI
  function runAi(scope) {
    var go = function () {
      busy(true, scope === 'all' ? 'AI is analysing your title and photos…' : 'AI is rewriting this section…');
      api({ do: 'pe_ai', id: PID, scope: scope }).then(function (r) {
        busy(false);
        if (!r.ok) { openModal('AI could not finish', '<p>' + esc(r.error) + '</p><p class="muted small">Nothing was changed. Your saved product is safe and you can keep editing manually.</p>', [{ label: 'OK', cls: 'btn-primary' }]); return; }
        var keys = Object.keys(r.fields);
        if (!keys.length) { openModal('Nothing new from AI', '<p>The AI did not return anything it could fill in confidently.</p>', [{ label: 'OK', cls: 'btn-primary' }]); return; }
        var warnImg = r.meta && !r.meta.analyzed_images ? '<p class="alert alert-error small">The selected AI model did not see your photos — it worked from the title only.</p>' : '';
        var conflicts = r.conflicts || [];
        var rows = keys.map(function (k) {
          var f = r.fields[k], c = conflicts.indexOf(k) > -1;
          return '<li class="' + (c ? 'is-conflict' : '') + '"><label>' + (c ? '<input type="checkbox" name="ow" value="' + esc(k) + '"> ' : '<span class="ok">✓</span> ') +
            '<strong>' + esc(f.label) + '</strong>' + (c ? ' <span class="pe-suggest-tag">your text — kept unless ticked</span>' : '') + '</label>' +
            (c ? '<div class="pe-diff"><p><small>Yours</small>' + esc(String(f.current).slice(0, 280)) + '</p><p><small>AI</small>' + esc(String(f.value).slice(0, 280)) + '</p></div>' : '<p class="muted small">' + esc(String(f.value).slice(0, 160)) + '</p>') + '</li>';
        }).join('');
        var sug = r.suggestions || {}, extra = '';
        if (sug.needs_confirmation && sug.needs_confirmation.length) extra += '<p class="small"><strong>Please confirm:</strong> ' + sug.needs_confirmation.map(esc).join(' · ') + '</p>';
        openModal(conflicts.length ? 'Review AI changes' : 'Apply AI content?', warnImg +
          (conflicts.length ? '<p class="small">Fields you wrote yourself are <strong>not replaced</strong> unless you tick them.</p>' : '<p class="small">These empty or AI-written fields will be filled. You can edit or undo everything afterwards.</p>') +
          '<ul class="pe-ai-list">' + rows + '</ul>' + extra + '<p class="muted small">Prices, stock, sizes and colours are never changed by AI. Size/colour ideas appear as suggestions in Colors &amp; Sizes.</p>',
          [{ label: 'Discard', cls: 'btn-ghost' }, { label: 'Apply', cls: 'btn-primary', onClick: function (m) {
            var ow = $$('input[name="ow"]:checked', m).map(function (x) { return x.value; });
            closeModal(); busy(true, 'Applying…');
            api({ do: 'pe_ai_apply', id: PID, token: r.token, overwrite: ow }).then(function (a) {
              busy(false);
              if (!a.ok) { toast(a.error, true); return; }
              reloadTo(scope === 'all' ? '' : sectionFor(scope), a.message);
            });
          } }]);
      });
    };
    if (Object.keys(dirty).length) { busy(true, 'Saving your changes first…'); saveDirty().then(function (r) { busy(false); if (r && r.ok === false) return; go(); }); }
    else go();
  }
  function sectionFor(scope) { return { title: 'basic', description: 'description', highlights: 'description', seo: 'seo', tags: 'organization', specs: 'specs' }[scope] || ''; }
  pe.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ai]'); if (!b || b.disabled) return;
    var sc = b.dataset.ai;
    if (sc === 'all' && b.textContent.indexOf('Regenerate') > -1) {
      openModal('Regenerate all content?', '<p>AI will write every section again. Fields you have edited yourself will be listed so you can choose whether to replace them. Prices, stock, sizes and colours are never touched.</p>', [{ label: 'Cancel', cls: 'btn-ghost' }, { label: 'Regenerate', cls: 'btn-primary', onClick: function () { closeModal(); runAi('all'); } }]);
      return;
    }
    runAi(sc);
  });
  var undoBtn = $('[data-ai-undo]');
  if (undoBtn) undoBtn.addEventListener('click', function () {
    openModal('Undo the last AI changes?', '<p>The fields changed by the most recent AI action go back to what they were before. Your other edits stay as they are.</p>', [{ label: 'Cancel', cls: 'btn-ghost' }, { label: 'Undo AI changes', cls: 'btn-primary', onClick: function () {
      closeModal(); api({ do: 'pe_ai_undo', id: PID }).then(function (r) { if (!r.ok) { toast(r.error, true); return; } reloadTo('', r.message); });
    } }]);
  });
  if (/[?&]ai=1\b/.test(location.search)) {
    history.replaceState(null, '', location.pathname + location.search.replace(/[?&]ai=1\b/, '').replace(/^&/, '?'));
    if (pe.dataset.aiReady === '1') setTimeout(function () { runAi('all'); }, 250);
  }

  // ------------------------------------------------ publish / draft / preview
  pe.addEventListener('click', function (e) {
    var b = e.target.closest('[data-publish]'); if (!b) return;
    var pub = b.dataset.publish === '1';
    busy(true, 'Saving…');
    saveDirty().then(function (r) {
      if (r && r.ok === false) { busy(false); return; }
      if (!pub) return api({ do: 'pe_publish', id: PID, publish: '0' }).then(done);
      return api({ do: 'pe_check', id: PID }).then(function (c) {
        busy(false);
        if (!c.ok) { toast(c.error, true); return; }
        if (c.blocking.length) { openModal("Can't publish yet", '<ul class="pe-block">' + c.blocking.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' + (c.warnings.length ? '<ul class="pe-warn">' + c.warnings.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' : ''), [{ label: 'OK', cls: 'btn-primary' }]); return; }
        var doPub = function () { busy(true, 'Publishing…'); api({ do: 'pe_publish', id: PID, publish: '1' }).then(done); };
        if (c.warnings.length) openModal('Publish with these notes?', '<ul class="pe-warn">' + c.warnings.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>', [{ label: 'Keep editing', cls: 'btn-ghost' }, { label: 'Publish anyway', cls: 'btn-primary', onClick: function () { closeModal(); doPub(); } }]);
        else doPub();
      });
    });
    function done(r) { busy(false); if (!r) return; if (!r.ok) { openModal('Not saved', '<p style="white-space:pre-line">' + esc(r.error) + '</p>', [{ label: 'OK', cls: 'btn-primary' }]); return; } reloadTo('publishing', r.message); }
  });
  var pv = $('[data-preview-btn]');
  if (pv) pv.addEventListener('click', function (e) { if (!Object.keys(dirty).length) return; e.preventDefault(); var w = window.open('about:blank', '_blank'); saveDirty().then(function () { if (w) w.location = pe.dataset.preview; }); });

  // ------------------------------------------------ pricing helper
  var pr = $('[data-price]'), sl = $('[data-sale]'), pay = $('[data-pay]');
  function payCalc() { if (!pay) return; var a = parseFloat(pr.value), b = parseFloat(sl.value); var v = (b > 0 && b < a) ? b : a; pay.textContent = v > 0 ? 'Rs. ' + Math.round(v).toLocaleString('en-US') + (b > 0 && b < a ? ' (' + Math.round(100 - b / a * 100) + '% off)' : '') : '—'; }
  if (pr && sl) { pr.addEventListener('input', payCalc); sl.addEventListener('input', payCalc); var pc = $('input[name="price_confirmed"]'); [pr, sl].forEach(function (i) { i.addEventListener('input', function () { if (pc) pc.checked = false; }); }); }

  // ------------------------------------------------ images
  var imgs = $('[data-imgs]'), orderIn = $('[data-img-order]'), imgStatus = $('[data-img-status]');
  function syncOrder() { if (imgs && orderIn) orderIn.value = $$('.pe-img', imgs).map(function (li) { return li.dataset.img; }).join(','); }
  if (imgs) {
    imgs.addEventListener('click', function (e) {
      var li = e.target.closest('.pe-img'); if (!li) return;
      var mv = e.target.closest('[data-img-move]');
      if (mv) { var d = parseInt(mv.dataset.imgMove, 10), sib = d < 0 ? li.previousElementSibling : li.nextElementSibling; if (sib) { if (d < 0) imgs.insertBefore(li, sib); else imgs.insertBefore(sib, li); syncOrder(); markDirty(imgs.closest('.pe-form')); } return; }
      if (e.target.closest('[data-img-main]')) { imgs.insertBefore(li, imgs.firstElementChild); syncOrder(); saveSection('images'); return; }
      if (e.target.closest('[data-img-delete]')) {
        openModal('Delete this photo?', '<p>The photo is removed from the product and the storefront.</p>', [{ label: 'Cancel', cls: 'btn-ghost' }, { label: 'Delete', cls: 'btn-danger', onClick: function () {
          closeModal(); api({ do: 'pe_image_delete', id: PID, image_id: li.dataset.img }).then(function (r) { if (!r.ok) { toast(r.error, true); return; } reloadTo('images', 'Photo deleted.'); });
        } }]);
      }
    });
    imgs.addEventListener('change', function (e) {
      var inp = e.target.closest('[data-img-replace]'); if (!inp || !inp.files[0]) return;
      var li = inp.closest('.pe-img'), fd = new FormData(); fd.append('do', 'pe_image_upload'); fd.append('id', PID); fd.append('replace_id', li.dataset.img); fd.append('image', inp.files[0]);
      imgStatus.textContent = 'Replacing photo…';
      api(fd, function (p) { imgStatus.textContent = 'Uploading… ' + Math.round(p * 100) + '%'; }).then(function (r) { if (!r.ok) { imgStatus.textContent = r.error; toast(r.error, true); return; } reloadTo('images', 'Photo replaced.'); });
    });
    var dragEl = null;
    imgs.addEventListener('dragstart', function (e) { dragEl = e.target.closest('.pe-img'); if (dragEl) { dragEl.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; } });
    imgs.addEventListener('dragend', function () { if (dragEl) dragEl.classList.remove('dragging'); dragEl = null; syncOrder(); });
    imgs.addEventListener('dragover', function (e) {
      if (!dragEl) return; e.preventDefault();
      var over = e.target.closest('.pe-img'); if (!over || over === dragEl) return;
      var r = over.getBoundingClientRect(), after = (e.clientX - r.left) > r.width / 2;
      imgs.insertBefore(dragEl, after ? over.nextSibling : over); markDirty(imgs.closest('.pe-form'));
    });
  }
  var add = $('[data-img-add]'), adrop = $('[data-img-drop]');
  function uploadMany(fl) {
    var list = Array.prototype.filter.call(fl || [], function (f) { return /^image\/(jpeg|png|webp)$/.test(f.type) && f.size <= MAXMB * 1048576; });
    if (!list.length) { toast('Choose JPG, PNG or WebP photos under ' + MAXMB + ' MB.', true); return; }
    var i = 0, errs = [];
    (function next() {
      if (i >= list.length) { reloadTo('images', errs.length ? 'Some photos failed: ' + errs.join('; ') : list.length + ' photo' + (list.length > 1 ? 's' : '') + ' added.'); return; }
      var fd = new FormData(); fd.append('do', 'pe_image_upload'); fd.append('id', PID); fd.append('image', list[i]);
      api(fd, function (p) { imgStatus.textContent = 'Uploading ' + (i + 1) + ' of ' + list.length + '… ' + Math.round(p * 100) + '%'; }).then(function (r) { if (!r.ok) errs.push(list[i].name + ': ' + r.error); i++; next(); });
    })();
  }
  if (add) add.addEventListener('change', function () { var f = add.files; if (Object.keys(dirty).length) saveDirty().then(function () { uploadMany(f); }); else uploadMany(f); });
  if (adrop) {
    ['dragenter', 'dragover'].forEach(function (ev) { adrop.addEventListener(ev, function (e) { e.preventDefault(); adrop.classList.add('drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { adrop.addEventListener(ev, function (e) { e.preventDefault(); adrop.classList.remove('drag'); }); });
    adrop.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files.length) uploadMany(e.dataTransfer.files); });
  }

  // ------------------------------------------------ sizes & colours
  var sizesIn = $('[data-sizes-input]'), rows = $('[data-color-rows]'), tpl = $('[data-color-tpl]');
  function addColorRow(name, hex) { if (!rows || !tpl) return; rows.appendChild(tpl.content.cloneNode(true)); var r = rows.lastElementChild; if (name) r.querySelector('[name="color_name[]"]').value = name; if (hex) r.querySelector('[name="color_hex[]"]').value = hex; if (!name) r.querySelector('[name="color_name[]"]').focus(); markDirty(rows.closest('.pe-form')); }
  pe.addEventListener('click', function (e) {
    var s = e.target.closest('[data-sizes]'); if (s && sizesIn) { sizesIn.value = s.dataset.sizes; markDirty(sizesIn.closest('.pe-form')); return; }
    var as = e.target.closest('[data-add-size]');
    if (as && sizesIn) { var cur = sizesIn.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean); if (cur.map(function (x) { return x.toLowerCase(); }).indexOf(as.dataset.addSize.toLowerCase()) < 0) cur.push(as.dataset.addSize); sizesIn.value = cur.join(', '); as.disabled = true; markDirty(sizesIn.closest('.pe-form')); return; }
    var ac = e.target.closest('[data-add-color]'); if (ac) { addColorRow(ac.dataset.addColor, ac.dataset.hex); ac.disabled = true; return; }
    if (e.target.closest('[data-add-color-row]')) { addColorRow(); return; }
    var rm = e.target.closest('[data-remove-row]'); if (rm) { var f = rm.closest('.pe-form'); rm.closest('.color-row').remove(); markDirty(f); }
  });
  var bulk = $('[data-bulk-apply]');
  if (bulk) bulk.addEventListener('click', function () { var v = $('[data-bulk-stock]').value; if (v === '') return; $$('.pe-inv input[name^="stock["]').forEach(function (i) { i.value = Math.max(0, parseInt(v, 10) || 0); }); markDirty(bulk.closest('.pe-form')); });

  // ------------------------------------------------ character counters
  $$('[data-count]').forEach(function (el) {
    var lim = parseInt(el.dataset.count, 10), out = document.createElement('small'); out.className = 'pe-count muted'; el.parentNode.appendChild(out);
    function u() { var n = el.value.length; out.textContent = n + ' / ' + lim; out.classList.toggle('text-warn', n > lim); }
    el.addEventListener('input', u); u();
  });
})();
