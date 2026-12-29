<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$pdo = getPDO();
$settings = getSettings($pdo);
$cur = $settings['currency'];
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT s.*, sh.name AS shop_name, sh.phone AS shop_phone, sh.balance_due AS shop_balance, sh.crates_due AS shop_crates
    FROM shop_sales s
    LEFT JOIN shops sh ON sh.id = s.shop_id
    WHERE s.id = ?
");
$stmt->execute([$id]);
$sale = $stmt->fetch();

if (!$sale) {
    die('Invoice not found.');
}

$partyName = $sale['shop_name'] ?: $sale['customer_name'];
$dueOnBill = max(0, (float)$sale['total_amount'] - (float)$sale['paid_amount']);
$waText = urlencode(
    "*{$settings['business_name']}*\n" .
    "Bill #: {$sale['invoice_no']}\n" .
    "Date: {$sale['sale_date']}\n" .
    "Shop: {$partyName}\n" .
    "Type: {$sale['sale_type']}\n" .
    "Gross: {$sale['gross_weight']} kg | Tare: {$sale['tare_weight']} kg\n" .
    "Net Weight: {$sale['net_weight']} kg @ {$cur} {$sale['rate_per_kg']}/kg\n" .
    "Total: {$cur} " . number_format((float)$sale['total_amount'], 0) . "\n" .
    "Paid: {$cur} " . number_format((float)$sale['paid_amount'], 0) . "\n" .
    "Bill Due: {$cur} " . number_format($dueOnBill, 0)
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slip <?= h($sale['invoice_no']) ?></title>
    <style>
        body { font-family: monospace; background: #F4F7F5; padding: 20px; }
        .slip { max-width: 340px; margin: 0 auto; background: #FFF; padding: 18px; border-radius: 10px; box-shadow: 0 4px 18px rgba(0,0,0,0.08); }
        .center { text-align: center; }
        .line { border-top: 1px dashed #999; margin: 10px 0; }
        .row { display: flex; justify-content: space-between; margin: 4px 0; font-size: 13px; }
        .actions { max-width: 340px; margin: 14px auto; display: flex; gap: 8px; }
        .btn { flex: 1; padding: 10px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; text-align: center; text-decoration: none; font-family: sans-serif; font-size: 13px; }
        .btn-print { background: #0F3D2E; color: #FFF; }
        .btn-wa { background: #15803D; color: #FFF; }
        .btn-back { background: #DCE6E0; color: #111; }
        @media print {
            body { background: #FFF; padding: 0; }
            .slip { box-shadow: none; }
            .actions, .flash-banner { display: none; }
        }
        .flash-banner {
            max-width: 340px;
            margin: 0 auto 12px;
            padding: 10px 14px;
            border-radius: 8px;
            background: #DCFCE7;
            color: #15803D;
            font-family: sans-serif;
            font-size: 13px;
            font-weight: 600;
            text-align: center;
        }
    </style>
</head>
<body>
<?php if ($fl = flash('main')): ?>
    <div class="flash-banner"><?= h($fl['msg']) ?></div>
<?php endif; ?>
<div class="slip">
    <div class="center">
        <h3 style="margin:0;"><?= h($settings['business_name']) ?></h3>
        <small><?= h($settings['address']) ?></small><br>
        <small><?= h($settings['phone']) ?></small>
    </div>
    <div class="line"></div>
    <div class="row"><span>Bill #:</span><strong><?= h($sale['invoice_no']) ?></strong></div>
    <div class="row"><span>Date:</span><span><?= h($sale['sale_date']) ?></span></div>
    <div class="row"><span>Party:</span><strong><?= h($partyName) ?></strong></div>
    <div class="row"><span>Type:</span><span><?= h($sale['sale_type']) ?></span></div>
    <div class="line"></div>
    <div class="row"><span>Gross Wt:</span><span><?= number_format((float)$sale['gross_weight'], 1) ?> kg</span></div>
    <div class="row"><span>Crate Tare:</span><span>- <?= number_format((float)$sale['tare_weight'], 1) ?> kg</span></div>
    <div class="row"><strong>Net Weight:</strong><strong><?= number_format((float)$sale['net_weight'], 1) ?> kg</strong></div>
    <div class="row"><span>Rate / kg:</span><span><?= formatMoney((float)$sale['rate_per_kg'], $cur) ?></span></div>
    <div class="row"><span>Crates Out/In:</span><span><?= (int)$sale['crates_out'] ?> / <?= (int)$sale['crates_in'] ?></span></div>
    <div class="line"></div>
    <div class="row" style="font-size:15px;"><strong>TOTAL:</strong><strong><?= formatMoney((float)$sale['total_amount'], $cur) ?></strong></div>
    <div class="row"><span>Paid (<?= h($sale['payment_method']) ?>):</span><span><?= formatMoney((float)$sale['paid_amount'], $cur) ?></span></div>
    <div class="row"><span>Bill Due:</span><strong><?= formatMoney($dueOnBill, $cur) ?></strong></div>
    <?php if ($sale['shop_id']): ?>
        <div class="line"></div>
        <div class="row"><span>Total Shop Baqaya:</span><strong><?= formatMoney((float)$sale['shop_balance'], $cur) ?></strong></div>
        <div class="row"><span>Total Crates Due:</span><span><?= (int)$sale['shop_crates'] ?> jaali</span></div>
    <?php endif; ?>
    <div class="line"></div>
    <div class="center"><small><?= h($settings['receipt_footer']) ?></small></div>
</div>

<div class="actions">
    <button onclick="window.print()" class="btn btn-print">🖨️ Print</button>
    <a href="https://wa.me/?text=<?= $waText ?>" target="_blank" class="btn btn-wa">WhatsApp</a>
    <a href="pos.php" class="btn btn-back">Back</a>
</div>
</body>
</html>
