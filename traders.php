<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('traders');

$title = 'Traders';
$pageKey = 'traders';
$canAdd = can('traders', 'add');
$canEdit = can('traders', 'edit');

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Manage Traders</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canAdd): ?>
            <button class="btn btn-primary" id="btn-new">New trader</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="field grow">
            <label for="f-q">Search</label>
            <input type="search" id="f-q" placeholder="Trader name, store, email or phone">
        </div>
        <div class="field">
            <label for="f-status">Status</label>
            <select id="f-status">
                <option value="">All</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>
        <button class="btn btn-blue" id="btn-filter">Search</button>
    </div>

    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>Trader</th>
                <th>Store</th>
                <th>Governorate</th>
                <th class="num">Receive fee</th>
                <th class="num">Rejection</th>
                <th class="num">Orders</th>
                <th>Report</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="traders-body"></tbody>
        </table>
    </div>
    <div class="pagination" id="paging"></div>
</div>
<?php
$content = ob_get_clean();

$canAddJs = $canAdd ? 'true' : 'false';
$canEditJs = $canEdit ? 'true' : 'false';

$pageScript = <<<JS
<script>
(function () {
    const CAN_ADD = $canAddJs, CAN_EDIT = $canEditJs;
    const state = { page: 1, q: '', status: '' };
    let lookups = { governorates: [], cities: [] };
    const body = document.getElementById('traders-body');

    async function load() {
        const data = await AR.get('api/traders.php', Object.assign({ action: 'list' }, state));
        AR.renderTable(body, data.traders, [
            { label: 'Trader', render: (r) => '<strong>' + AR.esc(r.name) + '</strong><div class="small muted">' + AR.esc(r.email) + '</div>' },
            { label: 'Store', render: (r) => AR.esc(r.store_name) },
            { label: 'Governorate', render: (r) => AR.esc(r.governorate_name || '-') },
            { label: 'Receive fee', num: true, render: (r) => Number(r.receive_fee_pct).toFixed(2) + '%' },
            { label: 'Rejection', num: true, render: (r) => Number(r.rejection_fee_pct).toFixed(2) + '%' },
            { label: 'Orders', num: true, render: (r) => r.orders_count },
            { label: 'Report', render: (r) => Number(r.send_report) ? '<span class="badge badge-ok">Enabled</span>' : '<span class="badge badge-muted">Off</span>' },
            { label: 'Status', render: (r) => AR.badge(r.status) },
            { label: '', render: (r) => (CAN_EDIT
                ? '<button class="btn btn-ghost btn-sm" data-edit="' + r.id + '">Edit</button> ' +
                  '<button class="btn btn-ghost btn-sm" data-toggle="' + r.id + '">' + (r.status === 'active' ? 'Disable' : 'Enable') + '</button>'
                : '') }
        ], 'No traders yet.');

        body.querySelectorAll('[data-edit]').forEach((b) => b.addEventListener('click', () => openForm(Number(b.dataset.edit))));
        body.querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', async () => {
            try {
                await AR.api('api/traders.php?action=toggle', { method: 'POST', body: { id: Number(b.dataset.toggle) } });
                load();
            } catch (e) { AR.toast(e.message, true); }
        }));

        AR.renderPagination(document.getElementById('paging'), data.paging, (p) => { state.page = p; load(); });
    }

    async function openForm(id) {
        let trader = {}, prices = [];
        if (id) {
            const data = await AR.get('api/traders.php', { action: 'get', id: id });
            trader = data.trader;
            prices = data.prices;
        }

        document.getElementById('ar-modal-title').textContent = id ? 'Edit trader' : 'Add new trader';
        document.getElementById('ar-modal-body').innerHTML =
            '<form id="trader-form" class="form-grid">' +
                '<input type="hidden" name="id" value="' + (id || '') + '">' +
                '<div class="form-section">Account</div>' +
                '<div class="field"><label>Trader name</label><input name="name" required value="' + AR.esc(trader.name || '') + '"></div>' +
                '<div class="field"><label>Store name</label><input name="store_name" required value="' + AR.esc(trader.store_name || '') + '"></div>' +
                '<div class="field"><label>Email (login)</label><input name="email" type="email" required value="' + AR.esc(trader.email || '') + '"></div>' +
                '<div class="field"><label>Phone</label><input name="phone" value="' + AR.esc(trader.phone || '') + '"></div>' +
                '<div class="field"><label>Password</label><input name="password" type="password" placeholder="' + (id ? 'Leave empty to keep' : 'trader123') + '"></div>' +
                '<div class="field"><label>Status</label><select name="status">' +
                    '<option value="active"' + (trader.status !== 'inactive' ? ' selected' : '') + '>Active</option>' +
                    '<option value="inactive"' + (trader.status === 'inactive' ? ' selected' : '') + '>Inactive</option></select></div>' +

                '<div class="form-section">Address</div>' +
                '<div class="field"><label>Governorate</label><select name="governorate_id"><option value="">-</option>' +
                    lookups.governorates.map((g) => '<option value="' + g.id + '"' + (Number(trader.governorate_id) === Number(g.id) ? ' selected' : '') + '>' + AR.esc(g.name) + '</option>').join('') + '</select></div>' +
                '<div class="field"><label>Address</label><input name="address" value="' + AR.esc(trader.address || '') + '"></div>' +

                '<div class="form-section">Pricing</div>' +
                '<div class="field"><label>Receive fee %</label><input name="receive_fee_pct" type="number" step="0.01" min="0" max="100" value="' + (trader.receive_fee_pct || 8) + '"></div>' +
                '<div class="field"><label>Rejection fee %</label><input name="rejection_fee_pct" type="number" step="0.01" min="0" max="100" value="' + (trader.rejection_fee_pct || 2) + '"></div>' +
                '<div class="field check"><input type="checkbox" name="special_pricing" value="1"' + (Number(trader.special_pricing) ? ' checked' : '') + '><label>Special pricing per city</label></div>' +
                '<div class="field check"><input type="checkbox" name="send_report" value="1"' + (Number(trader.send_report) ? ' checked' : '') + '><label>Send the weekly report</label></div>' +
                '<div class="span-2"><div class="table-wrap"><table class="data"><thead><tr><th>City</th><th style="width:140px">Special price</th><th style="width:60px"></th></tr></thead><tbody id="price-body"></tbody></table></div>' +
                '<button type="button" class="btn btn-ghost btn-sm" id="btn-add-price" style="margin-top:8px">Add city price</button></div>' +
            '</form>';

        const priceBody = document.getElementById('price-body');
        function addPriceRow(cityId, price) {
            const tr = document.createElement('tr');
            tr.innerHTML = '<td><select>' + lookups.cities.map((c) => '<option value="' + c.id + '"' + (Number(cityId) === Number(c.id) ? ' selected' : '') + '>' + AR.esc(c.name) + '</option>').join('') + '</select></td>' +
                '<td><input type="number" step="0.01" min="0" value="' + (price || 0) + '"></td>' +
                '<td><button type="button" class="btn btn-ghost btn-sm">x</button></td>';
            tr.querySelector('button').addEventListener('click', () => tr.remove());
            priceBody.appendChild(tr);
        }
        prices.forEach((p) => addPriceRow(p.city_id, p.price));

        document.getElementById('btn-add-price').addEventListener('click', () => addPriceRow(null, 0));

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '<button class="btn btn-primary" id="btn-save">Save trader</button><button class="btn btn-ghost" data-close>Cancel</button>';
        foot.querySelector('[data-close]').addEventListener('click', () => AR.closeModal('ar-modal'));

        document.getElementById('btn-save').addEventListener('click', async () => {
            const form = document.getElementById('trader-form');
            const values = AR.formValues(form);
            values.prices = [...priceBody.querySelectorAll('tr')].map((tr) => ({
                city_id: tr.querySelector('select').value,
                price: tr.querySelector('input').value
            }));
            try {
                await AR.api('api/traders.php?action=save', { method: 'POST', body: values });
                AR.closeModal('ar-modal');
                AR.toast('Trader saved.');
                load();
            } catch (e) { AR.toast(e.message, true); }
        });

        AR.openModal('ar-modal');
    }

    document.getElementById('btn-filter').addEventListener('click', () => {
        state.q = document.getElementById('f-q').value;
        state.status = document.getElementById('f-status').value;
        state.page = 1;
        load();
    });

    if (document.getElementById('btn-new')) document.getElementById('btn-new').addEventListener('click', () => openForm(0));

    (async function boot() {
        lookups = await AR.get('api/lookups.php');
        await load();
    })().catch((e) => AR.toast(e.message, true));
})();
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
