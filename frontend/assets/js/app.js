/* ============================================================
   AL-ARABI Shipment System - front end
   Plain JavaScript: no framework, no build step.

   This file owns:
     - the call to the PHP API (backend/)
     - the session guard and the sidebar/top bar
     - small helpers: tables, modals, forms, SVG charts, dates, money
   ============================================================ */

const AR = (() => {
    /* ------------------------------------------------ api */
    const API_BASE = '../backend/';
    let session = null;

    class ApiError extends Error {
        constructor(message, status) {
            super(message);
            this.status = status;
        }
    }

    async function api(path, options = {}) {
        const opts = {
            method: options.method || 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        };
        if (session && session.csrf) {
            opts.headers['X-CSRF-Token'] = session.csrf;
        }
        if (options.body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(options.body);
        }

        const res = await fetch(API_BASE + path, opts);
        let data = null;
        try {
            data = await res.json();
        } catch (e) {
            throw new ApiError('The server did not return a valid answer (HTTP ' + res.status + ').', res.status);
        }
        if (!res.ok || data.ok === false) {
            throw new ApiError((data && data.error) || ('Request failed (HTTP ' + res.status + ').'), res.status);
        }
        return data;
    }

    const get = (path, params) => {
        const qs = params ? '?' + new URLSearchParams(clean(params)).toString() : '';
        return api(path + qs);
    };

    function clean(obj) {
        const out = {};
        Object.entries(obj || {}).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined) out[k] = v;
        });
        return out;
    }

    /* ------------------------------------------------ session */
    async function whoami() {
        if (session) return session;
        try {
            session = await api('api/auth.php?action=me');
        } catch (e) {
            session = null;
            throw e;
        }
        return session;
    }

    function can(page, action = 'view') {
        if (!session || !session.permissions[page]) return false;
        return Boolean(session.permissions[page][action]);
    }

    function user() {
        return session ? session.user : { name: '', role: '' };
    }

    /* ------------------------------------------------ formatting */
    const esc = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');

    const money = (v) => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const int = (v) => Number(v || 0).toLocaleString('en-US');

    const date = (v) => {
        if (!v) return '-';
        const d = new Date(String(v).replace(' ', 'T'));
        if (isNaN(d)) return esc(v);
        return '<span dir="ltr">' + d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) + '</span>';
    };
    const dateTime = (v) => {
        if (!v) return '-';
        const d = new Date(String(v).replace(' ', 'T'));
        if (isNaN(d)) return esc(v);
        return '<span dir="ltr">' + d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) +
            ' ' + d.toTimeString().slice(0, 5) + '</span>';
    };

    const STATUS_LABEL = {
        new: 'New', pending: 'Pending', shipping: 'Out for delivery',
        delivered: 'Delivered', cancelled: 'Cancelled',
        active: 'Active', inactive: 'Inactive',
    };
    const STATUS_CLASS = {
        new: 'badge-info', pending: 'badge-warn', shipping: 'badge-blue',
        delivered: 'badge-ok', cancelled: 'badge-danger',
        active: 'badge-ok', inactive: 'badge-muted',
    };
    const badge = (status) =>
        '<span class="badge ' + (STATUS_CLASS[status] || 'badge-muted') + '">' +
        esc(STATUS_LABEL[status] || status) + '</span>';

    /* ------------------------------------------------ toast */
    let toastTimer = null;
    function toast(message, isError = false) {
        let el = document.getElementById('ar-toast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'ar-toast';
            el.className = 'toast';
            document.body.appendChild(el);
        }
        el.textContent = message;
        el.className = 'toast show' + (isError ? ' error' : '');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.className = 'toast'; }, 3200);
    }

    /* ------------------------------------------------ tables */
    function renderTable(tbody, rows, columns, emptyText = 'No records yet.') {
        // the header comes from the same column list as the rows, so a table can
        // never end up with more headers than cells
        const table = tbody.closest('table');
        const headRow = table ? table.querySelector('thead tr') : null;
        if (headRow) {
            headRow.innerHTML = columns.map((c) => '<th' + (c.num ? ' class="num"' : '') + '>' + esc(c.label || '') + '</th>').join('');
        }
        if (!rows || !rows.length) {
            tbody.innerHTML = '<tr><td class="empty-row" colspan="' + columns.length + '">' + esc(emptyText) + '</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map((row) => '<tr>' + columns.map((c) => {
            const value = c.render ? c.render(row) : esc(row[c.key]);
            return '<td class="' + (c.num ? 'num' : '') + '">' + value + '</td>';
        }).join('') + '</tr>').join('');
    }

    /* ------------------------------------------------ pagination */
    function renderPagination(el, paging, onGo) {
        const { page, last_page: last, total, per_page: per } = paging;
        if (!total) {
            el.innerHTML = '';
            return;
        }
        const from = (page - 1) * per + 1;
        const to = Math.min(total, page * per);
        const buttons = [];
        buttons.push('<button data-p="' + (page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>&rsaquo;</button>');
        const start = Math.max(1, page - 2);
        const end = Math.min(last, start + 4);
        for (let p = start; p <= end; p++) {
            buttons.push('<button data-p="' + p + '" class="' + (p === page ? 'active' : '') + '">' + p + '</button>');
        }
        buttons.push('<button data-p="' + (page + 1) + '" ' + (page >= last ? 'disabled' : '') + '>&lsaquo;</button>');
        el.innerHTML = '<span class="small muted">Showing ' + from + '-' + to + ' of ' + total + '</span>' +
            '<div class="pages">' + buttons.join('') + '</div>';
        el.querySelectorAll('button[data-p]').forEach((b) => {
            b.addEventListener('click', () => {
                const p = Number(b.dataset.p);
                if (p >= 1 && p <= last && p !== page) onGo(p);
            });
        });
    }

    /* ------------------------------------------------ modals */
    function openModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('open');
    }

    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.remove('open');
    }

    /* ------------------------------------------------ forms */
    function formValues(form) {
        const data = {};
        new FormData(form).forEach((value, key) => {
            if (data[key] !== undefined) {
                data[key] = [].concat(data[key], value);
            } else {
                data[key] = value;
            }
        });
        form.querySelectorAll('input[type=checkbox]').forEach((cb) => {
            if (cb.name && !cb.name.endsWith('[]')) data[cb.name] = cb.checked ? 1 : 0;
        });
        return data;
    }

    /* ------------------------------------------------ charts (inline SVG) */
    const palette = ['#1565c0', '#00a6a6', '#e5a11a', '#2e9b61', '#d64545', '#64748b'];

    function emptyChart(el, text = 'No data yet') {
        el.innerHTML = '<div class="empty-row">' + esc(text) + '</div>';
    }

    function lineChart(el, labels, series) {
        if (!labels.length) return emptyChart(el);
        const W = 640, H = 260, padL = 52, padR = 20, padT = 16, padB = 30;
        const max = Math.max(1, ...series.flatMap((s) => s.data.map(Number)));
        const stepX = (W - padL - padR) / Math.max(1, labels.length - 1);
        const y = (v) => H - padB - (Number(v) / max) * (H - padT - padB);
        let svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="xMidYMid meet" role="img">';
        for (let i = 0; i <= 4; i++) {
            const gy = padT + ((H - padT - padB) / 4) * i;
            const val = Math.round(max - (max / 4) * i);
            svg += '<line x1="' + padL + '" y1="' + gy + '" x2="' + (W - padR) + '" y2="' + gy + '" stroke="#e8eef5" stroke-width="1"/>';
            svg += '<text x="' + (padL - 8) + '" y="' + (gy + 4) + '" text-anchor="end" font-size="11" fill="#8a94a6">' + val + '</text>';
        }
        const everyLine = Math.ceil(labels.length / 8);
        labels.forEach((lab, i) => {
            if (i % everyLine !== 0 && i !== labels.length - 1) return;
            const x = padL + stepX * i;
            const anchor = i === 0 ? 'start' : (i === labels.length - 1 ? 'end' : 'middle');
            svg += '<text x="' + x + '" y="' + (H - 8) + '" text-anchor="' + anchor + '" font-size="11" fill="#8a94a6">' + esc(lab) + '</text>';
        });
        series.forEach((s, si) => {
            const color = s.color || palette[si % palette.length];
            const pts = s.data.map((v, i) => (padL + stepX * i) + ',' + y(v)).join(' ');
            svg += '<polyline points="' + pts + '" fill="none" stroke="' + color + '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
            s.data.forEach((v, i) => {
                svg += '<circle cx="' + (padL + stepX * i) + '" cy="' + y(v) + '" r="3.5" fill="#fff" stroke="' + color + '" stroke-width="2"/>';
            });
        });
        svg += '</svg>';
        el.innerHTML = svg;
    }

    function barChart(el, labels, values, color = '#1565c0') {
        if (!labels.length) return emptyChart(el);
        const W = 640, H = 260, padL = 52, padR = 20, padT = 16, padB = 30;
        const max = Math.max(1, ...values.map(Number));
        const slot = (W - padL - padR) / labels.length;
        const bw = Math.max(6, slot * 0.55);
        let svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="xMidYMid meet" role="img">';
        for (let i = 0; i <= 4; i++) {
            const gy = padT + ((H - padT - padB) / 4) * i;
            const val = Math.round(max - (max / 4) * i);
            svg += '<line x1="' + padL + '" y1="' + gy + '" x2="' + (W - padR) + '" y2="' + gy + '" stroke="#e8eef5"/>';
            svg += '<text x="' + (padL - 8) + '" y="' + (gy + 4) + '" text-anchor="end" font-size="11" fill="#8a94a6">' + val + '</text>';
        }
        values.forEach((v, i) => {
            const x = padL + slot * i + (slot - bw) / 2;
            const h = (Number(v) / max) * (H - padT - padB);
            svg += '<rect x="' + x + '" y="' + (H - padB - h) + '" width="' + bw + '" height="' + Math.max(0, h) + '" rx="4" fill="' + color + '"/>';
            const everyBar = Math.ceil(labels.length / 10);
            if (i % everyBar === 0) {
                svg += '<text x="' + (x + bw / 2) + '" y="' + (H - 8) + '" text-anchor="middle" font-size="11" fill="#8a94a6">' + esc(labels[i]) + '</text>';
            }
        });
        svg += '</svg>';
        el.innerHTML = svg;
    }

    function donutChart(el, data) {
        const total = data.reduce((s, d) => s + Number(d.value || 0), 0);
        if (!total) return emptyChart(el);
        const size = 200, r = 70, cx = size / 2, cy = size / 2, circ = 2 * Math.PI * r;
        let offset = 0;
        let svg = '<svg viewBox="0 0 ' + size + ' ' + size + '" role="img">';
        data.forEach((d, i) => {
            const frac = Number(d.value) / total;
            const color = d.color || palette[i % palette.length];
            svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="' + color + '" stroke-width="26" ' +
                'stroke-dasharray="' + (frac * circ).toFixed(2) + ' ' + circ + '" stroke-dashoffset="' + (-offset * circ).toFixed(2) + '" ' +
                'transform="rotate(-90 ' + cx + ' ' + cy + ')"/>';
            offset += frac;
        });
        svg += '<text x="' + cx + '" y="' + (cy - 2) + '" text-anchor="middle" font-size="22" font-weight="700" fill="#1f2937">' + total + '</text>';
        svg += '<text x="' + cx + '" y="' + (cy + 18) + '" text-anchor="middle" font-size="12" fill="#8a94a6">orders</text>';
        svg += '</svg>';
        el.innerHTML = svg;
    }

    function legend(el, items) {
        el.innerHTML = items.map((it, i) =>
            '<span><span class="dot" style="background:' + (it.color || palette[i % palette.length]) + '"></span>' +
            esc(it.name) + '</span>').join('');
    }

    /* ------------------------------------------------ selects */
    function fillSelect(select, rows, valueKey, labelKey, placeholder) {
        const current = select.value;
        select.innerHTML = (placeholder ? '<option value="">' + esc(placeholder) + '</option>' : '') +
            rows.map((r) => '<option value="' + esc(r[valueKey]) + '">' + esc(r[labelKey]) + '</option>').join('');
        if (current) select.value = current;
    }

    /* ------------------------------------------------ the shell */
    const PAGE_FILES = {
        dashboard: 'index.html',
        orders: 'orders.html',
        traders: 'traders.html',
        deliveries: 'deliveries.html',
        employees: 'employees.html',
        cities: 'cities.html',
        regions: 'regions.html',
        trader_view: 'trader-view.html',
        reports: 'reports.html',
        permissions: 'permissions.html',
        settings: 'settings.html',
    };

    const NAV_GROUPS = [
        ['Main', ['dashboard']],
        ['Orders management', ['orders']],
        ['User management', ['traders', 'deliveries', 'employees']],
        ['System', ['cities', 'regions', 'trader_view', 'permissions', 'settings']],
        ['Finance', ['reports']],
    ];

    const ICONS = {
        dashboard: '<path d="M3 13h4v8H3zM10 3h4v18h-4zM17 9h4v12h-4z"/>',
        orders: '<path d="M21 8l-9-5-9 5v8l9 5 9-5z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3 8l9 5 9-5M12 13v8" fill="none" stroke="currentColor" stroke-width="1.8"/>',
        traders: '<path d="M4 9h16l-1.5 11h-13z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8 9V6a4 4 0 018 0v3" fill="none" stroke="currentColor" stroke-width="1.8"/>',
        deliveries: '<path d="M3 7h11v9H3z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M14 10h4l3 3v3h-7z" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="7" cy="18" r="1.8" fill="currentColor"/><circle cx="17.5" cy="18" r="1.8" fill="currentColor"/>',
        employees: '<circle cx="9" cy="8" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 11a3 3 0 100-6M18 20c0-2.2-.8-4.2-2-5.6" fill="none" stroke="currentColor" stroke-width="1.8"/>',
        cities: '<path d="M4 21V7l7-4v18M11 21V10l9 4v7" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M7 10v1M7 14v1M15 15v1M18 16v1" stroke="currentColor" stroke-width="2"/>',
        regions: '<path d="M9 4l6 2 6-2v14l-6 2-6-2-6 2V6z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9 4v14M15 6v14" stroke="currentColor" stroke-width="1.8"/>',
        trader_view: '<path d="M4 10l1.5-6h13L20 10" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M5 10v10h14V10" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9 20v-5h6v5" fill="none" stroke="currentColor" stroke-width="1.8"/>',
        reports: '<path d="M4 20V4M4 20h16" stroke="currentColor" stroke-width="1.8"/><path d="M8 17V11M12 17V7M16 17v-4" stroke="currentColor" stroke-width="2.4"/>',
        permissions: '<path d="M12 3l8 3v6c0 5-3.4 8.3-8 9.5C7.4 20.3 4 17 4 12V6z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9 12l2.2 2.2L15.5 10" fill="none" stroke="currentColor" stroke-width="1.8"/>',
        settings: '<circle cx="12" cy="12" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 3v2.4M12 18.6V21M4.2 7.5l2 1.2M17.8 15.3l2 1.2M4.2 16.5l2-1.2M17.8 8.7l2-1.2" stroke="currentColor" stroke-width="1.8"/>',
    };

    function icon(key) {
        const path = ICONS[key] || '<circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/>';
        return '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' + path + '</svg>';
    }

    function buildSidebar(activeKey) {
        const allowed = session.pages || [];
        let html = '<div class="brand">' +
            '<div class="brand-mark">AR</div>' +
            '<div class="brand-text"><strong>AL-ARABI</strong><span>Shipment System</span></div>' +
            '</div><div class="nav-scroll">';

        NAV_GROUPS.forEach(([group, keys]) => {
            const visible = keys.filter((k) => allowed.includes(k));
            if (!visible.length) return;
            html += '<div class="nav-section">' + esc(group) + '</div>';
            visible.forEach((k) => {
                html += '<a class="nav-item ' + (k === activeKey ? 'active' : '') + '" href="' + PAGE_FILES[k] + '">' +
                    '<span class="ico">' + icon(k) + '</span><span>' + esc(session.labels[k] || k) + '</span></a>';
            });
        });

        html += '</div><div class="sidebar-footer">' +
            '<span class="label">Account type</span>' +
            '<span class="role-chip">' + esc(cap(session.user.role)) + '</span>' +
            '<button class="btn btn-ghost btn-sm" id="btn-logout" type="button">Log out</button>' +
            '</div>';

        document.getElementById('sidebar').innerHTML = html;
        document.getElementById('btn-logout').addEventListener('click', logout);
    }

    function buildTopbar(title) {
        const name = session.user.name || '';
        document.getElementById('topbar').innerHTML =
            '<div class="topbar-title">' + esc(title) + '</div>' +
            '<div class="topbar-search"><span class="icon">' +
                '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>' +
            '</span><input type="search" id="global-search" placeholder="Search orders, traders, customers" autocomplete="off"></div>' +
            '<div class="topbar-right"><div class="profile">' +
                '<div class="avatar">' + esc(name.slice(0, 1)) + '</div>' +
                '<div><div class="profile-name">' + esc(name) + '</div>' +
                '<div class="profile-role">' + esc(cap(session.user.role)) + '</div></div>' +
            '</div></div>';

        const box = document.getElementById('global-search');
        box.addEventListener('keydown', (ev) => {
            if (ev.key !== 'Enter') return;
            const value = box.value.trim();
            if (value === '') return;
            window.location = 'orders.html?q=' + encodeURIComponent(value);
        });
    }

    function cap(s) {
        return s ? s.charAt(0).toUpperCase() + s.slice(1) : '';
    }

    async function logout() {
        try {
            await api('api/auth.php?action=logout', { method: 'POST' });
        } catch (e) {
            /* the cookie may already be gone */
        }
        session = null;
        window.location = 'login.html';
    }

    function notAllowed(pageLabel) {
        document.getElementById('page-body').innerHTML =
            '<div class="panel"><div class="panel-body empty-state">' +
            '<h2>Not allowed</h2>' +
            '<p class="muted">Your account type (' + esc(cap(user().role)) + ') cannot open ' + esc(pageLabel) + '.</p>' +
            '<p><a class="btn btn-blue" href="' + (session ? session.home : 'login.html') + '">Go to my home page</a></p>' +
            '</div></div>';
    }

    /**
     * Draws the sidebar and the top bar, checks the session and the permission
     * for this screen. Returns true when the page may continue loading data.
     */
    async function shell(pageKey, title) {
        try {
            await whoami();
        } catch (e) {
            window.location = 'login.html';
            return false;
        }

        if (!can(pageKey, 'view')) {
            buildSidebar(pageKey);
            buildTopbar(title);
            notAllowed(session.labels[pageKey] || title);
            return false;
        }

        buildSidebar(pageKey);
        buildTopbar(title);

        if (session.user.role !== 'admin') {
            document.querySelectorAll('.admin-only').forEach((el) => el.remove());
        }
        document.querySelectorAll('.js-today').forEach((el) => {
            el.textContent = new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        });

        const modal = document.getElementById('ar-modal');
        if (modal) {
            modal.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => closeModal('ar-modal')));
            modal.addEventListener('click', (ev) => { if (ev.target === modal) closeModal('ar-modal'); });
        }

        return true;
    }

    return {
        api, get, can, user, whoami, shell, logout,
        esc, money, int, date, dateTime, badge, toast,
        renderTable, renderPagination,
        openModal, closeModal, formValues,
        lineChart, barChart, donutChart, legend, emptyChart, palette,
        fillSelect, STATUS_LABEL,
        get session() { return session; },
    };
})();
