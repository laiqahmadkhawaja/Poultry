<?php
$pageTitle = 'Kachra & Offal Supply / کچرا سپلائی';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$parties = $pdo->query("SELECT * FROM kachra_parties WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$shops = $pdo->query("SELECT * FROM shops WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$accounts = getActiveAccounts($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_party') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $ptype = $_POST['party_type'] ?? 'Rendering Buyer';
        if ($name !== '') {
            $pdo->prepare("INSERT INTO kachra_parties (name, phone, party_type) VALUES (?, ?, ?)")
                ->execute([$name, $phone, $ptype]);
            flash('main', "Kachra Party '$name' added.");
        }
        header('Location: kachra.php');
        exit;
    } elseif ($action === 'add_log') {
        $logDate = $_POST['log_date'] ?: date('Y-m-d');
        $logType = $_POST['log_type'] ?? 'Collection';
        $partyId = !empty($_POST['party_id']) ? (int)$_POST['party_id'] : null;
        $shopId = !empty($_POST['shop_id']) ? (int)$_POST['shop_id'] : null;
        $cat = $_POST['waste_category'] ?? 'Mixed Kachra';
        $unit = $_POST['unit_type'] ?? 'Kg';
        $qty = max(0, (float)($_POST['quantity'] ?? 0));
        $wt = max(0, (float)($_POST['weight_kg'] ?? 0));
        $rate = max(0, (float)($_POST['rate'] ?? 0));
        $total = round($wt * $rate, 2);
        $paid = min($total, max(0, (float)($_POST['paid_amount'] ?? 0)));
        $pm = $_POST['payment_method'] ?? 'Cash';
        $accId = ($paid > 0) ? resolveAccountId($pdo, $pm) : null;
        $vno = trim($_POST['vehicle_no'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($wt > 0) {
            $pdo->prepare("INSERT INTO kachra_logs (log_date, log_type, party_id, shop_id, waste_category, unit_type, quantity, weight_kg, rate, total_amount, paid_amount, vehicle_no, account_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$logDate, $logType, $partyId, $shopId, $cat, $unit, $qty, $wt, $rate, $total, $paid, $vno, $accId, $notes]);
            $logId = (int)$pdo->lastInsertId();

            if ($paid > 0 && $accId) {
                $txnType = ($logType === 'Supply') ? 'IN' : 'OUT';
                recordAccountTransaction($pdo, $accId, $txnType, $paid, 'kachra_log', $logId, "Kachra $logType ($cat)", $logDate);
            }

            if ($partyId) {
                $due = $total - $paid;
                $pdo->prepare("UPDATE kachra_parties SET balance_due = balance_due + ? WHERE id = ?")->execute([$due, $partyId]);
            }

            flash('main', "Kachra $logType recorded (" . formatKg($wt) . " — " . formatMoney($total, $cur) . ").");
        }
        header('Location: kachra.php');
        exit;
    }
}

$colTotal = (float)$pdo->query("SELECT COALESCE(SUM(weight_kg),0) FROM kachra_logs WHERE log_type = 'Collection'")->fetchColumn();
$supTotal = (float)$pdo->query("SELECT COALESCE(SUM(weight_kg),0) FROM kachra_logs WHERE log_type = 'Supply'")->fetchColumn();
$supRev = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM kachra_logs WHERE log_type = 'Supply'")->fetchColumn();
$colCost = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM kachra_logs WHERE log_type = 'Collection'")->fetchColumn();

$logs = $pdo->query("
    SELECT kl.*, kp.name AS party_name, sh.name AS shop_name
    FROM kachra_logs kl
    LEFT JOIN kachra_parties kp ON kp.id = kl.party_id
    LEFT JOIN shops sh ON sh.id = kl.shop_id
    ORDER BY kl.id DESC
    LIMIT 25
")->fetchAll();
?>

<div class="grid-4" style="margin-bottom:18px;">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Collected / جمع شدہ</div>
            <div class="kpi-value"><?= formatKg($colTotal) ?></div>
            <div class="kpi-sub">Cost: <?= formatMoney($colCost, $cur) ?></div>
        </div>
        <div class="kpi-icon">🗑️</div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Supplied / سپلائی</div>
            <div class="kpi-value"><?= formatKg($supTotal) ?></div>
            <div class="kpi-sub">Sales: <?= formatMoney($supRev, $cur) ?></div>
        </div>
        <div class="kpi-icon">♻️</div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Kachra Stock / موجودہ</div>
            <div class="kpi-value"><?= formatKg(max(0, $colTotal - $supTotal)) ?></div>
            <div class="kpi-sub">Ready for rendering</div>
        </div>
        <div class="kpi-icon">🛢️</div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Gross Kachra Margin</div>
            <div class="kpi-value" style="color:var(--success);"><?= formatMoney($supRev - $colCost, $cur) ?></div>
            <div class="kpi-sub">Supply minus collection</div>
        </div>
        <div class="kpi-icon">💰</div>
    </div>
</div>

<div class="grid-2" style="margin-bottom:18px; align-items:start;">
    <!-- Record Kachra Collection / Supply -->
    <div class="card">
        <h3 style="margin-bottom:12px;">New Kachra Collection / Supply Entry</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_log">
            <div class="grid-3">
                <div class="form-group">
                    <label>Entry Type</label>
                    <select name="log_type" class="form-control">
                        <option value="Collection">Collection (دکان سے اٹھایا)</option>
                        <option value="Supply">Supply (پلانٹ / فیڈ مل کو دیا)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="log_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="form-group">
                    <label>Waste Category</label>
                    <select name="waste_category" class="form-control">
                        <option value="Offal/Antriyan">Offal / Antriyan</option>
                        <option value="Feathers/Par">Feathers / Par</option>
                        <option value="Heads & Feet">Heads &amp; Feet (Panjay)</option>
                        <option value="Condemned/Dead">Condemned / Dead</option>
                        <option value="Mixed Kachra">Mixed Kachra</option>
                    </select>
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label>Kachra Buyer / Contractor</label>
                    <select name="party_id" class="form-control">
                        <option value="">-- Optional --</option>
                        <?php foreach ($parties as $pt): ?>
                            <option value="<?= (int)$pt['id'] ?>"><?= h($pt['name']) ?> (<?= h($pt['party_type']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Source Shop (If Collection)</label>
                    <select name="shop_id" class="form-control">
                        <option value="">-- Optional --</option>
                        <?php foreach ($shops as $sh): ?>
                            <option value="<?= (int)$sh['id'] ?>"><?= h($sh['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-4">
                <div class="form-group">
                    <label>Unit</label>
                    <select name="unit_type" class="form-control">
                        <option value="Kg">Kg</option>
                        <option value="Drum">Drum</option>
                        <option value="Bag">Bag</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Qty (Drums/Bags)</label>
                    <input type="number" step="0.1" name="quantity" class="form-control" value="1">
                </div>
                <div class="form-group">
                    <label>Weight (kg)</label>
                    <input type="number" step="0.1" name="weight_kg" class="form-control" required placeholder="200">
                </div>
                <div class="form-group">
                    <label>Rate (<?= h($cur) ?>/kg)</label>
                    <input type="number" step="0.01" name="rate" class="form-control" value="<?= (float)$settings['kachra_rate'] ?>">
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label>Paid / Received (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="paid_amount" class="form-control" value="0">
                </div>
                <div class="form-group">
                    <label>Method</label>
                    <select name="payment_method" class="form-control">
                        <option value="Cash">Cash</option>
                        <option value="JazzCash">JazzCash</option>
                        <option value="EasyPaisa">EasyPaisa</option>
                        <option value="Bank">Bank</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Vehicle #</label>
                    <input type="text" name="vehicle_no" class="form-control" value="LHR-3310">
                </div>
            </div>

            <div class="form-group">
                <label>Notes</label>
                <input type="text" name="notes" class="form-control" placeholder="e.g. Morning pickup">
            </div>
            <button type="submit" class="btn btn-primary">Save Kachra Entry</button>
        </form>
    </div>

    <!-- Kachra Parties -->
    <div class="card">
        <h3 style="margin-bottom:12px;">Kachra Buyers &amp; Contractors</h3>
        <form method="POST" style="margin-bottom:14px; padding-bottom:14px; border-bottom:1px solid var(--border);">
            <input type="hidden" name="action" value="add_party">
            <div class="grid-3">
                <div class="form-group">
                    <label>Party Name</label>
                    <input type="text" name="name" class="form-control" required placeholder="Rendering / Feed Mill">
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone" class="form-control" placeholder="0300-...">
                </div>
                <div class="form-group">
                    <label>Type</label>
                    <select name="party_type" class="form-control">
                        <option value="Rendering Buyer">Rendering Buyer</option>
                        <option value="Fish Feed Buyer">Fish Feed Buyer</option>
                        <option value="Contractor">Contractor</option>
                        <option value="Shop Source">Shop Source</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-outline btn-sm">+ Add Party</button>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Party</th>
                        <th>Type</th>
                        <th>Drums</th>
                        <th>Balance Due</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($parties as $pt): ?>
                    <tr>
                        <td><strong><?= h($pt['name']) ?></strong><br><small style="color:var(--muted);"><?= h($pt['phone']) ?></small></td>
                        <td><span class="badge badge-info"><?= h($pt['party_type']) ?></span></td>
                        <td><?= (int)$pt['drums_held'] ?></td>
                        <td style="font-weight:700;"><?= formatMoney((float)$pt['balance_due'], $cur) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Kachra Logs Table -->
<div class="card">
    <h3 style="margin-bottom:12px;">Recent Kachra Collection &amp; Supply Logs</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Party / Shop</th>
                    <th>Category</th>
                    <th>Qty / Weight</th>
                    <th>Rate</th>
                    <th>Total</th>
                    <th>Vehicle</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td><?= h($l['log_date']) ?></td>
                    <td><span class="badge <?= $l['log_type'] === 'Supply' ? 'badge-success' : 'badge-warning' ?>"><?= h($l['log_type']) ?></span></td>
                    <td><?= h($l['party_name'] ?: $l['shop_name'] ?: '-') ?></td>
                    <td><?= h($l['waste_category']) ?></td>
                    <td><?= (float)$l['quantity'] ?> <?= h($l['unit_type']) ?> (<?= formatKg((float)$l['weight_kg']) ?>)</td>
                    <td><?= formatMoney((float)$l['rate'], $cur) ?></td>
                    <td><strong><?= formatMoney((float)$l['total_amount'], $cur) ?></strong></td>
                    <td><?= h($l['vehicle_no']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
