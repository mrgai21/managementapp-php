/* Financial Reports screen - runs after app.js has drawn the shell */
(async function () {
    if (!(await AR.shell('reports', 'Financial Reports'))) return;

(function () {
    const IS_ADMIN = AR.user().role === 'admin';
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
            '. Shipping revenue before VAT; VAT at ' + Number(data.vat_pct || 0).toFixed(0) + '% on the shipping fees is shown separately on the invoice. ' +
            'Net profit = shipping + COD fee + handling fee + rejection fee - agent commission.';
    }

    document.getElementById('btn-run').addEventListener('click', () => run().catch((e) => AR.toast(e.message, true)));
    document.getElementById('btn-print').addEventListener('click', () => window.print());

    (async function boot() {
        // default range: the last 30 days, filled here because the page is static
        const today = new Date();
        const monthAgo = new Date();
        monthAgo.setDate(monthAgo.getDate() - 29);
        document.getElementById('f-to').value = today.toISOString().slice(0, 10);
        document.getElementById('f-from').value = monthAgo.toISOString().slice(0, 10);

        lookups = await AR.get('api/lookups.php');
        if (IS_ADMIN) {
            AR.fillSelect(document.getElementById('f-trader'), lookups.traders, 'id', 'store_name', 'All traders');
            AR.fillSelect(document.getElementById('f-agent'), lookups.agents, 'id', 'agent_name', 'All agents');
            AR.fillSelect(document.getElementById('f-branch'), lookups.branches, 'id', 'name', 'All branches');
        }
        await run();
    })().catch((e) => AR.toast(e.message, true));
})();
})();
