/* ============================================================
   AL-ARABI Shipment System - shared front-end helpers
   Plain JavaScript, no framework, no build step.
   ============================================================ */

const AR = (() => {
    const csrf = document.querySelector('meta[name="csrf"]')?.content || '';

    /* ------------------------------------------------ http */
    async function api(path, options = {}) {
        const opts = {
            method: options.method || 'GET',
            headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' },
            credentials: 'same-origin',
        };
        if (options.body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(options.body);
        }
        const res = await fetch(path, opts);
        let data = null;
        try {
            data = await res.json();
        } catch (e) {
            throw new Error('The server did not return a valid answer (HTTP ' + res.status + ').');
        }
        if (!res.ok || data.ok === false) {
            throw new Error(data && data.error ? data.error : 'Request failed (HTTP ' + res.status + ').');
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
    function tableHead(columns) {
        return '<thead><tr>' + columns.map((c) =>
            '<th class="' + (c.num ? 'num' : '') + '">' + esc(c.label) + '</th>').join('') + '</tr></thead>';
    }

    /**
     * columns: [{label, num, render(row)}]
     */
    function renderTable(tbody, rows, columns, emptyText = 'No records yet.') {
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

    function wireModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => closeModal(id)));
        el.addEventListener('click', (ev) => { if (ev.target === el) closeModal(id); });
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

    function fillForm(form, values) {
        Object.entries(values || {}).forEach(([key, value]) => {
            const field = form.elements[key];
            if (!field) return;
            if (field instanceof RadioNodeList) {
                [...field].forEach((r) => { r.checked = String(r.value) === String(value); });
            } else if (field.type === 'checkbox') {
                field.checked = Boolean(Number(value));
            } else {
                field.value = value === null || value === undefined ? '' : value;
            }
        });
    }

    /* ------------------------------------------------ charts (inline SVG) */
    const palette = ['#1565c0', '#00a6a6', '#e5a11a', '#2e9b61', '#d64545', '#64748b'];

    function emptyChart(el, text = 'No data yet') {
        el.innerHTML = '<div class="empty-row">' + esc(text) + '</div>';
    }

    function lineChart(el, labels, series) {
        if (!labels.length) return emptyChart(el);
        const W = 640, H = 260, padL = 46, padR = 14, padT = 16, padB = 30;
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

    return {
        api, get, esc, money, int, date, dateTime, badge, toast,
        renderTable, tableHead, renderPagination,
        openModal, closeModal, wireModal, formValues, fillForm,
        lineChart, barChart, donutChart, legend, emptyChart, palette,
        fillSelect, STATUS_LABEL,
    };
})();
