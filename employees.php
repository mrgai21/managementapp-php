<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('employees');

$title = 'Employees';
$pageKey = 'employees';
$canAdd = can('employees', 'add');
$canEdit = can('employees', 'edit');

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Manage Employees</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canAdd): ?>
            <button class="btn btn-primary" id="btn-new">New employee</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="field grow">
            <label for="f-q">Search</label>
            <input type="search" id="f-q" placeholder="Name, email or job title">
        </div>
        <button class="btn btn-blue" id="btn-filter">Search</button>
    </div>

    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>Employee</th>
                <th>Email</th>
                <th>Job title</th>
                <th>Branch</th>
                <th>Bank</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="employees-body"></tbody>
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
    const body = document.getElementById('employees-body');

    async function load() {
        const data = await AR.get('api/employees.php', Object.assign({ action: 'list' }, state));
        AR.renderTable(body, data.employees, [
            { label: 'Employee', render: (r) => '<strong>' + AR.esc(r.name) + '</strong><div class="small muted">' + AR.esc(r.phone || '') + '</div>' },
            { label: 'Email', render: (r) => AR.esc(r.email) },
            { label: 'Job title', render: (r) => AR.esc(r.job_title || '-') },
            { label: 'Branch', render: (r) => AR.esc(r.branch_name || '-') },
            { label: 'Bank', render: (r) => AR.esc(r.bank_name || '-') },
            { label: 'Status', render: (r) => AR.badge(r.status) },
            { label: '', render: (r) => (CAN_EDIT
                ? '<button class="btn btn-ghost btn-sm" data-edit="' + r.id + '">Edit</button> ' +
                  '<button class="btn btn-ghost btn-sm" data-toggle="' + r.id + '">' + (r.status === 'active' ? 'Disable' : 'Enable') + '</button>'
                : '') }
        ], 'No employees yet.');

        body.querySelectorAll('[data-edit]').forEach((b) => b.addEventListener('click', () => openForm(Number(b.dataset.edit))));
        body.querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', async () => {
            try {
                await AR.api('api/employees.php?action=toggle', { method: 'POST', body: { id: Number(b.dataset.toggle) } });
                load();
            } catch (e) { AR.toast(e.message, true); }
        }));

        AR.renderPagination(document.getElementById('paging'), data.paging, (p) => { state.page = p; load(); });
    }

    async function openForm(id) {
        let employee = {};
        if (id) {
            const data = await AR.get('api/employees.php', { action: 'get', id: id });
            employee = data.employee;
        }

        document.getElementById('ar-modal-title').textContent = id ? 'Edit employee' : 'Add new employee';
        document.getElementById('ar-modal-body').innerHTML =
            '<form id="employee-form" class="form-grid">' +
                '<div class="field"><label>Full name</label><input name="name" required value="' + AR.esc(employee.name || '') + '"></div>' +
                '<div class="field"><label>Email (login)</label><input name="email" type="email" required value="' + AR.esc(employee.email || '') + '"></div>' +
                '<div class="field"><label>Phone</label><input name="phone" value="' + AR.esc(employee.phone || '') + '"></div>' +
                '<div class="field"><label>Password</label><input name="password" type="password" placeholder="' + (id ? 'Leave empty to keep' : 'employee123') + '"></div>' +
                '<div class="field"><label>Job title</label><input name="job_title" placeholder="Accountant, Dispatcher, Manager" value="' + AR.esc(employee.job_title || '') + '"></div>' +
                '<div class="field"><label>Branch</label><select name="branch_id"><option value="">-</option>' +
                    lookups.branches.map((b) => '<option value="' + b.id + '"' + (Number(employee.branch_id) === Number(b.id) ? ' selected' : '') + '>' + AR.esc(b.name) + '</option>').join('') + '</select></div>' +
                '<div class="field"><label>Bank</label><input name="bank_name" placeholder="CIB, NBE..." value="' + AR.esc(employee.bank_name || '') + '"></div>' +
                '<div class="field"><label>Status</label><select name="status">' +
                    '<option value="active"' + (employee.status !== 'inactive' ? ' selected' : '') + '>Active</option>' +
                    '<option value="inactive"' + (employee.status === 'inactive' ? ' selected' : '') + '>Inactive</option></select></div>' +
                '<div class="field span-2"><label>Address</label><input name="address" value="' + AR.esc(employee.address || '') + '"></div>' +
            '</form>';

        const foot = document.getElementById('ar-modal-foot');
        foot.innerHTML = '<button class="btn btn-primary" id="btn-save">Save employee</button><button class="btn btn-ghost" data-close>Cancel</button>';
        foot.querySelector('[data-close]').addEventListener('click', () => AR.closeModal('ar-modal'));

        document.getElementById('btn-save').addEventListener('click', async () => {
            const values = AR.formValues(document.getElementById('employee-form'));
            values.id = id || 0;
            try {
                await AR.api('api/employees.php?action=save', { method: 'POST', body: values });
                AR.closeModal('ar-modal');
                AR.toast('Employee saved.');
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
