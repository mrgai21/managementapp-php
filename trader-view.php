<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('trader_view');

$title = 'Trader View';
$pageKey = 'trader_view';
$user = current_user();
$canAdd = can('orders', 'add');
$isAdmin = $user['role'] === 'admin';

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Trader View</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canAdd): ?>
            <button class="btn btn-primary" id="btn-new-order">New order</button>
        <?php endif; ?>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-icon bg-blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>
        </div>
        <div>
            <div class="stat-label">Total orders</div>
            <div class="stat-value" id="stat-total">-</div>
            <div class="stat-note">all time</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M8.5 12.5l2.5 2.5 4.5-5"/></svg>
        </div>
        <div>
            <div class="stat-label">Delivered</div>
            <div class="stat-value" id="stat-delivered">-</div>
            <div class="stat-note">cash collected</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-teal">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/></svg>
        </div>
        <div>
            <div class="stat-label">On the way</div>
            <div class="stat-value" id="stat-shipping">-</div>
            <div class="stat-note">with the courier</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-red">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M9 9l6 6M15 9l-6 6"/></svg>
        </div>
        <div>
            <div class="stat-label">Returned</div>
            <div class="stat-value" id="stat-cancelled">-</div>
            <div class="stat-note">refused by the customer</div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div class="panel-title">My orders</div>
        <?php if ($isAdmin): ?>
            <div class="field" style="margin:0; min-width:220px">
                <select id="f-trader"><option value="">All traders</option></select>
            </div>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>#</th>
                <th>Order</th>
                <th>Customer</th>
                <th>City</th>
                <th class="num">Order cost</th>
                <th class="num">Shipping</th>
                <th>Status</th>
                <th>Date</th>
            </tr>
            </thead>
            <tbody id="orders-body"></tbody>
        </table>
    </div>
    <div class="pagination" id="paging"></div>
</div>
<?php
$content = ob_get_clean();

$canAddJs = $canAdd ? 'true' : 'false';
$isAdminJs = $isAdmin ? 'true' : 'false';

$pageScript = <<<JS
<script>
(function () {
    const CAN_ADD = $canAddJs, IS_ADMIN = $isAdminJs;
    const state = { page: 1, trader_id: '' };
    let lookups = { cities: [], regions: [], governorates: [], traders: [] };
    const body = document.getElementById('orders-body');

    async function loadStats() {
        const data = await AR.get('api/dashboard.php');
        if (data.empty) return;
        document.getElementById('stat-total').textContent = data.total;
        document.getElementById('stat-delivered').textContent = data.counts.delivered || 0;
        document.getElementById('stat-shipping').textContent = data.counts.shipping || 0;
        document.getElementById('stat-cancelled').textContent = data.counts.cancelled || 0;
    }

    async function loadOrders() {
        const data = await AR.get('api/orders.php', Object.assign({ action: 'list' }, state));
        AR.renderTable(body, data.orders, [
            { label: '#', render: (r, i) => String(r.id) },
            { label: 'Order', render: (r) => '<strong class="nowrap">' + AR.esc(r.order_no) + '</strong>' },
            { label: 'Customer', render: (r) => AR.esc(r.customer_name) + '<div class="small muted">' + AR.esc(r.phone1) + '</div>' },
            { label: 'City', render: (r) => AR.esc(r.city_name) },
            { label: 'Order cost', num: true, render: (r) => AR.money(r.order_cost) },
            { label: 'Shipping', num: true, render: (r) => AR.money(r.shipping_fee) },
            { label: 'Status', render: (r) => AR.badge(r.status) },
            { label: 'Date', render: (r) => '<span class="nowrap">' + AR.date(r.created_at) + '</span>' }
        ], 'You have no orders yet.');
        AR.renderPagination(document.getElementById('paging'), data.paging, (p) => { state.page = p; loadOrders(); });
    }

    function openNewOrder() {
        document.getElementById('ar-modal-title').textContent = 'New order';
        document.getElementById('ar-modal-body').innerHTML =
            '<form id="tv-form" class="form-grid">' +
                '<div class="form-section">Customer</div>' +
                '<div class="field"><label>Customer name</label><input name="customer_name" required></div>' +
                '<div class="field"><label>Phone</label><input name="phone1" required placeholder="01xxxxxxxxx"></div>' +
                '<div class="field"><label>Second phone</label><input name="phone2" placeholder="Optional"></div>' +
                '<div class="field"><label>Email</label><input name="email" type="email" placeholder="Optional"></div>' +
                '<div class="field"><label>Governorate</label><select name="governorate_id" id="tv-gov">' +
                    lookups.governorates.map((g) => '<option value="' + g.id + '">' + AR.esc(g.name) + '</option>').join('') + '</select></div>' +
                '<div class="field"><label>City</label><select name="city_id" id="tv-city" required></select></div>' +
                '<div class="field"><label>Region</label><select name="region_id" id="tv-region"><option value="">-</option></select></div>' +
                '<div class="field"><label>Address</label><input name="address"></div>' +
                '<div class="field"><label>Delivery type</label><select name="delivery_type">' +
                    '<option value="branch">Pickup from branch</option><option value="pickup">Pickup by customer</option><option value="home">Home delivery</option>' +
                '</select></div>' +
                '<div class="field"><label>Paying type</label><select name="paying_type">' +
                    '<option value="cod">Cash on delivery</option><option value="bank">Bank transfer</option><option value="card">Card</option>' +
                '</select></div>' +

                '<div class="form-section">Products</div>' +
                '<div class="span-2"><div class="table-wrap"><table class="data"><thead><tr>' +
                    '<th>Product name</th><th style="width:90px">Qty</th><th style="width:110px">Weight (kg)</th><th style="width:60px"></th>' +
                '</tr></thead><tbody id="tv-items"></tbody></table></div>' +
                '<button type="button" class="btn btn-ghost btn-sm" id="tv-add-item" style="margin-top:8px">Add product line</button></div>' +

                '<div class="form-section">Money</div>' +
                '<div class="field"><label>Order cost (goods value)</label><input name="order_cost" type="number" step="0.01" min="0" value="0"></div>' +
                '<div class="field"><label>Shipping fee</label><input id="tv-ship" value="0.00" readonly></div>' +
                '<div class="field span-2"><label>Notes</label><textarea name="notes"></textarea></div>' +
            '</form>';

        const form = document.getElementById('tv-form');
        const citySel = form.querySelector('#tv-city');
        const regionSel = form.querySelector('#tv-region');
        const ship = form.querySelector('#tv-ship');

        function refreshCities() {
            const govId = Number(form.querySelector('#tv-gov').value);
            citySel.innerHTML = lookups.cities.filter((c) => Number(c.governorate_id) === govId)
                .map((c) => '<option value="' + c.id + '">' + AR.esc(c.name) + '</option>').join('');
            refreshRegions();
        }
        function refreshRegions() {
            const cityId = Number(citySel.value);
            regionSel.innerHTML = '<option value="">-</option>' + lookups.regions.filter((r) => Number(r.city_id) === cityId)
                .map((r) => '<option value="' + r.id + '">' + AR.esc(r.name) + '</option>').join('');
            refreshPrice();
        }
        function refreshPrice() {
            const city = lookups.cities.find((c) => Number(c.id) === Number(citySel.value));
            const region = lookups.regions.find((r) => Number(r.id) === Number(regionSel.value));
            ship.value = Number(region ? region.shipping_fee : (city ? city.shipping_fee : 0)).toFixed(2);
        }
        function addRow() {
            const tr = document.createElement('tr');
            tr.innerHTML = '<td><input placeholder="Product name"></td><td><input type="number" min="1" value="1"></td>' +
                '<td><input type="number" min="0" step="0.001" value="0"></td><td><button type="button" class="btn btn-ghost btn-sm">x</button></td>';
            tr.querySelector('button').addEventListener('click', () => tr.remove());
            document.getElementById('tv-items').appendChild(tr);
        }

        form.querySelector('#tv-gov').addEventListener('change', refreshCities);
        citySel.addEventListener('change', refreshRegions);
        regionSel.addEventListener('change', refreshPrice);
        document.getElementById('tv-add-item').addEventListener('click', addRow);
        refreshCities();
        addRow();

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '<button class="btn btn-primary" id="tv-save">Add order</button><button class="btn btn-ghost" data-close>Cancel</button>';
        foot.querySelector('[data-close]').addEventListener('click', () => AR.closeModal('ar-modal'));
        document.getElementById('tv-save').addEventListener('click', async () => {
            const values = AR.formValues(form);
            values.items = [...document.querySelectorAll('#tv-items tr')].map((tr) => {
                const inputs = tr.querySelectorAll('input');
                return { product_name: inputs[0].value, quantity: inputs[1].value, weight_kg: inputs[2].value };
            }).filter((it) => it.product_name.trim() !== '');
            if (IS_ADMIN && document.getElementById('f-trader') && document.getElementById('f-trader').value) {
                values.trader_id = document.getElementById('f-trader').value;
            }
            try {
                await AR.api('api/orders.php?action=create', { method: 'POST', body: values });
                AR.closeModal('ar-modal');
                AR.toast('Order created.');
                loadOrders();
                loadStats();
            } catch (e) { AR.toast(e.message, true); }
        });

        AR.openModal('ar-modal');
    }

    if (document.getElementById('btn-new-order')) document.getElementById('btn-new-order').addEventListener('click', openNewOrder);
    if (document.getElementById('f-trader')) {
        document.getElementById('f-trader').addEventListener('change', (ev) => {
            state.trader_id = ev.target.value;
            state.page = 1;
            loadOrders();
        });
    }

    (async function boot() {
        lookups = await AR.get('api/lookups.php');
        if (document.getElementById('f-trader')) {
            AR.fillSelect(document.getElementById('f-trader'), lookups.traders, 'id', 'store_name', 'All traders');
        }
        await loadStats();
        await loadOrders();
    })().catch((e) => AR.toast(e.message, true));
})();
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
