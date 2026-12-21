/* Settings screen - runs after app.js has drawn the shell */
(async function () {
    if (!(await AR.shell('settings', 'Settings'))) return;

(function () {
    const CAN_EDIT = AR.can('settings', 'edit');

    async function load() {
        const data = await AR.get('api/settings.php', { action: 'list' });
        const form = document.getElementById('settings-form');
        form.innerHTML = data.fields.map((f) => (
            '<div class="field"><label for="s-' + f.key + '">' + AR.esc(f.label) + '</label>' +
            '<input id="s-' + f.key + '" name="' + f.key + '" type="' + (f.type === 'number' ? 'number' : 'text') + '"' +
            (f.type === 'number' ? ' step="0.01"' : '') +
            ' value="' + AR.esc(f.value) + '"' + (CAN_EDIT ? '' : ' disabled') + '>' +
            '<span class="small muted" dir="ltr" style="text-align:right">' + AR.esc(f.help || '') + '</span></div>'
        )).join('');
    }

    document.getElementById('btn-save')?.addEventListener('click', async () => {
        const values = AR.formValues(document.getElementById('settings-form'));
        try {
            await AR.api('api/settings.php?action=save', { method: 'POST', body: { values: values } });
            AR.toast('Settings saved.');
            load();
        } catch (e) { AR.toast(e.message, true); }
    });

    load().catch((e) => AR.toast(e.message, true));
})();
})();
