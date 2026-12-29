CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    username VARCHAR(60) NOT NULL UNIQUE,
    pin_hash VARCHAR(255) NOT NULL,
    role ENUM('admin','cashier') NOT NULL DEFAULT 'cashier',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    business_name VARCHAR(150) NOT NULL DEFAULT 'Al-Madina Poultry & Supply',
    tagline VARCHAR(200) NOT NULL DEFAULT 'Poultry • Shops • Gaadi Supply • Kachra Supply',
    phone VARCHAR(40) DEFAULT '',
    address VARCHAR(255) DEFAULT '',
    currency VARCHAR(20) NOT NULL DEFAULT 'Rs.',
    receipt_footer VARCHAR(255) DEFAULT 'Shukriya! Dobara tashreef layein.',
    enable_udhaar TINYINT(1) NOT NULL DEFAULT 1,
    live_rate DECIMAL(10,2) NOT NULL DEFAULT 385.00,
    dressed_rate DECIMAL(10,2) NOT NULL DEFAULT 610.00,
    kachra_rate DECIMAL(10,2) NOT NULL DEFAULT 45.00,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    account_type ENUM('Cash','JazzCash','EasyPaisa','Bank') NOT NULL DEFAULT 'Cash',
    current_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_id INT NOT NULL,
    txn_type ENUM('IN','OUT') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    reference_type VARCHAR(50) NOT NULL,
    reference_id INT NULL,
    description VARCHAR(255) DEFAULT '',
    txn_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farms_suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(40) DEFAULT '',
    address VARCHAR(255) DEFAULT '',
    balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    crates_with_supplier INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_purchases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    purchase_date DATE NOT NULL,
    vehicle_no VARCHAR(50) DEFAULT '',
    crates_count INT NOT NULL DEFAULT 0,
    gross_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    crate_tare_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    dead_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    net_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    rate_per_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    account_id INT NULL,
    notes VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES farms_suppliers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    owner_name VARCHAR(120) DEFAULT '',
    phone VARCHAR(40) DEFAULT '',
    area VARCHAR(120) DEFAULT '',
    shop_type ENUM('Retail','Wholesale','Hotel') NOT NULL DEFAULT 'Retail',
    balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    crates_due INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shop_sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_no VARCHAR(40) NOT NULL UNIQUE,
    shop_id INT NULL,
    customer_name VARCHAR(120) DEFAULT 'Walk-in Customer',
    sale_date DATE NOT NULL,
    sale_type ENUM('Live','Dressed','Parts') NOT NULL DEFAULT 'Live',
    crates_out INT NOT NULL DEFAULT 0,
    crates_in INT NOT NULL DEFAULT 0,
    gross_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tare_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    net_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    rate_per_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('Cash','JazzCash','EasyPaisa','Bank','Udhaar') NOT NULL DEFAULT 'Cash',
    account_id INT NULL,
    notes VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shop_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shop_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_method ENUM('Cash','JazzCash','EasyPaisa','Bank') NOT NULL DEFAULT 'Cash',
    account_id INT NULL,
    payment_date DATE NOT NULL,
    notes VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_no VARCHAR(40) NOT NULL UNIQUE,
    driver_name VARCHAR(120) NOT NULL,
    driver_phone VARCHAR(40) DEFAULT '',
    vehicle_type VARCHAR(80) DEFAULT 'Suzuki Pickup',
    capacity_crates INT NOT NULL DEFAULT 40,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_trips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_no VARCHAR(40) NOT NULL UNIQUE,
    vehicle_id INT NOT NULL,
    trip_date DATE NOT NULL,
    route_name VARCHAR(150) NOT NULL,
    crates_loaded INT NOT NULL DEFAULT 0,
    loaded_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    delivered_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    returned_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    shrinkage_weight DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    crates_returned INT NOT NULL DEFAULT 0,
    total_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cash_collected DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    credit_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    fuel_expense DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    driver_bhatta DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    other_expense DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    net_profit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('On Route','Completed') NOT NULL DEFAULT 'On Route',
    notes VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_trip_stops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    shop_id INT NULL,
    stop_name VARCHAR(150) NOT NULL,
    crates_delivered INT NOT NULL DEFAULT 0,
    crates_returned INT NOT NULL DEFAULT 0,
    weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    rate_per_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cash_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    credit_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trip_id) REFERENCES vehicle_trips(id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kachra_parties (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(40) DEFAULT '',
    party_type ENUM('Shop Source','Rendering Buyer','Fish Feed Buyer','Contractor') NOT NULL DEFAULT 'Rendering Buyer',
    balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    drums_held INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kachra_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    log_date DATE NOT NULL,
    log_type ENUM('Collection','Supply') NOT NULL DEFAULT 'Collection',
    party_id INT NULL,
    shop_id INT NULL,
    waste_category ENUM('Offal/Antriyan','Feathers/Par','Heads & Feet','Condemned/Dead','Mixed Kachra') NOT NULL DEFAULT 'Mixed Kachra',
    unit_type ENUM('Kg','Drum','Bag') NOT NULL DEFAULT 'Kg',
    quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    vehicle_no VARCHAR(40) DEFAULT '',
    account_id INT NULL,
    notes VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (party_id) REFERENCES kachra_parties(id) ON DELETE SET NULL,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expense_date DATE NOT NULL,
    category VARCHAR(80) NOT NULL,
    description VARCHAR(255) DEFAULT '',
    amount DECIMAL(12,2) NOT NULL,
    payment_method ENUM('Cash','JazzCash','EasyPaisa','Bank') NOT NULL DEFAULT 'Cash',
    account_id INT NULL,
    vehicle_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
