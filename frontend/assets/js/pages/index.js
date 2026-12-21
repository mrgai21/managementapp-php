/* Control Panel screen - runs after app.js has drawn the shell */
(async function () {
    if (!(await AR.shell('dashboard', 'Control Panel'))) return;

(async function () {
    const statusColors = {
        new: '#00a6a6', pending: '#e5a11a', shipping: '#1565c0',
        delivered: '#2e9b61', cancelled: '#d64545'
    };

    async function load() {
        const data = await AR.get('api/dashboard.php');
        if (data.empty) {
            AR.toast('This login has no trader or agent profile yet.', true);
            return;
        }

        document.getElementById('stat-new').textContent = data.counts.new || 0;
        document.getElementById('stat-pending').textContent = data.counts.pending || 0;
        document.getElementById('stat-shipping').textContent = data.counts.shipping || 0;
        document.getElementById('stat-delivered').textContent = data.counts.delivered || 0;
        document.getElementById('stat-cancelled').textContent = data.counts.cancelled || 0;
        document.getElementById('stat-traders').textContent = data.people.traders;
        document.getElementById('stat-agents').textContent = data.people.agents;

        AR.lineChart(document.getElementById('perf-chart'), data.series.labels, [
            { name: 'Net profit', data: data.series.net, color: '#1565c0' }
        ]);
        const weekOrders = data.series.orders.reduce((a, b) => a + b, 0);
        AR.legend(document.getElementById('perf-legend'), [
            { name: 'Net profit in EGP', color: '#1565c0' },
            { name: weekOrders + ' orders taken this week', color: '#00a6a6' }
        ]);

        const donutData = Object.keys(data.counts).map((k) => ({
            label: AR.STATUS_LABEL[k] || k, value: data.counts[k], color: statusColors[k]
        })).filter((d) => d.value > 0);
        AR.donutChart(document.getElementById('status-chart'), donutData);
        AR.legend(document.getElementById('status-legend'), donutData.map((d) => ({ name: d.label + ' (' + d.value + ')', color: d.color })));

        AR.renderTable(document.getElementById('last-orders'), data.lastOrders, [
            { label: 'Order', render: (r) => '<strong class="nowrap">' + AR.esc(r.order_no) + '</strong><div class="small muted nowrap">' + AR.date(r.created_at) + '</div>' },
            { label: 'Trader', render: (r) => AR.esc(r.store_name) },
            { label: 'Customer', render: (r) => AR.esc(r.customer_name) + '<div class="small muted">' + AR.esc(r.city_name) + '</div>' },
            { label: 'Order cost', num: true, render: (r) => AR.money(r.order_cost) },
            { label: 'Status', render: (r) => AR.badge(r.status) }
        ], 'No orders yet.');

        const feed = document.getElementById('feed');
        if (!data.feed.length) {
            feed.innerHTML = '<div class="empty-row">No activity yet.</div>';
        } else {
            feed.innerHTML = data.feed.map((f) => (
                '<div class="feed-item">' +
                    '<div class="feed-dot">&#9679;</div>' +
                    '<div class="feed-text"><strong>' + AR.esc(f.order_no) + '</strong> - ' + AR.esc(f.note || AR.STATUS_LABEL[f.status] || f.status) +
                        '<div class="small muted">' + AR.esc(f.customer_name) + (f.by_name ? ' &middot; ' + AR.esc(f.by_name) : '') + '</div>' +
                    '</div>' +
                    '<div class="feed-time">' + AR.dateTime(f.created_at) + '</div>' +
                '</div>'
            )).join('');
        }
    }

    document.getElementById('btn-refresh').addEventListener('click', () => load().catch((e) => AR.toast(e.message, true)));
    load().catch((e) => AR.toast(e.message, true));
})();
})();
