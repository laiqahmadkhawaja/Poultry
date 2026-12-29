<?php
$pageTitle = 'Party Ledgers / کھاتہ لیجر';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$accounts = getActiveAccounts($pdo);
$tab = $_GET['tab'] ?? 'shop';
$partyId = (int)($_GET['party_id'] ?? 0);

// Handle quick settlements directly from Ledger
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'pay_farm') {
        $supId = (int)($_POST['supplier_id'] ?? 0);
        $amt = max(0, (float)($_POST['amount'] ?? 0));
        $pm = $_POST['payment_method'] ?? 'Cash';
        $accId = resolveAccountId($pdo, $pm);
        $date = $_POST['txn_date'] ?: date('Y-m-d');
        $note = trim($_POST['note'] ?? 'Farm Payment');
        if ($supId > 0 && $amt > 0) {
            $st = $pdo->prepare("SELECT name FROM farms_suppliers WHERE id = ?");
            $st->execute([$supId]);
            $sname = $st->fetchColumn() ?: 'Farm';
            $pdo->prepare("UPDATE farms_suppliers SET balance_due = GREATEST(0, balance_due - ?) WHERE id = ?")->execute([$amt, $supId]);
            recordAccountTransaction($pdo, $accId, 'OUT', $amt, 'farm_payment', $supId, "Paid to $sname ($note)", $date);
            flash('main', "Paid " . formatMoney($amt, $cur) . " to $sname.");
        }
        header("Location: ledgers.php?tab=farm&party_id=$supId");
        exit;
    } elseif ($action === 'settle_kachra') {
        $kpId = (int)($_POST['party_id'] ?? 0);
        $amt = max(0, (float)($_POST['amount'] ?? 0));
        $dir = $_POST['direction'] ?? 'IN';
        $pm = $_POST['payment_method'] ?? 'Cash';
        $accId = resolveAccountId($pdo, $pm);
        $date = $_POST['txn_date'] ?: date('Y-m-d');
        $note = trim($_POST['note'] ?? 'Kachra Settlement');
        if ($kpId > 0 && $amt > 0) {
            $st = $pdo->prepare("SELECT name FROM kachra_parties WHERE id = ?");
            $st->execute([$kpId]);
            $kname = $st->fetchColumn() ?: 'Kachra Party';
            $pdo->prepare("UPDATE kachra_parties SET balance_due = GREATEST(0, balance_due - ?) WHERE id = ?")->execute([$amt, $kpId]);
            recordAccountTransaction($pdo, $accId, $dir, $amt, 'kachra_settlement', $kpId, "Kachra Settlement: $kname ($note)", $date);
            flash('main', "Kachra settlement recorded for $kname: " . formatMoney($amt, $cur));
        }
        header("Location: ledgers.php?tab=kachra&party_id=$kpId");
        exit;
    }
}

$shops = $pdo->query("SELECT * FROM shops WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$farms = $pdo->query("SELECT * FROM farms_suppliers WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$kachraParties = $pdo->query("SELECT * FROM kachra_parties WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$vehicles = $pdo->query("SELECT * FROM vehicles WHERE is_active = 1 ORDER BY vehicle_no ASC")->fetchAll();

if ($partyId === 0) {
    if ($tab === 'shop' && $shops) $partyId = (int)$shops[0]['id'];
    if ($tab === 'farm' && $farms) $partyId = (int)$farms[0]['id'];
    if ($tab === 'kachra' && $kachraParties) $partyId = (int)$kachraParties[0]['id'];
    if ($tab === 'vehicle' && $vehicles) $partyId = (int)$vehicles[0]['id'];
}
?>

<!-- Ledger Tabs -->
<div class="card no-print" style="margin-bottom:18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="ledgers.php?tab=shop" class="btn <?= $tab === 'shop' ? 'btn-primary' : 'btn-outline' ?> btn-sm">🏪 Shop Khata</a>
        <a href="ledgers.php?tab=farm" class="btn <?= $tab === 'farm' ? 'btn-primary' : 'btn-outline' ?> btn-sm">🚜 Farm Supplier Ledger</a>
        <a href="ledgers.php?tab=kachra" class="btn <?= $tab === 'kachra' ? 'btn-primary' : 'btn-outline' ?> btn-sm">♻️ Kachra Party Ledger</a>
        <a href="ledgers.php?tab=vehicle" class="btn <?= $tab === 'vehicle' ? 'btn-primary' : 'btn-outline' ?> btn-sm">🚚 Gaadi / Driver Ledger</a>
    </div>
    <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">🖨️ Print Statement</button>
</div>

<?php if ($tab === 'shop'):
    $selected = null;
    foreach ($shops as $s) { if ((int)$s['id'] === $partyId) $selected = $s; }
    $entries = [];
    if ($selected) {
        $st1 = $pdo->prepare("SELECT sale_date AS dt, invoice_no AS ref, CONCAT(sale_type, ' — ', net_weight, ' kg @ ', rate_per_kg) AS descr, total_amount AS debit, paid_amount AS credit, crates_out, crates_in FROM shop_sales WHERE shop_id = ?");
        $st1->execute([$partyId]);
        foreach ($st1->fetchAll() as $r) {
            $entries[] = ['dt' => $r['dt'], 'ref' => $r['ref'], 'descr' => $r['descr'], 'debit' => (float)$r['debit'], 'credit' => (float)$r['credit'], 'c_out' => (int)$r['crates_out'], 'c_in' => (int)$r['crates_in']];
        }
        $st2 = $pdo->prepare("SELECT vt.trip_date AS dt, vt.trip_no AS ref, CONCAT('Gaadi Drop: ', vts.weight_kg, ' kg @ ', vts.rate_per_kg) AS descr, vts.total_amount AS debit, vts.cash_received AS credit, vts.crates_delivered AS crates_out, vts.crates_returned AS crates_in FROM vehicle_trip_stops vts JOIN vehicle_trips vt ON vt.id = vts.trip_id WHERE vts.shop_id = ?");
        $st2->execute([$partyId]);
        foreach ($st2->fetchAll() as $r) {
            $entries[] = ['dt' => $r['dt'], 'ref' => $r['ref'], 'descr' => $r['descr'], 'debit' => (float)$r['debit'], 'credit' => (float)$r['credit'], 'c_out' => (int)$r['crates_out'], 'c_in' => (int)$r['crates_in']];
        }
        $st3 = $pdo->prepare("SELECT payment_date AS dt, payment_method AS ref, CONCAT('Khata Recovery: ', notes) AS descr, 0 AS debit, amount AS credit, 0 AS crates_out, 0 AS crates_in FROM shop_payments WHERE shop_id = ?");
        $st3->execute([$partyId]);
        foreach ($st3->fetchAll() as $r) {
            $entries[] = ['dt' => $r['dt'], 'ref' => $r['ref'], 'descr' => $r['descr'], 'debit' => 0.0, 'credit' => (float)$r['credit'], 'c_out' => 0, 'c_in' => 0];
        }
        usort($entries, fn($a, $b) => strcmp($a['dt'], $b['dt']));
    }
?>
<div class="card no-print" style="margin-bottom:18px;">
    <form method="GET" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <input type="hidden" name="tab" value="shop">
        <label><strong>Select Shop:</strong></label>
        <select name="party_id" class="form-control" style="width:auto; min-width:260px;" onchange="this.form.submit()">
            <?php foreach ($shops as $s): ?>
                <option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === $partyId ? 'selected' : '' ?>>
                    <?= h($s['name']) ?> (Baqaya: <?= formatMoney((float)$s['balance_due'], $cur) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($selected): ?>
            <a href="shops.php" class="btn btn-primary btn-sm">+ Receive Recovery</a>
        <?php endif; ?>
    </form>
</div>

<?php if ($selected): ?>
<div class="card">
    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
        <div>
            <h3><?= h($selected['name']) ?> — Shop Ledger (دکان کھاتہ)</h3>
            <small style="color:var(--muted);"><?= h($selected['owner_name']) ?> • <?= h($selected['phone']) ?> • <?= h($selected['area']) ?></small>
        </div>
        <div style="text-align:right;">
            <div>Current Baqaya: <strong style="color:var(--danger); font-size:18px;"><?= formatMoney((float)$selected['balance_due'], $cur) ?></strong></div>
            <small>Crates (Jaali) Due: <strong><?= (int)$selected['crates_due'] ?> jaali</strong></small>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Ref</th>
                    <th>Description</th>
                    <th>Crates Out/In</th>
                    <th>Debit (بل)</th>
                    <th>Credit (وصولی)</th>
                    <th>Running Balance</th>
                </tr>
            </thead>
            <tbody>
            <?php $run = 0; foreach ($entries as $e): $run += ($e['debit'] - $e['credit']); ?>
                <tr>
                    <td><?= h($e['dt']) ?></td>
                    <td><strong><?= h($e['ref']) ?></strong></td>
                    <td><?= h($e['descr']) ?></td>
                    <td><?= $e['c_out'] ?> / <?= $e['c_in'] ?></td>
                    <td style="color:var(--danger);"><?= $e['debit'] > 0 ? formatMoney($e['debit'], $cur) : '-' ?></td>
                    <td style="color:var(--success);"><?= $e['credit'] > 0 ? formatMoney($e['credit'], $cur) : '-' ?></td>
                    <td><strong><?= formatMoney($run, $cur) ?></strong></td>
                </tr>
            <?php endforeach; if (empty($entries)): ?>
                <tr><td colspan="7" style="text-align:center; color:var(--muted);">No ledger transactions yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php elseif ($tab === 'farm'):
    $selected = null;
    foreach ($farms as $f) { if ((int)$f['id'] === $partyId) $selected = $f; }
    $entries = [];
    if ($selected) {
        $st = $pdo->prepare("SELECT purchase_date AS dt, vehicle_no AS ref, CONCAT(net_weight, ' kg @ ', rate_per_kg, ' (Dead: ', dead_weight, ' kg)') AS descr, total_amount AS bill, paid_amount AS paid FROM farm_purchases WHERE supplier_id = ? ORDER BY purchase_date ASC, id ASC");
        $st->execute([$partyId]);
        $entries = $st->fetchAll();

        $stPay = $pdo->prepare("SELECT txn_date AS dt, reference_type AS ref, description AS descr, 0 AS bill, amount AS paid FROM account_transactions WHERE reference_type = 'farm_payment' AND reference_id = ? ORDER BY txn_date ASC");
        $stPay->execute([$partyId]);
        $entries = array_merge($entries, $stPay->fetchAll());
        usort($entries, fn($a, $b) => strcmp($a['dt'], $b['dt']));
    }
?>
<div class="grid-2 no-print" style="margin-bottom:18px; align-items:start;">
    <div class="card">
        <form method="GET">
            <input type="hidden" name="tab" value="farm">
            <div class="form-group">
                <label>Select Farm Supplier</label>
                <select name="party_id" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($farms as $f): ?>
                        <option value="<?= (int)$f['id'] ?>" <?= (int)$f['id'] === $partyId ? 'selected' : '' ?>>
                            <?= h($f['name']) ?> (Due: <?= formatMoney((float)$f['balance_due'], $cur) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <?php if ($selected): ?>
    <div class="card">
        <h4 style="margin-bottom:10px;">Pay Farm Supplier (فارم ادائیگی)</h4>
        <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="action" value="pay_farm">
            <input type="hidden" name="supplier_id" value="<?= (int)$selected['id'] ?>">
            <div class="form-group" style="margin:0;">
                <label>Amount</label>
                <input type="number" step="0.01" name="amount" class="form-control" required style="width:130px;">
            </div>
            <div class="form-group" style="margin:0;">
                <label>Method</label>
                <select name="payment_method" class="form-control">
                    <option value="Cash">Cash</option>
                    <option value="Bank">Bank</option>
                    <option value="JazzCash">JazzCash</option>
                    <option value="EasyPaisa">EasyPaisa</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Date</label>
                <input type="date" name="txn_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Pay Now</button>
        </form>
    </div>
    <?php endif; ?>
</div>

<?php if ($selected): ?>
<div class="card">
    <div style="display:flex; justify-content:space-between; margin-bottom:14px;">
        <div>
            <h3><?= h($selected['name']) ?> — Farm Ledger</h3>
            <small style="color:var(--muted);"><?= h($selected['phone']) ?> • <?= h($selected['address']) ?></small>
        </div>
        <div style="text-align:right;">
            Payable Balance: <strong style="color:var(--danger); font-size:18px;"><?= formatMoney((float)$selected['balance_due'], $cur) ?></strong>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Vehicle / Ref</th><th>Description</th><th>Bill (مال)</th><th>Paid (ادائیگی)</th><th>Running Payable</th></tr></thead>
            <tbody>
            <?php $run = 0; foreach ($entries as $e): $run += ((float)$e['bill'] - (float)$e['paid']); ?>
                <tr>
                    <td><?= h($e['dt']) ?></td>
                    <td><strong><?= h($e['ref']) ?></strong></td>
                    <td><?= h($e['descr']) ?></td>
                    <td><?= (float)$e['bill'] > 0 ? formatMoney((float)$e['bill'], $cur) : '-' ?></td>
                    <td style="color:var(--success);"><?= (float)$e['paid'] > 0 ? formatMoney((float)$e['paid'], $cur) : '-' ?></td>
                    <td><strong><?= formatMoney($run, $cur) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php elseif ($tab === 'kachra'):
    $selected = null;
    foreach ($kachraParties as $kp) { if ((int)$kp['id'] === $partyId) $selected = $kp; }
    $entries = [];
    if ($selected) {
        $st = $pdo->prepare("SELECT log_date AS dt, log_type, CONCAT(waste_category, ' — ', weight_kg, ' kg @ ', rate) AS descr, total_amount, paid_amount, vehicle_no FROM kachra_logs WHERE party_id = ? ORDER BY log_date ASC, id ASC");
        $st->execute([$partyId]);
        $entries = $st->fetchAll();
    }
?>
<div class="grid-2 no-print" style="margin-bottom:18px; align-items:start;">
    <div class="card">
        <form method="GET">
            <input type="hidden" name="tab" value="kachra">
            <div class="form-group">
                <label>Select Kachra Party / Plant</label>
                <select name="party_id" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($kachraParties as $kp): ?>
                        <option value="<?= (int)$kp['id'] ?>" <?= (int)$kp['id'] === $partyId ? 'selected' : '' ?>>
                            <?= h($kp['name']) ?> (<?= h($kp['party_type']) ?> — Due: <?= formatMoney((float)$kp['balance_due'], $cur) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <?php if ($selected): ?>
    <div class="card">
        <h4 style="margin-bottom:10px;">Settle Kachra Balance (حساب برابر کریں)</h4>
        <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="action" value="settle_kachra">
            <input type="hidden" name="party_id" value="<?= (int)$selected['id'] ?>">
            <div class="form-group" style="margin:0;">
                <label>Amount</label>
                <input type="number" step="0.01" name="amount" class="form-control" required style="width:120px;">
            </div>
            <div class="form-group" style="margin:0;">
                <label>Flow</label>
                <select name="direction" class="form-control">
                    <option value="IN">Received (+)</option>
                    <option value="OUT">Paid (-)</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Method</label>
                <select name="payment_method" class="form-control">
                    <option value="Cash">Cash</option>
                    <option value="Bank">Bank</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Settle</button>
        </form>
    </div>
    <?php endif; ?>
</div>

<?php if ($selected): ?>
<div class="card">
    <div style="display:flex; justify-content:space-between; margin-bottom:14px;">
        <div>
            <h3><?= h($selected['name']) ?> — Kachra Ledger</h3>
            <small style="color:var(--muted);"><?= h($selected['party_type']) ?> • <?= h($selected['phone']) ?></small>
        </div>
        <div style="text-align:right;">
            Balance Due: <strong style="color:var(--danger); font-size:18px;"><?= formatMoney((float)$selected['balance_due'], $cur) ?></strong><br>
            <small>Drums Held: <?= (int)$selected['drums_held'] ?></small>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Vehicle</th><th>Total</th><th>Paid/Recvd</th><th>Balance</th></tr></thead>
            <tbody>
            <?php $run = 0; foreach ($entries as $e): $run += ((float)$e['total_amount'] - (float)$e['paid_amount']); ?>
                <tr>
                    <td><?= h($e['dt']) ?></td>
                    <td><span class="badge <?= $e['log_type'] === 'Supply' ? 'badge-success' : 'badge-warning' ?>"><?= h($e['log_type']) ?></span></td>
                    <td><?= h($e['descr']) ?></td>
                    <td><?= h($e['vehicle_no']) ?></td>
                    <td><?= formatMoney((float)$e['total_amount'], $cur) ?></td>
                    <td style="color:var(--success);"><?= formatMoney((float)$e['paid_amount'], $cur) ?></td>
                    <td><strong><?= formatMoney($run, $cur) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php elseif ($tab === 'vehicle'):
    $selected = null;
    foreach ($vehicles as $v) { if ((int)$v['id'] === $partyId) $selected = $v; }
    $trips = [];
    if ($selected) {
        $st = $pdo->prepare("SELECT * FROM vehicle_trips WHERE vehicle_id = ? ORDER BY trip_date DESC, id DESC");
        $st->execute([$partyId]);
        $trips = $st->fetchAll();
    }
?>
<div class="card no-print" style="margin-bottom:18px;">
    <form method="GET" style="display:flex; gap:10px; align-items:center;">
        <input type="hidden" name="tab" value="vehicle">
        <label><strong>Select Gaadi / Driver:</strong></label>
        <select name="party_id" class="form-control" style="width:auto; min-width:260px;" onchange="this.form.submit()">
            <?php foreach ($vehicles as $v): ?>
                <option value="<?= (int)$v['id'] ?>" <?= (int)$v['id'] === $partyId ? 'selected' : '' ?>>
                    <?= h($v['vehicle_no']) ?> — <?= h($v['driver_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if ($selected): ?>
<div class="card">
    <h3 style="margin-bottom:14px;"><?= h($selected['vehicle_no']) ?> (<?= h($selected['driver_name']) ?>) — Gaadi Trip Ledger</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Trip #</th>
                    <th>Route</th>
                    <th>Loaded / Deliv.</th>
                    <th>Shrinkage</th>
                    <th>Sales</th>
                    <th>Cash</th>
                    <th>Fuel + Bhatta</th>
                    <th>Net Profit</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($trips as $t): ?>
                <tr>
                    <td><?= h($t['trip_date']) ?></td>
                    <td><strong><?= h($t['trip_no']) ?></strong></td>
                    <td><?= h($t['route_name']) ?></td>
                    <td><?= formatKg((float)$t['loaded_weight']) ?> / <?= formatKg((float)$t['delivered_weight']) ?></td>
                    <td style="color:var(--danger);"><?= formatKg((float)$t['shrinkage_weight']) ?></td>
                    <td><?= formatMoney((float)$t['total_sales'], $cur) ?></td>
                    <td style="color:var(--success);"><?= formatMoney((float)$t['cash_collected'], $cur) ?></td>
                    <td><?= formatMoney((float)$t['fuel_expense'] + (float)$t['driver_bhatta'] + (float)$t['other_expense'], $cur) ?></td>
                    <td><strong><?= formatMoney((float)$t['net_profit'], $cur) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
