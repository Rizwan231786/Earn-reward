/* ZAVI COLLECTION — Claude side panel in the admin. */
(function () {
  'use strict';
  var panel = document.getElementById('claudePanel');
  if (!panel) return;
  var $ = function (s, c) { return (c || panel).querySelector(s); };
  var CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var ready = panel.dataset.ready === '1', ctx = panel.dataset.context || '';
  var pid = (ctx.match(/^product:(\d+)$/) || [])[1] || '';
  var msgs = $('[data-cp-msgs]'), input = $('[data-cp-input]'), form = $('[data-cp-form]'), sendBtn = $('[data-cp-send]');
  var busy = false, loaded = false;

  function post(data) {
    var fd = new FormData(); Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': CSRF, 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected server response (HTTP ' + r.status + ').' }; }); })
      .catch(function () { return { ok: false, error: 'Connection problem. Check your internet and try again.' }; });
  }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  /** Small, safe markdown: **bold**, `code`, links, bullet/numbered lists, paragraphs. */
  function md(t) {
    var lines = esc(t).split('\n'), html = '', list = null;
    lines.forEach(function (l) {
      var m = l.match(/^\s*([-*•]|\d+\.)\s+(.*)$/);
      if (m) { var tag = /\d/.test(m[1]) ? 'ol' : 'ul'; if (list !== tag) { if (list) html += '</' + list + '>'; html += '<' + tag + '>'; list = tag; } html += '<li>' + inline(m[2]) + '</li>'; return; }
      if (list) { html += '</' + list + '>'; list = null; }
      html += l.trim() === '' ? '' : '<p>' + inline(l) + '</p>';
    });
    if (list) html += '</' + list + '>';
    return html;
    function inline(s) {
      return s.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/(https?:\/\/[^\s<)]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>');
    }
  }
  function add(role, text) {
    var d = document.createElement('div'); d.className = 'cp-msg cp-' + role;
    d.innerHTML = role === 'assistant' ? md(text) : (role === 'action' ? '✓ ' + esc(text) : esc(text));
    msgs.appendChild(d); msgs.scrollTop = msgs.scrollHeight; return d;
  }
  function thinking(on, label) {
    var t = $('.cp-thinking');
    if (on) { if (!t) { t = document.createElement('div'); t.className = 'cp-msg cp-thinking'; msgs.appendChild(t); } t.innerHTML = '<span class="cp-dots"><i></i><i></i><i></i></span> ' + esc(label || 'Claude is thinking…'); msgs.scrollTop = msgs.scrollHeight; }
    else if (t) t.remove();
  }
  function setBusy(on) { busy = on; if (sendBtn) sendBtn.disabled = on; if (input) input.disabled = on; }
  function errorBox(msg) {
    var d = add('error', msg);
    var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm'; b.textContent = 'Try again';
    b.addEventListener('click', function () { d.remove(); setBusy(true); thinking(true); step(post({ do: 'cp_continue' })); });
    d.appendChild(document.createElement('br')); d.appendChild(b);
  }
  var changed = [];
  function step(promise) {
    promise.then(function (r) {
      if (!r.ok) { thinking(false); setBusy(false); errorBox(r.error); return; }
      if (r.text) add('assistant', r.text);
      (r.actions || []).forEach(function (a) { add('action', a); });
      changed = r.changed || changed;
      if (r.status === 'continue') { thinking(true, (r.actions && r.actions.length ? r.actions[r.actions.length - 1] + '…' : 'Working…')); step(post({ do: 'cp_continue' })); return; }
      thinking(false); setBusy(false); if (input) input.focus();
      refreshIfChanged();
    });
  }
  function refreshIfChanged() {
    if (!pid || changed.map(String).indexOf(pid) < 0) return;
    var dirty = typeof window.peDirty === 'function' && window.peDirty();
    var note = add('action', dirty ? 'Claude changed this product. Save your own edits, then refresh to see Claude\'s changes.' : 'Claude changed this product — refreshing the editor…');
    if (!dirty) { try { sessionStorage.setItem('cpOpen', '1'); } catch (e) {} setTimeout(function () { location.reload(); }, 1200); }
    else { var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm'; b.textContent = 'Refresh now'; b.onclick = function () { location.reload(); }; note.appendChild(b); }
    changed = [];
  }
  function send(text) {
    if (busy || !text.trim()) return;
    add('user', text); if (input) input.value = '';
    setBusy(true); thinking(true);
    step(post({ do: 'cp_send', message: text, context: ctx + (pid ? ' (the owner is in the editor of product #' + pid + ')' : '') }));
  }
  function loadHistory() {
    if (loaded || !ready) return; loaded = true;
    post({ do: 'cp_history' }).then(function (r) {
      if (!r.ok) return;
      msgs.innerHTML = '';
      if (!r.messages.length) add('assistant', pid ? 'Salaam! Main is product (#' + pid + ') ki photos dekh kar saare sections bhar sakta hoon. Neeche "Complete this product" dabayein, ya jo chahein likhein.' : 'Salaam! Products, orders ya store ke baare mein jo kaam ho, likhein — main yahin kar deta hoon.');
      r.messages.forEach(function (m) { add(m.role, m.text); });
      if (r.pending) { setBusy(true); thinking(true, 'Continuing…'); step(post({ do: 'cp_continue' })); }
    });
  }
  function open() { panel.hidden = false; document.body.classList.add('cp-open'); loadHistory(); setTimeout(function () { if (input) input.focus(); }, 50); try { sessionStorage.setItem('cpOpen', '1'); } catch (e) {} }
  function close() { panel.hidden = true; document.body.classList.remove('cp-open'); try { sessionStorage.removeItem('cpOpen'); } catch (e) {} }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-cp-open]')) { e.preventDefault(); panel.hidden ? open() : close(); }
    var chip = e.target.closest('[data-cp-chip]'); if (chip) { if (panel.hidden) open(); send(chip.getAttribute('data-cp-chip')); }
  });
  $('[data-cp-close]').addEventListener('click', close);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden && !document.querySelector('#peModal:not([hidden])')) close(); });

  if (ready) {
    form.addEventListener('submit', function (e) { e.preventDefault(); send(input.value); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(input.value); } });
    $('[data-cp-new]').addEventListener('click', function () {
      if (busy) return;
      post({ do: 'cp_reset' }).then(function () { loaded = false; msgs.innerHTML = ''; loadHistory(); });
    });
    var chips = pid ? ['Complete this product', 'Improve the description', 'Write SEO for this product', 'What is still missing to publish?']
                    : ['Which drafts need content?', 'Show pending orders', 'Low stock products'];
    var cbox = $('[data-cp-chips]');
    chips.forEach(function (c) { var b = document.createElement('button'); b.type = 'button'; b.className = 'chip'; b.textContent = c; b.setAttribute('data-cp-chip', c === 'Complete this product' ? 'Is product ki photos dekh kar saare sections complete karo, phir mujh se price, sizes, colours aur stock poochna.' : c); cbox.appendChild(b); });
  } else {
    // No API key: open Claude in a window docked beside this page (uses the owner's Claude subscription + connector).
    var prompt = $('[data-cp-prompt]');
    $('[data-cp-copy]').addEventListener('click', function () { var b = $('[data-cp-copy]'); try { navigator.clipboard.writeText(prompt.value).then(function () { b.textContent = 'Copied ✓'; }, function () { prompt.select(); b.textContent = 'Press Ctrl+C'; }); } catch (e) { prompt.select(); } });
    $('[data-cp-beside]').addEventListener('click', function () {
      var w = Math.min(520, Math.round(screen.availWidth * 0.36)), h = screen.availHeight;
      var url = 'https://claude.ai/new?q=' + encodeURIComponent(prompt.value);
      var win = window.open(url, 'zaviClaude', 'popup=yes,width=' + w + ',height=' + h + ',left=' + (screen.availWidth - w) + ',top=0');
      if (!win) { location.href = url; return; }
      try { navigator.clipboard.writeText(prompt.value).catch(function () {}); } catch (e) {}
      if (pid) watch();
    });
  }
  // Fallback mode: watch the product and refresh when Claude (via the connector) changes it.
  function watch() {
    var w = $('[data-cp-watch]'); if (w) w.hidden = false;
    var first = null, n = 0;
    (function poll() {
      if (++n > 300) return; // ~20 minutes
      post({ do: 'pe_stamp', id: pid }).then(function (r) {
        if (r.ok) {
          if (first === null) first = r.stamp;
          else if (r.stamp !== first && !(typeof window.peDirty === 'function' && window.peDirty())) { try { sessionStorage.setItem('cpOpen', '1'); sessionStorage.setItem('peFlash', 'Claude updated this product.'); } catch (e) {} location.reload(); return; }
        }
        setTimeout(poll, 4000);
      });
    })();
  }
  try { if (sessionStorage.getItem('cpOpen') === '1') open(); } catch (e) {}
})();
