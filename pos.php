<?php
$pageTitle = 'Shop Billing / دکان بلنگ';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$shops = $pdo->query("SELECT * FROM shops WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$accounts = getActiveAccounts($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_sale') {
    $shopId = !empty($_POST['shop_id']) ? (int)$_POST['shop_id'] : null;
    $saleDate = $_POST['sale_date'] ?: date('Y-m-d');
    $saleType = $_POST['sale_type'] ?? 'Live';
    $cratesOut = max(0, (int)($_POST['crates_out'] ?? 0));
    $cratesIn = max(0, (int)($_POST['crates_in'] ?? 0));
    $grossWt = max(0, (float)($_POST['gross_weight'] ?? 0));
    $tareWt = max(0, (float)($_POST['tare_weight'] ?? 0));
    $netWt = max(0, $grossWt - $tareWt);
    $rate = max(0, (float)($_POST['rate_per_kg'] ?? 0));
    $totalAmount = round($netWt * $rate, 2);
    $paymentMethod = $_POST['payment_method'] ?? 'Cash';
    $paidAmount = ($paymentMethod === 'Udhaar') ? 0.00 : min($totalAmount, max(0, (float)($_POST['paid_amount'] ?? $totalAmount)));
    $accountId = ($paidAmount > 0 && $paymentMethod !== 'Udhaar')
        ? resolveAccountId($pdo, $paymentMethod, !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null)
        : null;
    $notes = trim($_POST['notes'] ?? '');

    $custName = 'Walk-in Customer';
    if ($shopId) {
        $sName = $pdo->prepare("SELECT name FROM shops WHERE id = ?");
        $sName->execute([$shopId]);
        $custName = $sName->fetchColumn() ?: 'Shop';
    } elseif (!empty($_POST['customer_name'])) {
        $custName = trim($_POST['customer_name']);
    }

    if ($netWt <= 0 || $rate <= 0) {
        flash('main', 'Net weight and rate must be greater than zero.', 'danger');
    } else {
        $invNo = 'INV-' . date('ymd') . '-' . rand(100, 999);
        $stmt = $pdo->prepare("INSERT INTO shop_sales (invoice_no, shop_id, customer_name, sale_date, sale_type, crates_out, crates_in, gross_weight, tare_weight, net_weight, rate_per_kg, total_amount, paid_amount, payment_method, account_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$invNo, $shopId, $custName, $saleDate, $saleType, $cratesOut, $cratesIn, $grossWt, $tareWt, $netWt, $rate, $totalAmount, $paidAmount, $paymentMethod, $accountId, $notes]);
        $saleId = (int)$pdo->lastInsertId();

        if ($paidAmount > 0 && $accountId) {
            recordAccountTransaction($pdo, $accountId, 'IN', $paidAmount, 'shop_sale', $saleId, "Shop Bill $invNo ($custName)", $saleDate);
        }

        if ($shopId) {
            $dueDelta = $totalAmount - $paidAmount;
            $crateDelta = $cratesOut - $cratesIn;
            $pdo->prepare("UPDATE shops SET balance_due = balance_due + ?, crates_due = GREATEST(0, crates_due + ?) WHERE id = ?")
                ->execute([$dueDelta, $crateDelta, $shopId]);
        }

        flash('main', "Bill $invNo saved! Total: " . formatMoney($totalAmount, $cur));
        header("Location: receipt.php?id=$saleId");
        exit;
    }
}

$recentSales = $pdo->query("
    SELECT s.*, sh.name AS shop_name
    FROM shop_sales s
    LEFT JOIN shops sh ON sh.id = s.shop_id
    ORDER BY s.id DESC
    LIMIT 20
")->fetchAll();
?>

<div class="grid-2" style="margin-bottom: 18px; align-items:start;">
    <div class="card">
        <h3 style="margin-bottom:14px;">New Catch-Weight Shop Bill / نیا بل</h3>
        <form method="POST" id="saleForm">
            <input type="hidden" name="action" value="create_sale">

            <div class="grid-2">
                <div class="form-group">
                    <label>Select Shop / دکان</label>
                    <select name="shop_id" id="shop_id" class="form-control" onchange="toggleWalkIn()">
                        <option value="">-- Walk-in Customer --</option>
                        <?php foreach ($shops as $sh): ?>
                            <option value="<?= (int)$sh['id'] ?>"><?= h($sh['name']) ?> (Due: <?= formatMoney((float)$sh['balance_due'], $cur) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" id="walkInWrap">
                    <label>Customer Name (Walk-in)</label>
                    <input type="text" name="customer_name" class="form-control" placeholder="Walk-in Customer">
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label>Sale Date</label>
                    <input type="date" name="sale_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label>Type / قسم</label>
                    <select name="sale_type" id="sale_type" class="form-control" onchange="applyDefaultRate()">
                        <option value="Live" data-rate="<?= (float)$settings['live_rate'] ?>">Live Chicken</option>
                        <option value="Dressed" data-rate="<?= (float)$settings['dressed_rate'] ?>">Dressed / Safai</option>
                        <option value="Parts" data-rate="<?= (float)$settings['dressed_rate'] ?>">Parts / Boneless</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Rate (<?= h($cur) ?>/kg)</label>
                    <input type="number" step="0.01" name="rate_per_kg" id="rate_per_kg" class="form-control" value="<?= (float)$settings['live_rate'] ?>" oninput="calcBill()" required>
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label>Gross Wt (kg) / کل وزن</label>
                    <input type="number" step="0.1" name="gross_weight" id="gross_weight" class="form-control" placeholder="0.0" oninput="calcBill()" required>
                </div>
                <div class="form-group">
                    <label>Crate Tare (kg) / جالی وزن</label>
                    <input type="number" step="0.1" name="tare_weight" id="tare_weight" class="form-control" value="0" oninput="calcBill()">
                </div>
                <div class="form-group">
                    <label>Net Weight (kg)</label>
                    <input type="text" id="net_weight_display" class="form-control" readonly style="font-weight:800; background:var(--surface-soft);">
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label>Crates Out (جالی دی)</label>
                    <input type="number" name="crates_out" id="crates_out" class="form-control" value="0" oninput="autoTare()">
                </div>
                <div class="form-group">
                    <label>Crates Returned (جالی واپسی)</label>
                    <input type="number" name="crates_in" class="form-control" value="0">
                </div>
            </div>

            <div class="card" style="background:var(--surface-soft); padding:12px 14px; margin-bottom:14px; display:flex; justify-content:space-between; align-items:center;">
                <span style="font-weight:700;">Total Bill Amount:</span>
                <span id="total_display" style="font-size:22px; font-weight:800; color:var(--success);"><?= h($cur) ?> 0</span>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label>Payment Method</label>
                    <select name="payment_method" id="payment_method" class="form-control" onchange="togglePaidInput()">
                        <option value="Cash">Cash</option>
                        <option value="JazzCash">JazzCash</option>
                        <option value="EasyPaisa">EasyPaisa</option>
                        <option value="Bank">Bank</option>
                        <option value="Udhaar">Full Udhaar</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Paid Now (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="paid_amount" id="paid_amount" class="form-control" value="0">
                </div>
                <div class="form-group">
                    <label>Receive In Account</label>
                    <select name="account_id" id="account_id" class="form-control">
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= (int)$acc['id'] ?>" data-type="<?= h($acc['account_type']) ?>" data-default="<?= (int)$acc['is_default'] ?>">
                                <?= h($acc['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Notes (Optional)</label>
                <input type="text" name="notes" class="form-control" placeholder="e.g. Morning delivery">
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;">Save &amp; Print Bill / بل محفوظ کریں</button>
        </form>
    </div>

    <!-- Recent Bills -->
    <div class="card">
        <h3 style="margin-bottom:14px;">Recent Shop Bills</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Bill #</th>
                        <th>Shop / Customer</th>
                        <th>Net Kg</th>
                        <th>Total</th>
                        <th>Paid</th>
                        <th>Slip</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recentSales as $s): ?>
                    <tr>
                        <td><strong><?= h($s['invoice_no']) ?></strong><br><small style="color:var(--muted);"><?= h($s['sale_date']) ?></small></td>
                        <td><?= h($s['shop_name'] ?: $s['customer_name']) ?><br><small style="color:var(--muted);"><?= h($s['sale_type']) ?></small></td>
                        <td><?= formatKg((float)$s['net_weight']) ?></td>
                        <td><?= formatMoney((float)$s['total_amount'], $cur) ?></td>
                        <td>
                            <?php if ((float)$s['paid_amount'] >= (float)$s['total_amount']): ?>
                                <span class="badge badge-success">Paid</span>
                            <?php else: ?>
                                <span class="badge badge-warning"><?= formatMoney((float)$s['paid_amount'], $cur) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><a href="receipt.php?id=<?= (int)$s['id'] ?>" class="btn btn-outline btn-sm">Slip</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
let manualPaid = false;
document.getElementById('paid_amount').addEventListener('input', () => { manualPaid = true; });

function toggleWalkIn() {
    const hasShop = document.getElementById('shop_id').value !== '';
    document.getElementById('walkInWrap').style.display = hasShop ? 'none' : 'block';
}
function applyDefaultRate() {
    const sel = document.getElementById('sale_type');
    const rate = sel.options[sel.selectedIndex].dataset.rate || 0;
    document.getElementById('rate_per_kg').value = rate;
    calcBill();
}
function autoTare() {
    const crates = parseFloat(document.getElementById('crates_out').value) || 0;
    document.getElementById('tare_weight').value = (crates * 2.0).toFixed(1);
    calcBill();
}
function calcBill() {
    const gross = parseFloat(document.getElementById('gross_weight').value) || 0;
    const tare = parseFloat(document.getElementById('tare_weight').value) || 0;
    const net = Math.max(0, gross - tare);
    const rate = parseFloat(document.getElementById('rate_per_kg').value) || 0;
    const total = Math.round(net * rate);
    document.getElementById('net_weight_display').value = net.toFixed(1) + ' kg';
    document.getElementById('total_display').textContent = '<?= h($cur) ?> ' + total.toLocaleString();
    if (!manualPaid && document.getElementById('payment_method').value !== 'Udhaar') {
        document.getElementById('paid_amount').value = total;
    }
}
function togglePaidInput() {
    const pm = document.getElementById('payment_method').value;
    if (pm === 'Udhaar') {
        document.getElementById('paid_amount').value = 0;
    } else {
        manualPaid = false;
        calcBill();
    }
}
document.addEventListener('DOMContentLoaded', () => {
    toggleWalkIn();
    linkMethodToAccount('payment_method', 'account_id');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
