<?php
$pageTitle = 'Accounts & Wallets / اکاؤنٹس مینجمنٹ';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_account') {
        $name = trim($_POST['name'] ?? '');
        $type = in_array($_POST['account_type'] ?? '', ['Cash', 'JazzCash', 'EasyPaisa', 'Bank'], true) ? $_POST['account_type'] : 'Cash';
        $num = trim($_POST['account_number'] ?? '');
        $opening = (float)($_POST['opening_balance'] ?? 0);
        $isDefault = isset($_POST['is_default']) ? 1 : 0;

        if ($name !== '') {
            $pdo->beginTransaction();
            if ($isDefault) {
                $pdo->prepare("UPDATE accounts SET is_default = 0 WHERE account_type = ?")->execute([$type]);
            }
            $pdo->prepare("INSERT INTO accounts (name, account_type, account_number, opening_balance, current_balance, is_default, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)")
                ->execute([$name, $type, $num, $opening, $opening, $isDefault]);
            $newId = (int)$pdo->lastInsertId();
            if ($opening != 0.0) {
                $pdo->prepare("INSERT INTO account_transactions (account_id, txn_type, amount, reference_type, reference_id, description, txn_date) VALUES (?, ?, ?, 'opening', NULL, 'Opening Balance', CURDATE())")
                    ->execute([$newId, $opening > 0 ? 'IN' : 'OUT', abs($opening)]);
            }
            $pdo->commit();
            flash('main', "Account '$name' added successfully!");
        }
    } elseif ($action === 'transfer') {
        $fromId = (int)($_POST['from_account_id'] ?? 0);
        $toId = (int)($_POST['to_account_id'] ?? 0);
        $amt = max(0, (float)($_POST['amount'] ?? 0));
        $date = $_POST['txn_date'] ?: date('Y-m-d');
        $note = trim($_POST['note'] ?? 'Account Transfer');

        if ($fromId && $toId && $fromId !== $toId && $amt > 0) {
            $stFrom = $pdo->prepare("SELECT name FROM accounts WHERE id = ?");
            $stFrom->execute([$fromId]);
            $fromName = $stFrom->fetchColumn() ?: 'Account';

            $stTo = $pdo->prepare("SELECT name FROM accounts WHERE id = ?");
            $stTo->execute([$toId]);
            $toName = $stTo->fetchColumn() ?: 'Account';

            $pdo->beginTransaction();
            recordAccountTransaction($pdo, $fromId, 'OUT', $amt, 'transfer', $toId, "Transfer to $toName" . ($note ? " ($note)" : ''), $date);
            recordAccountTransaction($pdo, $toId, 'IN', $amt, 'transfer', $fromId, "Transfer from $fromName" . ($note ? " ($note)" : ''), $date);
            $pdo->commit();
            flash('main', "Transferred " . formatMoney($amt, $cur) . " from $fromName to $toName.");
        } else {
            flash('main', 'Select two different accounts and a valid amount.', 'danger');
        }
    } elseif ($action === 'manual_adjust') {
        $accId = (int)($_POST['account_id'] ?? 0);
        $txnType = ($_POST['txn_type'] ?? 'IN') === 'OUT' ? 'OUT' : 'IN';
        $amt = max(0, (float)($_POST['amount'] ?? 0));
        $date = $_POST['txn_date'] ?: date('Y-m-d');
        $desc = trim($_POST['description'] ?? ($txnType === 'IN' ? 'Cash Deposit / Capital In' : 'Owner Drawing / Withdrawal'));

        if ($accId > 0 && $amt > 0) {
            recordAccountTransaction($pdo, $accId, $txnType, $amt, 'manual', null, $desc, $date);
            flash('main', "Account entry recorded: $txnType " . formatMoney($amt, $cur));
        }
    } elseif ($action === 'set_default') {
        $accId = (int)($_POST['account_id'] ?? 0);
        $st = $pdo->prepare("SELECT account_type FROM accounts WHERE id = ?");
        $st->execute([$accId]);
        $type = $st->fetchColumn();
        if ($type) {
            $pdo->prepare("UPDATE accounts SET is_default = 0 WHERE account_type = ?")->execute([$type]);
            $pdo->prepare("UPDATE accounts SET is_default = 1 WHERE id = ?")->execute([$accId]);
            flash('main', 'Default account updated.');
        }
    }

    header('Location: accounts.php');
    exit;
}

$accounts = getActiveAccounts($pdo);
$totalLiquidity = array_sum(array_map(fn($a) => (float)$a['current_balance'], $accounts));

$filterAccId = (int)($_GET['account_id'] ?? 0);
$filterDate = $_GET['date'] ?? '';
$filterType = $_GET['txn_type'] ?? '';

$where = [];
$params = [];
if ($filterAccId > 0) {
    $where[] = "t.account_id = ?";
    $params[] = $filterAccId;
}
if ($filterDate !== '') {
    $where[] = "t.txn_date = ?";
    $params[] = $filterDate;
}
if (in_array($filterType, ['IN', 'OUT'], true)) {
    $where[] = "t.txn_type = ?";
    $params[] = $filterType;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmtTxns = $pdo->prepare("
    SELECT t.*, a.name AS account_name, a.account_type
    FROM account_transactions t
    JOIN accounts a ON a.id = t.account_id
    $sqlWhere
    ORDER BY t.id DESC
    LIMIT 80
");
$stmtTxns->execute($params);
$txns = $stmtTxns->fetchAll();

$typeIcons = ['Cash' => '💵', 'JazzCash' => '📱', 'EasyPaisa' => '📲', 'Bank' => '🏦'];
?>

<!-- Total Liquidity & Account Cards -->
<div class="card" style="margin-bottom:18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <div>
        <div style="font-size:12px; color:var(--muted); text-transform:uppercase; font-weight:700;">Total Cash &amp; Bank Balance (کل موجودہ رقم)</div>
        <div style="font-size:26px; font-weight:800; color:var(--success);"><?= formatMoney($totalLiquidity, $cur) ?></div>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="ledgers.php" class="btn btn-outline btn-sm">📒 Party Ledgers</a>
        <a href="reports.php" class="btn btn-outline btn-sm">📈 Daily Reports</a>
    </div>
</div>

<div class="grid-4" style="margin-bottom:18px;">
    <?php foreach ($accounts as $acc): ?>
    <div class="kpi-card">
        <div style="flex:1;">
            <div class="kpi-label"><?= h($acc['name']) ?></div>
            <div class="kpi-value" style="color:<?= (float)$acc['current_balance'] >= 0 ? 'var(--text)' : 'var(--danger)' ?>;">
                <?= formatMoney((float)$acc['current_balance'], $cur) ?>
            </div>
            <div class="kpi-sub">
                <?= h($acc['account_type']) ?><?= !empty($acc['account_number']) ? ' • ' . h($acc['account_number']) : '' ?>
                <?php if ($acc['is_default']): ?>
                    <span class="badge badge-info">Default</span>
                <?php else: ?>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="set_default">
                        <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>">
                        <button type="submit" style="background:none; border:none; color:var(--primary); cursor:pointer; font-size:11px; text-decoration:underline;">Set Default</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <div class="kpi-icon"><?= $typeIcons[$acc['account_type']] ?? '💰' ?></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="grid-3" style="margin-bottom:18px; align-items:start;">
    <!-- Transfer Between Accounts -->
    <div class="card">
        <h3 style="margin-bottom:12px;">🔄 Transfer Between Accounts</h3>
        <form method="POST">
            <input type="hidden" name="action" value="transfer">
            <div class="form-group">
                <label>From Account (کس سے)</label>
                <select name="from_account_id" class="form-control" required>
                    <?php foreach ($accounts as $a): ?>
                        <option value="<?= (int)$a['id'] ?>"><?= h($a['name']) ?> (<?= formatMoney((float)$a['current_balance'], $cur) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>To Account (کس میں)</label>
                <select name="to_account_id" class="form-control" required>
                    <?php foreach ($accounts as $idx => $a): ?>
                        <option value="<?= (int)$a['id'] ?>" <?= $idx === 1 ? 'selected' : '' ?>><?= h($a['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Amount (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required min="1">
                </div>
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="txn_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Note</label>
                <input type="text" name="note" class="form-control" placeholder="e.g. Cash deposited to Bank">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Transfer Money</button>
        </form>
    </div>

    <!-- Deposit / Withdrawal -->
    <div class="card">
        <h3 style="margin-bottom:12px;">💵 Deposit / Owner Drawing</h3>
        <form method="POST">
            <input type="hidden" name="action" value="manual_adjust">
            <div class="form-group">
                <label>Account</label>
                <select name="account_id" class="form-control" required>
                    <?php foreach ($accounts as $a): ?>
                        <option value="<?= (int)$a['id'] ?>"><?= h($a['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Type</label>
                    <select name="txn_type" class="form-control">
                        <option value="IN">Deposit / Capital In (+)</option>
                        <option value="OUT">Withdrawal / Drawing (-)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Amount (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required min="1">
                </div>
            </div>
            <div class="form-group">
                <label>Date</label>
                <input type="date" name="txn_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label>Description</label>
                <input type="text" name="description" class="form-control" placeholder="e.g. Owner cash added / personal draw">
            </div>
            <button type="submit" class="btn btn-outline" style="width:100%;">Record Entry</button>
        </form>
    </div>

    <!-- Add New Account -->
    <div class="card">
        <h3 style="margin-bottom:12px;">➕ Add New Account / Wallet</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_account">
            <div class="form-group">
                <label>Account Name</label>
                <input type="text" name="name" class="form-control" required placeholder="e.g. HBL Business / JazzCash 2">
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Type</label>
                    <select name="account_type" class="form-control" required>
                        <option value="Cash">Cash</option>
                        <option value="JazzCash">JazzCash</option>
                        <option value="EasyPaisa">EasyPaisa</option>
                        <option value="Bank">Bank</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Opening Balance</label>
                    <input type="number" step="0.01" name="opening_balance" class="form-control" value="0">
                </div>
            </div>
            <div class="form-group">
                <label>Account / Mobile Number</label>
                <input type="text" name="account_number" class="form-control" placeholder="Optional">
            </div>
            <div class="form-group" style="display:flex; align-items:center; gap:8px;">
                <input type="checkbox" name="is_default" id="is_default">
                <label for="is_default" style="margin:0;">Set as default for this type</label>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Create Account</button>
        </form>
    </div>
</div>

<!-- Filterable Transactions Ledger -->
<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <h3>Account Transactions Ledger (اکاؤنٹ ٹرانزیکشنز)</h3>
        <form method="GET" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <select name="account_id" class="form-control" style="width:auto;">
                <option value="0">All Accounts</option>
                <?php foreach ($accounts as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= $filterAccId === (int)$a['id'] ? 'selected' : '' ?>><?= h($a['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="txn_type" class="form-control" style="width:auto;">
                <option value="">All Types</option>
                <option value="IN" <?= $filterType === 'IN' ? 'selected' : '' ?>>IN (+)</option>
                <option value="OUT" <?= $filterType === 'OUT' ? 'selected' : '' ?>>OUT (-)</option>
            </select>
            <input type="date" name="date" class="form-control" value="<?= h($filterDate) ?>" style="width:auto;">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="accounts.php" class="btn btn-outline btn-sm">Reset</a>
        </form>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Type</th>
                    <th>Reference</th>
                    <th>Description</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($txns)): ?>
                <tr><td colspan="6" style="text-align:center; color:var(--muted);">No transactions match this filter.</td></tr>
            <?php endif; ?>
            <?php foreach ($txns as $t): ?>
                <tr>
                    <td><?= h($t['txn_date']) ?></td>
                    <td><strong><?= h($t['account_name']) ?></strong><br><small style="color:var(--muted);"><?= h($t['account_type']) ?></small></td>
                    <td><span class="badge <?= $t['txn_type'] === 'IN' ? 'badge-success' : 'badge-danger' ?>"><?= h($t['txn_type']) ?></span></td>
                    <td><small style="color:var(--muted);"><?= h($t['reference_type']) ?></small></td>
                    <td><?= h($t['description']) ?></td>
                    <td style="font-weight:700; color:<?= $t['txn_type'] === 'IN' ? 'var(--success)' : 'var(--danger)' ?>;">
                        <?= $t['txn_type'] === 'IN' ? '+' : '-' ?> <?= formatMoney((float)$t['amount'], $cur) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
