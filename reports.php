<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('reports');

$title = 'Financial Reports';
$pageKey = 'reports';
$isAdmin = current_user()['role'] === 'admin';

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Financial Report</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <button class="btn btn-green" id="btn-print">Print / PDF</button>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div class="panel-title">Report filter</div>
    </div>
    <div class="filter-bar">
        <div class="field">
            <label for="f-from">From</label>
            <input type="date" id="f-from" value="<?= e(date('Y-m-d', strtotime('-29 days'))) ?>">
        </div>
        <div class="field">
            <label for="f-to">To</label>
            <input type="date" id="f-to" value="<?= e(date('Y-m-d')) ?>">
        </div>
        <?php if ($isAdmin): ?>
            <div class="field">
                <label for="f-trader">Trader</label>
                <select id="f-trader"><option value="">All traders</option></select>
            </div>
            <div class="field">
                <label for="f-agent">Delivery agent</label>
                <select id="f-agent"><option value="">All agents</option></select>
            </div>
            <div class="field">
                <label for="f-branch">Branch</label>
                <select id="f-branch"><option value="">All branches</option></select>
            </div>
        <?php endif; ?>
        <button class="btn btn-blue" id="btn-run">Run report</button>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-icon bg-blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 20V4M4 20h16"/><path d="M8 17V11M12 17V7M16 17v-4"/></svg>
        </div>
        <div>
            <div class="stat-label">Net profit</div>
            <div class="stat-value" id="c-net">-</div>
            <div class="stat-note">after agent commission</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>
        </div>
        <div>
            <div class="stat-label">Cash collected</div>
            <div class="stat-value" id="c-collected">-</div>
            <div class="stat-note">from delivered orders</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-teal">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/></svg>
        </div>
        <div>
            <div class="stat-label">Shipping revenue</div>
            <div class="stat-value" id="c-shipping">-</div>
            <div class="stat-note">zone fees charged</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-amber">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M12 8v8M9.5 10.5h4a1.5 1.5 0 010 3h-3a1.5 1.5 0 000 3h4"/></svg>
        </div>
        <div>
            <div class="stat-label">COD + handling fees</div>
            <div class="stat-value" id="c-fees">-</div>
            <div class="stat-note">charged to traders</div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div class="panel-title">Net profit per day</div>
    </div>
    <div class="chart-box" id="report-chart"></div>
</div>

<div class="panel">
    <div class="panel-head">
        <div class="panel-title">Delivery agents - what each one owes the company</div>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>Agent</th>
                <th class="num">Orders</th>
                <th class="num">Delivered</th>
                <th class="num">Cash collected</th>
                <th class="num">Commission</th>
                <th class="num">Owes the company</th>
            </tr>
            </thead>
            <tbody id="agents-body"></tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div class="panel-title">Traders - what each one is billed</div>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>Trader</th>
                <th class="num">Orders</th>
                <th class="num">Delivered</th>
                <th class="num">Returned</th>
                <th class="num">Shipping</th>
                <th class="num">COD + handling</th>
                <th class="num">Rejection</th>
                <th class="num">Total billed</th>
            </tr>
            </thead>
            <tbody id="traders-body"></tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-body small muted" id="report-note"></div>
</div>
<?php
$content = ob_get_clean();

$isAdminJs = $isAdmin ? 'true' : 'false';

$pageScript = <<<JS
<script>
(function () {
    const IS_ADMIN = $isAdminJs;
    let lookups = { traders: [], agents: [], branches: [] };

    async function run() {
        const params = {
            date_from: document.getElementById('f-from').value,
            date_to: document.getElementById('f-to').value
        };
        if (IS_ADMIN) {
            params.trader_id = document.getElementById('f-trader').value;
            params.agent_id = document.getElementById('f-agent').value;
            params.branch_id = document.getElementById('f-branch').value;
        }

        const data = await AR.get('api/reports.php', params);

        document.getElementById('c-net').textContent = AR.money(data.totals.net);
        document.getElementById('c-collected').textContent = AR.money(data.totals.collected);
        document.getElementById('c-shipping').textContent = AR.money(data.totals.shipping);
        document.getElementById('c-fees').textContent = AR.money(Number(data.totals.cod_fees) + Number(data.totals.handling));

        AR.barChart(document.getElementById('report-chart'), data.series.labels, data.series.net, '#1565c0');

        AR.renderTable(document.getElementById('agents-body'), data.agents, [
            { label: 'Agent', render: (r) => '<strong>' + AR.esc(r.agent_name) + '</strong>' },
            { label: 'Orders', num: true, render: (r) => r.orders },
            { label: 'Delivered', num: true, render: (r) => r.delivered || 0 },
            { label: 'Cash collected', num: true, render: (r) => AR.money(r.collected) },
            { label: 'Commission', num: true, render: (r) => AR.money(r.commission) },
            { label: 'Owes the company', num: true, render: (r) => '<strong>' + AR.money(r.due) + '</strong>' }
        ], 'No agent activity in this period.');

        AR.renderTable(document.getElementById('traders-body'), data.traders, [
            { label: 'Trader', render: (r) => '<strong>' + AR.esc(r.store_name) + '</strong><div class="small muted">' + AR.esc(r.trader_name) + '</div>' },
            { label: 'Orders', num: true, render: (r) => r.orders },
            { label: 'Delivered', num: true, render: (r) => r.delivered || 0 },
            { label: 'Returned', num: true, render: (r) => r.cancelled || 0 },
            { label: 'Shipping', num: true, render: (r) => AR.money(r.shipping) },
            { label: 'COD + handling', num: true, render: (r) => AR.money(r.fees) },
            { label: 'Rejection', num: true, render: (r) => AR.money(r.rejection) },
            { label: 'Total billed', num: true, render: (r) => '<strong>' + AR.money(r.billed) + '</strong>' }
        ], 'No trader activity in this period.');

        document.getElementById('report-note').textContent =
            'Period ' + data.range.from + ' to ' + data.range.to +
            '. Shipping revenue before VAT; VAT at ' + '14' + '% on the shipping fees is shown separately on the invoice. ' +
            'Net profit = shipping + COD fee + handling fee + rejection fee - agent commission.';
    }

    document.getElementById('btn-run').addEventListener('click', () => run().catch((e) => AR.toast(e.message, true)));
    document.getElementById('btn-print').addEventListener('click', () => window.print());

    (async function boot() {
        lookups = await AR.get('api/lookups.php');
        if (IS_ADMIN) {
            AR.fillSelect(document.getElementById('f-trader'), lookups.traders, 'id', 'store_name', 'All traders');
            AR.fillSelect(document.getElementById('f-agent'), lookups.agents, 'id', 'agent_name', 'All agents');
            AR.fillSelect(document.getElementById('f-branch'), lookups.branches, 'id', 'name', 'All branches');
        }
        await run();
    })().catch((e) => AR.toast(e.message, true));
})();
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
