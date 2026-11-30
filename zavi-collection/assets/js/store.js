/* Storefront behaviour — no dependencies. */

/* ------------------------------------------------------------------
   Scroll lock shared by every overlay (menu, bag, modals, filters).
   iOS Safari ignores overflow:hidden on <body>, so the page is pinned
   with position:fixed and the scroll position restored on unlock.
   ------------------------------------------------------------------ */
window.ZaviScroll = (function () {
  var count = 0, y = 0;
  return {
    lock: function () {
      if (count++ > 0) return;
      y = window.pageYOffset || document.documentElement.scrollTop || 0;
      var b = document.body; if (!b) return;
      document.documentElement.classList.add('is-locked');
      b.style.position = 'fixed'; b.style.top = (-y) + 'px'; b.style.left = '0'; b.style.right = '0'; b.style.width = '100%';
    },
    unlock: function (force) {
      if (count === 0) return;
      count = force ? 0 : count - 1;
      if (count > 0) return;
      var b = document.body; if (!b) return;
      document.documentElement.classList.remove('is-locked');
      b.style.position = ''; b.style.top = ''; b.style.left = ''; b.style.right = ''; b.style.width = '';
      // jump straight back (the site uses smooth scrolling, which would visibly scroll from the top)
      var h = document.documentElement, prev = h.style.scrollBehavior;
      h.style.scrollBehavior = 'auto'; window.scrollTo(0, y); h.style.scrollBehavior = prev;
    },
    isLocked: function () { return count > 0; }
  };
})();

/* ------------------------------------------------------------------
   Mobile navigation drawer. Independent of the rest of this file so a
   problem elsewhere can never break the menu. Every element is optional.
   ------------------------------------------------------------------ */
(function () {
  'use strict';
  function init() {
    var nav = document.getElementById('mobileNav');
    var panel = document.getElementById('mobileNavPanel');
    var openers = Array.prototype.slice.call(document.querySelectorAll('[data-open-menu]'));
    if (!nav || !panel) return;
    var isOpen = false, lastFocus = null;
    function focusables() {
      return Array.prototype.slice.call(panel.querySelectorAll('a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter(function (el) { return el.offsetParent !== null; });
    }
    function setExpanded(v) { openers.forEach(function (b) { b.setAttribute('aria-expanded', v ? 'true' : 'false'); }); }
    function focusEl(el) { if (!el || !el.focus) return; try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); } }
    function open() {
      if (isOpen) return;
      isOpen = true;
      lastFocus = document.activeElement;
      nav.classList.add('is-open'); nav.setAttribute('aria-hidden', 'false');
      setExpanded(true);
      if (window.ZaviScroll) window.ZaviScroll.lock();
      setTimeout(function () { focusEl(panel.querySelector('.mnav-close') || panel); }, 60);
    }
    function close(restoreFocus) {
      if (!isOpen) return;
      isOpen = false;
      nav.classList.remove('is-open'); nav.setAttribute('aria-hidden', 'true');
      setExpanded(false);
      if (window.ZaviScroll) window.ZaviScroll.unlock();
      if (restoreFocus !== false) focusEl(lastFocus);
    }
    window.ZaviMenu = { open: open, close: close, isOpen: function () { return isOpen; } };
    openers.forEach(function (b) {
      b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); if (isOpen) close(); else open(); });
    });
    nav.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      if (t.closest('[data-close-menu]')) { e.preventDefault(); close(); return; }
      var tog = t.closest('[data-mnav-toggle]');
      if (tog) {
        var sub = document.getElementById(tog.getAttribute('aria-controls'));
        var ex = tog.getAttribute('aria-expanded') === 'true';
        tog.setAttribute('aria-expanded', ex ? 'false' : 'true');
        if (sub) sub.hidden = ex;
        return;
      }
      if (t.closest('a[href]')) close(false); // navigation continues normally
    });
    // A click anywhere outside the panel (backdrop, header…) closes the menu.
    document.addEventListener('click', function (e) {
      if (!isOpen || !e.target || panel.contains(e.target)) return;
      if (e.target.closest && e.target.closest('[data-open-menu]')) return;
      close();
    }, true);
    document.addEventListener('keydown', function (e) {
      if (!isOpen) return;
      if (e.key === 'Escape' || e.key === 'Esc') { e.preventDefault(); e.stopPropagation(); close(); return; }
      if (e.key === 'Tab') {
        var f = focusables(); if (!f.length) return;
        var first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    }, true);
    var mq = window.matchMedia ? window.matchMedia('(min-width: 1181px)') : null;
    function onMq() { if (mq && mq.matches) close(false); }
    if (mq) { if (mq.addEventListener) mq.addEventListener('change', onMq); else if (mq.addListener) mq.addListener(onMq); }
    // Coming back with the browser's back button (bfcache) never shows a stuck menu.
    window.addEventListener('pageshow', function () { close(false); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var CSRF = ($('meta[name="csrf-token"]') || {}).content || '';
  var CFG = window.STORE || { routes: {} };
  var lastFocus = null;

  // ------------------------------------------------------------ helpers
  function post(action, data) {
    var fd = new FormData();
    fd.append('action', action);
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(CFG.routes.ajax, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': CSRF, 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected response. Please refresh and try again.' }; }); })
      .catch(function () { return { ok: false, error: 'Connection problem. Please check your internet and try again.' }; });
  }
  var toastT;
  function toast(msg, err) {
    var t = $('#toast'); if (!t) return;
    t.textContent = msg; t.classList.toggle('err', !!err); t.classList.add('on');
    clearTimeout(toastT); toastT = setTimeout(function () { t.classList.remove('on'); }, 3200);
  }
  function setCount(n) {
    $$('[data-cart-count]').forEach(function (b) { b.textContent = n; b.hidden = !n; });
  }
  function openLayer(el) { if (!el || !el.hidden) return; if (window.ZaviMenu) window.ZaviMenu.close(false); lastFocus = document.activeElement; el.hidden = false; window.ZaviScroll.lock(); var f = el.querySelector('button, a, input, select, textarea'); if (f) setTimeout(function () { f.focus(); }, 30); }
  function closeLayer(el) { if (!el || el.hidden) return; el.hidden = true; window.ZaviScroll.unlock(); if (lastFocus && lastFocus.focus) lastFocus.focus(); }
  function busy(btn, on, label) {
    if (!btn) return;
    if (on) { btn.dataset.label = btn.innerHTML; btn.disabled = true; btn.setAttribute('aria-busy', 'true'); if (label) btn.textContent = label; }
    else { btn.disabled = false; btn.removeAttribute('aria-busy'); if (btn.dataset.label) btn.innerHTML = btn.dataset.label; }
  }

  // ------------------------------------------------------------ announcement rotator
  var ann = $$('.announce-item');
  if (ann.length > 1) { var ai = 0; setInterval(function () { ann[ai].classList.remove('on'); ai = (ai + 1) % ann.length; ann[ai].classList.add('on'); }, 4500); }

  // ------------------------------------------------------------ header: border on scroll, hide on scroll down
  var hdr = $('#siteHeader'), lastY = 0;
  if (hdr) {
    window.addEventListener('scroll', function () {
      var y = window.scrollY;
      hdr.classList.toggle('is-scrolled', y > 10);
      var hide = y > 400 && y > lastY + 4 && !document.querySelector('.has-menu.open');
      if (y < lastY - 4 || y < 400) hdr.classList.remove('is-hidden'); else if (hide) hdr.classList.add('is-hidden');
      lastY = y;
    }, { passive: true });
  }
  // keyboard/touch support for the Clothing menu
  $$('.has-menu').forEach(function (m) {
    var b = m.querySelector('.hdr-link'); if (!b) return;
    b.addEventListener('click', function () { var o = !m.classList.contains('open'); m.classList.toggle('open', o); b.setAttribute('aria-expanded', o); });
    document.addEventListener('click', function (e) { if (!m.contains(e.target)) { m.classList.remove('open'); b.setAttribute('aria-expanded', 'false'); } });
  });

  // ------------------------------------------------------------ menus / search / filters
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-open-search],[data-close-search],[data-open-filters],[data-close-filters],[data-open],[data-close-modal],[data-close-drawer],[data-close-lightbox]');
    if (!t) return;
    if (t.matches('[data-open-search]')) { var sp = $('#searchPanel'); if (!sp) return; sp.hidden = false; setTimeout(function () { var i = sp.querySelector('input'); if (i) i.focus(); }, 20); }
    else if (t.matches('[data-close-search]')) { var sp2 = $('#searchPanel'); if (sp2) sp2.hidden = true; }
    else if (t.matches('[data-open-filters]')) { openLayer($('#filters')); }
    else if (t.matches('[data-close-filters]')) { closeLayer($('#filters')); }
    else if (t.matches('[data-open]')) { openLayer(document.getElementById(t.getAttribute('data-open'))); }
    else if (t.matches('[data-close-modal]')) { closeLayer(t.closest('.modal')); }
    else if (t.matches('[data-close-drawer]')) { closeLayer($('#cartDrawer')); }
    else if (t.matches('[data-close-lightbox]')) { closeLayer($('#lightbox')); }
  });
  // click on backdrop closes
  $$('.modal, .drawer, .filters').forEach(function (el) {
    el.addEventListener('click', function (e) { if (e.target === el) closeLayer(el); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var open = $$('.lightbox:not([hidden]), .modal:not([hidden]), .drawer:not([hidden]), .filters:not([hidden])');
    if (open.length) closeLayer(open[open.length - 1]);
    var sp = $('#searchPanel'); if (sp && !sp.hidden) sp.hidden = true;
  });
  $$('[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // ------------------------------------------------------------ cart drawer
  var drawer = $('#cartDrawer'), drawerInner = $('#cartDrawerInner');
  function renderDrawer(html) { if (html != null && drawerInner) drawerInner.innerHTML = html; }
  function openDrawer(html) { renderDrawer(html); openLayer(drawer); }
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-open-drawer]');
    if (!t || document.body.classList.contains('is-checkout')) return;
    e.preventDefault(); openDrawer();
  });
  var onCartPage = /[?&]route=cart\b|\/cart(\?|$)/.test(location.href);
  function cartAction(action, data, el) {
    var line = el && el.closest('.line, .cline');
    if (line) line.style.opacity = '.5';
    return post(action, data).then(function (r) {
      if (line) line.style.opacity = '';
      if (!r.ok) { toast(r.error || 'Could not update your bag.', true); return r; }
      if (onCartPage || document.body.classList.contains('is-checkout')) { location.reload(); return r; }
      setCount(r.count); renderDrawer(r.drawer);
      return r;
    });
  }
  // qty steppers (product picker + bag lines)
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.qty [data-step]'); if (!b) return;
    var box = b.closest('.qty'), inp = box.querySelector('input');
    var min = parseInt(inp.min || '1', 10), max = parseInt(inp.max || '20', 10);
    var v = Math.max(min, Math.min(max, (parseInt(inp.value, 10) || 0) + parseInt(b.dataset.step, 10)));
    inp.value = v;
    if (box.hasAttribute('data-line-qty')) cartAction('cart_update', { item_id: box.getAttribute('data-line-qty'), qty: v }, box);
  });
  document.addEventListener('change', function (e) {
    var inp = e.target.closest('[data-line-qty] input');
    if (inp) cartAction('cart_update', { item_id: inp.closest('[data-line-qty]').getAttribute('data-line-qty'), qty: Math.max(0, parseInt(inp.value, 10) || 0) }, inp);
    var sel = e.target.closest('[data-line-variant] select');
    if (sel) {
      var box = sel.closest('[data-line-variant]');
      var c = box.querySelector('[name="color_id"]'), s = box.querySelector('[name="size_id"]');
      cartAction('cart_variant', { item_id: box.getAttribute('data-line-variant'), color_id: c ? c.value : '', size_id: s ? s.value : '' }, sel);
    }
  });
  document.addEventListener('click', function (e) {
    var r = e.target.closest('[data-remove]'); if (!r) return;
    cartAction('cart_remove', { item_id: r.getAttribute('data-remove') }, r);
  });
  // coupon
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('[data-coupon]'); if (!f) return;
    e.preventDefault();
    var msg = f.querySelector('.form-msg'), btn = f.querySelector('button[type="submit"]');
    busy(btn, true);
    post('coupon_apply', { code: f.code.value.trim() }).then(function (r) {
      busy(btn, false);
      if (!r.ok) { msg.textContent = r.error; msg.classList.add('err'); return; }
      location.reload();
    });
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-coupon-remove]')) return;
    post('coupon_remove', {}).then(function () { location.reload(); });
  });

  // ------------------------------------------------------------ variant picker
  function initPicker(form) {
    if (!form || form.dataset.ready) return; form.dataset.ready = '1';
    var variants = JSON.parse(form.dataset.variants || '[]');
    var colorImgs = JSON.parse(form.dataset.colorImages || '{}');
    var colorIn = form.querySelector('[name="color_id"]'), sizeIn = form.querySelector('[name="size_id"]');
    var colors = $$('.opt-color', form), sizes = $$('.opt-size', form);
    var msg = form.querySelector('[data-stock-msg]'), err = form.querySelector('[data-picker-error]');
    var addBtn = form.querySelector('[data-add]'), qtyIn = form.querySelector('[name="qty"]');
    function cid() { return colorIn.value ? parseInt(colorIn.value, 10) : null; }
    function sid() { return sizeIn.value ? parseInt(sizeIn.value, 10) : null; }
    function stockFor(s, c) {
      var n = 0;
      variants.forEach(function (v) { if ((s === undefined || v.s === s) && (c === undefined || v.c === c)) n += v.q; });
      return n;
    }
    function current() {
      var c = colors.length ? cid() : null, s = sizes.length ? sid() : null;
      if ((colors.length && c === null) || (sizes.length && s === null)) return null;
      for (var i = 0; i < variants.length; i++) if (variants[i].s === s && variants[i].c === c) return variants[i];
      return null;
    }
    function refresh() {
      var c = colors.length ? cid() : undefined;
      sizes.forEach(function (b) { var q = stockFor(parseInt(b.dataset.size, 10), c === null ? undefined : c); b.classList.toggle('na', q <= 0); b.setAttribute('aria-label', b.dataset.name + (q <= 0 ? ' — sold out' : '')); });
      colors.forEach(function (b) { b.classList.toggle('na', stockFor(undefined, parseInt(b.dataset.color, 10)) <= 0); });
      var v = current();
      msg.className = 'stock-msg'; err.textContent = '';
      if (!v) { msg.textContent = sizes.length && !sid() ? 'Select a size' : (colors.length && !cid() ? 'Select a colour' : ''); addBtn.disabled = false; addBtn.textContent = 'Add to bag'; return; }
      if (v.q <= 0) { msg.textContent = 'Sold out in this ' + (sizes.length ? 'size' : 'colour') + '.'; msg.classList.add('low'); addBtn.disabled = true; addBtn.textContent = 'Sold out'; }
      else { msg.textContent = v.q <= 3 ? 'Only ' + v.q + ' left' : 'In stock — ready to ship'; msg.classList.add(v.q <= 3 ? 'low' : 'ok'); addBtn.disabled = false; addBtn.textContent = 'Add to bag'; }
      if (qtyIn) { qtyIn.max = Math.min(20, Math.max(1, v.q)); if (parseInt(qtyIn.value, 10) > v.q && v.q > 0) qtyIn.value = v.q; }
    }
    colors.forEach(function (b) {
      b.addEventListener('click', function () {
        colors.forEach(function (x) { x.classList.remove('on'); x.setAttribute('aria-pressed', 'false'); });
        b.classList.add('on'); b.setAttribute('aria-pressed', 'true'); colorIn.value = b.dataset.color;
        var n = form.querySelector('[data-color-name]'); if (n) n.textContent = b.dataset.name;
        var idx = colorImgs[b.dataset.color];
        if (idx !== undefined) {
          var pdp = form.closest('[data-pdp]');
          if (pdp) goSlide(pdp.querySelector('[data-gallery]'), idx);
          var qi = form.closest('.qv') && form.closest('.qv').querySelector('[data-qv-img]');
          if (qi) { var imgs = JSON.parse(qi.dataset.images || '[]'); if (imgs[idx]) qi.src = imgs[idx]; }
        }
        refresh();
      });
    });
    sizes.forEach(function (b) {
      b.addEventListener('click', function () {
        sizes.forEach(function (x) { x.classList.remove('on'); x.setAttribute('aria-pressed', 'false'); });
        b.classList.add('on'); b.setAttribute('aria-pressed', 'true'); sizeIn.value = b.dataset.size;
        var n = form.querySelector('[data-size-name]'); if (n) n.textContent = b.dataset.name;
        refresh();
      });
    });
    function add(goCheckout) {
      var v = current();
      if (!v) { err.textContent = sizes.length && !sid() ? 'Please select a size.' : 'Please select a colour.'; return Promise.resolve(false); }
      if (v.q <= 0) { err.textContent = 'This option is sold out.'; return Promise.resolve(false); }
      busy(addBtn, true, 'Adding…');
      return post('cart_add', { product_id: form.product_id.value, color_id: colorIn.value, size_id: sizeIn.value, qty: qtyIn ? qtyIn.value : 1 }).then(function (r) {
        busy(addBtn, false); refresh();
        if (!r.ok) { err.textContent = r.error; return false; }
        v.q -= parseInt(qtyIn ? qtyIn.value : 1, 10); // keep local stock view honest
        setCount(r.count);
        if (CFG.pixel && window.fbq) fbq('track', 'AddToCart', { currency: 'PKR' });
        if (goCheckout) { location.href = CFG.routes.checkout; return true; }
        var qv = form.closest('.modal'); if (qv) closeLayer(qv);
        openDrawer(r.drawer);
        return true;
      });
    }
    form.addEventListener('submit', function (e) { e.preventDefault(); add(false); });
    var bn = form.querySelector('[data-buy-now]'); if (bn) bn.addEventListener('click', function () { add(true); });
    refresh();
  }
  $$('[data-picker]').forEach(initPicker);

  // ------------------------------------------------------------ quick view
  document.addEventListener('click', function (e) {
    var q = e.target.closest('[data-quick]'); if (!q) return;
    e.preventDefault();
    var box = $('#quickViewBody'), modal = $('#quickView');
    box.innerHTML = '<p class="muted" style="padding:40px;text-align:center">Loading…</p>';
    openLayer(modal);
    var url = CFG.routes.quick + (CFG.routes.quick.indexOf('?') > -1 ? '&' : '?') + 'slug=' + encodeURIComponent(q.dataset.quick);
    fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) { box.innerHTML = h; initPicker(box.querySelector('[data-picker]')); })
      .catch(function () { box.innerHTML = '<p style="padding:40px">Could not load this product.</p>'; });
  });

  // ------------------------------------------------------------ wishlist
  document.addEventListener('click', function (e) {
    var w = e.target.closest('[data-wish]'); if (!w) return;
    e.preventDefault();
    post('wishlist_toggle', { product_id: w.dataset.wish }).then(function (r) {
      if (!r.ok) { toast(r.error, true); return; }
      $$('[data-wish="' + w.dataset.wish + '"]').forEach(function (x) { x.classList.toggle('on', r.saved); x.setAttribute('aria-pressed', r.saved); });
      $$('[data-wish-count]').forEach(function (b) { b.textContent = r.count; b.hidden = !r.count; });
      toast(r.saved ? 'Saved to your wishlist' : 'Removed from your wishlist');
      if (CFG.pixel && window.fbq && r.saved) fbq('track', 'AddToWishlist');
    });
  });

  // ------------------------------------------------------------ newsletter + reviews
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('[data-newsletter]');
    if (f) {
      e.preventDefault();
      var m = f.querySelector('.form-msg'), b = f.querySelector('button');
      busy(b, true);
      post('newsletter', { email: f.email.value.trim() }).then(function (r) {
        busy(b, false); m.textContent = r.ok ? r.message : r.error; m.classList.toggle('err', !r.ok);
        if (r.ok) { f.reset(); if (CFG.pixel && window.fbq) fbq('track', 'Subscribe'); }
      });
      return;
    }
    var rv = e.target.closest('[data-review]');
    if (rv) {
      e.preventDefault();
      var msg = rv.querySelector('.form-msg'), btn = rv.querySelector('button[type="submit"]'), rating = rv.querySelector('[name="rating"]:checked');
      busy(btn, true);
      post('review', { product_id: rv.product_id.value, rating: rating ? rating.value : '', name: rv.name.value, title: rv.title.value, body: rv.body.value }).then(function (r) {
        busy(btn, false); msg.textContent = r.ok ? r.message : r.error; msg.classList.toggle('err', !r.ok);
        if (r.ok) { rv.reset(); btn.disabled = true; }
      });
    }
  });

  // ------------------------------------------------------------ product gallery
  function goSlide(g, i) {
    if (!g) return;
    $$('.thumb', g).forEach(function (t, k) { t.classList.toggle('on', k === i); });
    var s = g.querySelector('[data-slide="' + i + '"]');
    var track = g.querySelector('[data-track]');
    if (!s || !track) return;
    if (getComputedStyle(track).gridAutoFlow.indexOf('column') > -1) track.scrollTo({ left: s.offsetLeft - track.offsetLeft, behavior: 'smooth' });
    else window.scrollTo({ top: s.getBoundingClientRect().top + window.scrollY - 90, behavior: 'smooth' });
  }
  $$('[data-gallery]').forEach(function (g) {
    $$('.thumb', g).forEach(function (t) { t.addEventListener('click', function () { goSlide(g, parseInt(t.dataset.thumb, 10)); }); });
    var track = g.querySelector('[data-track]'), dots = $$('.gallery-dots span', g);
    if (track && dots.length) track.addEventListener('scroll', function () {
      var i = Math.round(track.scrollLeft / track.clientWidth);
      dots.forEach(function (d, k) { d.classList.toggle('on', k === i); });
    }, { passive: true });
    // hover zoom follows the pointer
    $$('.zoom', g).forEach(function (z) {
      var img = z.querySelector('img');
      z.addEventListener('mousemove', function (e) { var r = z.getBoundingClientRect(); img.style.transformOrigin = ((e.clientX - r.left) / r.width * 100) + '% ' + ((e.clientY - r.top) / r.height * 100) + '%'; });
      z.addEventListener('click', function () { var lb = $('#lightbox'); lb.querySelector('img').src = z.dataset.zoom; openLayer(lb); });
    });
    // keep thumbs in sync while scrolling the stacked desktop gallery
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (en) { en.forEach(function (x) { if (x.isIntersecting && x.intersectionRatio > .55) $$('.thumb', g).forEach(function (t) { t.classList.toggle('on', t.dataset.thumb === x.target.dataset.slide); }); }); }, { threshold: [.55] });
      $$('[data-slide]', g).forEach(function (s) { io.observe(s); });
    }
  });
  var lb = $('#lightbox'); if (lb) lb.addEventListener('click', function (e) { if (e.target.tagName === 'IMG') closeLayer(lb); });

  // ------------------------------------------------------------ checkout
  var co = $('#checkoutForm');
  if (co) {
    var bank = $('[data-bank]');
    function syncPay() { var p = co.querySelector('[name="payment"]:checked'); if (bank) bank.hidden = !(p && p.value === 'bank_transfer'); }
    co.addEventListener('change', syncPay); syncPay();
    co.addEventListener('input', function (e) { var f = e.target.closest('.field'); if (f) f.classList.remove('has-err'); });
    co.addEventListener('submit', function (e) {
      var bad = null;
      $$('[required]', co).forEach(function (f) { var ok = f.value.trim() !== ''; f.closest('.field').classList.toggle('has-err', !ok); if (!ok && !bad) bad = f; });
      var ph = co.phone.value.replace(/\D/g, '');
      if (ph && !/^(03\d{9}|923\d{9})$/.test(ph)) { co.phone.closest('.field').classList.add('has-err'); bad = bad || co.phone; toast('Please enter a valid mobile number, e.g. 0300 1234567', true); }
      if (bad) { e.preventDefault(); bad.focus(); return; }
      var b = co.querySelector('button[type="submit"]'); b.disabled = true; b.textContent = 'Placing your order…';
    });
  }
})();

/* ------------------------------------------------------------------
   Checkout: "Continue as Guest" / "Login to Your Account" + saved addresses
   ------------------------------------------------------------------ */
(function () {
  'use strict';
  var box = document.querySelector('[data-co-choice]');
  if (box) {
    var login = box.querySelector('[data-co-login]'), form = document.getElementById('checkoutForm');
    box.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-co-mode]') : null; if (!b) return;
      var isLogin = b.getAttribute('data-co-mode') === 'login';
      Array.prototype.forEach.call(box.querySelectorAll('[data-co-mode]'), function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      if (login) login.hidden = !isLogin;
      if (form) form.classList.toggle('is-dimmed', isLogin);
      var f = isLogin ? (login && login.querySelector('input[name="identifier"]')) : (form && form.querySelector('input[name="name"]'));
      if (f) setTimeout(function () { f.focus(); }, 30);
    });
  }
  var saved = document.querySelector('[data-saved-addr]'), co = document.getElementById('checkoutForm');
  if (saved && co) {
    function fill() {
      var r = saved.querySelector('input[name="saved_address"]:checked'); if (!r || !r.value) return;
      [['name', 'name'], ['phone', 'phone'], ['city', 'city'], ['address', 'address']].forEach(function (m) { var el = co.querySelector('[name="' + m[0] + '"]'); if (el) el.value = r.getAttribute('data-' + m[1]) || ''; });
    }
    saved.addEventListener('change', fill); fill();
  }
})();

/* ------------------------------------------------------------------
   Home hero slider (multiple hero banners). Optional on the page.
   ------------------------------------------------------------------ */
(function () {
  'use strict';
  var el = document.querySelector('[data-hero][data-autoplay]');
  if (!el) return;
  var slides = Array.prototype.slice.call(el.querySelectorAll('[data-hero-slide]'));
  if (slides.length < 2) return;
  var dots = Array.prototype.slice.call(el.querySelectorAll('[data-hero-dot]'));
  var i = 0, timer = null, delay = parseInt(el.getAttribute('data-autoplay'), 10) || 6000;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function show(n) {
    i = (n + slides.length) % slides.length;
    slides.forEach(function (s, k) { s.classList.toggle('on', k === i); s.setAttribute('aria-hidden', k === i ? 'false' : 'true'); });
    dots.forEach(function (d, k) { d.classList.toggle('on', k === i); if (k === i) d.setAttribute('aria-selected', 'true'); else d.removeAttribute('aria-selected'); });
  }
  function next() { show(i + 1); }
  function prev() { show(i - 1); }
  function play() { if (reduce) return; stop(); timer = setInterval(next, delay); }
  function stop() { if (timer) { clearInterval(timer); timer = null; } }
  var p = el.querySelector('[data-hero-prev]'), n = el.querySelector('[data-hero-next]');
  if (p) p.addEventListener('click', function () { prev(); play(); });
  if (n) n.addEventListener('click', function () { next(); play(); });
  dots.forEach(function (d) { d.addEventListener('click', function () { show(parseInt(d.getAttribute('data-hero-dot'), 10)); play(); }); });
  el.addEventListener('mouseenter', stop); el.addEventListener('mouseleave', play);
  el.addEventListener('focusin', stop); el.addEventListener('focusout', play);
  document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else play(); });
  // touch swipe
  var x0 = null;
  el.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; stop(); }, { passive: true });
  el.addEventListener('touchend', function (e) { if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 40) { dx < 0 ? next() : prev(); } x0 = null; play(); }, { passive: true });
  play();
})();
