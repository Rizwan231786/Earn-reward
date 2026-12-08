/* ZAVI COLLECTION storefront */
(function () {
  'use strict';
  var d = document, csrf = (d.querySelector('meta[name="csrf"]') || {}).content || '';
  var $ = function (s, r) { return (r || d).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || d).querySelectorAll(s)); };

  function api(name, data, method) {
    var url = '?api=' + name, opt = { method: method || 'POST', headers: { 'X-ZV-CSRF': csrf }, credentials: 'same-origin' };
    if (opt.method === 'GET') { if (data) url += '&' + new URLSearchParams(data).toString(); }
    else { var fd = new FormData(); Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); }); opt.body = fd; }
    return fetch(url, opt).then(function (r) { return r.json(); }).then(function (j) { if (j.counts) setCounts(j.counts); return j; })
      .catch(function () { return { ok: false, msg: 'Network problem. Please try again.' }; });
  }
  function setCounts(c) { $$('[data-count]').forEach(function (el) { var k = el.getAttribute('data-count'); if (c[k] !== undefined) el.textContent = c[k]; }); }
  var tt;
  function toast(msg, err) {
    var t = $('#toast'); if (!t || !msg) return;
    t.textContent = msg; t.className = 'toast show' + (err ? ' err' : '');
    clearTimeout(tt); tt = setTimeout(function () { t.className = 'toast'; }, 2600);
  }

  // ---------------------------------------------------------- panels (menu, search, bag, filters, size guide, quick add)
  var scrim = $('#scrim'), openId = null, lastFocus = null;
  function openPanel(id) {
    var el = d.getElementById(id); if (!el) return;
    if (openId && openId !== id) closePanel(true);
    lastFocus = d.activeElement; openId = id;
    el.hidden = false;
    var isSearch = id === 'search';
    if (!isSearch) { scrim.hidden = false; d.body.classList.add('lock'); }
    $$('[data-open="' + id + '"]').forEach(function (b) { b.setAttribute('aria-expanded', 'true'); });
    requestAnimationFrame(function () { el.classList.add('open'); });
    if (id === 'bag') loadBag();
    setTimeout(function () {
      var f = isSearch ? $('#searchInput') : el.querySelector('button, a, input, select, textarea');
      if (f) f.focus({ preventScroll: true });
    }, 60);
  }
  function closePanel(silent) {
    if (!openId) return;
    var el = d.getElementById(openId), id = openId; openId = null;
    el.classList.remove('open');
    $$('[data-open="' + id + '"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    var anim = el.classList.contains('drawer') || el.classList.contains('sheet');
    setTimeout(function () { if (openId !== id) el.hidden = true; }, anim ? 300 : 0);
    scrim.hidden = true; d.body.classList.remove('lock');
    if (!silent && lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
  }
  d.addEventListener('click', function (e) {
    var o = e.target.closest('[data-open]');
    if (o) { e.preventDefault(); var id = o.getAttribute('data-open'); if (openId === id) closePanel(); else openPanel(id); return; }
    if (e.target.closest('[data-close]')) { e.preventDefault(); closePanel(); return; }
    if (e.target === scrim) closePanel();
    if (openId && e.target.id === openId && e.target.classList.contains('modal')) closePanel();
    if (openId === 'search' && !e.target.closest('.hdr')) closePanel(true);
  });
  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && openId) closePanel();
    if (e.key === 'Tab' && openId && openId !== 'search') {          // keep focus inside dialogs
      var el = d.getElementById(openId), f = $$('a[href], button:not([disabled]), input:not([type=hidden]):not([disabled]), select, textarea', el).filter(function (x) { return x.offsetParent !== null; });
      if (!f.length) return;
      if (e.shiftKey && d.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && d.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    }
  });

  // ---------------------------------------------------------- bag
  function renderBag(html) { var b = $('#bagBody'); if (b) b.innerHTML = html; $$('.bag-page').forEach(function (p) { p.innerHTML = html; }); }
  function loadBag() { api('bag', null, 'GET').then(function (j) { if (j.ok) renderBag(j.html); }); }
  d.addEventListener('click', function (e) {
    var q = e.target.closest('.qty[data-key] [data-q]');
    if (q) {
      var box = q.closest('.qty'), cur = parseInt(box.querySelector('span').textContent, 10) || 1;
      q.disabled = true;
      api('cart_set', { key: box.getAttribute('data-key'), qty: cur + parseInt(q.getAttribute('data-q'), 10) }).then(function (j) { renderBag(j.html); if (!j.ok) toast(j.msg, true); });
      return;
    }
    var rm = e.target.closest('[data-rm]');
    if (rm) { api('cart_set', { key: rm.getAttribute('data-rm'), qty: 0 }).then(function (j) { renderBag(j.html); toast('Removed from bag'); }); }
  });

  // ---------------------------------------------------------- wishlist
  d.addEventListener('click', function (e) {
    var w = e.target.closest('[data-wish]'); if (!w) return;
    e.preventDefault();
    var pid = w.getAttribute('data-wish');
    api('wish', { pid: pid }).then(function (j) {
      if (!j.ok) { toast(j.msg, true); return; }
      $$('[data-wish="' + pid + '"]').forEach(function (b) { b.classList.toggle('on', j.on); b.setAttribute('aria-pressed', j.on ? 'true' : 'false'); });
      toast(j.msg);
      if (!j.on && /[?&]wishlist=/.test(location.search)) { var c = w.closest('.card'); if (c) c.remove(); }
    });
  });

  // ---------------------------------------------------------- add to bag (product page + quick add)
  function addToBag(data, then) {
    return api('cart_add', data).then(function (j) {
      if (!j.ok) { toast(j.msg, true); return j; }
      if (then === 'now') { location.href = '?checkout=1'; return j; }
      if (j.html) renderBag(j.html);
      if (openId) closePanel(true);
      openPanel('bag');
      return j;
    });
  }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  d.addEventListener('click', function (e) {
    var b = e.target.closest('[data-quick]'); if (!b) return;
    e.preventDefault();
    var id = b.getAttribute('data-quick');
    api('quick', { id: id }, 'GET').then(function (p) {
      if (!p.ok) { toast(p.msg, true); return; }
      var vars = p.variants || [];
      if (!p.sizes.length && p.colors.length <= 1 && vars.length <= 1) { addToBag({ pid: p.id, qty: 1, size: '', color: p.colors[0] ? p.colors[0].name : '', variant: vars[0] ? vars[0].name : '' }); return; }
      var h = '<div class="drawer-h"><b>QUICK ADD</b><button type="button" data-close="quick" aria-label="Close"><svg class="ic" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M5 5l14 14M19 5 5 19"/></svg></button></div>';
      h += '<div class="qk">' + (p.img ? '<img src="' + esc(p.img) + '" alt="">' : '') + '<div><h3>' + esc(p.title) + '</h3><div class="pi-p">' + p.price + '</div></div></div><form class="qk-b" onsubmit="return false">';
      if (vars.length > 1) {
        h += '<fieldset class="opt"><legend>OPTION</legend><div class="vr">';
        vars.forEach(function (v) { h += '<label><input type="radio" name="variant" value="' + esc(v.name) + '"><span><em>' + esc(v.name) + '</em><small>' + esc(v.price) + '</small></span></label>'; });
        h += '</div></fieldset>';
      }
      if (p.colors.length > 1) {
        h += '<fieldset class="opt"><legend>COLOUR</legend><div class="sw">';
        p.colors.forEach(function (c) { h += '<label><input type="radio" name="color" value="' + esc(c.name) + '"><span style="background:' + esc(c.hex) + '" title="' + esc(c.name) + '"></span><i class="sr">' + esc(c.name) + '</i></label>'; });
        h += '</div></fieldset>';
      }
      if (p.sizes.length) {
        h += '<fieldset class="opt"><legend>SIZE</legend><div class="sz">';
        p.sizes.forEach(function (s) { h += '<label class="' + (s.out ? 'out' : '') + '"><input type="radio" name="size" value="' + esc(s.name) + '"' + (s.out ? ' disabled' : '') + '><span>' + esc(s.name) + '</span></label>'; });
        h += '</div></fieldset>';
      }
      h += '<p class="buy-err" role="alert"></p><button type="submit" class="btn btn-block">ADD TO BAG</button><a class="qk-more" href="' + esc(p.url) + '">View full details</a></form>';
      var sh = $('#quick'); sh.innerHTML = h;
      sh.querySelector('form').addEventListener('submit', function () {
        var f = this, size = f.querySelector('[name=size]:checked'), color = f.querySelector('[name=color]:checked'), vr = f.querySelector('[name=variant]:checked'), err = f.querySelector('.buy-err');
        if (vars.length > 1 && !vr) { err.textContent = 'Please select an option.'; return; }
        if (p.sizes.length && !size) { err.textContent = 'Please select a size.'; return; }
        if (p.colors.length > 1 && !color) { err.textContent = 'Please select a colour.'; return; }
        addToBag({ pid: p.id, qty: 1, size: size ? size.value : '', color: color ? color.value : (p.colors[0] ? p.colors[0].name : ''), variant: vr ? vr.value : (vars[0] ? vars[0].name : '') });
      });
      openPanel('quick');
    });
  });

  var buy = $('#buyForm');
  if (buy) {
    var err = $('#buyErr'), qtyIn = buy.querySelector('[name=qty]'), tiers = [];
    try { tiers = JSON.parse(buy.getAttribute('data-tiers') || '[]'); } catch (x) {}
    var money = function (n) { return 'PKR.' + Math.round(n).toLocaleString('en-US'); };
    // quantity discount (admin "qty_opts"): highlight the tier and show the saving
    var tierUpdate = function () {
      var q = parseInt(qtyIn.value, 10) || 1, pct = 0;
      tiers.forEach(function (t) { if (q >= t.count) pct = t.discount; });
      $$('[data-tq]', buy).forEach(function (b) { var n = +b.getAttribute('data-tq'), next = 0; tiers.forEach(function (t) { if (t.count > n && (!next || t.count < next)) next = t.count; }); b.classList.toggle('on', q >= n && (!next || q < next)); });
      var note = $('#tierNote'); if (!note) return;
      var vr = buy.querySelector('[name=variant]:checked'), unit = vr ? +vr.getAttribute('data-price') : +buy.getAttribute('data-base');
      note.hidden = !pct;
      if (pct) note.textContent = 'You save ' + pct + '% on ' + q + ' pieces: ' + money(unit * q * (100 - pct) / 100) + ' instead of ' + money(unit * q);
    };
    buy.addEventListener('change', function (e) {
      if (e.target.name === 'color') { var n = $('#colName'); if (n) n.textContent = e.target.value; }
      if (e.target.name === 'size') {
        var s = $('#sizeName'); if (s) s.textContent = e.target.value;
        $$('[data-low]', buy).forEach(function (l) { l.hidden = l.getAttribute('data-low') !== e.target.value; });
      }
      if (e.target.name === 'variant') {                   // admin variants: name, own price, own photo
        var v = e.target, vn = $('#varName'); if (vn) vn.textContent = v.value;
        var pr = +v.getAttribute('data-price'), old = +v.getAttribute('data-old'), box = $('#piPrice');
        if (box) box.innerHTML = (old > pr ? '<s class="pr-was">' + money(old) + '</s> ' : '') + '<span class="pr-now' + (old > pr ? ' sale' : '') + '">' + money(pr) + '</span>';
        var im = v.getAttribute('data-img'), first = $('.gal-main .gal-it img');
        if (im && first) { first.src = im; var sl = $('.gal-main'); if (sl) sl.scrollTo({ left: 0, behavior: 'smooth' }); }
        tierUpdate();
      }
      if (e.target.name === 'qty') tierUpdate();
      err.textContent = '';
    });
    buy.addEventListener('click', function (e) {
      var st = e.target.closest('[data-step]');
      if (st) { qtyIn.value = Math.max(1, Math.min(10, (parseInt(qtyIn.value, 10) || 1) + parseInt(st.getAttribute('data-step'), 10))); tierUpdate(); return; }
      var tq = e.target.closest('[data-tq]');
      if (tq) { qtyIn.value = tq.getAttribute('data-tq'); tierUpdate(); return; }
      var b = e.target.closest('[data-buy]'); if (!b) return;
      var size = buy.querySelector('[name=size]:checked'), color = buy.querySelector('[name=color]:checked'), variant = buy.querySelector('[name=variant]:checked');
      if (buy.querySelector('[name=variant]') && !variant) { err.textContent = 'Please select an option.'; return; }
      if (buy.querySelector('[name=size]') && !size) { err.textContent = 'Please select a size.'; return; }
      if (buy.querySelectorAll('[name=color]').length > 1 && !color) { err.textContent = 'Please select a colour.'; return; }
      b.disabled = true;
      addToBag({ pid: buy.getAttribute('data-pid'), qty: qtyIn.value, size: size ? size.value : '', color: color ? color.value : '', variant: variant ? variant.value : '' }, b.getAttribute('data-buy'))
        .then(function () { b.disabled = false; });
    });
    qtyIn.addEventListener('input', tierUpdate);
    tierUpdate();
  }

  // deal countdown for the admin's promo code
  $$('[data-deal]').forEach(function (d) {
    var end = +d.getAttribute('data-deal') * 1000, out = d.querySelector('[data-left]'); if (!end || !out) return;
    var tick = function () {
      var s = Math.floor((end - Date.now()) / 1000);
      if (s <= 0) { d.hidden = true; return; }
      var dd = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60), x = s % 60, z = function (n) { return (n < 10 ? '0' : '') + n; };
      out.textContent = (dd ? dd + 'D ' : '') + z(h) + ':' + z(m) + ':' + z(x);
      setTimeout(tick, 1000);
    };
    tick();
  });

  // reviews: show more + write a review (goes to admin.php > Reviews for approval, like the original store)
  $$('[data-rev-more]').forEach(function (b) { b.addEventListener('click', function () { $$('.rv-it[data-more]').forEach(function (r) { r.hidden = false; }); b.parentElement.remove(); }); });
  $$('[data-review]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var er = f.querySelector('.buy-err'), btn = f.querySelector('button[type=submit]'), files = f.querySelector('[type=file]').files;
      if (files.length > 3) { er.textContent = 'Please choose up to 3 photos.'; return; }
      var fd = new FormData(); fd.append('action', 'add_review'); fd.append('slug', f.getAttribute('data-review'));
      fd.append('name', f.name.value.trim()); fd.append('text', f.text.value.trim());
      fd.append('rating', (f.querySelector('[name=rating]:checked') || { value: 5 }).value);
      Array.prototype.slice.call(files, 0, 3).forEach(function (x) { fd.append('images[]', x); });
      if (!fd.get('name') || !fd.get('text')) { er.textContent = 'Please write your name and review.'; return; }
      btn.disabled = true; er.textContent = '';
      fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        btn.disabled = false;
        if (!j.success) { er.textContent = j.message || 'Could not send your review. Please try again.'; return; }
        f.reset(); closePanel(); toast('Thank you! Your review will appear after approval.');
      }).catch(function () { btn.disabled = false; er.textContent = 'Network problem. Please try again.'; });
    });
  });

  // checkout: discount code (admin promo codes)
  $$('[data-coupon]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var applied = f.querySelector('button').textContent.trim() === 'REMOVE';
      api('coupon', { code: applied ? '' : f.code.value }).then(function (j) { if (!j.ok) { toast(j.msg, true); return; } location.reload(); });
    });
  });

  // ---------------------------------------------------------- sliders + dots, gallery thumbs
  $$('[data-slider]').forEach(function (s) {
    var wrap = s.parentElement, dots = wrap.querySelector(':scope > .dots');
    function pages() { return Math.max(1, Math.round(s.scrollWidth / s.clientWidth)); }
    function cur() { return Math.round(s.scrollLeft / s.clientWidth); }
    function draw() {
      if (!dots) return;
      var n = pages(); if (dots.children.length !== n) { dots.innerHTML = n > 1 ? new Array(n + 1).join('<i></i>') : ''; }
      var c = Math.min(cur(), n - 1); Array.prototype.forEach.call(dots.children, function (dt, i) { dt.classList.toggle('on', i === c); });
    }
    var raf; s.addEventListener('scroll', function () { cancelAnimationFrame(raf); raf = requestAnimationFrame(function () { draw(); thumbs(); }); }, { passive: true });
    window.addEventListener('resize', draw);
    function thumbs() {
      var g = s.closest('[data-gallery]'); if (!g) return;
      var i = cur(); $$('.gal-thumbs button', g).forEach(function (b, k) { b.classList.toggle('on', k === i); });
    }
    draw();
  });
  d.addEventListener('click', function (e) {
    var t = e.target.closest('[data-go]'); if (!t) return;
    var g = t.closest('[data-gallery]'), s = g.querySelector('[data-slider]');
    s.scrollTo({ left: s.clientWidth * parseInt(t.getAttribute('data-go'), 10), behavior: 'smooth' });
  });

  // ---------------------------------------------------------- trending tabs
  $$('.tabs[role=tablist]').forEach(function (tl) {
    var sec = tl.closest('section');
    tl.addEventListener('click', function (e) {
      var b = e.target.closest('[role=tab]'); if (!b) return;
      $$('[role=tab]', tl).forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-selected', on ? 'true' : 'false'); });
      $$('[role=tabpanel]', sec).forEach(function (p) { p.hidden = p.id !== b.getAttribute('aria-controls'); });
      var pan = d.getElementById(b.getAttribute('aria-controls')), sl = pan.querySelector('[data-slider]');
      if (sl) { sl.scrollLeft = 0; sl.dispatchEvent(new Event('scroll')); }
      var see = sec.querySelector('[data-see]'), own = pan.querySelector('.see a');
      if (see && own) see.href = own.getAttribute('href');
    });
  });

  // ---------------------------------------------------------- video sound
  $$('.vid').forEach(function (v) {
    var vid = v.querySelector('video'), btn = v.querySelector('.vid-snd'); if (!vid || !btn) return;
    var p = vid.play(); if (p && p.catch) p.catch(function () {});
    btn.addEventListener('click', function () {
      vid.muted = !vid.muted; if (!vid.muted) vid.play();
      btn.setAttribute('aria-pressed', vid.muted ? 'false' : 'true'); btn.setAttribute('aria-label', vid.muted ? 'Turn sound on' : 'Mute');
      btn.innerHTML = vid.muted ? '<svg class="ic" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z"/><path d="m16 9.5 5 5M21 9.5l-5 5"/></svg>'
        : '<svg class="ic" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z"/><path d="M16 8.5a5 5 0 0 1 0 7M18.5 6a8.5 8.5 0 0 1 0 12"/></svg>';
    });
  });

  // ---------------------------------------------------------- live search
  var si = $('#searchInput'), sr = $('#searchRes'), st;
  if (si) si.addEventListener('input', function () {
    clearTimeout(st); var q = si.value.trim();
    if (q.length < 2) { sr.innerHTML = ''; return; }
    st = setTimeout(function () {
      api('search', { q: q }, 'GET').then(function (j) {
        if (si.value.trim() !== q) return;
        if (!j.items || !j.items.length) { sr.innerHTML = '<p class="search-none">No products found for "' + esc(q) + '".</p>'; return; }
        sr.innerHTML = j.items.map(function (it) { return '<a href="' + esc(it.u) + '">' + (it.i ? '<img src="' + esc(it.i) + '" alt="">' : '') + '<b>' + esc(it.t) + '</b><span>' + esc(it.p) + '</span></a>'; }).join('')
          + (j.total > j.items.length ? '<a class="all" href="' + esc(j.all) + '">See all ' + j.total + ' results</a>' : '');
      });
    }, 220);
  });

  // ---------------------------------------------------------- newsletter
  $$('[data-news]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault(); var i = f.querySelector('input');
      api('newsletter', { email: i.value }).then(function (j) { toast(j.msg, !j.ok); if (j.ok) i.value = ''; });
    });
  });

  // ---------------------------------------------------------- footer: accordions on mobile, open columns on desktop
  var fq = window.matchMedia('(min-width: 1024px)');
  function footerMode() { $$('.ftr details.fcol').forEach(function (x, i) { if (fq.matches) x.open = true; else if (!x.dataset.touched) x.open = i === 0; }); }
  $$('.ftr details.fcol summary').forEach(function (s) { s.addEventListener('click', function (e) { if (fq.matches) e.preventDefault(); else s.parentElement.dataset.touched = '1'; }); });
  if (fq.addEventListener) fq.addEventListener('change', footerMode);
  footerMode();

  // ---------------------------------------------------------- checkout: other city
  var city = $('[data-city]');
  if (city) city.addEventListener('change', function () {
    var o = $('[data-other-city]'); o.hidden = city.value !== '__other';
    if (!o.hidden) o.querySelector('input').focus();
  });
})();
