<?php
$pageTitle = 'Farm Purchase / فارم خریداری';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$suppliers = $pdo->query("SELECT * FROM farms_suppliers WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$accounts = getActiveAccounts($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_supplier') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $addr = trim($_POST['address'] ?? '');
        if ($name !== '') {
            $pdo->prepare("INSERT INTO farms_suppliers (name, phone, address) VALUES (?, ?, ?)")->execute([$name, $phone, $addr]);
            flash('main', "Farm supplier '$name' added.");
        }
        header('Location: farms.php');
        exit;
    } elseif ($action === 'add_purchase') {
        $supId = (int)($_POST['supplier_id'] ?? 0);
        $date = $_POST['purchase_date'] ?: date('Y-m-d');
        $vno = trim($_POST['vehicle_no'] ?? '');
        $crates = max(0, (int)($_POST['crates_count'] ?? 0));
        $gross = max(0, (float)($_POST['gross_weight'] ?? 0));
        $tare = max(0, (float)($_POST['crate_tare_weight'] ?? 0));
        $dead = max(0, (float)($_POST['dead_weight'] ?? 0));
        $net = max(0, $gross - $tare - $dead);
        $rate = max(0, (float)($_POST['rate_per_kg'] ?? 0));
        $total = round($net * $rate, 2);
        $paid = min($total, max(0, (float)($_POST['paid_amount'] ?? 0)));
        $pm = $_POST['payment_method'] ?? 'Cash';
        $accId = ($paid > 0) ? resolveAccountId($pdo, $pm, !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null) : null;
        $notes = trim($_POST['notes'] ?? '');

        if ($supId > 0 && $net > 0 && $rate > 0) {
            $pdo->prepare("INSERT INTO farm_purchases (supplier_id, purchase_date, vehicle_no, crates_count, gross_weight, crate_tare_weight, dead_weight, net_weight, rate_per_kg, total_amount, paid_amount, account_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$supId, $date, $vno, $crates, $gross, $tare, $dead, $net, $rate, $total, $paid, $accId, $notes]);
            $pid = (int)$pdo->lastInsertId();

            if ($paid > 0 && $accId) {
                recordAccountTransaction($pdo, $accId, 'OUT', $paid, 'farm_purchase', $pid, "Farm Load #$pid", $date);
            }
            $due = $total - $paid;
            $pdo->prepare("UPDATE farms_suppliers SET balance_due = balance_due + ? WHERE id = ?")->execute([$due, $supId]);
            flash('main', "Farm load saved! Net Weight: " . formatKg($net) . " — Total: " . formatMoney($total, $cur));
        }
        header('Location: farms.php');
        exit;
    }
}

$purchases = $pdo->query("
    SELECT fp.*, fs.name AS supplier_name
    FROM farm_purchases fp
    JOIN farms_suppliers fs ON fs.id = fp.supplier_id
    ORDER BY fp.id DESC
    LIMIT 20
")->fetchAll();
?>

<div class="grid-2" style="margin-bottom:18px; align-items:start;">
    <div class="card">
        <h3 style="margin-bottom:12px;">Record Farm Load / فارم سے مال خریداری</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_purchase">
            <div class="grid-2">
                <div class="form-group">
                    <label>Farm / Supplier</label>
                    <select name="supplier_id" class="form-control" required>
                        <?php foreach ($suppliers as $sup): ?>
                            <option value="<?= (int)$sup['id'] ?>"><?= h($sup['name']) ?> (Due: <?= formatMoney((float)$sup['balance_due'], $cur) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Purchase Date</label>
                    <input type="date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Vehicle #</label>
                    <input type="text" name="vehicle_no" class="form-control" placeholder="LEA-9012">
                </div>
                <div class="form-group">
                    <label>Crates (جالی)</label>
                    <input type="number" name="crates_count" class="form-control" value="40">
                </div>
                <div class="form-group">
                    <label>Rate (<?= h($cur) ?>/kg)</label>
                    <input type="number" step="0.01" name="rate_per_kg" class="form-control" value="<?= max(0, (float)$settings['live_rate'] - 20) ?>" required>
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Gross Wt (kg)</label>
                    <input type="number" step="0.1" name="gross_weight" class="form-control" required placeholder="1000">
                </div>
                <div class="form-group">
                    <label>Crate Tare (kg)</label>
                    <input type="number" step="0.1" name="crate_tare_weight" class="form-control" value="80">
                </div>
                <div class="form-group">
                    <label>Dead / Murtad (kg)</label>
                    <input type="number" step="0.1" name="dead_weight" class="form-control" value="0">
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Paid Now (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="paid_amount" class="form-control" value="0">
                </div>
                <div class="form-group">
                    <label>Method</label>
                    <select name="payment_method" id="fp_pm" class="form-control">
                        <option value="Cash">Cash</option>
                        <option value="Bank">Bank</option>
                        <option value="JazzCash">JazzCash</option>
                        <option value="EasyPaisa">EasyPaisa</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Pay From Account</label>
                    <select name="account_id" id="fp_acc" class="form-control">
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= (int)$acc['id'] ?>" data-type="<?= h($acc['account_type']) ?>" data-default="<?= (int)$acc['is_default'] ?>"><?= h($acc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Notes</label>
                <input type="text" name="notes" class="form-control" placeholder="e.g. Morning farm load">
            </div>
            <button type="submit" class="btn btn-primary">Save Farm Load</button>
        </form>
    </div>

    <div class="card">
        <h3 style="margin-bottom:12px;">Add Farm Supplier / نیا فارم</h3>
        <form method="POST" style="margin-bottom:16px; padding-bottom:16px; border-bottom:1px solid var(--border);">
            <input type="hidden" name="action" value="add_supplier">
            <div class="grid-2">
                <div class="form-group">
                    <label>Farm Name</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone" class="form-control">
                </div>
            </div>
            <div class="form-group">
                <label>Location / Address</label>
                <input type="text" name="address" class="form-control">
            </div>
            <button type="submit" class="btn btn-outline btn-sm">+ Add Farm</button>
        </form>

        <h4 style="margin-bottom:10px;">Farm Suppliers Balance</h4>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Farm</th><th>Crates</th><th>Balance Due</th></tr></thead>
                <tbody>
                <?php foreach ($suppliers as $sup): ?>
                    <tr>
                        <td><strong><?= h($sup['name']) ?></strong><br><small style="color:var(--muted);"><?= h($sup['address']) ?></small></td>
                        <td><?= (int)$sup['crates_with_supplier'] ?></td>
                        <td style="font-weight:700; color:var(--danger);"><?= formatMoney((float)$sup['balance_due'], $cur) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <h3 style="margin-bottom:12px;">Recent Farm Purchases</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Farm</th>
                    <th>Vehicle</th>
                    <th>Gross / Tare / Dead</th>
                    <th>Net Wt</th>
                    <th>Rate</th>
                    <th>Total</th>
                    <th>Paid</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($purchases as $p): ?>
                <tr>
                    <td><?= h($p['purchase_date']) ?></td>
                    <td><strong><?= h($p['supplier_name']) ?></strong></td>
                    <td><?= h($p['vehicle_no']) ?></td>
                    <td><?= formatKg((float)$p['gross_weight']) ?> / <?= formatKg((float)$p['crate_tare_weight']) ?> / <?= formatKg((float)$p['dead_weight']) ?></td>
                    <td><strong><?= formatKg((float)$p['net_weight']) ?></strong></td>
                    <td><?= formatMoney((float)$p['rate_per_kg'], $cur) ?></td>
                    <td><?= formatMoney((float)$p['total_amount'], $cur) ?></td>
                    <td><?= formatMoney((float)$p['paid_amount'], $cur) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    linkMethodToAccount('fp_pm', 'fp_acc');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
