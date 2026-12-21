<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('settings');

$title = 'Settings';
$pageKey = 'settings';
$canEdit = can('settings', 'edit');

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Settings</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <?php if ($canEdit): ?>
            <button class="btn btn-primary" id="btn-save">Save settings</button>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div class="panel-title">Company and pricing defaults</div>
    </div>
    <div class="panel-body">
        <form id="settings-form" class="form-grid"></form>
    </div>
</div>
<?php
$content = ob_get_clean();

$canEditJs = $canEdit ? 'true' : 'false';

$pageScript = <<<JS
<script>
(function () {
    const CAN_EDIT = $canEditJs;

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
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
