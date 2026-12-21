<?php
require __DIR__ . '/app/bootstrap.php';
require_perm('dashboard');

$title = 'Control Panel';
$pageKey = 'dashboard';

ob_start();
?>
<div class="page-head">
    <div>
        <div class="page-title">Control Panel</div>
        <div class="page-date"><?= e(date('l j F Y')) ?></div>
    </div>
    <div class="page-actions">
        <button class="btn btn-ghost" id="btn-refresh">Refresh</button>
        <?php if (can('orders', 'add')): ?>
            <a class="btn btn-primary" href="orders.php?new=1">New order</a>
        <?php endif; ?>
    </div>
</div>

<div class="stat-grid" id="stat-grid">
    <div class="stat-card">
        <div class="stat-icon bg-blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>
        </div>
        <div>
            <div class="stat-label">New orders</div>
            <div class="stat-value" id="stat-new">-</div>
            <div class="stat-note">waiting to be confirmed</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-amber">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/></svg>
        </div>
        <div>
            <div class="stat-label">Pending</div>
            <div class="stat-value" id="stat-pending">-</div>
            <div class="stat-note">confirmed with the trader</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-teal">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/></svg>
        </div>
        <div>
            <div class="stat-label">Out for delivery</div>
            <div class="stat-value" id="stat-shipping">-</div>
            <div class="stat-note">with a delivery agent</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M8.5 12.5l2.5 2.5 4.5-5"/></svg>
        </div>
        <div>
            <div class="stat-label">Delivered</div>
            <div class="stat-value" id="stat-delivered">-</div>
            <div class="stat-note">cash collected</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-red">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M9 9l6 6M15 9l-6 6"/></svg>
        </div>
        <div>
            <div class="stat-label">Cancelled</div>
            <div class="stat-value" id="stat-cancelled">-</div>
            <div class="stat-note">refused by the customer</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-slate">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 9h16l-1.5 11h-13z"/><path d="M8 9V6a4 4 0 018 0v3"/></svg>
        </div>
        <div>
            <div class="stat-label">Active traders</div>
            <div class="stat-value" id="stat-traders">-</div>
            <div class="stat-note"><span id="stat-agents">-</span> delivery agents</div>
        </div>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head">
            <div class="panel-title">Net profit and orders - last 7 days</div>
        </div>
        <div class="chart-legend" id="perf-legend"></div>
        <div class="chart-box" id="perf-chart"></div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <div class="panel-title">Orders by status</div>
        </div>
        <div class="chart-box" id="status-chart"></div>
        <div class="chart-legend" id="status-legend" style="justify-content:center"></div>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head">
            <div class="panel-title">Last orders</div>
            <a class="btn btn-ghost btn-sm" href="orders.php">Show all</a>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Order</th>
                    <th>Trader</th>
                    <th>Customer</th>
                    <th class="num">Order cost</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody id="last-orders"></tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <div class="panel-title">Last actions</div>
        </div>
        <div class="feed" id="feed"></div>
    </div>
</div>
<?php
$content = ob_get_clean();

$pageScript = <<<'JS'
<script>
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
</script>
JS;

require APP_ROOT . '/app/views/layout.php';
