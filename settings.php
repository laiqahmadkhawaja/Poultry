<?php
$pageTitle = 'Settings & Daily Rates / ترتیبات';
require_once __DIR__ . '/includes/header.php';

if (!isAdmin()) {
    echo '<div class="alert alert-danger">Only Admin/Owner can access settings.</div>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bname = trim($_POST['business_name'] ?? 'Al-Madina Poultry & Supply');
    $tagline = trim($_POST['tagline'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $liveRate = (float)($_POST['live_rate'] ?? 385);
    $dressedRate = (float)($_POST['dressed_rate'] ?? 610);
    $kachraRate = (float)($_POST['kachra_rate'] ?? 45);
    $footer = trim($_POST['receipt_footer'] ?? '');

    $pdo->prepare("UPDATE settings SET business_name=?, tagline=?, phone=?, address=?, live_rate=?, dressed_rate=?, kachra_rate=?, receipt_footer=? WHERE id = ?")
        ->execute([$bname, $tagline, $phone, $address, $liveRate, $dressedRate, $kachraRate, $footer, $settings['id']]);
    flash('main', 'Settings & Daily Mandi Rates updated!');
    header('Location: settings.php');
    exit;
}
?>

<div class="card" style="max-width:680px;">
    <h3 style="margin-bottom:14px;">Business Info &amp; Daily Mandi Rates</h3>
    <form method="POST">
        <div class="grid-2">
            <div class="form-group">
                <label>Business Name</label>
                <input type="text" name="business_name" class="form-control" value="<?= h($settings['business_name']) ?>" required>
            </div>
            <div class="form-group">
                <label>Phone</label>
                <input type="text" name="phone" class="form-control" value="<?= h($settings['phone']) ?>">
            </div>
        </div>
        <div class="form-group">
            <label>Tagline</label>
            <input type="text" name="tagline" class="form-control" value="<?= h($settings['tagline']) ?>">
        </div>
        <div class="form-group">
            <label>Address / Mandi</label>
            <input type="text" name="address" class="form-control" value="<?= h($settings['address']) ?>">
        </div>
        <div class="grid-3">
            <div class="form-group">
                <label>Live Chicken Rate (Rs/kg)</label>
                <input type="number" step="0.01" name="live_rate" class="form-control" value="<?= (float)$settings['live_rate'] ?>" required>
            </div>
            <div class="form-group">
                <label>Dressed / Safai Rate (Rs/kg)</label>
                <input type="number" step="0.01" name="dressed_rate" class="form-control" value="<?= (float)$settings['dressed_rate'] ?>" required>
            </div>
            <div class="form-group">
                <label>Kachra Rate (Rs/kg)</label>
                <input type="number" step="0.01" name="kachra_rate" class="form-control" value="<?= (float)$settings['kachra_rate'] ?>" required>
            </div>
        </div>
        <div class="form-group">
            <label>Receipt Footer</label>
            <input type="text" name="receipt_footer" class="form-control" value="<?= h($settings['receipt_footer']) ?>">
        </div>
        <button type="submit" class="btn btn-primary">Save Settings &amp; Rates</button>
    </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
