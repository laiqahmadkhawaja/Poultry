<?php
$pageTitle = 'Expenses & Cashbook / اخراجات';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$accounts = getActiveAccounts($pdo);
$vehicles = $pdo->query("SELECT id, vehicle_no FROM vehicles WHERE is_active = 1 ORDER BY vehicle_no ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date = $_POST['expense_date'] ?: date('Y-m-d');
    $cat = trim($_POST['category'] ?? 'General');
    $desc = trim($_POST['description'] ?? '');
    $amt = max(0, (float)($_POST['amount'] ?? 0));
    $pm = $_POST['payment_method'] ?? 'Cash';
    $accId = resolveAccountId($pdo, $pm, !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null);
    $vId = !empty($_POST['vehicle_id']) ? (int)$_POST['vehicle_id'] : null;

    if ($amt > 0) {
        $pdo->prepare("INSERT INTO expenses (expense_date, category, description, amount, payment_method, account_id, vehicle_id) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute([$date, $cat, $desc, $amt, $pm, $accId, $vId]);
        $eid = (int)$pdo->lastInsertId();
        recordAccountTransaction($pdo, $accId, 'OUT', $amt, 'expense', $eid, "$cat: $desc", $date);
        flash('main', "Expense recorded: " . formatMoney($amt, $cur));
    }
    header('Location: expenses.php');
    exit;
}

$expenses = $pdo->query("
    SELECT e.*, v.vehicle_no
    FROM expenses e
    LEFT JOIN vehicles v ON v.id = e.vehicle_id
    ORDER BY e.id DESC
    LIMIT 30
")->fetchAll();
?>

<div class="grid-2" style="align-items:start;">
    <div class="card">
        <h3 style="margin-bottom:12px;">Add Expense / نیا خرچہ</h3>
        <form method="POST">
            <div class="grid-2">
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category" class="form-control">
                        <option value="Diesel / Fuel">Diesel / Fuel</option>
                        <option value="Driver Bhatta">Driver Bhatta / Salary</option>
                        <option value="Mandi Parchi / Ice">Mandi Parchi / Ice</option>
                        <option value="Vehicle Maintenance">Vehicle Maintenance</option>
                        <option value="Shop Rent / Utility">Shop Rent / Electricity</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Amount (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Vehicle (Optional)</label>
                    <select name="vehicle_id" class="form-control">
                        <option value="">-- General / Shop --</option>
                        <?php foreach ($vehicles as $v): ?>
                            <option value="<?= (int)$v['id'] ?>"><?= h($v['vehicle_no']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Payment Method</label>
                    <select name="payment_method" id="exp_pm" class="form-control">
                        <option value="Cash">Cash</option>
                        <option value="JazzCash">JazzCash</option>
                        <option value="EasyPaisa">EasyPaisa</option>
                        <option value="Bank">Bank</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Pay From Account</label>
                    <select name="account_id" id="exp_acc" class="form-control">
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= (int)$acc['id'] ?>" data-type="<?= h($acc['account_type']) ?>" data-default="<?= (int)$acc['is_default'] ?>"><?= h($acc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Description</label>
                <input type="text" name="description" class="form-control" placeholder="Details...">
            </div>
            <button type="submit" class="btn btn-primary">Save Expense</button>
        </form>
    </div>

    <div class="card">
        <h3 style="margin-bottom:12px;">Recent Expenses</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Category</th>
                        <th>Details</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($expenses as $e): ?>
                    <tr>
                        <td><?= h($e['expense_date']) ?></td>
                        <td><strong><?= h($e['category']) ?></strong><?= $e['vehicle_no'] ? '<br><small>' . h($e['vehicle_no']) . '</small>' : '' ?></td>
                        <td><?= h($e['description']) ?></td>
                        <td style="color:var(--danger); font-weight:700;"><?= formatMoney((float)$e['amount'], $cur) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    linkMethodToAccount('exp_pm', 'exp_acc');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
