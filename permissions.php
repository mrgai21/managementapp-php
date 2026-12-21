<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('permissions');

$title = 'Permissions';
$pageKey = 'permissions';
$canEdit = can('permissions', 'edit');

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Manage Permissions</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canEdit): ?>
            <button class="btn btn-primary" id="btn-save">Save changes</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div class="panel-title">What each account type can do</div>
    </div>
    <div class="table-wrap">
        <table class="data" id="perm-table">
            <thead id="perm-head"></thead>
            <tbody id="perm-body"></tbody>
        </table>
    </div>
    <div class="panel-body small muted">
        A role that cannot open a screen cannot add or edit inside it. The admin role always keeps access to
        Permissions and the Control Panel so nobody can lock themselves out.
    </div>
</div>
<?php
$content = ob_get_clean();

$canEditJs = $canEdit ? 'true' : 'false';

$pageScript = <<<JS
<script>
(function () {
    const CAN_EDIT = $canEditJs;
    let data = null;

    // the table is right-to-left, so the list is written in reverse to read
    // Display, Add, Edit, Delete from the right
    const ACTIONS = [
        { key: 'delete', label: 'Delete' },
        { key: 'edit', label: 'Edit' },
        { key: 'add', label: 'Add' },
        { key: 'view', label: 'Display' }
    ];

    async function load() {
        data = await AR.get('api/permissions.php', { action: 'matrix' });

        const head = document.getElementById('perm-head');
        head.innerHTML = '<tr><th>Screen</th>' + data.roles.map((role) =>
            '<th colspan="4" style="text-align:center">' + AR.esc(role.charAt(0).toUpperCase() + role.slice(1)) + '</th>'
        ).join('') + '</tr><tr><th></th>' + data.roles.map(() =>
            ACTIONS.map((a) => '<th style="text-align:center; font-weight:600">' + a.label + '</th>').join('')
        ).join('') + '</tr>';

        const body = document.getElementById('perm-body');
        body.innerHTML = Object.keys(data.pages).map((page) => {
            const cells = data.roles.map((role) => ACTIONS.map((a) => {
                const checked = data.matrix[role] && data.matrix[role][page] && Number(data.matrix[role][page][a.key]) ? ' checked' : '';
                return '<td style="text-align:center"><input type="checkbox" data-role="' + role + '" data-page="' + page + '" data-action="' + a.key + '"' + checked +
                    (CAN_EDIT ? '' : ' disabled') + '></td>';
            }).join(''));
            return '<tr><td><strong>' + AR.esc(data.pages[page]) + '</strong></td>' + cells + '</tr>';
        }).join('');
    }

    document.getElementById('btn-save')?.addEventListener('click', async () => {
        const matrix = {};
        document.querySelectorAll('#perm-body input[type=checkbox]').forEach((cb) => {
            const role = cb.dataset.role, page = cb.dataset.page, action = cb.dataset.action;
            matrix[role] = matrix[role] || {};
            matrix[role][page] = matrix[role][page] || {};
            matrix[role][page][action] = cb.checked ? 1 : 0;
        });
        try {
            await AR.api('api/permissions.php?action=save', { method: 'POST', body: { matrix: matrix } });
            AR.toast('Permissions saved.');
            load();
        } catch (e) { AR.toast(e.message, true); }
    });

    load().catch((e) => AR.toast(e.message, true));
})();
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
