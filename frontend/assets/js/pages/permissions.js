/* Permissions screen - runs after app.js has drawn the shell */
(async function () {
    if (!(await AR.shell('permissions', 'Permissions'))) return;

(function () {
    const CAN_EDIT = AR.can('permissions', 'edit');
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
})();
