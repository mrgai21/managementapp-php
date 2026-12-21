<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('regions');

$title = 'Regions';
$pageKey = 'regions';
$canAdd = can('regions', 'add');
$canEdit = can('regions', 'edit');

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Manage Regions &amp; Pricing</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canAdd): ?>
            <button class="btn btn-primary" id="btn-new">New region</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="field grow">
            <label for="f-q">Search</label>
            <input type="search" id="f-q" placeholder="Region, city or governorate">
        </div>
        <div class="field">
            <label for="f-city">City</label>
            <select id="f-city"><option value="">All cities</option></select>
        </div>
        <button class="btn btn-blue" id="btn-filter">Search</button>
    </div>

    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>Region</th>
                <th>City</th>
                <th>Governorate</th>
                <th class="num">Shipping fee</th>
                <th class="num">City fee</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="regions-body"></tbody>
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
    const state = { page: 1, q: '', city_id: '' };
    let lookups = { cities: [] };
    const body = document.getElementById('regions-body');

    async function load() {
        const data = await AR.get('api/regions.php', Object.assign({ action: 'list' }, state));
        AR.renderTable(body, data.regions, [
            { label: 'Region', render: (r) => '<strong>' + AR.esc(r.name) + '</strong>' },
            { label: 'City', render: (r) => AR.esc(r.city_name) },
            { label: 'Governorate', render: (r) => AR.esc(r.governorate_name) },
            { label: 'Shipping fee', num: true, render: (r) => AR.money(r.shipping_fee) },
            { label: 'City fee', num: true, render: (r) => AR.money(r.city_fee) },
            { label: 'Status', render: (r) => AR.badge(r.status) },
            { label: '', render: (r) => (CAN_EDIT
                ? '<button class="btn btn-ghost btn-sm" data-edit="' + r.id + '">Edit</button> ' +
                  '<button class="btn btn-ghost btn-sm" data-toggle="' + r.id + '">' + (r.status === 'active' ? 'Disable' : 'Enable') + '</button>'
                : '') }
        ], 'No regions yet.');

        body.querySelectorAll('[data-edit]').forEach((b) => b.addEventListener('click', () => openForm(Number(b.dataset.edit))));
        body.querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', async () => {
            try {
                await AR.api('api/regions.php?action=toggle', { method: 'POST', body: { id: Number(b.dataset.toggle) } });
                load();
            } catch (e) { AR.toast(e.message, true); }
        }));

        AR.renderPagination(document.getElementById('paging'), data.paging, (p) => { state.page = p; load(); });
    }

    async function openForm(id) {
        let region = {};
        if (id) {
            const data = await AR.get('api/regions.php', { action: 'get', id: id });
            region = data.region;
        }
        document.getElementById('ar-modal-title').textContent = id ? 'Edit region' : 'Add new region';
        document.getElementById('ar-modal-body').innerHTML =
            '<form id="region-form" class="form-grid">' +
                '<div class="field"><label>City</label><select name="city_id" required>' +
                    lookups.cities.map((c) => '<option value="' + c.id + '"' + (Number(region.city_id) === Number(c.id) ? ' selected' : '') + '>' + AR.esc(c.governorate_name + ' - ' + c.name) + '</option>').join('') + '</select></div>' +
                '<div class="field"><label>Region name</label><input name="name" required value="' + AR.esc(region.name || '') + '"></div>' +
                '<div class="field"><label>Shipping fee (EGP)</label><input name="shipping_fee" type="number" step="0.01" min="0" value="' + (region.shipping_fee || 0) + '"></div>' +
                '<div class="field"><label>City fee (EGP)</label><input name="city_fee" type="number" step="0.01" min="0" value="' + (region.city_fee || 0) + '"></div>' +
                '<div class="field"><label>Status</label><select name="status">' +
                    '<option value="active"' + (region.status !== 'inactive' ? ' selected' : '') + '>Active</option>' +
                    '<option value="inactive"' + (region.status === 'inactive' ? ' selected' : '') + '>Inactive</option></select></div>' +
            '</form>';

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '<button class="btn btn-primary" id="btn-save">Save region</button><button class="btn btn-ghost" data-close>Cancel</button>';
        foot.querySelector('[data-close]').addEventListener('click', () => AR.closeModal('ar-modal'));
        document.getElementById('btn-save').addEventListener('click', async () => {
            const values = AR.formValues(document.getElementById('region-form'));
            values.id = id || 0;
            try {
                await AR.api('api/regions.php?action=save', { method: 'POST', body: values });
                AR.closeModal('ar-modal');
                AR.toast('Region saved.');
                load();
            } catch (e) { AR.toast(e.message, true); }
        });
        AR.openModal('ar-modal');
    }

    document.getElementById('btn-filter').addEventListener('click', () => {
        state.q = document.getElementById('f-q').value;
        state.city_id = document.getElementById('f-city').value;
        state.page = 1;
        load();
    });
    if (document.getElementById('btn-new')) document.getElementById('btn-new').addEventListener('click', () => openForm(0));

    (async function boot() {
        lookups = await AR.get('api/lookups.php');
        AR.fillSelect(document.getElementById('f-city'), lookups.cities, 'id', 'name', 'All cities');
        await load();
    })().catch((e) => AR.toast(e.message, true));
})();
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
