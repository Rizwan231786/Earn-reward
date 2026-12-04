/*
 * Noor Atelier theme JavaScript
 * Vanilla JS, no dependencies. Every component is a custom element so it
 * initialises automatically, including inside the Shopify theme editor.
 * Dynamic HTML always comes from Liquid through the Section Rendering API.
 */
(() => {
  'use strict';

  const theme = window.theme || { routes: {}, strings: {} };
  const routes = theme.routes || {};
  const strings = theme.strings || {};
  const root = (routes.root || '/').replace(/\/?$/, '/');
  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const mqDesktop = window.matchMedia('(min-width: 990px)');

  /* ------------------------------------------------------------------ */
  /* Utilities                                                           */
  /* ------------------------------------------------------------------ */
  const qs = (sel, el = document) => el.querySelector(sel);
  const qsa = (sel, el = document) => Array.from(el.querySelectorAll(sel));

  const debounce = (fn, wait = 300) => {
    let t;
    return (...args) => {
      clearTimeout(t);
      t = setTimeout(() => fn.apply(null, args), wait);
    };
  };

  const fetchJSON = async (url, options = {}) => {
    const res = await fetch(url, {
      ...options,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(options.headers || {}) }
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.status) {
      const err = new Error(data.description || data.message || strings.cartError || 'Error');
      err.data = data;
      err.status = res.status || data.status;
      throw err;
    }
    return data;
  };

  const parseHTML = (html) => new DOMParser().parseFromString(html, 'text/html');

  const announce = (message) => {
    const region = document.getElementById('LiveRegion');
    if (!region) return;
    region.textContent = '';
    window.setTimeout(() => { region.textContent = message; }, 60);
  };

  /* Money formatting mirrors Shopify's money_format for the shop currency,
     and falls back to Intl for other presentment currencies. */
  const formatMoney = (cents) => {
    const value = Number(cents) / 100;
    const currency = theme.cartCurrency || theme.shopCurrency;
    if (currency !== theme.shopCurrency || !theme.moneyFormat) {
      try {
        return new Intl.NumberFormat(document.documentElement.lang || 'en', { style: 'currency', currency }).format(value);
      } catch (e) { return value.toFixed(2); }
    }
    const fmt = theme.moneyFormat;
    const withDelimiters = (n, precision, thousands = ',', decimal = '.') => {
      const fixed = n.toFixed(precision).split('.');
      const ints = fixed[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousands);
      return fixed[1] ? ints + decimal + fixed[1] : ints;
    };
    return fmt.replace(/\{\{\s*(\w+)\s*\}\}/, (_, key) => {
      switch (key) {
        case 'amount_no_decimals': return withDelimiters(value, 0);
        case 'amount_with_comma_separator': return withDelimiters(value, 2, '.', ',');
        case 'amount_no_decimals_with_comma_separator': return withDelimiters(value, 0, '.', ',');
        case 'amount_with_apostrophe_separator': return withDelimiters(value, 2, "'", '.');
        case 'amount_with_space_separator': return withDelimiters(value, 2, ' ', ',');
        case 'amount_no_decimals_with_space_separator': return withDelimiters(value, 0, ' ', ',');
        default: return withDelimiters(value, 2);
      }
    });
  };

  /* Focus trap for dialogs */
  const FOCUSABLE = 'a[href], area[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), iframe, summary';
  let trapHandler = null;
  const trapFocus = (container, focusEl) => {
    releaseFocus();
    trapHandler = (e) => {
      if (e.key !== 'Tab') return;
      const items = qsa(FOCUSABLE, container).filter((el) => el.offsetParent !== null || el === document.activeElement);
      if (!items.length) { e.preventDefault(); return; }
      const first = items[0];
      const last = items[items.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    };
    document.addEventListener('keydown', trapHandler);
    (focusEl || container).focus({ preventScroll: true });
  };
  const releaseFocus = () => {
    if (trapHandler) document.removeEventListener('keydown', trapHandler);
    trapHandler = null;
  };

  const RecentlyViewed = {
    key: 'noor:recently-viewed',
    get() { try { return JSON.parse(localStorage.getItem(this.key)) || []; } catch (e) { return []; } },
    track(handle) {
      const list = this.get().filter((h) => h !== handle);
      list.unshift(handle);
      try { localStorage.setItem(this.key, JSON.stringify(list.slice(0, 16))); } catch (e) { /* storage full or disabled */ }
    }
  };

  /* Wishlist: product handles stored in this browser only (no app, no account sync). */
  const Wishlist = {
    key: 'noor:wishlist',
    get() {
      try { const v = JSON.parse(localStorage.getItem(this.key)); return Array.isArray(v) ? v.filter((h) => typeof h === 'string') : []; } catch (e) { return []; }
    },
    save(list) {
      try { localStorage.setItem(this.key, JSON.stringify(list.slice(0, 100))); } catch (e) { /* storage full or blocked */ }
      this.sync();
      document.dispatchEvent(new CustomEvent('wishlist:change', { detail: { list } }));
    },
    has(handle) { return this.get().includes(handle); },
    toggle(handle) {
      const list = this.get();
      const i = list.indexOf(handle);
      if (i > -1) list.splice(i, 1); else list.unshift(handle);
      this.save(list);
      return i === -1;
    },
    sync(scope = document) {
      const list = this.get();
      qsa('[data-wishlist-toggle]', scope).forEach((btn) => {
        const on = list.includes(btn.dataset.wishlistToggle);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.classList.toggle('is-active', on);
        const label = on ? btn.dataset.labelRemove : btn.dataset.labelAdd;
        if (label) btn.setAttribute('aria-label', label);
      });
      if (scope !== document) return;
      qsa('[data-wishlist-count]').forEach((el) => { el.textContent = list.length > 99 ? '99+' : String(list.length); el.hidden = list.length === 0; });
      qsa('[data-wishlist-count-text]').forEach((el) => { el.textContent = list.length ? `(${list.length})` : ''; });
    }
  };
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-wishlist-toggle]');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    const added = Wishlist.toggle(btn.dataset.wishlistToggle);
    announce(added ? strings.wishlistAdded : strings.wishlistRemoved);
  });
  window.addEventListener('storage', (e) => { if (e.key === Wishlist.key) { Wishlist.sync(); document.dispatchEvent(new CustomEvent('wishlist:change')); } });

  const fetchCard = async (handle) => {
    try {
      const res = await fetch(`${root}products/${encodeURIComponent(handle)}?section_id=product-card-fragment`);
      if (!res.ok) return null;
      const card = qs('.card', parseHTML(await res.text()));
      return card ? card.outerHTML : null;
    } catch (e) { return null; }
  };

  const Reveal = {
    io: null,
    init() {
      if (!document.body.classList.contains('has-reveal') || prefersReducedMotion.matches || !('IntersectionObserver' in window)) {
        qsa('.reveal').forEach((el) => el.classList.add('is-revealed'));
        return;
      }
      this.io = new IntersectionObserver((entries) => entries.forEach((entry) => {
        if (entry.isIntersecting) { entry.target.classList.add('is-revealed'); this.io.unobserve(entry.target); }
      }), { rootMargin: '0px 0px -60px 0px', threshold: 0.05 });
      this.scan(document);
    },
    scan(scope) {
      if (!this.io) { qsa('.reveal', scope).forEach((el) => el.classList.add('is-revealed')); return; }
      qsa('.reveal:not(.is-revealed)', scope).forEach((el) => this.io.observe(el));
    }
  };


  /* Base class for drawers / modals */
  class Overlay extends HTMLElement {
    connectedCallback() {
      if (this._init) return;
      this._init = true;
      this.panel = qs('[role="dialog"]', this) || this;
      this.addEventListener('click', (e) => { if (e.target.closest('[data-close]')) { e.preventDefault(); this.close(); } });
      this.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); this.close(); } });
    }
    open(opener) {
      this.opener = opener || document.activeElement;
      this.hidden = false;
      this.setAttribute('aria-hidden', 'false');
      void this.offsetWidth; // flush styles so the open transition still runs
      this.classList.add('is-open'); // must be visible before focus() below, or focus silently fails
      document.body.classList.add('overflow-hidden');
      if (this.opener && this.opener.setAttribute && this.opener.hasAttribute('aria-expanded')) this.opener.setAttribute('aria-expanded', 'true');
      trapFocus(this.panel, this.focusTarget ? this.focusTarget() : null);
      this.dispatchEvent(new CustomEvent('overlay:open', { bubbles: true }));
    }
    close() {
      if (!this.classList.contains('is-open') && this.hidden) return;
      this.classList.remove('is-open');
      this.setAttribute('aria-hidden', 'true');
      if (this.isModal) this.hidden = true;
      if (!qs('.drawer.is-open, .search-modal.is-open, .modal:not([hidden])')) document.body.classList.remove('overflow-hidden');
      releaseFocus();
      if (this.opener && this.opener.focus) {
        if (this.opener.hasAttribute && this.opener.hasAttribute('aria-expanded')) this.opener.setAttribute('aria-expanded', 'false');
        this.opener.focus({ preventScroll: true });
      }
    }
    get isOpen() { return this.classList.contains('is-open'); }
  }

  /* ------------------------------------------------------------------ */
  /* Header: sticky behaviour, transparent state, desktop menus          */
  /* ------------------------------------------------------------------ */
  class HeaderComponent extends HTMLElement {
    connectedCallback() {
      this.wrapper = qs('.header-wrapper', this);
      this.mode = this.dataset.sticky;
      // position: sticky must live on the Shopify section wrapper, otherwise the header can't stick past its own parent.
      const sectionEl = this.closest('.shopify-section');
      if (sectionEl && this.mode !== 'none') sectionEl.classList.add('header-section--sticky');
      this.lastY = window.scrollY;
      this.setOffset = this.setOffset.bind(this);
      this.onScroll = this.onScroll.bind(this);
      window.addEventListener('scroll', this.onScroll, { passive: true });
      window.addEventListener('resize', debounce(this.setOffset, 150));
      this.setOffset();
      this.onScroll();
      this.initMenus();

      // Delegated so openers outside the header (e.g. the mobile bottom nav) work too.
      if (!HeaderComponent._delegated) {
        HeaderComponent._delegated = true;
        document.addEventListener('click', (e) => {
          const menuBtn = e.target.closest('[data-menu-open]');
          const searchBtn = e.target.closest('[data-search-open]');
          const btn = menuBtn || searchBtn;
          if (!btn) return;
          const overlay = qs(menuBtn ? 'menu-drawer' : 'search-modal');
          if (!overlay) return; // links fall back to their href
          e.preventDefault();
          overlay.open(btn);
        });
      }
    }
    disconnectedCallback() { window.removeEventListener('scroll', this.onScroll); }
    setOffset() {
      const h = this.wrapper.offsetHeight;
      document.documentElement.style.setProperty('--header-height', `${h}px`);
      document.documentElement.style.setProperty('--header-offset', this.mode === 'always' ? `${h}px` : '0px');
    }
    onScroll() {
      const y = window.scrollY;
      this.wrapper.classList.toggle('is-scrolled', y > 10);
      if (this.mode === 'scroll-up') {
        const hide = y > this.lastY && y > this.wrapper.offsetHeight * 2;
        this.wrapper.classList.toggle('is-hidden', hide && !qs('.main-nav__item.is-open', this));
      }
      this.lastY = y;
    }
    initMenus() {
      const items = qsa('[data-nav-item]', this);
      let closeTimer;
      const closeAll = (except) => items.forEach((item) => {
        if (item === except) return;
        item.classList.remove('is-open');
        const link = qs(':scope > a', item);
        if (link) link.setAttribute('aria-expanded', 'false');
      });
      items.forEach((item) => {
        const link = qs(':scope > a', item);
        const open = () => { clearTimeout(closeTimer); closeAll(item); item.classList.add('is-open'); link.setAttribute('aria-expanded', 'true'); };
        const close = () => { closeTimer = setTimeout(() => { item.classList.remove('is-open'); link.setAttribute('aria-expanded', 'false'); }, 160); };
        item.addEventListener('mouseenter', () => { if (mqDesktop.matches) open(); });
        item.addEventListener('mouseleave', () => { if (mqDesktop.matches) close(); });
        link.addEventListener('keydown', (e) => {
          if (e.key === 'ArrowDown' || (e.key === ' ' && !item.classList.contains('is-open'))) {
            e.preventDefault(); open();
            const first = qs('[data-panel] a', item);
            if (first) first.focus();
          }
        });
        item.addEventListener('focusout', (e) => { if (!item.contains(e.relatedTarget)) { item.classList.remove('is-open'); link.setAttribute('aria-expanded', 'false'); } });
        item.addEventListener('keydown', (e) => { if (e.key === 'Escape' && item.classList.contains('is-open')) { item.classList.remove('is-open'); link.setAttribute('aria-expanded', 'false'); link.focus(); } });
        /* Touch devices on desktop width: first tap opens, second follows link */
        link.addEventListener('click', (e) => {
          if (mqDesktop.matches && window.matchMedia('(hover: none)').matches && !item.classList.contains('is-open')) { e.preventDefault(); open(); }
        });
      });
    }
  }
  customElements.define('header-component', HeaderComponent);

  class MenuDrawer extends Overlay {
    connectedCallback() {
      super.connectedCallback();
      this.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-submenu]');
        if (trigger) {
          const panel = document.getElementById(trigger.dataset.submenu);
          if (panel) {
            panel.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            panel._trigger = trigger;
            const back = qs('[data-back]', panel);
            if (back) back.focus();
          }
        }
        const back = e.target.closest('[data-back]');
        if (back) {
          const panel = back.closest('.menu-drawer__level--sub');
          panel.classList.remove('is-open');
          if (panel._trigger) { panel._trigger.setAttribute('aria-expanded', 'false'); panel._trigger.focus(); }
        }
      });
      mqDesktop.addEventListener('change', (e) => { if (e.matches) this.close(); });
    }
    close() {
      super.close();
      setTimeout(() => qsa('.menu-drawer__level--sub.is-open', this).forEach((p) => p.classList.remove('is-open')), 300);
    }
  }
  customElements.define('menu-drawer', MenuDrawer);

  /* ------------------------------------------------------------------ */
  /* Search                                                              */
  /* ------------------------------------------------------------------ */
  class SearchModal extends Overlay {
    focusTarget() { return qs('input[type="search"]', this); }
  }
  customElements.define('search-modal', SearchModal);

  class PredictiveSearch extends HTMLElement {
    connectedCallback() {
      this.input = qs('input[type="search"]', this);
      this.clearBtn = qs('[data-clear]', this);
      this.results = document.getElementById(this.input.getAttribute('aria-controls'));
      this.enabled = this.dataset.enabled === 'true' && routes.predictiveSearch;
      this.cache = new Map();
      this.input.addEventListener('input', debounce(() => this.onInput(), 280));
      this.input.addEventListener('keydown', (e) => this.onKeydown(e));
      if (this.clearBtn) this.clearBtn.addEventListener('click', () => { this.input.value = ''; this.onInput(); this.input.focus(); });
    }
    onInput() {
      const term = this.input.value.trim();
      if (this.clearBtn) this.clearBtn.hidden = term.length === 0;
      if (!this.enabled) return;
      if (!term) { this.results.innerHTML = ''; this.input.setAttribute('aria-expanded', 'false'); return; }
      this.search(term);
    }
    async search(term) {
      const url = `${routes.predictiveSearch}?q=${encodeURIComponent(term)}&section_id=predictive-search&resources[type]=product,collection,query,page,article&resources[limit]=8&resources[options][unavailable_products]=last`;
      if (this.abort) this.abort.abort();
      this.abort = new AbortController();
      try {
        let html = this.cache.get(url);
        if (!html) {
          const res = await fetch(url, { signal: this.abort.signal });
          if (!res.ok) throw new Error(res.status);
          const doc = parseHTML(await res.text());
          const node = qs('#shopify-section-predictive-search', doc) || doc.body;
          html = node.innerHTML;
          this.cache.set(url, html);
        }
        this.results.innerHTML = html;
        this.input.setAttribute('aria-expanded', 'true');
        this.activeIndex = -1;
      } catch (err) {
        if (err.name !== 'AbortError') this.results.innerHTML = '';
      }
    }
    onKeydown(e) {
      const options = qsa('[role="option"]', this.results);
      if (!options.length || !['ArrowDown', 'ArrowUp', 'Enter'].includes(e.key)) return;
      if (e.key === 'Enter') {
        const active = options[this.activeIndex];
        if (active) { e.preventDefault(); active.click(); }
        return;
      }
      e.preventDefault();
      this.activeIndex = (this.activeIndex ?? -1) + (e.key === 'ArrowDown' ? 1 : -1);
      if (this.activeIndex < 0) this.activeIndex = options.length - 1;
      if (this.activeIndex >= options.length) this.activeIndex = 0;
      options.forEach((o, i) => o.setAttribute('aria-selected', i === this.activeIndex ? 'true' : 'false'));
      const active = options[this.activeIndex];
      this.input.setAttribute('aria-activedescendant', active.id);
      active.scrollIntoView({ block: 'nearest' });
    }
  }
  customElements.define('predictive-search', PredictiveSearch);

  /* ------------------------------------------------------------------ */
  /* Announcement bar                                                    */
  /* ------------------------------------------------------------------ */
  class AnnouncementSlider extends HTMLElement {
    connectedCallback() {
      this.slides = qsa('.announcement-bar__slide', this);
      this.index = 0;
      if (this.slides.length < 2) return;
      qs('[data-prev]', this)?.addEventListener('click', () => { this.go(this.index - 1); this.restart(); });
      qs('[data-next]', this)?.addEventListener('click', () => { this.go(this.index + 1); this.restart(); });
      this.addEventListener('mouseenter', () => this.stop());
      this.addEventListener('mouseleave', () => this.start());
      this.addEventListener('focusin', () => this.stop());
      this.addEventListener('focusout', () => this.start());
      this.start();
      document.addEventListener('shopify:block:select', (e) => {
        const i = this.slides.indexOf(e.target);
        if (i > -1) { this.stop(); this.go(i); }
      });
    }
    go(i) {
      this.index = (i + this.slides.length) % this.slides.length;
      this.slides.forEach((s, n) => s.classList.toggle('is-active', n === this.index));
    }
    start() {
      if (this.dataset.autoplay !== 'true' || prefersReducedMotion.matches) return;
      this.stop();
      this.timer = setInterval(() => this.go(this.index + 1), Number(this.dataset.speed) || 5000);
    }
    stop() { clearInterval(this.timer); }
    restart() { this.stop(); this.start(); }
  }
  customElements.define('announcement-slider', AnnouncementSlider);

  /* ------------------------------------------------------------------ */
  /* Hero slideshow                                                      */
  /* ------------------------------------------------------------------ */
  class SlideShow extends HTMLElement {
    connectedCallback() {
      this.track = qs('[data-track]', this);
      this.slides = qsa('[data-slide]', this);
      this.dots = qsa('[data-dot]', this);
      this.pauseBtn = qs('[data-pause]', this);
      this.index = 0;
      this.playing = this.dataset.autoplay === 'true' && !prefersReducedMotion.matches;
      if (this.slides.length < 2) return;

      qs('[data-prev]', this)?.addEventListener('click', () => this.go(this.index - 1));
      qs('[data-next]', this)?.addEventListener('click', () => this.go(this.index + 1));
      this.dots.forEach((d) => d.addEventListener('click', () => this.go(Number(d.dataset.dot))));
      this.track.addEventListener('scroll', debounce(() => this.sync(), 60), { passive: true });
      this.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') this.go(this.index + (this.isRTL ? 1 : -1));
        if (e.key === 'ArrowRight') this.go(this.index + (this.isRTL ? -1 : 1));
      });
      if (this.pauseBtn) {
        if (!this.playing) this.setPauseUI(false);
        this.pauseBtn.addEventListener('click', () => { this.playing = !this.playing; this.setPauseUI(this.playing); this.playing ? this.start() : this.stop(); });
      }
      this.addEventListener('mouseenter', () => this.stop());
      this.addEventListener('mouseleave', () => { if (this.playing) this.start(); });
      this.addEventListener('focusin', () => this.stop());
      this.addEventListener('focusout', (e) => { if (!this.contains(e.relatedTarget) && this.playing) this.start(); });
      if (this.playing) this.start();

      document.addEventListener('shopify:block:select', (e) => {
        const i = this.slides.indexOf(e.target);
        if (i > -1) { this.stop(); this.go(i, true); }
      });
    }
    get isRTL() { return document.documentElement.dir === 'rtl'; }
    setPauseUI(playing) {
      qs('[data-icon-pause]', this.pauseBtn).hidden = !playing;
      qs('[data-icon-play]', this.pauseBtn).hidden = playing;
      this.pauseBtn.setAttribute('aria-label', playing ? this.pauseBtn.dataset.labelPause : this.pauseBtn.dataset.labelPlay);
    }
    go(i, instant) {
      this.index = (i + this.slides.length) % this.slides.length;
      const dir = this.isRTL ? -1 : 1;
      this.track.scrollTo({ left: dir * this.index * this.track.clientWidth, behavior: instant || prefersReducedMotion.matches ? 'auto' : 'smooth' });
      this.updateDots();
    }
    sync() {
      const w = this.track.clientWidth || 1;
      this.index = Math.round(Math.abs(this.track.scrollLeft) / w);
      this.updateDots();
    }
    updateDots() {
      this.dots.forEach((d, n) => d.setAttribute('aria-current', n === this.index ? 'true' : 'false'));
      this.slides.forEach((s, n) => s.setAttribute('aria-hidden', n === this.index ? 'false' : 'true'));
      this.slides.forEach((s, n) => qsa('a, button', s).forEach((el) => { el.tabIndex = n === this.index ? 0 : -1; }));
    }
    start() { this.stop(); this.timer = setInterval(() => this.go(this.index + 1), Number(this.dataset.speed) || 6000); }
    stop() { clearInterval(this.timer); }
  }
  customElements.define('slide-show', SlideShow);

  /* ------------------------------------------------------------------ */
  /* Product carousel                                                    */
  /* ------------------------------------------------------------------ */
  class SliderComponent extends HTMLElement {
    connectedCallback() {
      this.slider = qs('[data-slider]', this);
      this.prev = qs('[data-prev]', this);
      this.next = qs('[data-next]', this);
      this.progress = qs('[data-progress]', this);
      this.segments = qs('[data-segments]', this);
      if (!this.slider) return;
      const step = (dir) => {
        const item = this.slider.firstElementChild;
        const gap = parseFloat(getComputedStyle(this.slider).columnGap) || 0;
        const amount = item ? (item.getBoundingClientRect().width + gap) * Math.max(1, Math.floor(this.slider.clientWidth / (item.getBoundingClientRect().width + gap))) : this.slider.clientWidth;
        const rtl = document.documentElement.dir === 'rtl' ? -1 : 1;
        this.slider.scrollBy({ left: dir * amount * rtl, behavior: prefersReducedMotion.matches ? 'auto' : 'smooth' });
      };
      this.prev?.addEventListener('click', () => step(-1));
      this.next?.addEventListener('click', () => step(1));
      this.update = this.update.bind(this);
      // Centre-peek carousels open on the second card so both neighbours show, as on the reference layout.
      if (this.slider.classList.contains('slider--center') && !mqDesktop.matches && window.innerWidth < 750 && this.slider.children.length > 2) {
        const second = this.slider.children[1];
        const offset = second.offsetLeft - (this.slider.clientWidth - second.offsetWidth) / 2;
        this.slider.scrollTo({ left: document.documentElement.dir === 'rtl' ? -offset : offset, behavior: 'auto' });
      }
      this.slider.addEventListener('scroll', this.update, { passive: true });
      window.addEventListener('resize', debounce(this.update, 150));
      this.update();
    }
    update() {
      const s = this.slider;
      const max = s.scrollWidth - s.clientWidth;
      const pos = Math.abs(s.scrollLeft);
      if (this.prev) this.prev.disabled = pos <= 2;
      if (this.next) this.next.disabled = pos >= max - 2;
      if (this.progress) {
        const ratio = s.clientWidth / (s.scrollWidth || 1);
        const barW = this.progress.parentElement.clientWidth;
        this.progress.style.setProperty('--progress-w', `${Math.min(100, ratio * 100)}%`);
        this.progress.style.setProperty('--progress-x', `${max > 0 ? (pos / max) * (barW - barW * ratio) : 0}px`);
        this.progress.parentElement.hidden = max <= 2;
      }
      if (this.segments) {
        // One segment per snap position; the active one is drawn wider.
        const items = Array.from(s.children);
        const first = items[0];
        const itemW = first ? first.getBoundingClientRect().width : 1;
        const perView = Math.max(1, Math.round(s.clientWidth / (itemW || 1)));
        const count = max <= 2 ? 0 : Math.max(1, items.length - perView + 1);
        if (this.segments.childElementCount !== count) this.segments.innerHTML = '<span></span>'.repeat(count);
        const active = count ? Math.min(count - 1, Math.round((pos / (max || 1)) * (count - 1))) : 0;
        Array.from(this.segments.children).forEach((el, i) => el.classList.toggle('is-active', i === active));
        this.segments.hidden = count < 2;
      }
    }
  }
  customElements.define('slider-component', SliderComponent);

  class ShareButton extends HTMLElement {
    connectedCallback() {
      const btn = qs('button', this);
      if (!btn || this._bound) return;
      this._bound = true;
      btn.addEventListener('click', async () => {
        const url = this.dataset.url || window.location.href;
        const title = this.dataset.title || document.title;
        if (navigator.share) {
          try { await navigator.share({ title, url }); } catch (e) { /* cancelled */ }
          return;
        }
        try { await navigator.clipboard.writeText(url); announce(strings.linkCopied); this.classList.add('is-copied'); setTimeout(() => this.classList.remove('is-copied'), 1800); } catch (e) { window.prompt('', url); }
      });
    }
  }
  customElements.define('share-button', ShareButton);

  /* ------------------------------------------------------------------ */
  /* Tabs                                                                */
  /* ------------------------------------------------------------------ */
  class TabsComponent extends HTMLElement {
    connectedCallback() {
      this.tabs = qsa('[role="tab"]', this);
      this.tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => this.select(i));
        tab.addEventListener('keydown', (e) => {
          const dir = document.documentElement.dir === 'rtl' ? -1 : 1;
          if (e.key === 'ArrowRight') { e.preventDefault(); this.select((i + dir + this.tabs.length) % this.tabs.length, true); }
          if (e.key === 'ArrowLeft') { e.preventDefault(); this.select((i - dir + this.tabs.length) % this.tabs.length, true); }
        });
      });
      document.addEventListener('shopify:block:select', (e) => { const i = this.tabs.indexOf(e.target); if (i > -1) this.select(i); });
    }
    select(index, focus) {
      this.tabs.forEach((tab, i) => {
        const selected = i === index;
        tab.setAttribute('aria-selected', selected);
        tab.tabIndex = selected ? 0 : -1;
        const panel = document.getElementById(tab.getAttribute('aria-controls'));
        if (panel) panel.hidden = !selected;
        if (selected && focus) tab.focus();
      });
      qsa('slider-component', this).forEach((s) => s.update && s.update());
    }
  }
  customElements.define('tabs-component', TabsComponent);

  /* ------------------------------------------------------------------ */
  /* Quantity input                                                      */
  /* ------------------------------------------------------------------ */
  class QuantityInput extends HTMLElement {
    connectedCallback() {
      this.input = qs('input', this);
      this.addEventListener('click', (e) => {
        const btn = e.target.closest('button[name]');
        if (!btn) return;
        e.preventDefault();
        const step = Number(this.input.step) || 1;
        const min = Number(this.input.min) || 0;
        const max = this.input.max ? Number(this.input.max) : Infinity;
        const prev = Number(this.input.value) || 0;
        let next = btn.name === 'plus' ? prev + step : prev - step;
        next = Math.min(max, Math.max(min, next));
        if (next !== prev) {
          this.input.value = next;
          this.input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        this.updateButtons();
      });
      this.input.addEventListener('change', () => this.updateButtons());
      this.updateButtons();
    }
    updateButtons() {
      const v = Number(this.input.value);
      const minus = qs('button[name="minus"]', this);
      const plus = qs('button[name="plus"]', this);
      if (minus) minus.disabled = v <= (Number(this.input.min) || 0) && this.input.min !== '0';
      if (plus && this.input.max) plus.disabled = v >= Number(this.input.max);
    }
  }
  customElements.define('quantity-input', QuantityInput);

  /* ------------------------------------------------------------------ */
  /* Cart                                                                */
  /* ------------------------------------------------------------------ */
  const Cart = {
    sectionIds() {
      const ids = ['cart-drawer'];
      const page = qs('cart-page');
      if (page) ids.push(page.dataset.section);
      return ids;
    },
    async add(formData) {
      const body = {
        items: [{ id: Number(formData.get('id')), quantity: Number(formData.get('quantity') || 1) }],
        sections: this.sectionIds(),
        sections_url: window.location.pathname
      };
      const selling = formData.get('selling_plan');
      if (selling) body.items[0].selling_plan = Number(selling);
      for (const [key, value] of formData.entries()) {
        const m = key.match(/^properties\[(.+)\]$/);
        if (m && value) { body.items[0].properties = body.items[0].properties || {}; body.items[0].properties[m[1]] = value; }
      }
      const data = await fetchJSON(routes.cartAdd + '.js', { method: 'POST', body: JSON.stringify(body) });
      this.render(data.sections);
      document.dispatchEvent(new CustomEvent('cart:updated', { detail: data }));
      return data;
    },
    async change(key, quantity) {
      const data = await fetchJSON(routes.cartChange + '.js', {
        method: 'POST',
        body: JSON.stringify({ id: key, quantity, sections: this.sectionIds(), sections_url: window.location.pathname })
      });
      this.render(data.sections);
      this.setCount(data.item_count);
      document.dispatchEvent(new CustomEvent('cart:updated', { detail: data }));
      return data;
    },
    async note(note) {
      return fetchJSON(routes.cartUpdate + '.js', { method: 'POST', body: JSON.stringify({ note }) });
    },
    render(sections) {
      if (!sections) return;
      const drawerHTML = sections['cart-drawer'];
      if (drawerHTML) {
        const doc = parseHTML(drawerHTML);
        const countEl = qs('[data-cart-drawer-count]', doc);
        if (countEl) this.setCount(Number(countEl.dataset.count));
        const drawer = qs('cart-drawer');
        if (drawer) {
          const nextInner = qs('[data-cart-drawer-inner]', doc);
          const inner = qs('[data-cart-drawer-inner]', drawer);
          if (nextInner && inner) inner.innerHTML = nextInner.innerHTML;
        }
      }
      const page = qs('cart-page');
      if (page && sections[page.dataset.section]) {
        const doc = parseHTML(sections[page.dataset.section]);
        const next = qs('[data-cart-page-inner]', doc);
        const inner = qs('[data-cart-page-inner]', page);
        if (next && inner) inner.innerHTML = next.innerHTML;
      }
    },
    setCount(count) {
      if (Number.isNaN(count)) return;
      qsa('[data-cart-count]').forEach((el) => { el.textContent = count > 99 ? '99' : count; el.hidden = count === 0; });
      qsa('[data-cart-drawer-count]').forEach((el) => { el.textContent = `(${count})`; el.dataset.count = count; });
    }
  };
  theme.cart = Cart;

  /* Shared behaviour for cart lines (drawer + page) */
  const bindCartLines = (container) => {
    const update = async (line, quantity) => {
      const key = line.dataset.key;
      line.classList.add('is-loading');
      const err = qs('[data-line-error]', line);
      if (err) err.hidden = true;
      try {
        const before = qsa('[data-cart-item]', container).length;
        await Cart.change(key, quantity);
        announce(strings.cartUpdated);
        if (quantity === 0 && before === 1) {
          const focusEl = qs('[data-cart-drawer-inner] a, [data-cart-page-inner] a', container);
          if (focusEl) focusEl.focus();
        }
      } catch (e) {
        line.classList.remove('is-loading');
        if (err) { err.textContent = e.message || strings.cartError; err.hidden = false; }
        const input = qs('input[data-key]', line);
        if (input) input.value = input.defaultValue;
      }
    };
    container.addEventListener('change', (e) => {
      const input = e.target.closest('input[data-key]');
      if (input) {
        const line = input.closest('[data-cart-item]');
        clearTimeout(line._t);
        line._t = setTimeout(() => update(line, Math.max(0, Number(input.value) || 0)), 350);
      }
      const note = e.target.closest('[data-cart-note]');
      if (note) Cart.note(note.value).catch(() => {});
    });
    container.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-remove]');
      if (btn) { e.preventDefault(); update(btn.closest('[data-cart-item]'), 0); }
    });
  };

  class CartDrawer extends Overlay {
    connectedCallback() {
      super.connectedCallback();
      if (this._bound) return;
      this._bound = true;
      bindCartLines(this);
      document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-cart-open]');
        if (trigger && theme.cartType === 'drawer') { e.preventDefault(); this.open(trigger); }
      });
    }
    focusTarget() { return qs('[data-close]', this.panel); }
  }
  customElements.define('cart-drawer', CartDrawer);

  class CartPage extends HTMLElement {
    connectedCallback() { if (!this._bound) { this._bound = true; bindCartLines(this); } }
  }
  customElements.define('cart-page', CartPage);

  /* ------------------------------------------------------------------ */
  /* Product form (add to cart)                                          */
  /* ------------------------------------------------------------------ */
  class ProductForm extends HTMLElement {
    connectedCallback() {
      this.form = qs('form', this);
      if (!this.form || this._bound) return;
      this._bound = true;
      this.form.addEventListener('submit', (e) => this.onSubmit(e));
    }
    async onSubmit(e) {
      e.preventDefault();
      const btn = qs('[type="submit"][name="add"]', this.form);
      if (!btn || btn.disabled || btn.classList.contains('is-loading')) return;
      const error = qs('[data-form-error]', this);
      if (error) error.hidden = true;
      btn.classList.add('is-loading');
      btn.setAttribute('aria-disabled', 'true');
      try {
        await Cart.add(new FormData(this.form));
        announce(strings.added);
        const quickView = this.closest('quick-view-modal');
        if (quickView) quickView.close();
        if (theme.cartType === 'drawer' && qs('cart-drawer')) {
          qs('cart-drawer').open(btn);
        } else {
          window.location.href = routes.cart;
        }
      } catch (err) {
        if (error) { error.textContent = err.message || strings.cartError; error.hidden = false; }
        else announce(err.message || strings.cartError);
      } finally {
        btn.classList.remove('is-loading');
        btn.removeAttribute('aria-disabled');
      }
    }
  }
  customElements.define('product-form', ProductForm);

  /* ------------------------------------------------------------------ */
  /* Variant selection — updates the real variant id, price, media, URL  */
  /* ------------------------------------------------------------------ */
  class VariantPicker extends HTMLElement {
    connectedCallback() {
      const data = qs('script[data-variants]', this);
      this.variants = data ? JSON.parse(data.textContent) : [];
      this.addEventListener('change', (e) => this.onChange(e));
      this.updateAvailability(this.selectedOptions());
    }
    selectedOptions() {
      const groups = new Map();
      qsa('[data-option-index]', this).forEach((el) => {
        if (el.tagName === 'SELECT') groups.set(Number(el.dataset.optionIndex), el.value);
        else if (el.tagName === 'INPUT' && el.checked) groups.set(Number(el.dataset.optionIndex), el.value);
      });
      return Array.from(groups.keys()).sort((a, b) => a - b).map((k) => groups.get(k));
    }
    onChange(e) {
      let options = this.selectedOptions();
      let variant = this.findVariant(options);
      /* If the combination does not exist, keep the option the shopper just picked
         and move the others to the closest existing (preferably available) variant. */
      if (!variant && e && e.target && e.target.dataset.optionIndex !== undefined) {
        const changed = Number(e.target.dataset.optionIndex);
        const pool = this.variants.filter((v) => v.options[changed] === options[changed]);
        const score = (v) => v.options.reduce((n, o, i) => n + (o === options[i] ? 1 : 0), 0) + (v.available ? 0.5 : 0);
        const best = pool.sort((x, y) => score(y) - score(x))[0];
        if (best) { this.setOptions(best.options); options = best.options.slice(); variant = best; }
      }
      qsa('fieldset.option-group', this).forEach((fs) => {
        const idx = Number(fs.dataset.optionIndex);
        const label = qs('[data-selected-value]', fs);
        if (label) label.textContent = options[idx] || '';
      });
      this.updateAvailability(options);
      this.dispatchEvent(new CustomEvent('variant:change', { bubbles: true, detail: { variant } }));
    }
    findVariant(options) {
      return this.variants.find((v) => v.options.every((o, i) => o === options[i])) || null;
    }
    setOptions(values) {
      values.forEach((value, idx) => {
        const select = qs(`select[data-option-index="${idx}"]`, this);
        if (select) { select.value = value; return; }
        qsa(`input[data-option-index="${idx}"]`, this).forEach((input) => { input.checked = input.value === value; });
      });
    }
    /* Availability is evaluated against the options chosen before each option
       (option 1 alone, option 2 given option 1, ...), so shoppers can always
       reach every existing combination. */
    updateAvailability(selected) {
      qsa('input[data-option-index], select[data-option-index] option', this).forEach((el) => {
        const select = el.tagName === 'OPTION' ? el.parentElement : null;
        const idx = Number(select ? select.dataset.optionIndex : el.dataset.optionIndex);
        const value = el.value;
        const matching = this.variants.filter((v) => v.options[idx] === value && v.options.every((o, i) => i >= idx || o === selected[i]));
        const available = matching.some((v) => v.available);
        if (el.tagName === 'OPTION') {
          const base = el.dataset.label || el.textContent.trim();
          el.dataset.label = base;
          el.textContent = available ? base : `${base} - ${matching.length ? strings.soldOut : strings.unavailable}`;
        } else {
          el.classList.toggle('is-unavailable', !available);
          const sr = el.nextElementSibling && qs('[data-unavailable-label]', el.nextElementSibling);
          if (sr) sr.hidden = available;
        }
      });
    }
  }
  customElements.define('variant-picker', VariantPicker);

  class ProductInfo extends HTMLElement {
    connectedCallback() {
      if (this._bound) return;
      this._bound = true;
      this.sectionId = this.dataset.section;
      const inv = qs('script[data-inventory]', this);
      try { this.inventory = inv ? JSON.parse(inv.textContent) : {}; } catch (e) { this.inventory = {}; }
      this.lowStock = Number(this.dataset.lowStock) || 0;
      this.addEventListener('variant:change', (e) => this.onVariantChange(e.detail.variant));
      if (this.dataset.updateUrl === 'true' && this.dataset.handle) RecentlyViewed.track(this.dataset.handle);
    }
    onVariantChange(variant) {
      const idInput = qs('input[name="id"][data-variant-id]', this);
      const addBtn = qs('[data-add-button]', this);
      const addLabel = qs('[data-add-label]', this);
      const dynamic = qs('[data-dynamic-checkout]', this);
      const installmentInputs = qsa('form.installments input[name="id"]', this);

      if (!variant) {
        if (addBtn) addBtn.disabled = true;
        if (addLabel) addLabel.textContent = strings.unavailable;
        if (dynamic) dynamic.hidden = true;
        this.setAvailability(null);
        return;
      }

      if (idInput) { idInput.value = variant.id; idInput.disabled = false; idInput.dispatchEvent(new Event('change', { bubbles: true })); }
      installmentInputs.forEach((i) => { i.value = variant.id; i.dispatchEvent(new Event('change', { bubbles: true })); });
      if (addBtn) addBtn.disabled = !variant.available;
      if (addLabel) addLabel.textContent = variant.available ? strings.addToCart : strings.soldOut;
      if (dynamic) dynamic.hidden = !variant.available;

      this.renderPrice(variant);
      const sku = qs('[data-sku]', this);
      if (sku) { sku.textContent = variant.sku || ''; sku.closest('[data-sku-wrapper]').hidden = !variant.sku; }
      this.setAvailability(variant);

      if (variant.featured_media) {
        const gallery = qs('product-gallery', this);
        if (gallery) gallery.goToMedia(variant.featured_media.id);
      }

      if (this.dataset.updateUrl === 'true') {
        const url = new URL(window.location.href);
        url.searchParams.set('variant', variant.id);
        window.history.replaceState({}, '', url.toString());
      }
    }
    renderPrice(variant) {
      const wrap = qs('[data-price-wrapper]', this);
      if (!wrap) return;
      const onSale = variant.compare_at_price && variant.compare_at_price > variant.price;
      const showBadge = wrap.dataset.showBadge === 'true';
      let html = `<div class="price price--large${onSale ? ' price--on-sale' : ''}" data-price>`;
      html += `<span class="price__current">${formatMoney(variant.price)}</span>`;
      if (onSale) {
        html += `<s class="price__compare">${formatMoney(variant.compare_at_price)}</s>`;
        if (showBadge) {
          const pct = Math.round(((variant.compare_at_price - variant.price) * 100) / variant.compare_at_price);
          html += `<span class="price__badge">${(strings.saleOff || '-__p__%').replace('__p__', pct)}</span>`;
        }
      }
      if (variant.unit_price && variant.unit_price_measurement) {
        const m = variant.unit_price_measurement;
        html += `<span class="price__unit">${formatMoney(variant.unit_price)}/${m.reference_value !== 1 ? m.reference_value : ''}${m.reference_unit}</span>`;
      }
      html += '</div>';
      wrap.innerHTML = html;
    }
    setAvailability(variant) {
      const el = qs('[data-availability]', this);
      if (!el) return;
      el.classList.remove('is-low', 'is-out');
      if (!variant) { el.textContent = strings.unavailable; el.classList.add('is-out'); return; }
      if (!variant.available) { el.textContent = strings.soldOut; el.classList.add('is-out'); return; }
      const qty = this.inventory[variant.id];
      if (qty !== null && qty !== undefined && this.lowStock > 0 && qty > 0 && qty <= this.lowStock) {
        el.textContent = (el.dataset.lowTemplate || (window.theme.strings.lowStock || 'Only __n__ left')).replace('__n__', qty);
        el.classList.add('is-low');
      } else {
        el.textContent = el.dataset.inStock || window.theme.strings.inStock || '';
      }
    }
  }
  customElements.define('product-info', ProductInfo);

  /* ------------------------------------------------------------------ */
  /* Product gallery + lightbox                                          */
  /* ------------------------------------------------------------------ */
  class ProductGallery extends HTMLElement {
    connectedCallback() {
      if (this._bound) return;
      this._bound = true;
      this.track = qs('[data-gallery-track]', this);
      this.items = qsa('.gallery__item', this);
      this.thumbs = qsa('[data-thumb]', this);
      this.dots = qsa('[data-dot]', this);
      this.counter = qs('[data-current]', this);
      this.index = 0;
      this.track.addEventListener('scroll', debounce(() => this.sync(), 60), { passive: true });
      qs('[data-prev]', this)?.addEventListener('click', () => this.go(this.index - 1));
      qs('[data-next]', this)?.addEventListener('click', () => this.go(this.index + 1));
      this.thumbs.forEach((t) => t.addEventListener('click', () => this.goToMedia(t.dataset.thumb)));
      this.dots.forEach((d) => d.addEventListener('click', () => this.go(Number(d.dataset.dot))));
      this.addEventListener('click', (e) => {
        const play = e.target.closest('[data-media-play]');
        if (play) { this.loadDeferred(play.closest('[data-deferred-media]')); return; }
        const zoom = e.target.closest('[data-zoom-trigger]');
        if (zoom && this.dataset.zoom === 'true') this.openLightbox(zoom.closest('.gallery__item'));
      });
      this.addEventListener('keydown', (e) => {
        const zoom = e.target.closest('[data-zoom-trigger]');
        if (zoom && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); this.openLightbox(zoom.closest('.gallery__item')); }
      });
      const selected = this.items.findIndex((i) => i.hasAttribute('data-selected'));
      if (selected > 0) this.go(selected, true);
    }
    get stacked() { return this.classList.contains('gallery--stacked') && mqDesktop.matches; }
    goToMedia(id) {
      const i = this.items.findIndex((item) => item.dataset.mediaId === String(id));
      if (i > -1) this.go(i);
    }
    go(i, instant) {
      if (!this.items.length) return;
      this.index = (i + this.items.length) % this.items.length;
      const item = this.items[this.index];
      if (this.stacked) {
        if (!instant) item.scrollIntoView({ behavior: prefersReducedMotion.matches ? 'auto' : 'smooth', block: 'start' });
      } else {
        const dir = document.documentElement.dir === 'rtl' ? -1 : 1;
        this.track.scrollTo({ left: dir * this.index * this.track.clientWidth, behavior: instant || prefersReducedMotion.matches ? 'auto' : 'smooth' });
      }
      this.updateUI();
    }
    sync() {
      if (this.stacked) return;
      const w = this.track.clientWidth || 1;
      this.index = Math.round(Math.abs(this.track.scrollLeft) / w);
      this.updateUI();
    }
    updateUI() {
      this.thumbs.forEach((t, n) => t.setAttribute('aria-current', n === this.index ? 'true' : 'false'));
      const activeThumb = this.thumbs[this.index];
      if (activeThumb && activeThumb.parentElement.scrollHeight > activeThumb.parentElement.clientHeight) {
        activeThumb.parentElement.scrollTo({ top: activeThumb.offsetTop - activeThumb.parentElement.offsetTop - 20, behavior: 'smooth' });
      }
      this.dots.forEach((d, n) => d.setAttribute('aria-current', n === this.index ? 'true' : 'false'));
      if (this.counter) this.counter.textContent = this.index + 1;
      this.items.forEach((item, n) => { if (n !== this.index) this.pauseMedia(item); });
    }
    loadDeferred(wrapper) {
      if (!wrapper || wrapper.dataset.loaded) return;
      const tpl = qs('template', wrapper);
      if (!tpl) return;
      wrapper.dataset.loaded = 'true';
      const content = tpl.content.firstElementChild.cloneNode(true);
      qs('[data-media-play]', wrapper).remove();
      wrapper.appendChild(content);
      if (content.tagName === 'VIDEO') content.play().catch(() => {});
      if (content.tagName === 'MODEL-VIEWER' || content.querySelector) {
        if (!window.Shopify || !window.Shopify.loadFeatures || content.tagName !== 'MODEL-VIEWER') return;
        window.Shopify.loadFeatures([{ name: 'model-viewer-ui', version: '1.0' }]);
      }
    }
    pauseMedia(item) {
      qsa('video', item).forEach((v) => v.pause());
      qsa('iframe', item).forEach((f) => {
        if (/youtube/.test(f.src)) f.contentWindow?.postMessage('{"event":"command","func":"pauseVideo","args":""}', '*');
        if (/vimeo/.test(f.src)) f.contentWindow?.postMessage('{"method":"pause"}', '*');
      });
    }
    openLightbox(startItem) {
      const images = this.items.filter((i) => qs('[data-zoom-trigger] img', i));
      if (!images.length) return;
      const start = Math.max(0, images.indexOf(startItem));
      const box = document.createElement('div');
      box.className = 'lightbox';
      box.setAttribute('role', 'dialog');
      box.setAttribute('aria-modal', 'true');
      box.setAttribute('aria-label', strings.zoom || 'Zoom');
      box.tabIndex = -1;
      box.innerHTML = `
        <button type="button" class="icon-button lightbox__close" data-lb-close aria-label="Close"><svg class="icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M5 5l14 14M19 5 5 19"/></svg></button>
        <div class="lightbox__track"></div>
        ${images.length > 1 ? `<button type="button" class="icon-button lightbox__nav lightbox__nav--prev" data-lb-prev aria-label="Previous"><svg class="icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></button>
        <button type="button" class="icon-button lightbox__nav lightbox__nav--next" data-lb-next aria-label="Next"><svg class="icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>` : ''}
        <p class="lightbox__count" aria-live="polite"></p>`;
      const track = qs('.lightbox__track', box);
      images.forEach((item) => {
        const img = qs('img', item);
        const slide = document.createElement('div');
        slide.className = 'lightbox__slide';
        const big = document.createElement('img');
        const src = img.currentSrc || img.src;
        big.src = src.replace(/([?&])width=\d+/, '$1width=2400');
        big.alt = img.alt;
        big.loading = 'lazy';
        big.addEventListener('click', (ev) => {
          slide.classList.toggle('is-zoomed');
          if (slide.classList.contains('is-zoomed')) {
            const r = big.getBoundingClientRect();
            requestAnimationFrame(() => {
              slide.scrollLeft = ((ev.clientX - r.left) / r.width) * slide.scrollWidth - slide.clientWidth / 2;
              slide.scrollTop = ((ev.clientY - r.top) / r.height) * slide.scrollHeight - slide.clientHeight / 2;
            });
          }
        });
        slide.appendChild(big);
        track.appendChild(slide);
      });
      document.body.appendChild(box);
      document.body.classList.add('overflow-hidden');
      const slides = qsa('.lightbox__slide', box);
      const count = qs('.lightbox__count', box);
      let current = start;
      const show = (n, instant) => {
        current = (n + slides.length) % slides.length;
        track.scrollTo({ left: slides[current].offsetLeft, behavior: instant ? 'auto' : 'smooth' });
        count.textContent = `${current + 1} / ${slides.length}`;
      };
      track.addEventListener('scroll', debounce(() => { current = Math.round(Math.abs(track.scrollLeft) / (track.clientWidth || 1)); count.textContent = `${current + 1} / ${slides.length}`; }, 80));
      const opener = document.activeElement;
      const close = () => { box.remove(); releaseFocus(); if (!qs('.drawer.is-open, .modal:not([hidden])')) document.body.classList.remove('overflow-hidden'); if (opener) opener.focus(); };
      box.addEventListener('click', (e) => {
        if (e.target.closest('[data-lb-close]')) close();
        if (e.target.closest('[data-lb-prev]')) show(current - 1);
        if (e.target.closest('[data-lb-next]')) show(current + 1);
      });
      box.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') close();
        if (e.key === 'ArrowLeft') show(current - 1);
        if (e.key === 'ArrowRight') show(current + 1);
      });
      requestAnimationFrame(() => show(start, true));
      trapFocus(box, qs('[data-lb-close]', box));
    }
  }
  customElements.define('product-gallery', ProductGallery);

  /* ------------------------------------------------------------------ */
  /* Generic modal (size chart) and quick view                           */
  /* ------------------------------------------------------------------ */
  class ModalDialog extends Overlay {
    get isModal() { return true; }
    open(opener) { this.hidden = false; super.open(opener); }
  }
  customElements.define('modal-dialog', ModalDialog);

  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-modal-open]');
    if (!trigger) return;
    const modal = document.getElementById(trigger.dataset.modalOpen);
    if (modal && modal.open) { e.preventDefault(); modal.open(trigger); }
  });

  class QuickViewModal extends Overlay {
    get isModal() { return true; }
    connectedCallback() {
      super.connectedCallback();
      if (this._qv) return;
      this._qv = true;
      this.content = qs('[data-content]', this);
      document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-quick-view]');
        if (!trigger) return;
        e.preventDefault();
        this.load(trigger.dataset.quickView, trigger);
      });
    }
    async load(url, opener) {
      this.content.innerHTML = `<div class="quick-view__loading"><span class="spinner" role="status" aria-label="${strings.loading || 'Loading'}"></span></div>`;
      this.hidden = false;
      super.open(opener);
      try {
        const u = new URL(url, window.location.origin);
        u.searchParams.set('section_id', 'quick-view');
        const res = await fetch(u.toString());
        if (!res.ok) throw new Error(res.status);
        const doc = parseHTML(await res.text());
        const section = qs('#shopify-section-quick-view', doc) || doc.body;
        this.content.innerHTML = section.innerHTML;
        trapFocus(this.panel, qs('.product__title', this.content) ? this.panel : null);
      } catch (err) {
        window.location.href = url;
      }
    }
    close() { super.close(); setTimeout(() => { if (this.hidden) this.content.innerHTML = ''; }, 300); }
  }
  customElements.define('quick-view-modal', QuickViewModal);

  /* ------------------------------------------------------------------ */
  /* Collection & search filtering                                       */
  /* ------------------------------------------------------------------ */
  class FacetFilters extends HTMLElement {
    connectedCallback() {
      if (this._bound) return;
      this._bound = true;
      this.sectionId = this.dataset.section;
      this.form = document.getElementById(this.dataset.form);
      this.drawer = qs('[data-facets-drawer]', this);
      this.cache = new Map();

      if (this.drawer) {
        this.drawer.panel = qs('[role="dialog"]', this.drawer);
        this.drawer.addEventListener('click', (e) => { if (e.target.closest('[data-close]')) { e.preventDefault(); this.closeDrawer(); } });
        this.drawer.addEventListener('keydown', (e) => { if (e.key === 'Escape') this.closeDrawer(); });
      }
      this.addEventListener('click', (e) => {
        const open = e.target.closest('[data-filter-open]');
        if (open) { e.preventDefault(); this.openDrawer(open); return; }
        const link = e.target.closest('[data-facet-link]');
        if (link && link.href) { e.preventDefault(); this.render(new URL(link.href).search.slice(1)); return; }
        const more = e.target.closest('[data-load-more-button]');
        if (more) { e.preventDefault(); this.loadMore(more); return; }
        const density = e.target.closest('[data-density]');
        if (density) this.setDensity(density.dataset.density);
      });
      const onChange = debounce(() => this.render(this.params()), 450);
      if (this.form) {
        this.form.addEventListener('change', onChange);
        this.form.addEventListener('input', (e) => { if (e.target.type === 'number') onChange(); });
        this.form.addEventListener('submit', (e) => { e.preventDefault(); this.render(this.params()); });
      }
      qsa('[data-sort]', this).forEach((s) => s.addEventListener('change', () => this.render(this.params())));
      window.addEventListener('popstate', (e) => { if (e.state && e.state.facets !== undefined) this.render(e.state.facets, false); });
      const saved = localStorage.getItem('noor:density');
      if (saved && qs(`[data-density="${saved}"]`, this)) this.setDensity(saved, false);
    }
    params() {
      const data = new FormData(this.form);
      qsa('[data-sort]', this).forEach((s) => data.set('sort_by', s.value));
      const out = new URLSearchParams();
      for (const [k, v] of data.entries()) if (v !== '') out.append(k, v);
      return out.toString();
    }
    openDrawer(opener) {
      if (!this.drawer) return;
      this.opener = opener;
      this.drawer.setAttribute('aria-hidden', 'false');
      this.drawer.classList.add('is-open');
      document.body.classList.add('overflow-hidden');
      opener.setAttribute('aria-expanded', 'true');
      trapFocus(this.drawer.panel, qs('[data-close]', this.drawer.panel));
    }
    closeDrawer() {
      if (!this.drawer || !this.drawer.classList.contains('is-open')) return;
      this.drawer.classList.remove('is-open');
      this.drawer.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('overflow-hidden');
      releaseFocus();
      if (this.opener) { this.opener.setAttribute('aria-expanded', 'false'); this.opener.focus(); }
    }
    async render(search, push = true) {
      const results = qs('[data-results]', this);
      const base = this.dataset.url;
      const url = `${base}${base.includes('?') ? '&' : '?'}${search}${search ? '&' : ''}section_id=${this.sectionId}`;
      results.classList.add('is-loading');
      results.setAttribute('aria-busy', 'true');
      try {
        let html = this.cache.get(url);
        if (!html) {
          const res = await fetch(url);
          if (!res.ok) throw new Error(res.status);
          html = await res.text();
          this.cache.set(url, html);
        }
        const doc = parseHTML(html);
        const nextResults = qs('[data-results]', doc);
        if (nextResults) results.innerHTML = nextResults.innerHTML;
        const nextFacets = qs('[data-facets-content]', doc);
        const facets = qs('[data-facets-content]', this);
        if (nextFacets && facets) {
          const openState = new Map(qsa('details[data-facet]', facets).map((d) => [d.dataset.facet, d.open]));
          const focusedId = document.activeElement && facets.contains(document.activeElement) ? document.activeElement.id : null;
          facets.innerHTML = nextFacets.innerHTML;
          qsa('details[data-facet]', facets).forEach((d) => { if (openState.has(d.dataset.facet)) d.open = openState.get(d.dataset.facet); });
          if (focusedId && document.getElementById(focusedId)) document.getElementById(focusedId).focus();
        }
        const nextCount = qs('[data-product-count]', doc);
        const count = qs('[data-product-count]', this);
        if (nextCount && count) { count.textContent = nextCount.textContent; announce(nextCount.textContent); }
        const density = localStorage.getItem('noor:density');
        if (density && qs(`[data-density="${density}"]`, this)) this.setDensity(density, false);
        if (push) {
          const pageUrl = `${window.location.pathname}${search ? `?${search}` : ''}`;
          window.history.pushState({ facets: search }, '', pageUrl);
        }
        Reveal.scan(results);
      } catch (e) {
        window.location.search = search;
      } finally {
        results.classList.remove('is-loading');
        results.removeAttribute('aria-busy');
      }
    }
    async loadMore(btn) {
      btn.classList.add('is-loading');
      try {
        const u = new URL(btn.href);
        u.searchParams.set('section_id', this.sectionId);
        const res = await fetch(u.toString());
        const doc = parseHTML(await res.text());
        const nextGrid = qs('[data-product-grid]', doc);
        const grid = qs('[data-product-grid]', this);
        const firstNew = nextGrid && nextGrid.firstElementChild;
        if (nextGrid && grid) Array.from(nextGrid.children).forEach((li) => grid.appendChild(li));
        const nextMore = qs('[data-load-more]', doc);
        const more = qs('[data-load-more]', this);
        if (more) {
          if (nextMore) more.innerHTML = nextMore.innerHTML;
          else more.remove();
        }
        if (firstNew) { const link = qs('a', firstNew); if (link) link.focus({ preventScroll: true }); }
        Reveal.scan(grid);
      } catch (e) {
        window.location.href = btn.href;
      }
    }
    setDensity(mode, save = true) {
      const grid = qs('[data-product-grid]', this);
      if (grid) grid.dataset.density = mode;
      qsa('[data-density]', this).forEach((b) => b.setAttribute('aria-pressed', b.dataset.density === mode ? 'true' : 'false'));
      if (save) localStorage.setItem('noor:density', mode);
    }
  }
  customElements.define('facet-filters', FacetFilters);

  /* ------------------------------------------------------------------ */
  /* Product recommendations (Shopify Recommendations API)               */
  /* ------------------------------------------------------------------ */
  class ProductRecommendations extends HTMLElement {
    connectedCallback() {
      if (this.children.length) return;
      const load = async () => {
        try {
          const res = await fetch(this.dataset.url);
          const doc = parseHTML(await res.text());
          const next = qs('product-recommendations', doc);
          if (next && next.innerHTML.trim()) { this.innerHTML = next.innerHTML; Reveal.scan(this); }
          else this.closest('.section')?.classList.add('hide-desktop', 'hide-mobile');
        } catch (e) { /* recommendations are optional */ }
      };
      if (!('IntersectionObserver' in window)) { load(); return; }
      const io = new IntersectionObserver((entries) => { if (entries[0].isIntersecting) { io.disconnect(); load(); } }, { rootMargin: '0px 0px 400px 0px' });
      // Observe the section wrapper: the empty element itself is display:none and never intersects.
      io.observe(this.closest('.section') || this.parentElement || this);
    }
  }
  customElements.define('product-recommendations', ProductRecommendations);

  /* ------------------------------------------------------------------ */
  /* Recently viewed                                                     */
  /* ------------------------------------------------------------------ */

  class RecentlyViewedEl extends HTMLElement {
    async connectedCallback() {
      if (this._loaded) return;
      this._loaded = true;
      const limit = Number(this.dataset.limit) || 8;
      const handles = RecentlyViewed.get().filter((h) => h && h !== this.dataset.exclude).slice(0, limit);
      if (!handles.length) return;
      const list = qs('[data-items]', this);
      const cards = await Promise.all(handles.map(fetchCard));
      const valid = cards.filter(Boolean);
      if (!valid.length) return;
      list.innerHTML = valid.map((c) => `<li>${c}</li>`).join('');
      Wishlist.sync(list);
      this.hidden = false;
      qs('slider-component', this)?.update?.();
    }
  }
  customElements.define('recently-viewed', RecentlyViewedEl);

  class WishlistItems extends HTMLElement {
    connectedCallback() {
      if (this._init) return;
      this._init = true;
      this.cache = new Map();
      this.list = qs('[data-items]', this);
      this.empty = qs('[data-empty]', this);
      this.render = this.render.bind(this);
      document.addEventListener('wishlist:change', () => { if (!this.hasAttribute('data-lazy') || this._rendered) this.render(); });
      if (!this.hasAttribute('data-lazy')) this.render();
    }
    async render() {
      this._rendered = true;
      const handles = Wishlist.get();
      const token = (this._token = Symbol('render'));
      this.setAttribute('aria-busy', 'true');
      const cards = await Promise.all(handles.map(async (h) => {
        if (!this.cache.has(h)) this.cache.set(h, await fetchCard(h));
        return this.cache.get(h);
      }));
      if (token !== this._token) return;
      const valid = cards.filter(Boolean);
      this.list.innerHTML = valid.map((c) => `<li>${c}</li>`).join('');
      this.empty.hidden = valid.length > 0;
      this.removeAttribute('aria-busy');
      Wishlist.sync(this.list);
    }
  }
  customElements.define('wishlist-items', WishlistItems);

  class WishlistDrawer extends Overlay {
    connectedCallback() {
      super.connectedCallback();
      if (this._bound) return;
      this._bound = true;
      document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-wishlist-open]');
        if (!trigger) return;
        e.preventDefault();
        this.open(trigger);
      });
    }
    open(opener) {
      super.open(opener);
      const items = qs('wishlist-items', this);
      if (items && !items._rendered) items.render();
    }
    focusTarget() { return qs('[data-close]', this.panel); }
  }
  customElements.define('wishlist-drawer', WishlistDrawer);

  /* ------------------------------------------------------------------ */
  /* Reveal on scroll                                                    */
  /* ------------------------------------------------------------------ */

  /* ------------------------------------------------------------------ */
  /* Misc page behaviours                                                */
  /* ------------------------------------------------------------------ */
  const initFooterAccordions = () => {
    const sync = () => qsa('[data-footer-accordion]').forEach((d) => { d.open = window.innerWidth >= 750; });
    sync();
    window.matchMedia('(min-width: 750px)').addEventListener('change', sync);
  };

  const initLocalization = () => {
    document.addEventListener('change', (e) => {
      const select = e.target.closest('[data-localization-select]');
      if (select) select.form.submit();
    });
  };

  /* Card swatches swap the card image to the variant image */
  const initSwatches = () => {
    const swap = (btn) => {
      const img = btn.closest('.card')?.querySelector('.card__image--primary');
      const src = btn.dataset.swatchImage;
      if (!img || !src) return;
      img.removeAttribute('srcset');
      img.src = src;
    };
    document.addEventListener('mouseover', (e) => { const b = e.target.closest('[data-swatch-image]'); if (b) swap(b); });
    document.addEventListener('click', (e) => { const b = e.target.closest('[data-swatch-image]'); if (b) { e.preventDefault(); swap(b); } });
  };

  const initCustomerForms = () => {
    qsa('select[data-default]').forEach((s) => { if (s.dataset.default) s.value = s.dataset.default; });
    const recover = document.getElementById('RecoverPassword');
    const login = document.getElementById('CustomerLogin');
    if (recover && login) {
      const toggle = (showRecover) => { recover.hidden = !showRecover; login.hidden = showRecover; };
      if (window.location.hash === '#recover' || qs('#RecoverPassword .form-message--error')) toggle(true);
      document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-toggle-recover]');
        if (link) { e.preventDefault(); toggle(link.getAttribute('href') === '#recover'); }
      });
    }
  };

  const init = () => {
    Reveal.init();
    initFooterAccordions();
    initLocalization();
    initSwatches();
    initCustomerForms();
    Wishlist.sync();
    // Cards arrive via AJAX (filters, load more, recommendations, quick view): keep heart states in step.
    const syncSoon = debounce(() => Wishlist.sync(), 60);
    new MutationObserver((records) => {
      if (records.some((r) => Array.from(r.addedNodes).some((n) => n.nodeType === 1 && (n.matches('[data-wishlist-toggle]') || n.querySelector('[data-wishlist-toggle]'))))) syncSoon();
    }).observe(document.body, { childList: true, subtree: true });
    document.addEventListener('shopify:section:load', (e) => Reveal.scan(e.target));
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
