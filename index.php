<?php
$pageTitle = 'Dashboard — ڈیش بورڈ';
require_once __DIR__ . '/includes/header.php';

$today = date('Y-m-d');
$cur = $settings['currency'];

// Today's Shop Sales
$salesStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(net_weight),0) AS kg, COALESCE(SUM(total_amount),0) AS total, COALESCE(SUM(paid_amount),0) AS paid FROM shop_sales WHERE sale_date = ?");
$salesStmt->execute([$today]);
$salesToday = $salesStmt->fetch();

// Today's Gaadi Supply
$tripStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(delivered_weight),0) AS kg, COALESCE(SUM(total_sales),0) AS total, COALESCE(SUM(shrinkage_weight),0) AS shrink FROM vehicle_trips WHERE trip_date = ?");
$tripStmt->execute([$today]);
$tripsToday = $tripStmt->fetch();

// Today's Kachra Collection & Supply
$kachraColStmt = $pdo->prepare("SELECT COALESCE(SUM(weight_kg),0) AS kg, COALESCE(SUM(total_amount),0) AS amt FROM kachra_logs WHERE log_date = ? AND log_type = 'Collection'");
$kachraColStmt->execute([$today]);
$kachraCol = $kachraColStmt->fetch();

$kachraSupStmt = $pdo->prepare("SELECT COALESCE(SUM(weight_kg),0) AS kg, COALESCE(SUM(total_amount),0) AS amt FROM kachra_logs WHERE log_date = ? AND log_type = 'Supply'");
$kachraSupStmt->execute([$today]);
$kachraSup = $kachraSupStmt->fetch();

// Today's Expenses
$expStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date = ?");
$expStmt->execute([$today]);
$expensesToday = (float)$expStmt->fetchColumn();

// Totals
$totalShopDue = (float)$pdo->query("SELECT COALESCE(SUM(balance_due),0) FROM shops")->fetchColumn();
$totalCratesDue = (int)$pdo->query("SELECT COALESCE(SUM(crates_due),0) FROM shops")->fetchColumn();
$totalFarmDue = (float)$pdo->query("SELECT COALESCE(SUM(balance_due),0) FROM farms_suppliers")->fetchColumn();
$accounts = getActiveAccounts($pdo);

// Recent Shop Sales
$recentSales = $pdo->query("
    SELECT s.*, sh.name AS shop_name
    FROM shop_sales s
    LEFT JOIN shops sh ON sh.id = s.shop_id
    ORDER BY s.id DESC
    LIMIT 6
")->fetchAll();

// Recent Gaadi Trips
$recentTrips = $pdo->query("
    SELECT vt.*, v.vehicle_no, v.driver_name
    FROM vehicle_trips vt
    JOIN vehicles v ON v.id = vt.vehicle_id
    ORDER BY vt.id DESC
    LIMIT 5
")->fetchAll();

// Recent Kachra Logs
$recentKachra = $pdo->query("
    SELECT kl.*, kp.name AS party_name, sh.name AS shop_name
    FROM kachra_logs kl
    LEFT JOIN kachra_parties kp ON kp.id = kl.party_id
    LEFT JOIN shops sh ON sh.id = kl.shop_id
    ORDER BY kl.id DESC
    LIMIT 5
")->fetchAll();

// Top Udhaar Shops
$udhaarShops = $pdo->query("SELECT * FROM shops WHERE balance_due > 0 OR crates_due > 0 ORDER BY balance_due DESC LIMIT 5")->fetchAll();
?>

<div class="grid-4" style="margin-bottom: 18px;">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Shop Sales Today / آج کی سیل</div>
            <div class="kpi-value"><?= formatMoney((float)$salesToday['total'], $cur) ?></div>
            <div class="kpi-sub"><?= (int)$salesToday['cnt'] ?> bills • <?= formatKg((float)$salesToday['kg']) ?></div>
        </div>
        <div class="kpi-icon">⚖️</div>
    </div>

    <div class="kpi-card">
        <div>
            <div class="kpi-label">Gaadi Supply / گاڑی سپلائی</div>
            <div class="kpi-value"><?= formatKg((float)$tripsToday['kg']) ?></div>
            <div class="kpi-sub"><?= (int)$tripsToday['cnt'] ?> trips • Shrink: <?= formatKg((float)$tripsToday['shrink']) ?></div>
        </div>
        <div class="kpi-icon">🚚</div>
    </div>

    <div class="kpi-card">
        <div>
            <div class="kpi-label">Kachra Supply / کچرا سپلائی</div>
            <div class="kpi-value"><?= formatMoney((float)$kachraSup['amt'], $cur) ?></div>
            <div class="kpi-sub">In: <?= formatKg((float)$kachraCol['kg']) ?> • Out: <?= formatKg((float)$kachraSup['kg']) ?></div>
        </div>
        <div class="kpi-icon">♻️</div>
    </div>

    <div class="kpi-card">
        <div>
            <div class="kpi-label">Shop Udhaar / بقایا</div>
            <div class="kpi-value" style="color:var(--warning);"><?= formatMoney($totalShopDue, $cur) ?></div>
            <div class="kpi-sub"><?= $totalCratesDue ?> Jaali/Crates Due • Exp: <?= formatMoney($expensesToday, $cur) ?></div>
        </div>
        <div class="kpi-icon">📒</div>
    </div>
</div>

<!-- Today's Rates & Quick Actions -->
<div class="card" style="margin-bottom: 18px; display:flex; flex-wrap:wrap; gap:14px; align-items:center; justify-content:space-between;">
    <div style="display:flex; flex-wrap:wrap; gap:14px; align-items:center;">
        <strong>Today's Rates (آج کے ریٹ):</strong>
        <span class="badge badge-success">Live Chicken: <?= formatMoney((float)$settings['live_rate'], $cur) ?>/kg</span>
        <span class="badge badge-info">Dressed / Safai: <?= formatMoney((float)$settings['dressed_rate'], $cur) ?>/kg</span>
        <span class="badge badge-warning">Kachra / Offal: <?= formatMoney((float)$settings['kachra_rate'], $cur) ?>/kg</span>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="pos.php" class="btn btn-primary btn-sm">+ Shop Bill</a>
        <a href="vehicles.php" class="btn btn-outline btn-sm">+ Gaadi Trip</a>
        <a href="kachra.php" class="btn btn-outline btn-sm">+ Kachra Entry</a>
        <a href="farms.php" class="btn btn-outline btn-sm">+ Farm Load</a>
    </div>
</div>

<!-- Accounts Strip -->
<div class="grid-4" style="margin-bottom: 18px;">
    <?php foreach ($accounts as $acc): ?>
    <div class="card" style="padding:14px 16px;">
        <div style="font-size:12px; color:var(--muted);"><?= h($acc['account_type']) ?></div>
        <div style="font-weight:700; font-size:14px; margin:2px 0;"><?= h($acc['name']) ?></div>
        <div style="font-size:18px; font-weight:800; color:var(--success);"><?= formatMoney((float)$acc['current_balance'], $cur) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="grid-2" style="margin-bottom: 18px;">
    <!-- Recent Shop Bills -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3>Recent Shop Bills / دکان بل</h3>
            <a href="pos.php" class="btn btn-outline btn-sm">View All</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Shop / Customer</th>
                        <th>Net Wt</th>
                        <th>Total</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recentSales as $s): ?>
                    <tr>
                        <td><strong><?= h($s['invoice_no']) ?></strong></td>
                        <td><?= h($s['shop_name'] ?: $s['customer_name']) ?></td>
                        <td><?= formatKg((float)$s['net_weight']) ?> (<?= h($s['sale_type']) ?>)</td>
                        <td><?= formatMoney((float)$s['total_amount'], $cur) ?></td>
                        <td>
                            <?php if ((float)$s['paid_amount'] >= (float)$s['total_amount']): ?>
                                <span class="badge badge-success">Paid</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Due: <?= formatMoney((float)$s['total_amount'] - (float)$s['paid_amount'], $cur) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Gaadi Trips -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3>Gaadi Supply Trips / گاڑی سپلائی</h3>
            <a href="vehicles.php" class="btn btn-outline btn-sm">Manage</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Trip / Vehicle</th>
                        <th>Route</th>
                        <th>Loaded / Deliv.</th>
                        <th>Profit</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recentTrips as $t): ?>
                    <tr>
                        <td><strong><?= h($t['vehicle_no']) ?></strong><br><small style="color:var(--muted);"><?= h($t['driver_name']) ?></small></td>
                        <td><?= h($t['route_name']) ?></td>
                        <td><?= formatKg((float)$t['loaded_weight']) ?> / <?= formatKg((float)$t['delivered_weight']) ?></td>
                        <td><?= formatMoney((float)$t['net_profit'], $cur) ?></td>
                        <td>
                            <span class="badge <?= $t['status'] === 'Completed' ? 'badge-success' : 'badge-info' ?>"><?= h($t['status']) ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="grid-2">
    <!-- Kachra Supply Logs -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3>Kachra Collection &amp; Supply / کچرا</h3>
            <a href="kachra.php" class="btn btn-outline btn-sm">Open Module</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Party / Shop</th>
                        <th>Category</th>
                        <th>Weight</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recentKachra as $k): ?>
                    <tr>
                        <td><span class="badge <?= $k['log_type'] === 'Supply' ? 'badge-success' : 'badge-warning' ?>"><?= h($k['log_type']) ?></span></td>
                        <td><?= h($k['party_name'] ?: $k['shop_name'] ?: '-') ?></td>
                        <td><?= h($k['waste_category']) ?></td>
                        <td><?= formatKg((float)$k['weight_kg']) ?> (<?= (float)$k['quantity'] ?> <?= h($k['unit_type']) ?>)</td>
                        <td><?= formatMoney((float)$k['total_amount'], $cur) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Shop Udhaar & Crates Due -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3>Shops Udhaar &amp; Jaali Due / کھاتہ</h3>
            <a href="shops.php" class="btn btn-outline btn-sm">All Shops</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Shop</th>
                        <th>Area</th>
                        <th>Crates Due</th>
                        <th>Balance Due</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($udhaarShops as $sh): ?>
                    <tr>
                        <td><strong><?= h($sh['name']) ?></strong><br><small style="color:var(--muted);"><?= h($sh['phone']) ?></small></td>
                        <td><?= h($sh['area']) ?></td>
                        <td><?= (int)$sh['crates_due'] ?> jaali</td>
                        <td style="color:var(--danger); font-weight:700;"><?= formatMoney((float)$sh['balance_due'], $cur) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
