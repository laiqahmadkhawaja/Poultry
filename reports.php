<?php
$pageTitle = 'Real-World Poultry Reports / حقیقی رپورٹس';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');

// 1. Shop Sales Summary
$shopStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(net_weight),0) AS kg, COALESCE(SUM(total_amount),0) AS total, COALESCE(SUM(paid_amount),0) AS paid FROM shop_sales WHERE sale_date BETWEEN ? AND ?");
$shopStmt->execute([$from, $to]);
$shopSum = $shopStmt->fetch();

// 2. Gaadi Supply Summary
$tripStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(loaded_weight),0) AS loaded_kg, COALESCE(SUM(delivered_weight),0) AS deliv_kg, COALESCE(SUM(returned_weight),0) AS ret_kg, COALESCE(SUM(shrinkage_weight),0) AS shrink_kg, COALESCE(SUM(total_sales),0) AS sales, COALESCE(SUM(cash_collected),0) AS cash, COALESCE(SUM(fuel_expense + driver_bhatta + other_expense),0) AS trip_exp, COALESCE(SUM(net_profit),0) AS profit FROM vehicle_trips WHERE trip_date BETWEEN ? AND ?");
$tripStmt->execute([$from, $to]);
$tripSum = $tripStmt->fetch();

// 3. Kachra Summary
$kachraStmt = $pdo->prepare("SELECT log_type, COALESCE(SUM(weight_kg),0) AS kg, COALESCE(SUM(total_amount),0) AS total, COALESCE(SUM(paid_amount),0) AS paid FROM kachra_logs WHERE log_date BETWEEN ? AND ? GROUP BY log_type");
$kachraStmt->execute([$from, $to]);
$kCol = ['kg' => 0, 'total' => 0, 'paid' => 0];
$kSup = ['kg' => 0, 'total' => 0, 'paid' => 0];
foreach ($kachraStmt->fetchAll() as $kr) {
    if ($kr['log_type'] === 'Collection') $kCol = $kr;
    if ($kr['log_type'] === 'Supply') $kSup = $kr;
}

// 4. Farm Purchases
$farmStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(net_weight),0) AS kg, COALESCE(SUM(dead_weight),0) AS dead_kg, COALESCE(SUM(total_amount),0) AS total, COALESCE(SUM(paid_amount),0) AS paid FROM farm_purchases WHERE purchase_date BETWEEN ? AND ?");
$farmStmt->execute([$from, $to]);
$farmSum = $farmStmt->fetch();

// 5. Expenses & Recoveries
$expStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?");
$expStmt->execute([$from, $to]);
$expTotal = (float)$expStmt->fetchColumn();

$recStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM shop_payments WHERE payment_date BETWEEN ? AND ?");
$recStmt->execute([$from, $to]);
$recTotal = (float)$recStmt->fetchColumn();

// P&L & Cashflow Metrics
$totalRevenue = (float)$shopSum['total'] + (float)$tripSum['sales'] + (float)$kSup['total'];
$totalCosts = (float)$farmSum['total'] + (float)$kCol['total'] + $expTotal + (float)$tripSum['trip_exp'];
$estProfit = $totalRevenue - $totalCosts;
$cashIn = (float)$shopSum['paid'] + (float)$tripSum['cash'] + (float)$kSup['paid'] + $recTotal;
$cashOut = (float)$farmSum['paid'] + (float)$kCol['paid'] + $expTotal + (float)$tripSum['trip_exp'];

// Breakdowns
$topShopsStmt = $pdo->prepare("
    SELECT COALESCE(sh.name, s.customer_name) AS shop_name, SUM(s.net_weight) AS kg, SUM(s.total_amount) AS billed, SUM(s.paid_amount) AS paid
    FROM shop_sales s
    LEFT JOIN shops sh ON sh.id = s.shop_id
    WHERE s.sale_date BETWEEN ? AND ?
    GROUP BY shop_name
    ORDER BY billed DESC
    LIMIT 10
");
$topShopsStmt->execute([$from, $to]);
$topShops = $topShopsStmt->fetchAll();

$vehiclePerfStmt = $pdo->prepare("
    SELECT v.vehicle_no, v.driver_name, COUNT(vt.id) AS trips, SUM(vt.loaded_weight) AS loaded_kg, SUM(vt.delivered_weight) AS deliv_kg, SUM(vt.shrinkage_weight) AS shrink_kg, SUM(vt.fuel_expense + vt.driver_bhatta + vt.other_expense) AS exp, SUM(vt.net_profit) AS profit
    FROM vehicle_trips vt
    JOIN vehicles v ON v.id = vt.vehicle_id
    WHERE vt.trip_date BETWEEN ? AND ?
    GROUP BY v.id
    ORDER BY deliv_kg DESC
");
$vehiclePerfStmt->execute([$from, $to]);
$vehiclePerf = $vehiclePerfStmt->fetchAll();

$expCatStmt = $pdo->prepare("SELECT category, COUNT(*) AS cnt, SUM(amount) AS total FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY category ORDER BY total DESC");
$expCatStmt->execute([$from, $to]);
$expCats = $expCatStmt->fetchAll();

$kachraCatStmt = $pdo->prepare("SELECT waste_category, log_type, SUM(weight_kg) AS kg, SUM(total_amount) AS total FROM kachra_logs WHERE log_date BETWEEN ? AND ? GROUP BY waste_category, log_type ORDER BY waste_category ASC");
$kachraCatStmt->execute([$from, $to]);
$kachraCats = $kachraCatStmt->fetchAll();
?>

<!-- Date Filter Bar -->
<div class="card no-print" style="margin-bottom:18px; display:flex; justify-content:space-between; align-items:end; flex-wrap:wrap; gap:12px;">
    <form method="GET" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap;">
        <div class="form-group" style="margin:0;">
            <label>From Date</label>
            <input type="date" name="from" class="form-control" value="<?= h($from) ?>">
        </div>
        <div class="form-group" style="margin:0;">
            <label>To Date</label>
            <input type="date" name="to" class="form-control" value="<?= h($to) ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Generate Report</button>
        <a href="reports.php?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>" class="btn btn-outline btn-sm">Today</a>
        <a href="reports.php?from=<?= date('Y-m-d', strtotime('-6 days')) ?>&to=<?= date('Y-m-d') ?>" class="btn btn-outline btn-sm">Last 7 Days</a>
        <a href="reports.php?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>" class="btn btn-outline btn-sm">This Month</a>
    </form>
    <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">🖨️ Print Closing Report</button>
</div>

<!-- Executive KPIs -->
<div class="grid-4" style="margin-bottom:18px;">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Business Turnover</div>
            <div class="kpi-value"><?= formatMoney($totalRevenue, $cur) ?></div>
            <div class="kpi-sub">Shops + Gaadi + Kachra</div>
        </div>
        <div class="kpi-icon">📈</div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Purchases + Expenses</div>
            <div class="kpi-value" style="color:var(--danger);"><?= formatMoney($totalCosts, $cur) ?></div>
            <div class="kpi-sub">Farm: <?= formatMoney((float)$farmSum['total'], $cur) ?> • Exp: <?= formatMoney($expTotal + (float)$tripSum['trip_exp'], $cur) ?></div>
        </div>
        <div class="kpi-icon">📉</div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Net Trading Margin</div>
            <div class="kpi-value" style="color:<?= $estProfit >= 0 ? 'var(--success)' : 'var(--danger)' ?>;"><?= formatMoney($estProfit, $cur) ?></div>
            <div class="kpi-sub">Turnover minus costs</div>
        </div>
        <div class="kpi-icon">💰</div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Net Cash Flow (In - Out)</div>
            <div class="kpi-value"><?= formatMoney($cashIn - $cashOut, $cur) ?></div>
            <div class="kpi-sub">In: <?= formatMoney($cashIn, $cur) ?> | Out: <?= formatMoney($cashOut, $cur) ?></div>
        </div>
        <div class="kpi-icon">💵</div>
    </div>
</div>

<!-- Farm vs Sales Yield & Mass Balance -->
<div class="card" style="margin-bottom:18px;">
    <h3 style="margin-bottom:12px;">1. Poultry Mass Balance &amp; Shrinkage (خریداری بمقابلہ فروخت)</h3>
    <div class="grid-4">
        <div style="padding:12px; background:var(--surface-soft); border-radius:10px;">
            <small style="color:var(--muted);">Farm Purchased (Net)</small>
            <div style="font-size:18px; font-weight:800;"><?= formatKg((float)$farmSum['kg']) ?></div>
            <small>Dead/Murtad: <?= formatKg((float)$farmSum['dead_kg']) ?></small>
        </div>
        <div style="padding:12px; background:var(--surface-soft); border-radius:10px;">
            <small style="color:var(--muted);">Sold at Shops + Gaadi</small>
            <div style="font-size:18px; font-weight:800; color:var(--success);"><?= formatKg((float)$shopSum['kg'] + (float)$tripSum['deliv_kg']) ?></div>
            <small>Shops: <?= formatKg((float)$shopSum['kg']) ?> | Gaadi: <?= formatKg((float)$tripSum['deliv_kg']) ?></small>
        </div>
        <div style="padding:12px; background:var(--surface-soft); border-radius:10px;">
            <small style="color:var(--muted);">Gaadi Transit Shrinkage</small>
            <div style="font-size:18px; font-weight:800; color:var(--danger);"><?= formatKg((float)$tripSum['shrink_kg']) ?></div>
            <?php $shrinkPct = ((float)$tripSum['loaded_kg'] > 0) ? ((float)$tripSum['shrink_kg'] / (float)$tripSum['loaded_kg']) * 100 : 0; ?>
            <small><?= number_format($shrinkPct, 2) ?>% of loaded weight</small>
        </div>
        <div style="padding:12px; background:var(--surface-soft); border-radius:10px;">
            <small style="color:var(--muted);">Kachra Margin</small>
            <div style="font-size:18px; font-weight:800; color:var(--success);"><?= formatMoney((float)$kSup['total'] - (float)$kCol['total'], $cur) ?></div>
            <small>In: <?= formatKg((float)$kCol['kg']) ?> | Out: <?= formatKg((float)$kSup['kg']) ?></small>
        </div>
    </div>
</div>

<div class="grid-2" style="margin-bottom:18px;">
    <!-- Top Shops Ranking -->
    <div class="card">
        <h3 style="margin-bottom:12px;">2. Shop-wise Sales &amp; Recovery</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Shop</th><th>Weight</th><th>Billed</th><th>Paid</th><th>Udhaar</th></tr></thead>
                <tbody>
                <?php foreach ($topShops as $ts): $due = max(0, (float)$ts['billed'] - (float)$ts['paid']); ?>
                    <tr>
                        <td><strong><?= h($ts['shop_name']) ?></strong></td>
                        <td><?= formatKg((float)$ts['kg']) ?></td>
                        <td><?= formatMoney((float)$ts['billed'], $cur) ?></td>
                        <td style="color:var(--success);"><?= formatMoney((float)$ts['paid'], $cur) ?></td>
                        <td style="color:<?= $due > 0 ? 'var(--danger)' : 'var(--muted)' ?>;"><?= formatMoney($due, $cur) ?></td>
                    </tr>
                <?php endforeach; if (empty($topShops)): ?>
                    <tr><td colspan="5" style="color:var(--muted);">No shop sales in selected range.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Vehicle Performance -->
    <div class="card">
        <h3 style="margin-bottom:12px;">3. Gaadi / Vehicle Profitability &amp; Shrinkage</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Vehicle</th><th>Trips</th><th>Deliv. Kg</th><th>Shrinkage</th><th>Exp</th><th>Profit</th></tr></thead>
                <tbody>
                <?php foreach ($vehiclePerf as $vp): ?>
                    <tr>
                        <td><strong><?= h($vp['vehicle_no']) ?></strong><br><small style="color:var(--muted);"><?= h($vp['driver_name']) ?></small></td>
                        <td><?= (int)$vp['trips'] ?></td>
                        <td><?= formatKg((float)$vp['deliv_kg']) ?></td>
                        <td style="color:var(--danger);"><?= formatKg((float)$vp['shrink_kg']) ?></td>
                        <td><?= formatMoney((float)$vp['exp'], $cur) ?></td>
                        <td style="color:var(--success); font-weight:700;"><?= formatMoney((float)$vp['profit'], $cur) ?></td>
                    </tr>
                <?php endforeach; if (empty($vehiclePerf)): ?>
                    <tr><td colspan="6" style="color:var(--muted);">No trips in selected range.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="grid-2">
    <!-- Kachra Breakdown -->
    <div class="card">
        <h3 style="margin-bottom:12px;">4. Kachra Category Breakdown</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Category</th><th>Type</th><th>Weight</th><th>Amount</th></tr></thead>
                <tbody>
                <?php foreach ($kachraCats as $kc): ?>
                    <tr>
                        <td><strong><?= h($kc['waste_category']) ?></strong></td>
                        <td><span class="badge <?= $kc['log_type'] === 'Supply' ? 'badge-success' : 'badge-warning' ?>"><?= h($kc['log_type']) ?></span></td>
                        <td><?= formatKg((float)$kc['kg']) ?></td>
                        <td><?= formatMoney((float)$kc['total'], $cur) ?></td>
                    </tr>
                <?php endforeach; if (empty($kachraCats)): ?>
                    <tr><td colspan="4" style="color:var(--muted);">No kachra logs in selected range.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Expense Breakdown -->
    <div class="card">
        <h3 style="margin-bottom:12px;">5. Expense Breakdown by Category</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Category</th><th>Entries</th><th>Total</th></tr></thead>
                <tbody>
                <?php foreach ($expCats as $ec): ?>
                    <tr>
                        <td><strong><?= h($ec['category']) ?></strong></td>
                        <td><?= (int)$ec['cnt'] ?></td>
                        <td style="color:var(--danger); font-weight:700;"><?= formatMoney((float)$ec['total'], $cur) ?></td>
                    </tr>
                <?php endforeach; if (empty($expCats)): ?>
                    <tr><td colspan="3" style="color:var(--muted);">No expenses in selected range.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
