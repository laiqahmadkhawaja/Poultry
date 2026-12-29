<?php
$pageTitle = 'Shops & Khata / دکانیں اور کھاتہ';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$accounts = getActiveAccounts($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_shop') {
        $name = trim($_POST['name'] ?? '');
        $owner = trim($_POST['owner_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $area = trim($_POST['area'] ?? '');
        $type = $_POST['shop_type'] ?? 'Retail';
        $openingDue = (float)($_POST['balance_due'] ?? 0);
        if ($name !== '') {
            $pdo->prepare("INSERT INTO shops (name, owner_name, phone, area, shop_type, balance_due) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$name, $owner, $phone, $area, $type, $openingDue]);
            flash('main', "Shop '$name' added successfully.");
        }
        header('Location: shops.php');
        exit;
    } elseif ($action === 'record_payment') {
        $shopId = (int)($_POST['shop_id'] ?? 0);
        $amount = max(0, (float)($_POST['amount'] ?? 0));
        $cratesReturned = max(0, (int)($_POST['crates_returned'] ?? 0));
        $pm = $_POST['payment_method'] ?? 'Cash';
        $accId = resolveAccountId($pdo, $pm, !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null);
        $date = $_POST['payment_date'] ?: date('Y-m-d');
        $notes = trim($_POST['notes'] ?? '');

        if ($shopId > 0 && ($amount > 0 || $cratesReturned > 0)) {
            $sName = $pdo->prepare("SELECT name FROM shops WHERE id = ?");
            $sName->execute([$shopId]);
            $shopName = $sName->fetchColumn() ?: 'Shop';

            if ($amount > 0) {
                $pdo->prepare("INSERT INTO shop_payments (shop_id, amount, payment_method, account_id, payment_date, notes) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$shopId, $amount, $pm, $accId, $date, $notes]);
                $payId = (int)$pdo->lastInsertId();
                recordAccountTransaction($pdo, $accId, 'IN', $amount, 'shop_payment', $payId, "Khata Recovery: $shopName", $date);
            }

            $pdo->prepare("UPDATE shops SET balance_due = GREATEST(0, balance_due - ?), crates_due = GREATEST(0, crates_due - ?) WHERE id = ?")
                ->execute([$amount, $cratesReturned, $shopId]);

            flash('main', "Updated Khata for $shopName (Paid: " . formatMoney($amount, $cur) . ", Crates: $cratesReturned).");
        }
        header('Location: shops.php');
        exit;
    }
}

$shops = $pdo->query("SELECT * FROM shops WHERE is_active = 1 ORDER BY balance_due DESC, name ASC")->fetchAll();
$recentPayments = $pdo->query("
    SELECT sp.*, sh.name AS shop_name
    FROM shop_payments sp
    JOIN shops sh ON sh.id = sp.shop_id
    ORDER BY sp.id DESC
    LIMIT 10
")->fetchAll();
?>

<div class="grid-2" style="margin-bottom:18px; align-items:start;">
    <!-- Add New Shop -->
    <div class="card">
        <h3 style="margin-bottom:12px;">Add New Shop / نئی دکان</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_shop">
            <div class="grid-2">
                <div class="form-group">
                    <label>Shop Name</label>
                    <input type="text" name="name" class="form-control" required placeholder="e.g. Bismillah Chicken">
                </div>
                <div class="form-group">
                    <label>Owner / Contact Person</label>
                    <input type="text" name="owner_name" class="form-control" placeholder="e.g. Haji Akram">
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone" class="form-control" placeholder="0300-...">
                </div>
                <div class="form-group">
                    <label>Area / Route</label>
                    <input type="text" name="area" class="form-control" placeholder="Johar Town">
                </div>
                <div class="form-group">
                    <label>Shop Type</label>
                    <select name="shop_type" class="form-control">
                        <option value="Retail">Retail</option>
                        <option value="Wholesale">Wholesale</option>
                        <option value="Hotel">Hotel / Catering</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Opening Udhaar Balance (<?= h($cur) ?>)</label>
                <input type="number" step="0.01" name="balance_due" class="form-control" value="0">
            </div>
            <button type="submit" class="btn btn-primary">Save Shop</button>
        </form>
    </div>

    <!-- Receive Khata Payment / Crates -->
    <div class="card">
        <h3 style="margin-bottom:12px;">Receive Udhaar / Jaali Return (وصولی)</h3>
        <form method="POST">
            <input type="hidden" name="action" value="record_payment">
            <div class="form-group">
                <label>Select Shop</label>
                <select name="shop_id" class="form-control" required>
                    <?php foreach ($shops as $sh): ?>
                        <option value="<?= (int)$sh['id'] ?>"><?= h($sh['name']) ?> — Due: <?= formatMoney((float)$sh['balance_due'], $cur) ?> (<?= (int)$sh['crates_due'] ?> crates)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Amount Received (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="amount" class="form-control" value="0">
                </div>
                <div class="form-group">
                    <label>Crates Returned (جالی)</label>
                    <input type="number" name="crates_returned" class="form-control" value="0">
                </div>
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Payment Method</label>
                    <select name="payment_method" id="pay_pm" class="form-control">
                        <option value="Cash">Cash</option>
                        <option value="JazzCash">JazzCash</option>
                        <option value="EasyPaisa">EasyPaisa</option>
                        <option value="Bank">Bank</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Deposit Account</label>
                    <select name="account_id" id="pay_acc" class="form-control">
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= (int)$acc['id'] ?>" data-type="<?= h($acc['account_type']) ?>" data-default="<?= (int)$acc['is_default'] ?>"><?= h($acc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Notes</label>
                <input type="text" name="notes" class="form-control" placeholder="e.g. Recovered by driver">
            </div>
            <button type="submit" class="btn btn-primary">Record Recovery</button>
        </form>
    </div>
</div>

<!-- Shops Directory Table -->
<div class="card" style="margin-bottom:18px;">
    <h3 style="margin-bottom:12px;">All Registered Shops &amp; Khata</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Shop Name</th>
                    <th>Owner &amp; Phone</th>
                    <th>Area</th>
                    <th>Type</th>
                    <th>Crates Due</th>
                    <th>Balance Due</th>
                    <th>WhatsApp</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($shops as $sh):
                $waPhone = preg_replace('/[^0-9]/', '', $sh['phone']);
                if (str_starts_with($waPhone, '0')) {
                    $waPhone = '92' . substr($waPhone, 1);
                }
                $waMsg = urlencode("Assalam-o-Alaikum {$sh['name']}, aap ka baqaya balance {$cur} " . number_format((float)$sh['balance_due'], 0) . " aur {$sh['crates_due']} jaali due hai. Shukriya!");
            ?>
                <tr>
                    <td><strong><?= h($sh['name']) ?></strong></td>
                    <td><?= h($sh['owner_name']) ?><br><small style="color:var(--muted);"><?= h($sh['phone']) ?></small></td>
                    <td><?= h($sh['area']) ?></td>
                    <td><span class="badge badge-info"><?= h($sh['shop_type']) ?></span></td>
                    <td><?= (int)$sh['crates_due'] ?> jaali</td>
                    <td style="font-weight:700; color:<?= (float)$sh['balance_due'] > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
                        <?= formatMoney((float)$sh['balance_due'], $cur) ?>
                    </td>
                    <td>
                        <?php if ($waPhone): ?>
                            <a href="https://wa.me/<?= h($waPhone) ?>?text=<?= $waMsg ?>" target="_blank" class="btn btn-outline btn-sm">WhatsApp</a>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Recent Recoveries -->
<div class="card">
    <h3 style="margin-bottom:12px;">Recent Khata Recoveries</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Shop</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentPayments as $p): ?>
                <tr>
                    <td><?= h($p['payment_date']) ?></td>
                    <td><strong><?= h($p['shop_name']) ?></strong></td>
                    <td style="color:var(--success); font-weight:700;"><?= formatMoney((float)$p['amount'], $cur) ?></td>
                    <td><?= h($p['payment_method']) ?></td>
                    <td><?= h($p['notes']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    linkMethodToAccount('pay_pm', 'pay_acc');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
