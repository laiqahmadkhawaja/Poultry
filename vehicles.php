<?php
$pageTitle = 'Gaadi Supply / گاڑی سپلائی';
require_once __DIR__ . '/includes/header.php';

$cur = $settings['currency'];
$vehicles = $pdo->query("SELECT * FROM vehicles WHERE is_active = 1 ORDER BY vehicle_no ASC")->fetchAll();
$shops = $pdo->query("SELECT * FROM shops WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_vehicle') {
        $vno = strtoupper(trim($_POST['vehicle_no'] ?? ''));
        $driver = trim($_POST['driver_name'] ?? '');
        $phone = trim($_POST['driver_phone'] ?? '');
        $vtype = trim($_POST['vehicle_type'] ?? 'Suzuki Pickup');
        $cap = max(1, (int)($_POST['capacity_crates'] ?? 40));
        if ($vno && $driver) {
            $pdo->prepare("INSERT INTO vehicles (vehicle_no, driver_name, driver_phone, vehicle_type, capacity_crates) VALUES (?, ?, ?, ?, ?)")
                ->execute([$vno, $driver, $phone, $vtype, $cap]);
            flash('main', "Vehicle $vno ($driver) added.");
        }
        header('Location: vehicles.php');
        exit;
    } elseif ($action === 'create_trip') {
        $vId = (int)($_POST['vehicle_id'] ?? 0);
        $date = $_POST['trip_date'] ?: date('Y-m-d');
        $route = trim($_POST['route_name'] ?? '');
        $crates = max(0, (int)($_POST['crates_loaded'] ?? 0));
        $wt = max(0, (float)($_POST['loaded_weight'] ?? 0));
        $fuel = max(0, (float)($_POST['fuel_expense'] ?? 0));
        $bhatta = max(0, (float)($_POST['driver_bhatta'] ?? 0));
        $tripNo = 'TRP-' . date('ymd') . '-' . rand(100, 999);

        if ($vId && $route && $wt > 0) {
            $pdo->prepare("INSERT INTO vehicle_trips (trip_no, vehicle_id, trip_date, route_name, crates_loaded, loaded_weight, fuel_expense, driver_bhatta, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'On Route')")
                ->execute([$tripNo, $vId, $date, $route, $crates, $wt, $fuel, $bhatta]);
            flash('main', "Gaadi Trip $tripNo dispatched on route '$route'.");
        }
        header('Location: vehicles.php');
        exit;
    } elseif ($action === 'add_stop') {
        $tripId = (int)($_POST['trip_id'] ?? 0);
        $shopId = !empty($_POST['shop_id']) ? (int)$_POST['shop_id'] : null;
        $cDeliv = max(0, (int)($_POST['crates_delivered'] ?? 0));
        $cRet = max(0, (int)($_POST['crates_returned'] ?? 0));
        $wt = max(0, (float)($_POST['weight_kg'] ?? 0));
        $rate = max(0, (float)($_POST['rate_per_kg'] ?? 0));
        $total = round($wt * $rate, 2);
        $cash = min($total, max(0, (float)($_POST['cash_received'] ?? 0)));
        $credit = max(0, $total - $cash);

        $stopName = trim($_POST['stop_name'] ?? '');
        if ($shopId) {
            $st = $pdo->prepare("SELECT name FROM shops WHERE id = ?");
            $st->execute([$shopId]);
            $stopName = $st->fetchColumn() ?: $stopName;
        }

        if ($tripId && $wt > 0 && $rate > 0) {
            $pdo->prepare("INSERT INTO vehicle_trip_stops (trip_id, shop_id, stop_name, crates_delivered, crates_returned, weight_kg, rate_per_kg, total_amount, cash_received, credit_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$tripId, $shopId, $stopName ?: 'Route Stop', $cDeliv, $cRet, $wt, $rate, $total, $cash, $credit]);

            $pdo->prepare("UPDATE vehicle_trips SET delivered_weight = delivered_weight + ?, crates_returned = crates_returned + ?, total_sales = total_sales + ?, cash_collected = cash_collected + ?, credit_sales = credit_sales + ? WHERE id = ?")
                ->execute([$wt, $cRet, $total, $cash, $credit, $tripId]);

            if ($shopId) {
                $pdo->prepare("UPDATE shops SET balance_due = balance_due + ?, crates_due = GREATEST(0, crates_due + ?) WHERE id = ?")
                    ->execute([$credit, $cDeliv - $cRet, $shopId]);
            }
            if ($cash > 0) {
                $cashAcc = resolveAccountId($pdo, 'Cash');
                recordAccountTransaction($pdo, $cashAcc, 'IN', $cash, 'vehicle_stop', $tripId, "Gaadi Drop: $stopName");
            }
            flash('main', "Stop delivery logged: $stopName (" . formatKg($wt) . ").");
        }
        header('Location: vehicles.php');
        exit;
    } elseif ($action === 'complete_trip') {
        $tripId = (int)($_POST['trip_id'] ?? 0);
        $retWt = max(0, (float)($_POST['returned_weight'] ?? 0));
        $otherExp = max(0, (float)($_POST['other_expense'] ?? 0));
        $trip = $pdo->prepare("SELECT * FROM vehicle_trips WHERE id = ?");
        $trip->execute([$tripId]);
        $t = $trip->fetch();
        if ($t) {
            $shrink = max(0, (float)$t['loaded_weight'] - (float)$t['delivered_weight'] - $retWt);
            // Estimated margin ~ Rs. 20/kg on delivered minus trip expenses
            $grossMargin = (float)$t['delivered_weight'] * 22.0;
            $totalExp = (float)$t['fuel_expense'] + (float)$t['driver_bhatta'] + $otherExp;
            $netProfit = $grossMargin - $totalExp;

            $pdo->prepare("UPDATE vehicle_trips SET returned_weight = ?, shrinkage_weight = ?, other_expense = ?, net_profit = ?, status = 'Completed' WHERE id = ?")
                ->execute([$retWt, $shrink, $otherExp, $netProfit, $tripId]);
            flash('main', "Trip {$t['trip_no']} completed! Shrinkage: " . formatKg($shrink));
        }
        header('Location: vehicles.php');
        exit;
    }
}

$trips = $pdo->query("
    SELECT vt.*, v.vehicle_no, v.driver_name
    FROM vehicle_trips vt
    JOIN vehicles v ON v.id = vt.vehicle_id
    ORDER BY vt.id DESC
    LIMIT 15
")->fetchAll();
?>

<div class="grid-2" style="margin-bottom:18px; align-items:start;">
    <!-- Dispatch New Gaadi Trip -->
    <div class="card">
        <h3 style="margin-bottom:12px;">Dispatch Gaadi Trip / گاڑی روانگی</h3>
        <form method="POST">
            <input type="hidden" name="action" value="create_trip">
            <div class="grid-2">
                <div class="form-group">
                    <label>Vehicle / Gaadi</label>
                    <select name="vehicle_id" class="form-control" required>
                        <?php foreach ($vehicles as $v): ?>
                            <option value="<?= (int)$v['id'] ?>"><?= h($v['vehicle_no']) ?> — <?= h($v['driver_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Trip Date</label>
                    <input type="date" name="trip_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>
            <div class="form-group">
                <label>Route Name / روٹ</label>
                <input type="text" name="route_name" class="form-control" required placeholder="e.g. Johar Town -> Model Town -> Ichhra">
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Crates Loaded (جالی)</label>
                    <input type="number" name="crates_loaded" class="form-control" value="30" required>
                </div>
                <div class="form-group">
                    <label>Total Loaded Weight (kg)</label>
                    <input type="number" step="0.1" name="loaded_weight" class="form-control" placeholder="700" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Fuel / Diesel (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="fuel_expense" class="form-control" value="0">
                </div>
                <div class="form-group">
                    <label>Driver Bhatta (<?= h($cur) ?>)</label>
                    <input type="number" step="0.01" name="driver_bhatta" class="form-control" value="0">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Dispatch Gaadi</button>
        </form>
    </div>

    <!-- Log Shop Drop-off on Active Trip -->
    <div class="card">
        <h3 style="margin-bottom:12px;">Add Shop Delivery Stop / دکان اترائی</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_stop">
            <div class="grid-2">
                <div class="form-group">
                    <label>Select Active Trip</label>
                    <select name="trip_id" class="form-control" required>
                        <?php foreach ($trips as $t): if ($t['status'] !== 'On Route') continue; ?>
                            <option value="<?= (int)$t['id'] ?>"><?= h($t['trip_no']) ?> (<?= h($t['vehicle_no']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Shop</label>
                    <select name="shop_id" class="form-control">
                        <option value="">-- Custom Stop --</option>
                        <?php foreach ($shops as $sh): ?>
                            <option value="<?= (int)$sh['id'] ?>"><?= h($sh['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Weight (kg)</label>
                    <input type="number" step="0.1" name="weight_kg" class="form-control" required placeholder="120">
                </div>
                <div class="form-group">
                    <label>Rate (<?= h($cur) ?>/kg)</label>
                    <input type="number" step="0.01" name="rate_per_kg" class="form-control" value="<?= (float)$settings['live_rate'] ?>" required>
                </div>
                <div class="form-group">
                    <label>Cash Received</label>
                    <input type="number" step="0.01" name="cash_received" class="form-control" value="0">
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Crates Delivered</label>
                    <input type="number" name="crates_delivered" class="form-control" value="0">
                </div>
                <div class="form-group">
                    <label>Empty Crates Returned</label>
                    <input type="number" name="crates_returned" class="form-control" value="0">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Record Shop Drop-off</button>
        </form>
    </div>
</div>

<!-- Trips Table -->
<div class="card" style="margin-bottom:18px;">
    <h3 style="margin-bottom:12px;">Gaadi Trips &amp; Route Reconciliation</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Trip #</th>
                    <th>Vehicle / Driver</th>
                    <th>Route</th>
                    <th>Loaded / Deliv.</th>
                    <th>Shrinkage</th>
                    <th>Sales / Cash</th>
                    <th>Expenses</th>
                    <th>Status / Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($trips as $t): ?>
                <tr>
                    <td><strong><?= h($t['trip_no']) ?></strong><br><small style="color:var(--muted);"><?= h($t['trip_date']) ?></small></td>
                    <td><?= h($t['vehicle_no']) ?><br><small style="color:var(--muted);"><?= h($t['driver_name']) ?></small></td>
                    <td><?= h($t['route_name']) ?></td>
                    <td><?= formatKg((float)$t['loaded_weight']) ?> / <?= formatKg((float)$t['delivered_weight']) ?></td>
                    <td style="color:var(--danger);"><?= formatKg((float)$t['shrinkage_weight']) ?></td>
                    <td><?= formatMoney((float)$t['total_sales'], $cur) ?><br><small style="color:var(--success);">Cash: <?= formatMoney((float)$t['cash_collected'], $cur) ?></small></td>
                    <td><?= formatMoney((float)$t['fuel_expense'] + (float)$t['driver_bhatta'] + (float)$t['other_expense'], $cur) ?></td>
                    <td>
                        <?php if ($t['status'] === 'On Route'): ?>
                            <form method="POST" style="display:flex; gap:4px; align-items:center;">
                                <input type="hidden" name="action" value="complete_trip">
                                <input type="hidden" name="trip_id" value="<?= (int)$t['id'] ?>">
                                <input type="number" step="0.1" name="returned_weight" class="form-control" style="width:75px; padding:4px 6px;" placeholder="Ret kg" title="Returned weight (kg)">
                                <button type="submit" class="btn btn-primary btn-sm">Close</button>
                            </form>
                        <?php else: ?>
                            <span class="badge badge-success">Completed</span><br>
                            <small>Profit: <?= formatMoney((float)$t['net_profit'], $cur) ?></small>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Fleet Vehicles List + Add Vehicle -->
<div class="grid-2">
    <div class="card">
        <h3 style="margin-bottom:12px;">Registered Fleet / گاڑیاں</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Vehicle #</th>
                        <th>Driver</th>
                        <th>Type</th>
                        <th>Capacity</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($vehicles as $v): ?>
                    <tr>
                        <td><strong><?= h($v['vehicle_no']) ?></strong></td>
                        <td><?= h($v['driver_name']) ?><br><small style="color:var(--muted);"><?= h($v['driver_phone']) ?></small></td>
                        <td><?= h($v['vehicle_type']) ?></td>
                        <td><?= (int)$v['capacity_crates'] ?> crates</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h3 style="margin-bottom:12px;">Add New Vehicle / نئی گاڑی</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_vehicle">
            <div class="grid-2">
                <div class="form-group">
                    <label>Vehicle Number</label>
                    <input type="text" name="vehicle_no" class="form-control" required placeholder="e.g. LEB-4422">
                </div>
                <div class="form-group">
                    <label>Vehicle Type</label>
                    <input type="text" name="vehicle_type" class="form-control" value="Suzuki Pickup">
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Driver Name</label>
                    <input type="text" name="driver_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Driver Phone</label>
                    <input type="text" name="driver_phone" class="form-control">
                </div>
                <div class="form-group">
                    <label>Capacity (Crates)</label>
                    <input type="number" name="capacity_crates" class="form-control" value="40">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Add Vehicle</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
