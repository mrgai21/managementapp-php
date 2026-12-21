<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('cities');

$title = 'Cities';
$pageKey = 'cities';
$canAdd = can('cities', 'add');
$canEdit = can('cities', 'edit');

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Manage Cities</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canAdd): ?>
            <button class="btn btn-primary" id="btn-new">New city</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="field grow">
            <label for="f-q">Search</label>
            <input type="search" id="f-q" placeholder="City or governorate">
        </div>
        <div class="field">
            <label for="f-gov">Governorate</label>
            <select id="f-gov"><option value="">All governorates</option></select>
        </div>
        <button class="btn btn-blue" id="btn-filter">Search</button>
    </div>

    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>City</th>
                <th>Governorate</th>
                <th class="num">Shipping fee</th>
                <th class="num">Pickup fee</th>
                <th class="num">Orders</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="cities-body"></tbody>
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
    const state = { page: 1, q: '', governorate_id: '' };
    let lookups = { governorates: [] };
    const body = document.getElementById('cities-body');

    async function load() {
        const data = await AR.get('api/cities.php', Object.assign({ action: 'list' }, state));
        AR.renderTable(body, data.cities, [
            { label: 'City', render: (r) => '<strong>' + AR.esc(r.name) + '</strong>' },
            { label: 'Governorate', render: (r) => AR.esc(r.governorate_name) },
            { label: 'Shipping fee', num: true, render: (r) => AR.money(r.shipping_fee) },
            { label: 'Pickup fee', num: true, render: (r) => AR.money(r.pickup_fee) },
            { label: 'Orders', num: true, render: (r) => r.orders_count },
            { label: 'Status', render: (r) => AR.badge(r.status) },
            { label: '', render: (r) => (CAN_EDIT
                ? '<button class="btn btn-ghost btn-sm" data-edit="' + r.id + '">Edit</button> ' +
                  '<button class="btn btn-ghost btn-sm" data-toggle="' + r.id + '">' + (r.status === 'active' ? 'Disable' : 'Enable') + '</button>'
                : '') }
        ], 'No cities yet.');

        body.querySelectorAll('[data-edit]').forEach((b) => b.addEventListener('click', () => openForm(Number(b.dataset.edit))));
        body.querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', async () => {
            try {
                await AR.api('api/cities.php?action=toggle', { method: 'POST', body: { id: Number(b.dataset.toggle) } });
                load();
            } catch (e) { AR.toast(e.message, true); }
        }));

        AR.renderPagination(document.getElementById('paging'), data.paging, (p) => { state.page = p; load(); });
    }

    async function openForm(id) {
        let city = {};
        if (id) {
            const data = await AR.get('api/cities.php', { action: 'get', id: id });
            city = data.city;
        }
        document.getElementById('ar-modal-title').textContent = id ? 'Edit city' : 'Add new city';
        document.getElementById('ar-modal-body').innerHTML =
            '<form id="city-form" class="form-grid">' +
                '<div class="field"><label>Governorate</label><select name="governorate_id" required>' +
                    lookups.governorates.map((g) => '<option value="' + g.id + '"' + (Number(city.governorate_id) === Number(g.id) ? ' selected' : '') + '>' + AR.esc(g.name) + '</option>').join('') + '</select></div>' +
                '<div class="field"><label>City name</label><input name="name" required value="' + AR.esc(city.name || '') + '"></div>' +
                '<div class="field"><label>Shipping fee (EGP)</label><input name="shipping_fee" type="number" step="0.01" min="0" value="' + (city.shipping_fee || 0) + '"></div>' +
                '<div class="field"><label>Pickup fee (EGP)</label><input name="pickup_fee" type="number" step="0.01" min="0" value="' + (city.pickup_fee || 0) + '"></div>' +
                '<div class="field"><label>Status</label><select name="status">' +
                    '<option value="active"' + (city.status !== 'inactive' ? ' selected' : '') + '>Active</option>' +
                    '<option value="inactive"' + (city.status === 'inactive' ? ' selected' : '') + '>Inactive</option></select></div>' +
            '</form>';

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '<button class="btn btn-primary" id="btn-save">Save city</button><button class="btn btn-ghost" data-close>Cancel</button>';
        foot.querySelector('[data-close]').addEventListener('click', () => AR.closeModal('ar-modal'));
        document.getElementById('btn-save').addEventListener('click', async () => {
            const values = AR.formValues(document.getElementById('city-form'));
            values.id = id || 0;
            try {
                await AR.api('api/cities.php?action=save', { method: 'POST', body: values });
                AR.closeModal('ar-modal');
                AR.toast('City saved.');
                load();
            } catch (e) { AR.toast(e.message, true); }
        });
        AR.openModal('ar-modal');
    }

    document.getElementById('btn-filter').addEventListener('click', () => {
        state.q = document.getElementById('f-q').value;
        state.governorate_id = document.getElementById('f-gov').value;
        state.page = 1;
        load();
    });
    if (document.getElementById('btn-new')) document.getElementById('btn-new').addEventListener('click', () => openForm(0));

    (async function boot() {
        lookups = await AR.get('api/lookups.php');
        AR.fillSelect(document.getElementById('f-gov'), lookups.governorates, 'id', 'name', 'All governorates');
        await load();
    })().catch((e) => AR.toast(e.message, true));
})();
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
