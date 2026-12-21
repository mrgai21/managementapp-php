<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('orders');

$title = 'Orders';
$pageKey = 'orders';
$canAdd = can('orders', 'add');
$canEdit = can('orders', 'edit');
$isAdmin = current_user()['role'] === 'admin';
$isTrader = current_user()['role'] === 'trader';

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Manage Orders</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canAdd): ?>
            <button class="btn btn-primary" id="btn-new-order">New order</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="tabs" id="status-tabs">
        <button class="tab active" data-status="">All orders</button>
        <button class="tab" data-status="new">New</button>
        <button class="tab" data-status="pending">Pending</button>
        <button class="tab" data-status="shipping">Out for delivery</button>
        <button class="tab" data-status="delivered">Delivered</button>
        <button class="tab" data-status="cancelled">Cancelled</button>
    </div>

    <div class="filter-bar">
        <div class="field grow">
            <label for="f-q">Search</label>
            <input type="search" id="f-q" placeholder="Order number, customer, phone or trader">
        </div>
        <?php if ($isAdmin): ?>
            <div class="field">
                <label for="f-trader">Trader</label>
                <select id="f-trader"><option value="">All traders</option></select>
            </div>
        <?php endif; ?>
        <div class="field">
            <label for="f-city">City</label>
            <select id="f-city"><option value="">All cities</option></select>
        </div>
        <?php if ($isAdmin): ?>
            <div class="field">
                <label for="f-agent">Delivery agent</label>
                <select id="f-agent"><option value="">All agents</option></select>
            </div>
        <?php endif; ?>
        <div class="field">
            <label for="f-from">From</label>
            <input type="date" id="f-from">
        </div>
        <div class="field">
            <label for="f-to">To</label>
            <input type="date" id="f-to">
        </div>
        <button class="btn btn-blue" id="btn-filter">Search</button>
        <button class="btn btn-ghost" id="btn-reset">Reset</button>
    </div>

    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>Order</th>
                <th>Trader</th>
                <th>Customer</th>
                <th>City</th>
                <th class="num">Order cost</th>
                <th class="num">Shipping</th>
                <th>Agent</th>
                <th>Status</th>
                <th>Date</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="orders-body"></tbody>
        </table>
    </div>
    <div class="pagination" id="orders-paging"></div>
</div>
<?php
$content = ob_get_clean();

$role = current_user()['role'];
$canAddJs = $canAdd ? 'true' : 'false';
$canEditJs = $canEdit ? 'true' : 'false';
$isAdminJs = $isAdmin ? 'true' : 'false';
$isTraderJs = $isTrader ? 'true' : 'false';

$pageScript = <<<JS
<script>
(function () {
    const CAN_ADD = $canAddJs;
    const CAN_EDIT = $canEditJs;
    const IS_ADMIN = $isAdminJs;
    const IS_TRADER = $isTraderJs;

    const state = { page: 1, status: '', q: '', trader_id: '', agent_id: '', city_id: '', date_from: '', date_to: '' };
    let lookups = { traders: [], cities: [], regions: [], agents: [], governorates: [], branches: [], prices: [] };

    const body = document.getElementById('orders-body');

    function filters() {
        return {
            page: state.page, status: state.status, q: state.q,
            trader_id: state.trader_id, agent_id: state.agent_id, city_id: state.city_id,
            date_from: state.date_from, date_to: state.date_to
        };
    }

    async function loadOrders() {
        const data = await AR.get('api/orders.php', Object.assign({ action: 'list' }, filters()));
        AR.renderTable(body, data.orders, [
            { label: 'Order', render: (r) => '<strong class="nowrap">' + AR.esc(r.order_no) + '</strong>' },
            { label: 'Trader', render: (r) => AR.esc(r.store_name) },
            { label: 'Customer', render: (r) => AR.esc(r.customer_name) + '<div class="small muted">' + AR.esc(r.phone1) + '</div>' },
            { label: 'City', render: (r) => AR.esc(r.city_name) },
            { label: 'Order cost', num: true, render: (r) => AR.money(r.order_cost) },
            { label: 'Shipping', num: true, render: (r) => AR.money(r.shipping_fee) },
            { label: 'Agent', render: (r) => r.agent_name ? AR.esc(r.agent_name) : '<span class="muted">-</span>' },
            { label: 'Status', render: (r) => AR.badge(r.status) },
            { label: 'Date', render: (r) => '<span class="nowrap">' + AR.date(r.created_at) + '</span>' },
            { label: '', render: (r) => '<button class="btn btn-ghost btn-sm" data-open="' + r.id + '">View</button>' }
        ], 'No orders match these filters.');

        body.querySelectorAll('[data-open]').forEach((btn) => {
            btn.addEventListener('click', () => openOrder(Number(btn.dataset.open)));
        });

        AR.renderPagination(document.getElementById('orders-paging'), data.paging, (p) => {
            state.page = p;
            loadOrders();
        });
    }

    /* ---------------------------------------------------- order detail */
    async function openOrder(id) {
        const data = await AR.get('api/orders.php', { action: 'get', id: id });
        const o = data.order;
        const rows = data.items.map((it) => (
            '<tr><td>' + AR.esc(it.product_name) + '</td><td class="num">' + it.quantity + '</td><td class="num">' + Number(it.weight_kg).toFixed(3) + '</td></tr>'
        )).join('') || '<tr><td colspan="3" class="empty-row">No items recorded.</td></tr>';

        const history = data.history.map((h) => (
            '<div class="feed-item"><div class="feed-dot">&#9679;</div><div class="feed-text"><strong>' +
            AR.esc(AR.STATUS_LABEL[h.status] || h.status) + '</strong> - ' + AR.esc(h.note || '') +
            '<div class="small muted">' + AR.esc(h.by_name || 'system') + '</div></div>' +
            '<div class="feed-time">' + AR.dateTime(h.created_at) + '</div></div>'
        )).join('') || '<div class="empty-row">No history.</div>';

        document.getElementById('ar-modal-title').textContent = 'Order ' + o.order_no;
        document.getElementById('ar-modal-body').innerHTML =
            '<div class="grid-2" style="gap:16px">' +
                '<div>' +
                    '<div class="field"><label>Customer</label><div>' + AR.esc(o.customer_name) + ' &middot; ' + AR.esc(o.phone1) + '</div></div>' +
                    '<div class="field"><label>Address</label><div>' + AR.esc(o.address || '-') + ', ' + AR.esc(o.region_name || '') + ' ' + AR.esc(o.city_name) + '</div></div>' +
                    '<div class="field"><label>Trader</label><div>' + AR.esc(o.store_name) + '</div></div>' +
                    '<div class="field"><label>Agent</label><div>' + AR.esc(o.agent_name || 'not assigned') + '</div></div>' +
                    '<div class="field"><label>Delivery / shipping / payment</label><div>' + AR.esc(o.delivery_type) + ' &middot; ' + AR.esc(o.shipping_type) + ' &middot; ' + AR.esc(o.paying_type) + '</div></div>' +
                '</div>' +
                '<div>' +
                    '<div class="field"><label>Money</label><div class="small">' +
                        'Order cost: <strong>' + AR.money(o.order_cost) + '</strong><br>' +
                        'Shipping fee: <strong>' + AR.money(o.shipping_fee) + '</strong><br>' +
                        'COD fee (1%): <strong>' + AR.money(o.cod_fee) + '</strong><br>' +
                        'Handling fee (' + o.receive_fee_pct + '%): <strong>' + AR.money(o.handling_fee) + '</strong><br>' +
                        'Rejection fee: <strong>' + AR.money(o.rejection_fee) + '</strong><br>' +
                        'Agent commission: <strong>' + AR.money(o.agent_commission) + '</strong>' +
                    '</div></div>' +
                    '<div class="field"><label>Status</label><div>' + AR.badge(o.status) + '</div></div>' +
                '</div>' +
            '</div>' +
            '<h4 style="margin:10px 0 6px">Products</h4>' +
            '<div class="table-wrap"><table class="data"><thead><tr><th>Product</th><th class="num">Qty</th><th class="num">Weight (kg)</th></tr></thead><tbody>' + rows + '</tbody></table></div>' +
            '<h4 style="margin:14px 0 6px">History</h4><div class="feed">' + history + '</div>';

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '';

        if (CAN_EDIT && !IS_TRADER && o.status !== 'delivered' && o.status !== 'cancelled') {
            const nextSteps = { new: 'pending', pending: 'shipping', shipping: 'delivered' };
            const labels = { pending: 'Confirm', shipping: 'Hand out to agent', delivered: 'Mark delivered' };
            const next = nextSteps[o.status];
            if (next) {
                const b = document.createElement('button');
                b.className = 'btn btn-green';
                b.textContent = labels[next];
                b.addEventListener('click', () => changeStatus(o.id, next));
                foot.appendChild(b);
            }
            const c = document.createElement('button');
            c.className = 'btn btn-danger';
            c.textContent = 'Cancel order';
            c.addEventListener('click', () => changeStatus(o.id, 'cancelled'));
            foot.appendChild(c);
        }

        if (CAN_EDIT && !IS_TRADER && o.status === 'pending' && IS_ADMIN) {
            const wrap = document.createElement('div');
            wrap.style.cssText = 'display:flex; gap:8px; align-items:center; margin-inline-start:auto';
            wrap.innerHTML = '<label class="small">Assign agent</label><select id="assign-agent" class="filter-select" style="padding:8px;border-radius:8px;border:1px solid var(--border)">' +
                '<option value="">-</option>' +
                lookups.agents.map((a) => '<option value="' + a.id + '"' + (Number(o.agent_id) === Number(a.id) ? ' selected' : '') + '>' + AR.esc(a.agent_name) + '</option>').join('') +
                '</select><button class="btn btn-blue btn-sm" id="btn-assign">Save</button>';
            foot.appendChild(wrap);
            wrap.querySelector('#btn-assign').addEventListener('click', () => {
                const agentId = Number(wrap.querySelector('#assign-agent').value) || 0;
                changeStatus(o.id, o.status === 'new' ? 'pending' : o.status, agentId);
            });
        }

        AR.openModal('ar-modal');
    }

    async function changeStatus(id, status, agentId) {
        try {
            await AR.api('api/orders.php?action=status', { method: 'POST', body: { id: id, status: status, agent_id: agentId || 0 } });
            AR.closeModal('ar-modal');
            AR.toast('Order updated.');
            loadOrders();
        } catch (e) {
            AR.toast(e.message, true);
        }
    }

    /* ---------------------------------------------------- new order */
    function priceFor(traderId, cityId, regionId) {
        const special = lookups.traders.find((t) => Number(t.id) === Number(traderId));
        const city = lookups.cities.find((c) => Number(c.id) === Number(cityId));
        const region = lookups.regions.find((r) => Number(r.id) === Number(regionId));
        const specialPrice = (lookups.prices || []).find((p) => Number(p.trader_id) === Number(traderId) && Number(p.city_id) === Number(cityId));
        if (specialPrice) return Number(specialPrice.price);
        if (region) return Number(region.shipping_fee);
        if (city) return Number(city.shipping_fee);
        return 0;
    }

    function openNewOrder() {
        const traderOptions = lookups.traders.map((t) => '<option value="' + t.id + '">' + AR.esc(t.store_name) + '</option>').join('');
        const govOptions = lookups.governorates.map((g) => '<option value="' + g.id + '">' + AR.esc(g.name) + '</option>').join('');
        const branchOptions = lookups.branches.map((b) => '<option value="' + b.id + '">' + AR.esc(b.name) + '</option>').join('');

        document.getElementById('ar-modal-title').textContent = 'Add new order';
        document.getElementById('ar-modal-body').innerHTML =
            '<form id="order-form" class="form-grid">' +
                '<div class="form-section">Trader and shipping data</div>' +
                (IS_TRADER ? '' :
                '<div class="field"><label for="o-trader">Trader</label><select id="o-trader" name="trader_id" required>' + traderOptions + '</select></div>') +
                '<div class="field"><label for="o-branch">Branch</label><select id="o-branch" name="branch_id">' + branchOptions + '</select></div>' +
                '<div class="field"><label for="o-delivery">Delivery type</label><select id="o-delivery" name="delivery_type">' +
                    '<option value="home">Home delivery</option><option value="branch">Pickup from branch</option><option value="pickup">Pickup by customer</option>' +
                '</select></div>' +
                '<div class="field"><label for="o-shipping">Shipping type</label><select id="o-shipping" name="shipping_type">' +
                    '<option value="normal">Normal shipping</option><option value="two_days">Shipping in 2 days</option>' +
                    '<option value="24h">Shipping in 24h</option><option value="on_branch">Shipping on branch</option>' +
                '</select></div>' +

                '<div class="form-section">Customer data</div>' +
                '<div class="field"><label for="o-name">Customer name</label><input id="o-name" name="customer_name" required></div>' +
                '<div class="field"><label for="o-phone1">Phone</label><input id="o-phone1" name="phone1" required placeholder="01xxxxxxxxx"></div>' +
                '<div class="field"><label for="o-phone2">Second phone</label><input id="o-phone2" name="phone2" placeholder="Optional"></div>' +
                '<div class="field"><label for="o-email">Email</label><input id="o-email" name="email" type="email" placeholder="Optional"></div>' +
                '<div class="field"><label for="o-gov">Governorate</label><select id="o-gov" name="governorate_id">' + govOptions + '</select></div>' +
                '<div class="field"><label for="o-city">City</label><select id="o-city" name="city_id" required></select></div>' +
                '<div class="field"><label for="o-region">Region</label><select id="o-region" name="region_id"><option value="">-</option></select></div>' +
                '<div class="field"><label for="o-address">Address</label><input id="o-address" name="address"></div>' +
                '<div class="field check span-2"><input type="checkbox" id="o-inside" name="inside_street" value="1"><label for="o-inside">Inside street</label></div>' +

                '<div class="form-section">Money</div>' +
                '<div class="field"><label for="o-cost">Order cost (goods value)</label><input id="o-cost" name="order_cost" type="number" step="0.01" min="0" value="0"></div>' +
                '<div class="field"><label>Shipping fee (zone price)</label><input id="o-ship" value="0.00" readonly></div>' +
                '<div class="field"><label for="o-paying">Paying type</label><select id="o-paying" name="paying_type">' +
                    '<option value="cod">Cash on delivery</option><option value="bank">Bank transfer</option><option value="card">Card</option>' +
                '</select></div>' +
                '<div class="field"><label for="o-agent">Assign agent</label><select id="o-agent" name="agent_id"><option value="">-</option>' +
                    lookups.agents.map((a) => '<option value="' + a.id + '">' + AR.esc(a.agent_name) + '</option>').join('') + '</select></div>' +

                '<div class="form-section">Products</div>' +
                '<div class="span-2"><div class="table-wrap"><table class="data"><thead><tr>' +
                    '<th>Product name</th><th style="width:90px">Qty</th><th style="width:110px">Weight (kg)</th><th style="width:60px"></th>' +
                '</tr></thead><tbody id="items-body"></tbody></table></div>' +
                '<button type="button" class="btn btn-ghost btn-sm" id="btn-add-item" style="margin-top:8px">Add product line</button></div>' +

                '<div class="field span-2"><label for="o-notes">Notes</label><textarea id="o-notes" name="notes"></textarea></div>' +
            '</form>';

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '<button class="btn btn-primary" id="btn-save-order">Add order</button>' +
            '<button class="btn btn-ghost" data-close>Cancel</button>';

        const form = document.getElementById('order-form');
        const citySelect = form.querySelector('#o-city');
        const regionSelect = form.querySelector('#o-region');
        const shipInput = form.querySelector('#o-ship');

        function refreshCities() {
            const govId = Number(form.querySelector('#o-gov').value);
            const cities = lookups.cities.filter((c) => Number(c.governorate_id) === govId);
            citySelect.innerHTML = cities.map((c) => '<option value="' + c.id + '">' + AR.esc(c.name) + '</option>').join('');
            refreshRegions();
        }

        function refreshRegions() {
            const cityId = Number(citySelect.value);
            const regions = lookups.regions.filter((r) => Number(r.city_id) === cityId);
            regionSelect.innerHTML = '<option value="">-</option>' + regions.map((r) => '<option value="' + r.id + '">' + AR.esc(r.name) + '</option>').join('');
            refreshPrice();
        }

        function refreshPrice() {
            const traderId = form.querySelector('#o-trader') ? Number(form.querySelector('#o-trader').value) : 0;
            const cityId = Number(citySelect.value);
            const regionId = Number(regionSelect.value);
            const fee = priceFor(traderId, cityId, regionId);
            shipInput.value = Number(fee).toFixed(2);
        }

        function addItemRow() {
            const tr = document.createElement('tr');
            tr.innerHTML = '<td><input placeholder="Product name"></td>' +
                '<td><input type="number" min="1" value="1"></td>' +
                '<td><input type="number" min="0" step="0.001" value="0"></td>' +
                '<td><button type="button" class="btn btn-ghost btn-sm">x</button></td>';
            tr.querySelector('button').addEventListener('click', () => tr.remove());
            document.getElementById('items-body').appendChild(tr);
        }

        form.querySelector('#o-gov').addEventListener('change', refreshCities);
        citySelect.addEventListener('change', refreshRegions);
        regionSelect.addEventListener('change', refreshPrice);
        if (form.querySelector('#o-trader')) form.querySelector('#o-trader').addEventListener('change', refreshPrice);
        document.getElementById('btn-add-item').addEventListener('click', addItemRow);

        refreshCities();
        addItemRow();
        addItemRow();

        foot.querySelector('[data-close]').addEventListener('click', () => AR.closeModal('ar-modal'));
        document.getElementById('btn-save-order').addEventListener('click', async () => {
            const values = AR.formValues(form);
            values.items = [...document.querySelectorAll('#items-body tr')].map((tr) => {
                const inputs = tr.querySelectorAll('input');
                return { product_name: inputs[0].value, quantity: inputs[1].value, weight_kg: inputs[2].value };
            }).filter((it) => it.product_name.trim() !== '');

            try {
                await AR.api('api/orders.php?action=create', { method: 'POST', body: values });
                AR.closeModal('ar-modal');
                AR.toast('Order created.');
                state.page = 1;
                loadOrders();
            } catch (e) {
                AR.toast(e.message, true);
            }
        });

        AR.openModal('ar-modal');
    }

    /* ---------------------------------------------------- wiring */
    document.querySelectorAll('#status-tabs .tab').forEach((tab) => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('#status-tabs .tab').forEach((t) => t.classList.remove('active'));
            tab.classList.add('active');
            state.status = tab.dataset.status;
            state.page = 1;
            loadOrders();
        });
    });

    document.getElementById('btn-filter').addEventListener('click', () => {
        state.q = document.getElementById('f-q').value;
        state.city_id = document.getElementById('f-city').value;
        state.date_from = document.getElementById('f-from').value;
        state.date_to = document.getElementById('f-to').value;
        if (document.getElementById('f-trader')) state.trader_id = document.getElementById('f-trader').value;
        if (document.getElementById('f-agent')) state.agent_id = document.getElementById('f-agent').value;
        state.page = 1;
        loadOrders();
    });

    document.getElementById('btn-reset').addEventListener('click', () => {
        ['f-q', 'f-from', 'f-to'].forEach((id) => { document.getElementById(id).value = ''; });
        ['f-city', 'f-trader', 'f-agent'].forEach((id) => { const el = document.getElementById(id); if (el) el.value = ''; });
        Object.assign(state, { page: 1, status: '', q: '', trader_id: '', agent_id: '', city_id: '', date_from: '', date_to: '' });
        document.querySelectorAll('#status-tabs .tab').forEach((t) => t.classList.remove('active'));
        document.querySelector('#status-tabs .tab').classList.add('active');
        loadOrders();
    });

    document.getElementById('f-q').addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter') document.getElementById('btn-filter').click();
    });

    if (document.getElementById('btn-new-order')) {
        document.getElementById('btn-new-order').addEventListener('click', openNewOrder);
    }

    (async function boot() {
        try {
            lookups = await AR.get('api/lookups.php');
            AR.fillSelect(document.getElementById('f-city'), lookups.cities, 'id', 'name', 'All cities');
            if (document.getElementById('f-trader')) AR.fillSelect(document.getElementById('f-trader'), lookups.traders, 'id', 'store_name', 'All traders');
            if (document.getElementById('f-agent')) AR.fillSelect(document.getElementById('f-agent'), lookups.agents, 'id', 'agent_name', 'All agents');
            const params = new URLSearchParams(location.search);
            const initialQuery = params.get('q');
            if (initialQuery) {
                state.q = initialQuery;
                document.getElementById('f-q').value = initialQuery;
            }
            await loadOrders();
            if (params.get('new') === '1' && CAN_ADD) openNewOrder();
        } catch (e) {
            AR.toast(e.message, true);
        }
    })();
})();
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
