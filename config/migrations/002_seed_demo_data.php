<?php
return function (PDO $pdo) {
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    // Users
    $stmtUser = $pdo->prepare("INSERT IGNORE INTO users (name, username, pin_hash, role) VALUES (?, ?, ?, ?)");
    $stmtUser->execute(['Owner (Malik)', 'admin', password_hash('1234', PASSWORD_DEFAULT), 'admin']);
    $stmtUser->execute(['Munshi / Cashier', 'cashier', password_hash('0000', PASSWORD_DEFAULT), 'cashier']);

    // Settings
    if ((int)$pdo->query("SELECT COUNT(*) FROM settings")->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO settings (business_name, tagline, phone, address, currency, receipt_footer, enable_udhaar, live_rate, dressed_rate, kachra_rate) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([
                'Al-Madina Poultry & Supply',
                'Poultry • Shops • Gaadi • Kachra Supply',
                '0300-4567890',
                'Tollinton Poultry Market, Lahore',
                'Rs.',
                'Shukriya! Al-Madina Poultry & Supply',
                1,
                385.00,
                610.00,
                45.00,
            ]);
    }

    // Accounts
    if ((int)$pdo->query("SELECT COUNT(*) FROM accounts")->fetchColumn() === 0) {
        $pdo->exec("INSERT INTO accounts (name, account_type, current_balance, is_default) VALUES
            ('Main Cash Drawer (Galla)', 'Cash', 145000.00, 1),
            ('JazzCash Business', 'JazzCash', 48500.00, 1),
            ('EasyPaisa Merchant', 'EasyPaisa', 32000.00, 1),
            ('Meezan Bank Current', 'Bank', 380000.00, 1)
        ");
    }

    // Farms / Suppliers
    if ((int)$pdo->query("SELECT COUNT(*) FROM farms_suppliers")->fetchColumn() === 0) {
        $pdo->exec("INSERT INTO farms_suppliers (name, phone, address, balance_due, crates_with_supplier) VALUES
            ('Chaudhary Broiler Farm', '0301-7788990', 'Raiwind Road, Lahore', 185000.00, 24),
            ('Sadiq Poultry Farms', '0321-4455661', 'Manga Mandi', 92000.00, 15),
            ('Al-Noor Hatchery & Farm', '0333-9988112', 'Sheikhupura Road', 0.00, 10)
        ");

        $pdo->prepare("INSERT INTO farm_purchases (supplier_id, purchase_date, vehicle_no, crates_count, gross_weight, crate_tare_weight, dead_weight, net_weight, rate_per_kg, total_amount, paid_amount, account_id, notes) VALUES
            (1, ?, 'LEA-9012', 45, 1180.00, 90.00, 8.00, 1082.00, 365.00, 394930.00, 250000.00, 1, 'Morning farm load'),
            (2, ?, 'LES-4821', 30, 790.00, 60.00, 4.00, 726.00, 362.00, 262812.00, 200000.00, 4, 'Evening batch')
        ")->execute([$today, $yesterday]);
    }

    // Shops
    if ((int)$pdo->query("SELECT COUNT(*) FROM shops")->fetchColumn() === 0) {
        $pdo->exec("INSERT INTO shops (name, owner_name, phone, area, shop_type, balance_due, crates_due) VALUES
            ('Bismillah Chicken Shop', 'Haji Akram', '0302-1122334', 'Johar Town', 'Retail', 24500.00, 8),
            ('Madina Meat Mart', 'Bilal Butt', '0322-5566778', 'Model Town', 'Wholesale', 48000.00, 14),
            ('Lahore Broiler Center', 'Ustad Tariq', '0345-8899001', 'Ichhra', 'Retail', 12000.00, 5),
            ('Karachi Biryani & Tikka', 'Salman Khan', '0312-3344556', 'Gulberg', 'Hotel', 18500.00, 0),
            ('Al-Rehman Fresh Chicken', 'Imran Malik', '0300-9900112', 'Township', 'Retail', 0.00, 3)
        ");

        $pdo->prepare("INSERT INTO shop_sales (invoice_no, shop_id, customer_name, sale_date, sale_type, crates_out, crates_in, gross_weight, tare_weight, net_weight, rate_per_kg, total_amount, paid_amount, payment_method, account_id, notes) VALUES
            ('INV-1001', 1, 'Bismillah Chicken Shop', ?, 'Live', 6, 4, 152.00, 12.00, 140.00, 385.00, 53900.00, 40000.00, 'Cash', 1, 'Morning delivery'),
            ('INV-1002', 2, 'Madina Meat Mart', ?, 'Live', 10, 8, 260.00, 20.00, 240.00, 382.00, 91680.00, 60000.00, 'JazzCash', 2, 'Wholesale rate'),
            ('INV-1003', 4, 'Karachi Biryani & Tikka', ?, 'Dressed', 0, 0, 65.00, 0.00, 65.00, 610.00, 39650.00, 39650.00, 'EasyPaisa', 3, 'Safai chicken'),
            ('INV-1004', 5, 'Al-Rehman Fresh Chicken', ?, 'Live', 4, 4, 102.00, 8.00, 94.00, 385.00, 36190.00, 36190.00, 'Cash', 1, 'Full cash')
        ")->execute([$today, $today, $today, $yesterday]);
    }

    // Vehicles & Trips
    if ((int)$pdo->query("SELECT COUNT(*) FROM vehicles")->fetchColumn() === 0) {
        $pdo->exec("INSERT INTO vehicles (vehicle_no, driver_name, driver_phone, vehicle_type, capacity_crates) VALUES
            ('LES-4821', 'Aslam Driver', '0305-2211334', 'Suzuki Pickup', 35),
            ('LEA-9012', 'Riaz Gujjar', '0308-6655443', 'Shehzore Loader', 65),
            ('LHR-3310', 'Waseem', '0315-7744112', 'Chiller Van (Kachra/Meat)', 45)
        ");

        $pdo->prepare("INSERT INTO vehicle_trips (trip_no, vehicle_id, trip_date, route_name, crates_loaded, loaded_weight, delivered_weight, returned_weight, shrinkage_weight, crates_returned, total_sales, cash_collected, credit_sales, fuel_expense, driver_bhatta, other_expense, net_profit, status, notes) VALUES
            ('TRP-501', 1, ?, 'Johar Town -> Township -> Model Town', 32, 740.00, 725.00, 10.00, 5.00, 30, 279125.00, 210000.00, 69125.00, 3200.00, 1200.00, 300.00, 11800.00, 'Completed', 'Morning route completed'),
            ('TRP-502', 2, ?, 'Ichhra -> Gulberg -> Saddar', 50, 1150.00, 680.00, 0.00, 0.00, 24, 261800.00, 185000.00, 76800.00, 4500.00, 1500.00, 0.00, 0.00, 'On Route', 'Currently delivering')
        ")->execute([$today, $today]);

        $pdo->exec("INSERT INTO vehicle_trip_stops (trip_id, shop_id, stop_name, crates_delivered, crates_returned, weight_kg, rate_per_kg, total_amount, cash_received, credit_amount) VALUES
            (1, 1, 'Bismillah Chicken Shop', 12, 11, 275.00, 385.00, 105875.00, 80000.00, 25875.00),
            (1, 2, 'Madina Meat Mart', 20, 19, 450.00, 385.00, 173250.00, 130000.00, 43250.00),
            (2, 3, 'Lahore Broiler Center', 14, 12, 320.00, 385.00, 123200.00, 90000.00, 33200.00),
            (2, 4, 'Karachi Biryani & Tikka', 16, 12, 360.00, 385.00, 138600.00, 95000.00, 43600.00)
        ");
    }

    // Kachra / Waste Parties & Logs
    if ((int)$pdo->query("SELECT COUNT(*) FROM kachra_parties")->fetchColumn() === 0) {
        $pdo->exec("INSERT INTO kachra_parties (name, phone, party_type, balance_due, drums_held) VALUES
            ('Islamabad Rendering Plant', '0300-5544332', 'Rendering Buyer', 36000.00, 12),
            ('Kasur Fish Feed Mill', '0331-8877665', 'Fish Feed Buyer', 22500.00, 8),
            ('Baba Kachra Contractor', '0304-9911223', 'Contractor', 4500.00, 6),
            ('Tollinton Market Shops Group', '0321-1100229', 'Shop Source', 0.00, 15)
        ");

        $pdo->prepare("INSERT INTO kachra_logs (log_date, log_type, party_id, shop_id, waste_category, unit_type, quantity, weight_kg, rate, total_amount, paid_amount, vehicle_no, account_id, notes) VALUES
            (?, 'Collection', 4, 1, 'Offal/Antriyan', 'Drum', 5.00, 260.00, 25.00, 6500.00, 6500.00, 'LHR-3310', 1, 'Picked up from Johar Town shops'),
            (?, 'Collection', 4, 2, 'Feathers/Par', 'Bag', 8.00, 180.00, 15.00, 2700.00, 2700.00, 'LHR-3310', 1, 'Feather bags'),
            (?, 'Supply', 1, NULL, 'Mixed Kachra', 'Kg', 440.00, 440.00, 48.00, 21120.00, 15000.00, 'LHR-3310', 1, 'Supplied to Rendering Plant'),
            (?, 'Supply', 2, NULL, 'Offal/Antriyan', 'Kg', 320.00, 320.00, 52.00, 16640.00, 16640.00, 'LHR-3310', 4, 'Supplied to Fish Feed Mill')
        ")->execute([$today, $today, $today, $yesterday]);
    }

    // Expenses
    if ((int)$pdo->query("SELECT COUNT(*) FROM expenses")->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO expenses (expense_date, category, description, amount, payment_method, account_id, vehicle_id) VALUES
            (?, 'Diesel / Fuel', 'LES-4821 morning route diesel', 3200.00, 'Cash', 1, 1),
            (?, 'Driver Bhatta', 'Aslam & Riaz daily allowance', 2700.00, 'Cash', 1, NULL),
            (?, 'Mandi Parchi / Ice', 'Ice blocks & market fee', 1450.00, 'Cash', 1, NULL)
        ")->execute([$today, $today, $today]);
    }
};
