/* Pocket PC admin panel. Dependency-free; all text is inserted via textContent (no innerHTML with data). */
'use strict';

const API = (window.POCKETPC_API_BASE || '') + '/api/v1';
const state = { access: null, refresh: sessionStorage.getItem('ppc_admin_refresh'), me: null };

// ------------------------------------------------------------------ DOM helpers
function h(tag, attrs, ...children) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === undefined || v === null || v === false) continue;
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'class') el.className = v;
    else if (k === 'value') el.value = v;
    else if (k === 'checked') el.checked = !!v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of children.flat()) {
    if (c === null || c === undefined || c === false) continue;
    el.append(c instanceof Node ? c : document.createTextNode(String(c)));
  }
  return el;
}
const fmtDate = (s) => (s ? new Date(s).toLocaleString() : '—');
const chip = (text, kind) => h('span', { class: 'chip ' + (kind || '') }, text);
const stateKind = (s) => ({ active: 'ok', running: 'ok', connected: 'ok', ready: 'ok', open: 'warn',
  suspended: 'bad', failed: 'bad', stopped: '', closed: '' }[s] || 'warn');

// ------------------------------------------------------------------ API client with refresh rotation
class ApiError extends Error {
  constructor(status, code, message) { super(message); this.status = status; this.code = code; }
}

async function refreshTokens() {
  if (!state.refresh) return false;
  const r = await fetch(API + '/auth/refresh', { method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ refresh_token: state.refresh }) });
  if (!r.ok) { logoutLocal(); return false; }
  const t = await r.json();
  setTokens(t.access_token, t.refresh_token);
  return true;
}
let refreshing = null;

async function api(method, path, body, retried) {
  const headers = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (state.access) headers.Authorization = 'Bearer ' + state.access;
  let r;
  try {
    r = await fetch(API + path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
  } catch (e) {
    throw new ApiError(0, 'network', 'Cannot reach the API');
  }
  if (r.status === 401 && !retried && state.refresh) {
    refreshing = refreshing || refreshTokens().finally(() => { refreshing = null; });
    if (await refreshing) return api(method, path, body, true);
  }
  const data = r.status === 204 ? null : await r.json().catch(() => null);
  if (!r.ok) {
    const e = (data && data.error) || {};
    const detail = e.details && e.details[0] ? ` (${e.details[0].field}: ${e.details[0].message})` : '';
    if (r.status === 401) logoutLocal();
    throw new ApiError(r.status, e.code || 'http_' + r.status, (e.message || 'Request failed') + detail);
  }
  return data;
}

function setTokens(access, refresh) {
  state.access = access;
  state.refresh = refresh;
  sessionStorage.setItem('ppc_admin_refresh', refresh);
}
function logoutLocal() {
  state.access = null; state.refresh = null; state.me = null;
  sessionStorage.removeItem('ppc_admin_refresh');
  render();
}

// ------------------------------------------------------------------ shell & routing
const ROUTES = [
  ['dashboard', 'Dashboard', viewDashboard, ['support', 'finance']],
  ['users', 'Users', viewUsers, ['support']],
  ['pcs', 'Cloud PCs', viewInstances, ['support']],
  ['sessions', 'Sessions', viewSessions, ['support']],
  ['plans', 'Plans', viewPlans, ['support', 'finance']],
  ['reports', 'Usage & cost', viewReports, ['support', 'finance']],
  ['costs', 'Cloud spend', viewCosts, ['support', 'finance']],
  ['payments', 'Payments', viewPayments, ['support', 'finance']],
  ['support', 'Support', viewSupport, ['support']],
  ['settings', 'Settings', viewSettings, ['support']],
  ['credentials', 'Cloud provider', viewCredentials, ['admin']],
  ['audit', 'Audit log', viewAudit, ['admin']],
];
const RANK = { support: 1, finance: 1, admin: 2, superadmin: 3 };
function allowed(roles) {
  const r = state.me && state.me.admin_role;
  if (!r) return false;
  return roles.includes(r) || RANK[r] > Math.max(...roles.map((x) => RANK[x]));
}

function currentRoute() {
  const name = location.hash.replace(/^#\/?/, '').split('?')[0] || 'dashboard';
  return ROUTES.find((r) => r[0] === name) || ROUTES[0];
}

async function render() {
  const root = document.getElementById('app');
  root.replaceChildren();
  if (!state.me) {
    if (state.refresh && !state.access && await refreshTokens()) {
      try { state.me = await api('GET', '/me'); } catch (e) { /* fallthrough */ }
    }
    if (!state.me) { root.append(loginView()); return; }
  }
  const [name, , view, roles] = currentRoute();
  const main = h('main', {});
  root.append(h('div', { class: 'layout' },
    h('nav', { class: 'side' },
      h('div', { class: 'logo' }, 'POCKET PC · ADMIN'),
      ROUTES.filter((r) => allowed(r[3])).map((r) =>
        h('a', { href: '#/' + r[0], class: r[0] === name ? 'active' : '' }, r[1])),
      h('div', { class: 'who' }, state.me.email, ' · ', state.me.admin_role, ' ',
        h('a', { href: '#', onclick: async (e) => {
          e.preventDefault();
          try { await api('POST', '/auth/logout', { refresh_token: state.refresh }); } catch (_) { /* ignore */ }
          logoutLocal();
        } }, 'Sign out'))),
    main));
  if (!allowed(roles)) { main.append(h('p', { class: 'err' }, 'Your role cannot access this page.')); return; }
  main.append(h('p', { class: 'muted' }, 'Loading…'));
  try {
    const content = await view();
    main.replaceChildren(content);
  } catch (e) {
    main.replaceChildren(h('p', { class: 'err' }, e.message));
  }
}
window.addEventListener('hashchange', render);
document.addEventListener('DOMContentLoaded', render);

function loginView() {
  const email = h('input', { type: 'email', placeholder: 'Email', autocomplete: 'username', required: true, id: 'login-email' });
  const pw = h('input', { type: 'password', placeholder: 'Password', autocomplete: 'current-password', required: true, id: 'login-password' });
  const err = h('div', { class: 'err', id: 'login-error' });
  const form = h('form', { class: 'login', onsubmit: async (e) => {
    e.preventDefault();
    err.textContent = '';
    try {
      const res = await api('POST', '/auth/login', { email: email.value, password: pw.value });
      if (!res.user.admin_role) {
        err.textContent = 'This account does not have administrator access.';
        return;
      }
      setTokens(res.tokens.access_token, res.tokens.refresh_token);
      state.me = res.user;
      render();
    } catch (ex) { err.textContent = ex.message; }
  } }, h('h1', {}, 'Pocket PC Admin'), email, pw, err, h('button', { class: 'primary', type: 'submit', id: 'login-submit' }, 'Sign in'));
  return form;
}

function table(columns, rows) {
  return h('table', {},
    h('thead', {}, h('tr', {}, columns.map((c) => h('th', {}, c[0])))),
    h('tbody', {}, rows.length ? rows.map((r) => h('tr', {}, columns.map((c) => {
      const v = c[1](r);
      return h('td', { class: c[2] || '' }, v === null || v === undefined ? '—' : v);
    }))) : h('tr', {}, h('td', { colspan: columns.length, class: 'muted' }, 'Nothing here yet.'))));
}

function pager(page, onPage) {
  const { total, limit, offset } = page;
  return h('div', { class: 'pager' },
    h('button', { disabled: offset === 0, onclick: () => onPage(Math.max(0, offset - limit)) }, '← Prev'),
    h('span', { class: 'muted' }, `${total ? offset + 1 : 0}–${Math.min(offset + limit, total)} of ${total}`),
    h('button', { disabled: offset + limit >= total, onclick: () => onPage(offset + limit) }, 'Next →'));
}

// Reusable list page with filters & paging.
function listPage(title, fetchPage, columns, filters) {
  const wrap = h('div', {});
  let offset = 0;
  const body = h('div', {});
  async function load() {
    body.replaceChildren(h('p', { class: 'muted' }, 'Loading…'));
    try {
      const page = await fetchPage(offset);
      body.replaceChildren(table(columns, page.items), pager(page, (o) => { offset = o; load(); }));
    } catch (e) { body.replaceChildren(h('p', { class: 'err' }, e.message)); }
  }
  wrap.append(h('h1', {}, title));
  if (filters) wrap.append(filters(() => { offset = 0; load(); }));
  wrap.append(body);
  load();
  return wrap;
}

// ------------------------------------------------------------------ views
async function viewDashboard() {
  const s = await api('GET', '/admin/stats');
  const card = (k, v) => h('div', { class: 'card' }, h('div', { class: 'k' }, k), h('div', { class: 'v' }, v));
  const running = s.instances_by_state.running || 0;
  const max = Math.max(1, ...s.signups_14d.map((d) => d.count));
  const budgetNote = s.monthly_budget_usd > 0
    ? `${s.estimated_cost_month} of ${s.monthly_budget_usd} USD budget` : 'No budget alert set';
  return h('div', {},
    h('h1', {}, 'Dashboard'),
    h('div', { class: 'cards' },
      card('Users', s.users_total), card('New users (7 days)', s.users_new_7d),
      card('Running cloud PCs', running), card('Active sessions', s.active_sessions),
      card('Minutes today', s.minutes_today), card('Minutes this month', s.minutes_month),
      card('Est. cloud cost (month)', '$' + s.estimated_cost_month), card('Open tickets', s.open_support_tickets)),
    h('p', { class: 'muted' }, budgetNote),
    h('h2', {}, 'Sign-ups, last 14 days'),
    h('div', { class: 'bars', 'aria-label': 'Sign-ups per day' },
      s.signups_14d.map((d) => h('div', { title: `${d.date}: ${d.count}`, style: `height:${(d.count / max) * 100}%` }))),
    h('h2', {}, 'Subscriptions by plan'),
    table([['Plan', (r) => r[0]], ['Subscribers', (r) => r[1], 'num']], Object.entries(s.subscriptions_by_plan)),
    h('h2', {}, 'Cloud PCs by state'),
    table([['State', (r) => chip(r[0], stateKind(r[0]))], ['Count', (r) => r[1], 'num']], Object.entries(s.instances_by_state)));
}

function viewUsers() {
  const q = h('input', { placeholder: 'Search email or name', id: 'user-search' });
  const status = h('select', {}, h('option', { value: '' }, 'Any status'), h('option', { value: 'active' }, 'Active'),
    h('option', { value: 'suspended' }, 'Suspended'));
  const detail = h('div', {});
  const page = listPage('Users',
    (offset) => api('GET', `/admin/users?limit=25&offset=${offset}&q=${encodeURIComponent(q.value)}&status=${status.value}`),
    [['Email', (u) => h('a', { href: '#/users', onclick: (e) => { e.preventDefault(); showUser(u.id, detail); } }, u.email)],
      ['Name', (u) => u.display_name], ['Plan', (u) => u.plan_code], ['Status', (u) => chip(u.status, stateKind(u.status))],
      ['Role', (u) => u.admin_role], ['Joined', (u) => fmtDate(u.created_at)], ['Last login', (u) => fmtDate(u.last_login_at)]],
    (reload) => h('form', { class: 'toolbar', onsubmit: (e) => { e.preventDefault(); reload(); } }, q, status,
      h('button', { type: 'submit' }, 'Search')));
  page.append(detail);
  return page;
}

async function showUser(id, container) {
  container.replaceChildren(h('div', { class: 'drawer' }, 'Loading…'));
  const d = await api('GET', '/admin/users/' + id);
  const plans = await api('GET', '/admin/plans');
  const msg = h('div', {});
  const act = async (fn) => {
    msg.replaceChildren();
    try { await fn(); msg.replaceChildren(h('div', { class: 'okmsg' }, 'Saved.')); setTimeout(() => showUser(id, container), 600); }
    catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
  };
  const reason = h('input', { placeholder: 'Reason (required, audited)' });
  const planSel = h('select', {}, plans.filter((p) => p.is_active).map((p) =>
    h('option', { value: p.code, selected: d.subscription && d.subscription.plan.code === p.code }, p.name)));
  const days = h('input', { type: 'number', min: 1, placeholder: 'Days (blank = open-ended)' });
  const role = h('select', {}, ['', 'support', 'finance', 'admin', 'superadmin'].map((r) =>
    h('option', { value: r, selected: (d.user.admin_role || '') === r }, r || 'No admin role')));
  const u = d.user;
  const isAdmin = allowed(['admin']);
  container.replaceChildren(h('div', { class: 'drawer' },
    h('h2', {}, u.email),
    h('p', {}, chip(u.status, stateKind(u.status)), ' ', d.subscription ? `Plan: ${d.subscription.plan.name}` : 'No subscription',
      ' · Used today: ', Math.floor(d.usage.today_seconds / 60), ' min · Remaining: ',
      d.usage.remaining_minutes === null ? 'no cap' : d.usage.remaining_minutes + ' min',
      ' · Files: ', (d.files_used_bytes / 1048576).toFixed(1), ' MB'),
    h('p', {}, 'Cloud PC: ', d.instance ? `${d.instance.state} · ${d.instance.instance_size} · ${d.instance.region}` +
      (d.instance.is_simulated ? ' · DEV (not a real Windows PC)' : '') : 'none provisioned'),
    h('h2', {}, 'Recent sessions'),
    table([['Requested', (s) => fmtDate(s.requested_at)], ['State', (s) => chip(s.state, stateKind(s.state))],
      ['Minutes', (s) => Math.floor(s.billable_seconds / 60), 'num'], ['Stop reason', (s) => s.stop_reason || s.failure_reason]],
    d.recent_sessions),
    isAdmin ? h('div', {},
      h('h2', {}, 'Actions'),
      h('div', { class: 'toolbar' }, reason),
      h('div', { class: 'toolbar' },
        u.status === 'active'
          ? h('button', { class: 'danger', onclick: () => act(() => api('POST', `/admin/users/${id}/status`, { status: 'suspended', reason: reason.value })) }, 'Suspend user')
          : h('button', { onclick: () => act(() => api('POST', `/admin/users/${id}/status`, { status: 'active', reason: reason.value })) }, 'Reactivate user')),
      h('div', { class: 'toolbar' }, planSel, days,
        h('button', { onclick: () => act(() => api('POST', `/admin/users/${id}/plan`,
          { plan_code: planSel.value, reason: reason.value, period_days: days.value ? Number(days.value) : null })) }, 'Change plan')),
      allowed(['superadmin']) ? h('div', { class: 'toolbar' }, role,
        h('button', { onclick: () => act(() => api('PUT', `/admin/users/${id}/role`, { role: role.value || null })) }, 'Set admin role')) : null)
      : null,
    msg));
}

function sparkline(values, max, label) {
  const w = 600, hgt = 90;
  const ns = 'http://www.w3.org/2000/svg';
  const pts = values.map((v, i) => `${(i / Math.max(1, values.length - 1)) * w},${hgt - (Math.min(v ?? 0, max) / max) * hgt}`).join(' ');
  const svg = document.createElementNS(ns, 'svg');
  svg.setAttribute('viewBox', `0 0 ${w} ${hgt}`);
  svg.setAttribute('role', 'img');
  svg.setAttribute('aria-label', label);
  svg.style.width = '100%'; svg.style.height = '90px'; svg.style.background = 'var(--panel)';
  const pl = document.createElementNS(ns, 'polyline');
  pl.setAttribute('points', pts); pl.setAttribute('fill', 'none'); pl.setAttribute('stroke', 'var(--brand)'); pl.setAttribute('stroke-width', '2');
  svg.appendChild(pl);
  return svg;
}

async function showMetrics(inst, box) {
  box.replaceChildren(h('div', { class: 'drawer' }, 'Loading…'));
  try {
    const m = await api('GET', `/admin/instances/${inst.id}/metrics?hours=24`);
    const last = m.points[m.points.length - 1];
    box.replaceChildren(h('div', { class: 'drawer', id: 'metrics-drawer' },
      h('h2', {}, 'Last 24 h — ', inst.instance_size, ' (user ', inst.user_id, ')'),
      m.points.length ? h('div', {},
        h('p', {}, 'CPU % (latest ', last.cpu ?? '—', '%)'), sparkline(m.points.map((p) => p.cpu), 100, 'CPU usage'),
        h('p', {}, 'RAM MB (latest ', last.ram_mb ?? '—', ' of ', m.ram_mb, ')'), sparkline(m.points.map((p) => p.ram_mb), m.ram_mb, 'RAM usage'),
        h('p', { class: 'muted' }, m.points.length, ' samples from the Windows agent. Latest idle time: ', last.idle_s ?? '—', ' s'))
        : h('p', { class: 'muted' }, 'No samples yet. The Windows agent reports every minute while the PC runs.')));
  } catch (e) { box.replaceChildren(h('p', { class: 'err' }, e.message)); }
}

async function viewCosts() {
  const c = await api('GET', '/admin/costs');
  const card = (k, v) => h('div', { class: 'card' }, h('div', { class: 'k' }, k), h('div', { class: 'v' }, v));
  const max = Math.max(0.01, ...c.by_day.map((d) => Number(d.cost)));
  return h('div', {}, h('h1', {}, 'Cloud spend — ', c.month),
    h('div', { class: 'cards' },
      card('Month to date (est.)', '$' + c.total_mtd), card('Projected month', '$' + c.projected_month),
      card('Compute MTD', '$' + c.compute_mtd), card('Disks MTD', c.disk_pricing_configured ? '$' + c.disks_mtd : 'price not set'),
      card('Burn rate now', '$' + c.burn_rate_per_hour + '/h'), card('Running PCs', c.running_instances),
      card('Budget', c.budget_usd ? `$${c.budget_usd} (${c.budget_used_pct}%)` : 'not set')),
    c.unpriced_minutes ? h('p', { class: 'warnmsg' }, c.unpriced_minutes, ' minutes this month ran on machines without a price estimate.') : null,
    h('p', { class: 'muted' }, "Estimates use the provider's public pay-as-you-go list price and the disk price set in Settings. Your cloud invoice is authoritative."),
    h('h2', {}, 'Compute cost by day'),
    h('div', { class: 'bars' }, c.by_day.map((d) => h('div', { title: `${d.date}: $${d.cost}`, style: `height:${(Number(d.cost) / max) * 100}%` }))));
}

function viewPayments() {
  const st = h('select', {}, ['', 'succeeded', 'refunded', 'failed', 'pending'].map((s) => h('option', { value: s }, s || 'Any status')));
  return listPage('Payments', (o) => api('GET', `/admin/payments?limit=50&offset=${o}${st.value ? '&status=' + st.value : ''}`),
    [['Date', (p) => fmtDate(p.created_at)], ['User', (p) => p.user_id], ['Provider', (p) => p.provider],
      ['Order', (p) => p.provider_order_id], ['Amount', (p) => `${p.amount} ${p.currency}`, 'num'],
      ['Status', (p) => chip(p.status, p.status === 'succeeded' ? 'ok' : p.status === 'refunded' ? 'bad' : 'warn')]],
    (reload) => h('div', { class: 'toolbar' }, st, h('button', { onclick: reload }, 'Filter')));
}

function viewInstances() {
  const metricsBox = h('div', {});
  const st = h('select', {}, ['', 'creating', 'starting', 'running', 'stopping', 'stopped', 'failed', 'deleted'].map((s) =>
    h('option', { value: s }, s || 'Any live state')));
  const page = listPage('Cloud PCs', (o) => api('GET', `/admin/instances?limit=50&offset=${o}${st.value ? '&state=' + st.value : ''}`),
    [['User', (i) => i.user_id], ['State', (i) => chip(i.state, stateKind(i.state))],
      ['Metrics', (i) => h('button', { class: 'metrics-btn', onclick: () => showMetrics(i, metricsBox) }, 'CPU / RAM')],
      ['Provider', (i) => i.provider + (i.is_simulated ? ' (DEV, not real Windows)' : '')], ['Region', (i) => i.region],
      ['Size', (i) => `${i.instance_size} · ${i.vcpus} vCPU · ${i.ram_mb / 1024} GB`], ['Private IP', (i) => i.private_ip],
      ['Heartbeat', (i) => fmtDate(i.last_heartbeat_at)], ['$/h', (i) => i.hourly_cost_estimate, 'num']],
    (reload) => h('div', { class: 'toolbar' }, st, h('button', { onclick: reload }, 'Filter')));
  page.append(metricsBox);
  return page;
}

function viewSessions() {
  const active = h('input', { type: 'checkbox', id: 'sessions-active' });
  return listPage('Sessions', (o) => api('GET', `/admin/sessions?limit=50&offset=${o}&active=${active.checked}`),
    [['Requested', (s) => fmtDate(s.requested_at)], ['User', (s) => s.user_id], ['State', (s) => chip(s.state, stateKind(s.state))],
      ['Status', (s) => s.status_message], ['Connected', (s) => fmtDate(s.connected_at)], ['Ended', (s) => fmtDate(s.ended_at)],
      ['Minutes', (s) => Math.floor(s.billable_seconds / 60), 'num'], ['Reason', (s) => s.stop_reason || s.failure_reason],
      ['', (s) => allowed(['admin']) && !['stopped', 'failed', 'stopping'].includes(s.state)
        ? h('button', { class: 'danger', onclick: async (e) => {
          e.target.disabled = true;
          try { await api('POST', `/admin/sessions/${s.id}/stop`); e.target.textContent = 'Stopping…'; }
          catch (err) { e.target.disabled = false; alert(err.message); }
        } }, 'Stop') : null]],
    (reload) => h('div', { class: 'toolbar' }, h('label', {}, active, ' Active only'), h('button', { onclick: reload }, 'Refresh')));
}

const PLAN_FIELDS = [
  ['name', 'Name', 'text'], ['description', 'Description', 'text'], ['price_amount', 'Price', 'text'],
  ['currency', 'Currency', 'text'], ['google_play_product_id', 'Google Play product id', 'text'],
  ['vcpus', 'vCPUs', 'number'], ['ram_mb', 'RAM (MB)', 'number'], ['storage_gb', 'Storage (GB)', 'number'],
  ['daily_minutes', 'Daily minutes (blank = no cap)', 'number'], ['monthly_minutes', 'Monthly minutes (blank = no cap)', 'number'],
  ['max_session_minutes', 'Max session minutes', 'number'], ['idle_timeout_minutes', 'Idle timeout minutes', 'number'],
  ['queue_priority', 'Queue priority', 'number'], ['sort_order', 'Sort order', 'number'],
];

async function viewPlans() {
  const plans = await api('GET', '/admin/plans');
  const editor = h('div', {});
  const canEdit = allowed(['admin']);
  function edit(p) {
    const inputs = {};
    const msg = h('div', {});
    const fields = PLAN_FIELDS.map(([k, label, type]) => {
      inputs[k] = h('input', { type, value: p[k] === null || p[k] === undefined ? '' : p[k], step: type === 'number' ? 1 : undefined });
      return h('label', {}, label, inputs[k]);
    });
    const sizes = h('input', { value: JSON.stringify(p.instance_sizes || {}) });
    const features = h('input', { value: (p.features || []).join(', ') });
    const activeBox = h('input', { type: 'checkbox', checked: p.is_active });
    const publicBox = h('input', { type: 'checkbox', checked: p.is_public });
    editor.replaceChildren(h('div', { class: 'drawer' },
      h('h2', {}, 'Edit plan: ' + p.code),
      h('div', { class: 'grid2' }, fields, h('label', {}, 'Instance sizes (JSON per provider)', sizes),
        h('label', {}, 'Features (comma separated)', features),
        h('label', {}, h('span', {}, activeBox, ' Active')), h('label', {}, h('span', {}, publicBox, ' Visible in app'))),
      h('div', { class: 'toolbar' }, h('button', { class: 'primary', onclick: async () => {
        const body = {};
        for (const [k, , type] of PLAN_FIELDS) {
          const v = inputs[k].value.trim();
          if (type === 'number') body[k] = v === '' ? null : Number(v);
          else body[k] = v === '' && k === 'google_play_product_id' ? null : v;
        }
        try { body.instance_sizes = JSON.parse(sizes.value || '{}'); } catch (_) { msg.replaceChildren(h('div', { class: 'err' }, 'Instance sizes must be valid JSON')); return; }
        body.features = features.value.split(',').map((s) => s.trim()).filter(Boolean);
        body.is_active = activeBox.checked; body.is_public = publicBox.checked;
        try { await api('PATCH', '/admin/plans/' + p.id, body); msg.replaceChildren(h('div', { class: 'okmsg' }, 'Saved.')); render(); }
        catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
      } }, 'Save plan')), msg));
  }
  return h('div', {}, h('h1', {}, 'Plans'),
    h('p', { class: 'muted' }, 'All limits are enforced by the backend from these values.'),
    table([['Code', (p) => p.code], ['Name', (p) => p.name], ['Price', (p) => `${p.price_amount} ${p.currency}/${p.billing_period}`],
      ['Resources', (p) => `${p.vcpus} vCPU · ${p.ram_mb / 1024} GB · ${p.storage_gb} GB disk`],
      ['Daily / monthly min', (p) => `${p.daily_minutes ?? '∞'} / ${p.monthly_minutes ?? '∞'}`],
      ['Session max', (p) => p.max_session_minutes + ' min'],
      ['Status', (p) => chip(p.is_active ? (p.is_public ? 'active' : 'hidden') : 'inactive', p.is_active ? 'ok' : '')],
      ['', (p) => canEdit ? h('button', { onclick: () => edit(p) }, 'Edit') : null]], plans),
    editor);
}

async function viewReports() {
  const r = await api('GET', '/admin/reports/usage?days=30');
  const max = Math.max(1, ...r.days.map((d) => d.minutes));
  return h('div', {}, h('h1', {}, 'Usage & cost (30 days)'),
    h('div', { class: 'bars' }, r.days.map((d) => h('div', { title: `${d.date}: ${d.minutes} min, $${d.cost_estimate}`, style: `height:${(d.minutes / max) * 100}%` }))),
    h('h2', {}, 'By plan'),
    table([['Plan', (x) => x.plan], ['Minutes', (x) => x.minutes, 'num'], ['Est. cost (USD)', (x) => x.cost_estimate, 'num']], r.by_plan),
    h('h2', {}, 'By day'),
    table([['Date', (x) => x.date], ['Minutes', (x) => x.minutes, 'num'], ['Active users', (x) => x.active_users, 'num'],
      ['Est. cost (USD)', (x) => x.cost_estimate, 'num']], r.days.slice().reverse()));
}

function viewSupport() {
  const st = h('select', {}, ['open', 'answered', 'closed', ''].map((s) => h('option', { value: s }, s || 'Any')));
  const box = h('div', {});
  const page = listPage('Support tickets', (o) => api('GET', `/admin/support?limit=50&offset=${o}${st.value ? '&status=' + st.value : ''}`),
    [['Created', (t) => fmtDate(t.created_at)], ['Category', (t) => t.category], ['Subject', (t) => t.subject],
      ['Status', (t) => chip(t.status, stateKind(t.status))],
      ['', (t) => h('button', { onclick: () => {
        const reply = h('textarea', { placeholder: 'Reply to the user (sent as an in-app notification)' });
        const msg = h('div', {});
        box.replaceChildren(h('div', { class: 'drawer' }, h('h2', {}, t.subject), h('pre', {}, t.message),
          t.device_info ? h('pre', { class: 'muted' }, JSON.stringify(t.device_info, null, 2)) : null,
          t.admin_reply ? h('p', {}, 'Previous reply: ', t.admin_reply) : null, reply,
          h('div', { class: 'toolbar' }, h('button', { class: 'primary', onclick: async () => {
            try { await api('POST', `/admin/support/${t.id}/reply`, { reply: reply.value, close: true }); msg.replaceChildren(h('div', { class: 'okmsg' }, 'Reply sent.')); }
            catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
          } }, 'Send reply & close')), msg));
      } }, 'Open')]],
    (reload) => h('div', { class: 'toolbar' }, st, h('button', { onclick: reload }, 'Filter')));
  page.append(box);
  return page;
}

async function viewSettings() {
  const s = await api('GET', '/admin/settings');
  const inputs = {};
  const msg = h('div', {});
  const canEdit = allowed(['admin']);
  const rows = Object.entries(s).map(([k, def]) => {
    const v = def.value;
    inputs[k] = typeof v === 'boolean' ? h('input', { type: 'checkbox', checked: v, disabled: !canEdit, id: 'setting-' + k })
      : h('input', { type: typeof v === 'number' ? 'number' : 'text', value: v, disabled: !canEdit, id: 'setting-' + k });
    return h('label', {}, h('strong', {}, k), h('span', {}, def.description), inputs[k]);
  });
  return h('div', {}, h('h1', {}, 'System settings'), h('div', { class: 'grid2' }, rows),
    canEdit ? h('div', { class: 'toolbar' }, h('button', { class: 'primary', id: 'settings-save', onclick: async () => {
      const body = {};
      for (const [k, def] of Object.entries(s)) {
        const el = inputs[k];
        const v = el.type === 'checkbox' ? el.checked : el.type === 'number' ? Number(el.value) : el.value;
        if (v !== def.value) body[k] = v;
      }
      if (!Object.keys(body).length) { msg.replaceChildren(h('div', { class: 'muted' }, 'No changes.')); return; }
      try { await api('PATCH', '/admin/settings', body); msg.replaceChildren(h('div', { class: 'okmsg' }, 'Settings saved.')); }
      catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
    } }, 'Save settings')) : h('p', { class: 'muted' }, 'Read-only for your role.'), msg);
}

async function viewCredentials() {
  const creds = await api('GET', '/admin/provider-credentials');
  const msg = h('div', {});
  const f = {};
  const field = (k, label, type) => { f[k] = h('input', { type: type || 'text', autocomplete: 'off' }); return h('label', {}, label, f[k]); };
  const form = allowed(['superadmin']) ? h('div', { class: 'drawer' },
    h('h2', {}, 'Add Azure service principal'),
    h('p', { class: 'muted' }, 'Secrets are encrypted at rest and never shown again. Scope the principal to a single resource group.'),
    h('div', { class: 'grid2' }, field('label', 'Label'), field('tenant_id', 'Tenant ID'), field('client_id', 'Client ID'),
      field('client_secret', 'Client secret', 'password'), field('subscription_id', 'Subscription ID'),
      field('resource_group', 'Resource group'), field('region', 'Region (e.g. westeurope)'), field('subnet_id', 'Subnet resource ID')),
    h('div', { class: 'toolbar' }, h('button', { class: 'primary', onclick: async () => {
      try {
        await api('POST', '/admin/provider-credentials', { provider: 'azure', label: f.label.value,
          secrets: { tenant_id: f.tenant_id.value, client_id: f.client_id.value, client_secret: f.client_secret.value, subscription_id: f.subscription_id.value },
          config: { resource_group: f.resource_group.value, region: f.region.value, subnet_id: f.subnet_id.value } });
        render();
      } catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
    } }, 'Save credential')), msg) : null;
  return h('div', {}, h('h1', {}, 'Cloud provider credentials'),
    table([['Provider', (c) => c.provider], ['Label', (c) => c.label], ['Config', (c) => h('pre', {}, JSON.stringify(c.config))],
      ['Secret fields', (c) => c.secret_keys.join(', ')], ['Active', (c) => chip(c.is_active ? 'active' : 'inactive', c.is_active ? 'ok' : '')],
      ['Validated', (c) => c.last_validation_error ? chip('error', 'bad') : fmtDate(c.last_validated_at)],
      ['', (c) => c.is_active && allowed(['superadmin']) ? h('div', { class: 'toolbar' },
        h('button', { onclick: async (e) => {
          e.target.disabled = true; e.target.textContent = 'Checking…';
          try { await api('POST', `/admin/provider-credentials/${c.id}/validate`); render(); }
          catch (err) { msg.replaceChildren(h('div', { class: 'err' }, err.message)); e.target.disabled = false; }
        } }, 'Validate'),
        h('button', { class: 'danger', onclick: async () => {
          try { await api('POST', `/admin/provider-credentials/${c.id}/deactivate`); render(); } catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
        } }, 'Deactivate')) : null]], creds),
    creds.some((c) => c.last_validation_error) ? h('div', { class: 'err' }, 'Last validation error: ',
      creds.find((c) => c.last_validation_error).last_validation_error) : null,
    form,
    allowed(['superadmin']) ? vpsForm(msg) : null,
    allowed(['superadmin']) ? playForm(msg) : null);
}

function vpsForm(msg) {
  const f = {};
  const field = (k, label, type, value) => { f[k] = h('input', { type: type || 'text', autocomplete: 'off', value, id: 'vps-' + k }); return h('label', {}, label, f[k]); };
  return h('div', { class: 'drawer' },
    h('h2', {}, 'Windows VPS host (no cloud API)'),
    h('p', { class: 'muted' }, 'A manually installed Windows Server reached by the gateway over Remote Desktop. ',
      'Use host 127.0.0.1 when Pocket PC runs on the VPS itself (WSL). The Windows password is encrypted at rest, ',
      'used only by the gateway and never sent to phones. One Windows account is one desktop: list the owner email(s) ',
      'allowed to use it. Requires CLOUD_PROVIDER=static on the server.'),
    h('div', { class: 'grid2' }, field('label', 'Label', 'text', 'Windows Server 2025'), field('host', 'Host / IP', 'text', '127.0.0.1'),
      field('port', 'RDP port', 'number', 3389), field('username', 'Windows username', 'text', 'pocketpc'),
      field('password', 'Windows password', 'password'), field('owners', 'Allowed user emails (comma separated)'),
      field('vcpus', 'vCPUs', 'number'), field('ram', 'RAM (MB)', 'number'), field('disk', 'Disk (GB)', 'number'),
      field('cost', 'Monthly cost (USD, 0 if free)', 'number', 0)),
    h('div', { class: 'toolbar' }, h('button', { class: 'primary', id: 'vps-save', onclick: async () => {
      const num = (k) => (f[k].value ? Number(f[k].value) : null);
      try {
        await api('POST', '/admin/provider-credentials', { provider: 'static_host', label: f.label.value || 'Windows VPS',
          secrets: { username: f.username.value, password: f.password.value },
          config: { host: f.host.value.trim(), port: num('port') || 3389, label: f.label.value,
            owner_emails: f.owners.value.split(',').map((s) => s.trim()).filter(Boolean),
            vcpus: num('vcpus'), ram_mb: num('ram'), storage_gb: num('disk'), monthly_cost_usd: num('cost') || 0 } });
        f.password.value = '';
        render();
      } catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
    } }, 'Save Windows host')));
}

function playForm(msg) {
  const label = h('input', { placeholder: 'Label', id: 'play-label' });
  const pkg = h('input', { value: 'com.pocketpc.app', id: 'play-package' });
  const json = h('textarea', { placeholder: 'Paste the Google Cloud service account JSON key', id: 'play-json', autocomplete: 'off' });
  return h('div', { class: 'drawer' },
    h('h2', {}, 'Google Play billing'),
    h('p', { class: 'muted' }, 'Service account with access to the Play Console app (View financial data, Manage orders and subscriptions). ',
      'Encrypted at rest; never shown again. Point Real-time developer notifications (Pub/Sub push) at ',
      h('code', {}, '/api/v1/billing/google-play/rtdn?token=<PLAY_RTDN_SECRET>'), '.'),
    h('div', { class: 'grid2' }, h('label', {}, 'Label', label), h('label', {}, 'Package name', pkg)), json,
    h('div', { class: 'toolbar' }, h('button', { class: 'primary', onclick: async () => {
      try { JSON.parse(json.value); } catch (_) { msg.replaceChildren(h('div', { class: 'err' }, 'That is not valid JSON.')); return; }
      try {
        await api('POST', '/admin/provider-credentials', { provider: 'google_play', label: label.value || 'Google Play',
          secrets: { service_account_json: json.value }, config: { package_name: pkg.value } });
        json.value = '';
        render();
      } catch (e) { msg.replaceChildren(h('div', { class: 'err' }, e.message)); }
    } }, 'Save Google Play credential')));
}

function viewAudit() {
  const action = h('input', { placeholder: 'Action prefix, e.g. admin. or auth.login' });
  return listPage('Audit log', (o) => api('GET', `/admin/audit?limit=50&offset=${o}&action=${encodeURIComponent(action.value)}`),
    [['Time', (a) => fmtDate(a.created_at)], ['Actor', (a) => `${a.actor_type} ${a.actor_user_id || ''}`], ['Action', (a) => a.action],
      ['Target', (a) => a.target_type ? `${a.target_type} ${a.target_id || ''}` : null],
      ['Result', (a) => chip(a.success ? 'ok' : 'failed', a.success ? 'ok' : 'bad')], ['IP', (a) => a.ip_address],
      ['Details', (a) => a.details ? h('pre', {}, JSON.stringify(a.details)) : null]],
    (reload) => h('form', { class: 'toolbar', onsubmit: (e) => { e.preventDefault(); reload(); } }, action, h('button', { type: 'submit' }, 'Filter')));
}
