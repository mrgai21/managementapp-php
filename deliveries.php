<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('deliveries');

$title = 'Delivery Agents';
$pageKey = 'deliveries';
$canAdd = can('deliveries', 'add');
$canEdit = can('deliveries', 'edit');

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Manage Delivery Agents</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canAdd): ?>
            <button class="btn btn-primary" id="btn-new">New delivery agent</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="field grow">
            <label for="f-q">Search</label>
            <input type="search" id="f-q" placeholder="Name, phone or vehicle number">
        </div>
        <button class="btn btn-blue" id="btn-filter">Search</button>
    </div>

    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>Agent</th>
                <th>Branches</th>
                <th class="num">Company %</th>
                <th class="num">Agent %</th>
                <th class="num">Orders</th>
                <th class="num">Collected</th>
                <th class="num">Commission</th>
                <th class="num">Owes the company</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="agents-body"></tbody>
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
    const state = { page: 1, q: '' };
    let lookups = { branches: [] };
    const body = document.getElementById('agents-body');

    async function load() {
        const data = await AR.get('api/agents.php', Object.assign({ action: 'list' }, state));
        AR.renderTable(body, data.agents, [
            { label: 'Agent', render: (r) => '<strong>' + AR.esc(r.name) + '</strong><div class="small muted">' + AR.esc(r.email) + '</div>' },
            { label: 'Branches', render: (r) => r.branches.length ? AR.esc(r.branches.join(', ')) : '<span class="muted">-</span>' },
            { label: 'Company %', num: true, render: (r) => Number(r.company_pct).toFixed(0) + '%' },
            { label: 'Agent %', num: true, render: (r) => Number(r.delivery_pct).toFixed(0) + '%' },
            { label: 'Orders', num: true, render: (r) => r.orders_count },
            { label: 'Collected', num: true, render: (r) => AR.money(r.collected) },
            { label: 'Commission', num: true, render: (r) => AR.money(r.commission) },
            { label: 'Owes the company', num: true, render: (r) => '<strong>' + AR.money(r.due) + '</strong>' },
            { label: 'Status', render: (r) => AR.badge(r.status) },
            { label: '', render: (r) => (CAN_EDIT
                ? '<button class="btn btn-ghost btn-sm" data-edit="' + r.id + '">Edit</button> ' +
                  '<button class="btn btn-ghost btn-sm" data-toggle="' + r.id + '">' + (r.status === 'active' ? 'Disable' : 'Enable') + '</button>'
                : '') }
        ], 'No delivery agents yet.');

        body.querySelectorAll('[data-edit]').forEach((b) => b.addEventListener('click', () => openForm(Number(b.dataset.edit))));
        body.querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', async () => {
            try {
                await AR.api('api/agents.php?action=toggle', { method: 'POST', body: { id: Number(b.dataset.toggle) } });
                load();
            } catch (e) { AR.toast(e.message, true); }
        }));

        AR.renderPagination(document.getElementById('paging'), data.paging, (p) => { state.page = p; load(); });
    }

    async function openForm(id) {
        let agent = {}, branches = [];
        if (id) {
            const data = await AR.get('api/agents.php', { action: 'get', id: id });
            agent = data.agent;
            branches = data.branches;
        }

        document.getElementById('ar-modal-title').textContent = id ? 'Edit delivery agent' : 'Add new delivery agent';
        document.getElementById('ar-modal-body').innerHTML =
            '<form id="agent-form" class="form-grid">' +
                '<div class="form-section">Account</div>' +
                '<div class="field"><label>Full name</label><input name="name" required value="' + AR.esc(agent.name || '') + '"></div>' +
                '<div class="field"><label>Email (login)</label><input name="email" type="email" required value="' + AR.esc(agent.email || '') + '"></div>' +
                '<div class="field"><label>Phone</label><input name="phone" value="' + AR.esc(agent.phone || '') + '"></div>' +
                '<div class="field"><label>Password</label><input name="password" type="password" placeholder="' + (id ? 'Leave empty to keep' : 'delivery123') + '"></div>' +
                '<div class="field"><label>Vehicle number</label><input name="vehicle_no" value="' + AR.esc(agent.vehicle_no || '') + '"></div>' +
                '<div class="field"><label>Status</label><select name="status">' +
                    '<option value="active"' + (agent.status !== 'inactive' ? ' selected' : '') + '>Active</option>' +
                    '<option value="inactive"' + (agent.status === 'inactive' ? ' selected' : '') + '>Inactive</option></select></div>' +
                '<div class="field span-2"><label>Address</label><input name="address" value="' + AR.esc(agent.address || '') + '"></div>' +

                '<div class="form-section">Commission</div>' +
                '<div class="field"><label>Company %</label><input name="company_pct" type="number" step="0.01" min="0" max="100" value="' + (agent.company_pct || 60) + '"></div>' +
                '<div class="field"><label>Agent %</label><input name="delivery_pct" type="number" step="0.01" min="0" max="100" value="' + (agent.delivery_pct || 40) + '"></div>' +
                '<div class="field"><label>Commission type</label><select name="commission_type">' +
                    '<option value="percent"' + (agent.commission_type === 'percent' ? ' selected' : '') + '>Percentage of the order</option>' +
                    '<option value="per_order"' + (agent.commission_type === 'per_order' ? ' selected' : '') + '>Fixed amount per order</option>' +
                '</select></div>' +
                '<div class="field"><label>Fixed amount per order</label><input name="per_order_fee" type="number" step="0.01" min="0" value="' + (agent.per_order_fee || 0) + '"></div>' +

                '<div class="form-section">Serviced branches</div>' +
                '<div class="span-2" style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:12px">' +
                    lookups.branches.map((b) => '<label class="small" style="display:flex; gap:6px; align-items:center">' +
                        '<input type="checkbox" name="branches[]" value="' + b.id + '"' + (branches.includes(Number(b.id)) ? ' checked' : '') + '> ' + AR.esc(b.name) + '</label>').join('') +
                '</div>' +
            '</form>';

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '<button class="btn btn-primary" id="btn-save">Save agent</button><button class="btn btn-ghost" data-close>Cancel</button>';
        foot.querySelector('[data-close]').addEventListener('click', () => AR.closeModal('ar-modal'));

        document.getElementById('btn-save').addEventListener('click', async () => {
            const form = document.getElementById('agent-form');
            const values = AR.formValues(form);
            values.branches = [...form.querySelectorAll('input[name="branches[]"]:checked')].map((cb) => Number(cb.value));
            try {
                await AR.api('api/agents.php?action=save', { method: 'POST', body: values });
                AR.closeModal('ar-modal');
                AR.toast('Delivery agent saved.');
                load();
            } catch (e) { AR.toast(e.message, true); }
        });

        AR.openModal('ar-modal');
    }

    document.getElementById('btn-filter').addEventListener('click', () => {
        state.q = document.getElementById('f-q').value;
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
